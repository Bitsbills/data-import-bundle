<?php

declare(strict_types=1);

namespace Catlyn\DataImportBundle\Migration;

use Catlyn\DataImportBundle\Template\TemplateConfig;
use Catlyn\Model\DataObject\ClassDefinition;
use Symfony\Component\DependencyInjection\Attribute\AutowireIterator;

/**
 * Turns a Pimcore Data Importer configuration (as Pimcore's DataHub stores it) into a template. Whatever has no
 * equivalent is left out and reported in the notes; nothing is guessed silently.
 *
 * The rules are written from the documented configuration format of the Data Importer; no Pimcore code is used.
 */
final class DataImporterConverter
{
    /** Pimcore operators that change nothing here (lists and objects are handled by the targets). */
    private const NOT_NEEDED = ['asArray', 'flattenArray', 'reduceArrayKeyValuePairs', 'gallery', 'imageAdvanced'];

    /** @var list<PimcoreConverterInterface> */
    private array $converters;

    /** @var \Closure(string): ?string class id => class name */
    private \Closure $classNames;

    /**
     * @param iterable<PimcoreConverterInterface>       $converters
     * @param (\Closure(string): ?string)|null $classNames
     */
    public function __construct(
        #[AutowireIterator('catlyn_data_import.pimcore_converter')] iterable $converters = [],
        ?\Closure $classNames = null,
    ) {
        $this->converters = [...$converters];
        $this->classNames = $classNames ?? static fn (string $id): ?string => (ClassDefinition::getById($id) ?? ClassDefinition::getByName($id))?->getName();
    }

    /** @param array<string, mixed> $pimcore */
    public function convert(array $pimcore): Conversion
    {
        $general = (array) ($pimcore['general'] ?? []);
        $resolver = (array) ($pimcore['resolverConfig'] ?? []);
        $interpreter = (array) ($pimcore['interpreterConfig'] ?? []);
        $classId = (string) ($resolver['dataObjectClassId'] ?? '');
        $className = $classId === '' ? '' : (($this->classNames)($classId) ?? '');
        $context = new ConversionContext($pimcore, $className, ($interpreter['type'] ?? 'xlsx') !== 'json');

        if (($general['type'] ?? 'dataImporterDataObject') !== 'dataImporterDataObject') {
            $context->note(\sprintf('Configuration type "%s" is not a Data Importer configuration.', (string) ($general['type'] ?? '')));
        }
        if ($className === '') {
            $context->note(\sprintf('Class "%s" not found: choose the class of the template.', $classId));
        }
        if (($resolver['elementType'] ?? 'dataObject') !== 'dataObject') {
            $context->note('Only data objects can be imported; this configuration imports '.(string) $resolver['elementType'].'s.');
        }

        $config = TemplateConfig::defaults();
        $config['source'] = $this->source($pimcore, $config['source'], $context);
        $config['resolver'] = $this->resolver($resolver, $config['resolver'], $context);
        [$config['mappings'], $keyColumn] = $this->mappings((array) ($pimcore['mappingConfig'] ?? []), $context);
        if ($keyColumn !== null) {
            $config['resolver']['key']['column'] = $keyColumn;
        }
        $config['processing'] = $this->processing((array) ($pimcore['processingConfig'] ?? []), $config['processing'], $context);
        $config['schedule'] = $this->schedule((array) ($pimcore['executionConfig'] ?? []), $context);
        $config['permissions'] = $this->permissions((array) ($pimcore['permissions'] ?? []));
        $config['notes'] = $context->notes;

        $name = (string) ($general['name'] ?? '');

        return new Conversion(
            $name,
            (string) ($general['group'] ?? ''),
            (string) ($general['description'] ?? ''),
            $className,
            (bool) ($general['active'] ?? true),
            TemplateConfig::normalize($config),
            $context->notes,
        );
    }

    /**
     * @param array<string, mixed> $pimcore
     * @param array<string, mixed> $source
     *
     * @return array<string, mixed>
     */
    private function source(array $pimcore, array $source, ConversionContext $context): array
    {
        $context->where = 'Source';
        $loader = (array) ($pimcore['loaderConfig'] ?? []);
        $settings = (array) ($loader['settings'] ?? []);
        switch ($type = (string) ($loader['type'] ?? 'upload')) {
            case 'upload':
                $source['type'] = 'upload';
                $context->note('Upload the file again (uploaded files are not migrated).');
                break;
            case 'http':
                $source['type'] = 'url';
                $url = trim((string) ($settings['url'] ?? ''));
                $source['url'] = preg_match('#^[a-z]+://#i', $url) ? $url : (string) ($settings['schema'] ?? 'https://').$url;
                break;
            case 'asset':
                $source['type'] = 'upload';
                $context->note(\sprintf('The file came from the asset "%s": upload it, or give its file path or URL.', (string) ($settings['assetPath'] ?? '')));
                break;
            default:
                $source['type'] = 'upload';
                $context->note(\sprintf('Loader "%s" (%s) has no equivalent: upload the file, or give a file path or URL.', $type, self::describe($settings)));
        }

        $context->where = 'Source, format';
        $interpreter = (array) ($pimcore['interpreterConfig'] ?? []);
        $settings = (array) ($interpreter['settings'] ?? []);
        switch ($format = (string) ($interpreter['type'] ?? 'xlsx')) {
            case 'xlsx':
                $source['format'] = 'xlsx';
                $source['sheet'] = (string) ($settings['sheetName'] ?? '');
                $source['headerRow'] = ($settings['skipFirstRow'] ?? false) ? 1 : 0;
                break;
            case 'csv':
                $source['format'] = 'csv';
                $source['headerRow'] = ($settings['skipFirstRow'] ?? false) ? 1 : 0;
                $source['delimiter'] = (string) ($settings['delimiter'] ?? ',') ?: ',';
                $source['enclosure'] = (string) ($settings['enclosure'] ?? '"') ?: '"';
                break;
            case 'json':
                $source['format'] = 'json';
                $source['headerRow'] = 0;
                $source['jsonPath'] = (string) ($settings['path'] ?? '');
                break;
            default:
                $context->note(\sprintf('Format "%s" is not supported (xlsx, csv and json are). Convert the files to one of those.', $format));
        }

        return $source;
    }

    /**
     * @param array<string, mixed> $pimcore
     * @param array<string, mixed> $resolver
     *
     * @return array<string, mixed>
     */
    private function resolver(array $pimcore, array $resolver, ConversionContext $context): array
    {
        $context->where = 'Resolver';
        $loading = (array) ($pimcore['loadingStrategy'] ?? []);
        $settings = (array) ($loading['settings'] ?? []);
        $match = $this->custom(PimcoreConverterInterface::LOADING_STRATEGY, $loading, $context);
        if ($match === null) {
            $column = $context->column($settings['dataSourceIndex'] ?? '');
            $match = match ($type = (string) ($loading['type'] ?? 'notLoad')) {
                'id' => ['type' => 'id', 'settings' => ['column' => $column]],
                'path' => ['type' => 'path', 'settings' => ['column' => $column]],
                'attribute' => ['type' => 'field', 'settings' => ['column' => $column, 'field' => (string) ($settings['attributeName'] ?? ''), 'language' => (string) ($settings['language'] ?? '')]],
                default => null,
            };
            if ($match === null) {
                $context->note($type === 'notLoad'
                    ? 'Pimcore created a new object for every row; templates find existing objects by a column. Choose the column and field.'
                    : \sprintf('Loading strategy "%s" (%s) has no equivalent: choose how rows find their object.', $type, self::describe($settings)));
                $match = ['type' => 'field', 'settings' => []];
            } elseif ($type === 'attribute' && ($settings['includeUnpublished'] ?? true) === false) {
                $context->note('Unpublished objects are found too (Pimcore was set to ignore them).');
            }
        }
        $resolver['match'] = $match;

        $context->where = 'Resolver, folder of new objects';
        $location = (array) ($pimcore['createLocationStrategy'] ?? []);
        $settings = (array) ($location['settings'] ?? []);
        $folder = $this->custom(PimcoreConverterInterface::LOCATION, $location, $context);
        if ($folder === null) {
            switch ($type = (string) ($location['type'] ?? 'staticPath')) {
                case 'staticPath':
                    $folder = ['type' => 'static', 'path' => (string) ($settings['path'] ?? '/')];
                    break;
                case 'findParent':
                    if (($settings['findStrategy'] ?? '') === 'path') {
                        $folder = ['type' => 'column', 'path' => '/', 'column' => $context->column($settings['dataSourceIndex'] ?? '')];
                    } else {
                        $folder = ['type' => 'static', 'path' => (string) ($settings['fallbackPath'] ?? '/Import') ?: '/Import'];
                        $context->note(\sprintf('The parent was found by %s; new objects now go to %s. A column with the full folder path can be used instead.', (string) ($settings['findStrategy'] ?? '?'), $folder['path']));
                    }
                    break;
                case 'doNotCreate':
                    $resolver['create'] = false;
                    $folder = $resolver['folder'];
                    break;
                default:
                    $folder = $resolver['folder'];
                    $context->note(\sprintf('Location "%s" (%s) has no equivalent: new objects go to %s.', $type, self::describe($settings), $folder['path']));
            }
        }
        $resolver['folder'] = array_replace($resolver['folder'], $folder);

        $update = (string) (($pimcore['locationUpdateStrategy'] ?? [])['type'] ?? 'noChange');
        if ($update !== 'noChange') {
            $context->note(\sprintf('Existing objects stay in their folder (Pimcore moved them: "%s").', $update));
        }

        $context->where = 'Resolver, publishing';
        $publishing = (string) (($pimcore['publishingStrategy'] ?? [])['type'] ?? 'alwaysPublish');
        $resolver['publish'] = match ($publishing) {
            'alwaysPublish' => 'always',
            'noChangePublishNew' => 'keep',
            default => 'never',
        };
        if (!\in_array($publishing, ['alwaysPublish', 'noChangePublishNew', 'noChangeUnpublishNew', 'noChange'], true)) {
            $context->note(\sprintf('Publishing "%s" has no equivalent: new objects stay unpublished, existing ones keep their state.', $publishing));
        }

        return $resolver;
    }

    /**
     * @param array<int, mixed> $items
     *
     * @return array{0: list<array<string, mixed>>, 1: int|string|null} mappings and the column of the object key
     */
    private function mappings(array $items, ConversionContext $context): array
    {
        $mappings = [];
        $keyColumn = null;
        foreach (array_values($items) as $i => $item) {
            $item = (array) $item;
            $label = trim((string) ($item['label'] ?? '')) ?: 'Mapping '.($i + 1);
            $context->where = \sprintf('Mapping "%s"', $label);
            $columns = array_map($context->column(...), array_values((array) ($item['dataSourceIndex'] ?? [])));
            $target = (array) ($item['dataTarget'] ?? []);
            $field = (string) (($target['settings'] ?? [])['fieldName'] ?? '');

            if (($target['type'] ?? 'direct') === 'direct' && \in_array($field, ['key', 'published'], true)) {
                if ($field === 'key') {
                    $keyColumn = $columns[0] ?? null;
                    $context->note('Used as the key of new objects (Resolver › key).');
                } else {
                    $context->note('Publishing follows the template\'s rule; the column is not imported.');
                }
                continue;
            }

            $operators = [];
            $assets = false;
            foreach ((array) ($item['transformationPipeline'] ?? []) as $operator) {
                $operator = (array) $operator;
                $type = (string) ($operator['type'] ?? '');
                if (\in_array($type, ['importAsset', 'loadAsset'], true)) {
                    $assets = $type;
                    continue;
                }
                $converted = $this->operator($operator, $columns, $context);
                $operators = [...$operators, ...$converted];
            }
            $columns = array_values(array_filter($columns, static fn ($c) => $c !== '__unit'));

            $converted = $this->custom(PimcoreConverterInterface::TARGET, $target, $context);
            if ($converted === null && $assets !== false) {
                $converted = ['type' => 'assetUrl', 'settings' => ['field' => $field, 'mode' => ($target['settings']['overwriteMode'] ?? 'replace') === 'merge' ? 'append' : 'replace']];
                $operators = array_values(array_filter($operators, static fn ($o) => $o['type'] !== 'explode'));
                if ($assets === 'loadAsset') {
                    $context->note('Pimcore loaded existing assets; the column is now read as web addresses (URLs) to download.');
                }
            }
            $converted ??= $this->target($target, $context);
            if ($converted === null) {
                continue;
            }
            if (\count($columns) > 1 && !\in_array('combine', array_column($operators, 'type'), true)) {
                $context->note('Several columns are read; add a "Combine" operator, or keep the first column only.');
            }
            $mappings[] = ['label' => $label, 'columns' => $columns, 'operators' => $operators, 'target' => $converted, 'required' => false, 'hint' => ''];
        }
        $context->where = '';

        return [$mappings, $keyColumn];
    }

    /**
     * @param array<string, mixed>   $operator
     * @param list<int|string>       $columns  may be changed: a unit column moves into the operator's settings
     *
     * @return list<array{type: string, settings: array<string, mixed>}>
     */
    private function operator(array $operator, array &$columns, ConversionContext $context): array
    {
        $custom = $this->custom(PimcoreConverterInterface::OPERATOR, $operator, $context);
        if ($custom !== null) {
            return array_is_list($custom) ? $custom : [$custom];
        }
        $type = (string) ($operator['type'] ?? '');
        $settings = (array) ($operator['settings'] ?? []);
        $one = static fn (string $type, array $settings = []) => [['type' => $type, 'settings' => $settings]];

        switch ($type) {
            case 'trim':
                return $one('trim', ['mode' => \in_array($settings['mode'] ?? 'both', ['left', 'right'], true) ? $settings['mode'] : 'both']);
            case 'explode':
                return $one('explode', ['separator' => (string) ($settings['delimiter'] ?? ',')]);
            case 'combine':
                return $one('combine', ['glue' => (string) ($settings['glue'] ?? ' '), 'skipEmpty' => false]);
            case 'staticText':
                $text = (string) ($settings['text'] ?? $settings['textValue'] ?? '');
                $mode = (string) ($settings['mode'] ?? 'replace');
                if ($mode === 'replace' || $mode === '') {
                    return $one('static', ['value' => $text]);
                }
                $context->note(\sprintf('"%s" was %sed to the value: not converted (use a Combine with a fixed column, or a Translate values operator).', $text, $mode));

                return [];
            case 'numeric':
                // Pimcore did not limit numbers; the template's default (no negative numbers) is turned off to keep that.
                return $one('numeric', ['min' => null]);
            case 'boolean':
                return $one('boolean');
            case 'date':
                return $one('date', ['formats' => (string) ($settings['format'] ?? 'Y-m-d') ?: 'Y-m-d']);
            case 'quantityValue':
            case 'inputQuantityValue':
                $source = (string) ($settings['unitSourceSelect'] ?? 'static');
                if ($source === 'static') {
                    return $one('quantityValue', ['unitSource' => 'static', 'unit' => (string) ($settings['staticUnitSelect'] ?? ''), 'min' => null]);
                }
                if (\count($columns) > 1) {
                    $unitColumn = $columns[1];
                    $columns[1] = '__unit';

                    return $one('quantityValue', ['unitSource' => 'column', 'unitColumn' => $unitColumn, 'min' => null]);
                }
                $context->note('The unit came with the value: set "Unit comes from" to "Written in the cell".');

                return $one('quantityValue', ['unitSource' => 'value', 'min' => null]);
            case 'loadDataObject':
                $by = (string) ($settings['loadStrategy'] ?? 'id');
                $class = '';
                if ($by === 'attribute') {
                    $class = (string) (($this->classNames)((string) ($settings['attributeDataObjectClassId'] ?? '')) ?? '');
                    if ($class === '') {
                        $context->note(\sprintf('Class "%s" of the related objects not found.', (string) ($settings['attributeDataObjectClassId'] ?? '')));
                    }
                }
                if (!empty($settings['partialMatch'])) {
                    $context->note('Objects are found by the exact value (Pimcore also accepted partial matches).');
                }

                return $one('lookup', [
                    'by' => \in_array($by, ['id', 'path'], true) ? $by : 'field',
                    'class' => $class,
                    'field' => (string) ($settings['attributeName'] ?? ''),
                    'language' => (string) ($settings['attributeLanguage'] ?? ''),
                    'ignoreMissing' => false,
                ]);
            case 'safeKey':
                return $one('safeKey');
            case 'htmlDecode':
                return $one('htmlToText');
            default:
                if (\in_array($type, self::NOT_NEEDED, true)) {
                    return [];
                }
                $context->note(\sprintf('Operator "%s" (%s) has no equivalent and was left out.', $type, self::describe($settings)));

                return [];
        }
    }

    /**
     * @param array<string, mixed> $target
     *
     * @return array{type: string, settings: array<string, mixed>}|null
     */
    private function target(array $target, ConversionContext $context): ?array
    {
        $type = (string) ($target['type'] ?? 'direct');
        $settings = (array) ($target['settings'] ?? []);
        $field = (string) ($settings['fieldName'] ?? '');
        $language = (string) ($settings['language'] ?? '');

        switch ($type) {
            case 'direct':
            case 'manyToManyRelation':
                if (($settings['writeIfTargetIsNotEmpty'] ?? true) === false) {
                    $context->note('Pimcore only filled empty fields; now the value is always written.');
                }
                if (($settings['overwriteMode'] ?? 'replace') === 'merge') {
                    $context->note('Pimcore added to the existing relations; now they are replaced.');
                }

                return ['type' => 'direct', 'settings' => ['field' => $field, 'language' => $language, 'emptyCell' => ($settings['writeIfSourceIsEmpty'] ?? false) ? 'clear' : 'keep']];
            case 'classificationstore':
                $keyId = (string) ($settings['keyId'] ?? '');
                [$group, $key] = str_contains($keyId, '-') ? explode('-', $keyId, 2) : ['', $keyId];

                return ['type' => 'classificationStore', 'settings' => ['field' => $field, 'group' => $group, 'key' => $key, 'language' => $language, 'emptyCell' => ($settings['writeIfSourceIsEmpty'] ?? false) ? 'clear' : 'keep']];
            default:
                $context->note(\sprintf('Data target "%s" (%s) has no equivalent: the mapping was left out.', $type, self::describe($settings)));

                return null;
        }
    }

    /**
     * @param array<string, mixed> $processing
     * @param array<string, mixed> $defaults
     *
     * @return array<string, mixed>
     */
    private function processing(array $processing, array $defaults, ConversionContext $context): array
    {
        $context->where = 'Processing';
        $defaults['mode'] = ($processing['executionType'] ?? 'sequential') === 'parallelized' ? 'parallel' : 'sequential';
        $defaults['skipUnchanged'] = (bool) ($processing['doDeltaCheck'] ?? false);
        if (!empty(($processing['cleanup'] ?? [])['doCleanup'])) {
            $context->note(\sprintf('Pimcore cleaned up objects missing from the file (%s); templates do not.', (string) ($processing['cleanup']['strategy'] ?? '')));
        }
        $context->where = '';

        return $defaults;
    }

    /**
     * @param array<string, mixed> $execution
     *
     * @return array{cron: string}
     */
    private function schedule(array $execution, ConversionContext $context): array
    {
        $context->where = 'Schedule';
        $cron = trim((string) ($execution['cronDefinition'] ?? ''));
        if (($execution['scheduleType'] ?? 'recurring') === 'job' && trim((string) ($execution['scheduledAt'] ?? '')) !== '') {
            $context->note(\sprintf('A single run at %s was planned; templates repeat on a cron schedule only.', (string) $execution['scheduledAt']));
            $cron = '';
        }
        $context->where = '';

        return ['cron' => $cron];
    }

    /**
     * @param array<string, mixed> $permissions
     *
     * @return array{users: list<string>, roles: list<string>}
     */
    private function permissions(array $permissions): array
    {
        $names = static function (mixed $list): array {
            $out = [];
            foreach ((array) $list as $entry) {
                $entry = \is_array($entry) ? ($entry['name'] ?? $entry['id'] ?? '') : $entry;
                if ((string) $entry !== '') {
                    $out[] = (string) $entry;
                }
            }

            return $out;
        };

        return ['users' => $names($permissions['user'] ?? []), 'roles' => $names($permissions['role'] ?? [])];
    }

    /**
     * @param array<string, mixed> $item
     *
     * @return array<string, mixed>|null
     */
    private function custom(string $kind, array $item, ConversionContext $context): ?array
    {
        foreach ($this->converters as $converter) {
            $result = $converter->convert($kind, $item, $context);
            if ($result !== null) {
                return $result;
            }
        }

        return null;
    }

    /**
     * Settings in a note, short, without secrets.
     *
     * @param array<string, mixed> $settings
     */
    private static function describe(array $settings): string
    {
        $parts = [];
        foreach ($settings as $name => $value) {
            if (preg_match('/pass|secret|token|key$/i', (string) $name) || $value === '' || $value === null || $value === []) {
                continue;
            }
            $parts[] = $name.': '.(\is_scalar($value) ? var_export($value, true) : json_encode($value, \JSON_UNESCAPED_SLASHES | \JSON_UNESCAPED_UNICODE));
        }

        return $parts === [] ? 'no settings' : implode(', ', $parts);
    }
}
