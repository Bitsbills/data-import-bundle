<?php

declare(strict_types=1);

namespace Catlyn\DataImportBundle\Mapping\Target;

use Catlyn\DataImportBundle\Asset\AssetDownloads;
use Catlyn\DataImportBundle\Exception\InvalidTemplateException;
use Catlyn\DataImportBundle\Exception\ValueRefusedException;
use Catlyn\DataImportBundle\Import\RowContext;
use Catlyn\DataImportBundle\Mapping\ColumnHint;
use Catlyn\DataImportBundle\Mapping\SettingsField;
use Catlyn\DataImportBundle\Mapping\SheetHintInterface;
use Catlyn\DataImportBundle\Mapping\Values;
use Catlyn\Model\DataObject\ClassDefinition;
use Catlyn\Model\DataObject\ClassDefinition\Data;
use Catlyn\Model\DataObject\Concrete;

/**
 * Images or files from URLs. They are downloaded after the object is saved, in the background, so a sheet with
 * thousands of photos doesn't make the import wait. An asset that was downloaded from the same URL before is reused.
 */
final class AssetUrlTarget extends AbstractTarget implements SheetHintInterface
{
    public function __construct(private readonly AssetDownloads $downloads)
    {
    }

    public static function type(): string
    {
        return 'assetUrl';
    }

    public function label(): string
    {
        return 'Assets from URLs';
    }

    public function settings(): array
    {
        return [
            new SettingsField('field', 'Field', 'field', help: 'An image, image gallery or relation field.', required: true),
            new SettingsField('folder', 'Asset folder', 'text', '/Imports', help: '{template} and {key} are replaced.'),
            new SettingsField('separator', 'Separator for several URLs', 'text', '|'),
            new SettingsField('mode', 'Existing assets in the field', 'select', 'replace', ['replace' => 'Replaced', 'append' => 'Kept, new ones added']),
        ];
    }

    public function validate(array $settings, ClassDefinition $class): void
    {
        [$field] = self::field($class, (string) ($settings['field'] ?? ''));
        if (!AssetDownloads::supports($field)) {
            throw new InvalidTemplateException(\sprintf('"%s" can\'t hold assets. Use an image, image gallery or relation field.', $field->getName()));
        }
    }

    public function assign(Concrete $object, mixed $value, array $settings, RowContext $context): void
    {
        if (Values::isEmpty($value)) {
            return; // an empty cell keeps the current assets
        }
        $separator = (string) ($settings['separator'] ?? '|') ?: '|';
        $urls = [];
        foreach ((array) $value as $item) {
            foreach (explode($separator, Values::text($item)) as $url) {
                $url = trim($url);
                if ($url === '') {
                    continue;
                }
                if (!preg_match('#^https?://#i', $url) || filter_var($url, \FILTER_VALIDATE_URL) === false) {
                    throw new ValueRefusedException('is not a web address (http:// or https://)', $url);
                }
                $urls[] = $url;
            }
        }
        if ($urls === []) {
            return;
        }
        $field = (string) $settings['field'];
        [$definition, $localized] = self::field($object->getClass(), $field);
        $folder = strtr((string) ($settings['folder'] ?? '/Imports') ?: '/Imports', [
            '{template}' => preg_replace('/[^\w.-]+/u', '-', $context->template->name) ?? 'import',
            '{key}' => (string) $object->getKey(),
        ]);
        $mode = (string) ($settings['mode'] ?? 'replace');
        $language = self::language('', $localized);
        $context->attributes['assetUrls'][$field] = array_values(array_unique($urls));
        $context->afterSave(fn (Concrete $saved) => $this->downloads->queue((int) $saved->getId(), $field, array_values(array_unique($urls)), $folder, $mode, $language, $context->runId));
    }

    public function sheetHint(array $settings, ?ClassDefinition $class, ColumnHint $hint): void
    {
        $hint->strict = false;
        $hint->note(\sprintf('Web addresses (https://...), several separated with %s.', (string) ($settings['separator'] ?? '|') ?: '|'));
    }
}
