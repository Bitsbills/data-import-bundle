<?php

declare(strict_types=1);

namespace Catlyn\DataImportBundle\Mapping;

use Catlyn\DataImportBundle\Exception\ValueRefusedException;
use Catlyn\DataImportBundle\Lookup\ObjectFinder;
use Catlyn\DataImportBundle\Mapping\Operator\QuantityValueOperator;
use Catlyn\Model\Asset;
use Catlyn\Model\DataObject\ClassDefinition\Data;
use Catlyn\Model\DataObject\Concrete;
use Catlyn\Model\DataObject\Data\Hotspotimage;
use Catlyn\Model\DataObject\Data\ImageGallery;
use Catlyn\Model\DataObject\Data\InputQuantityValue;
use Catlyn\Model\DataObject\Data\QuantityValue;
use Catlyn\Model\DataObject\Data\UrlSlug;
use Catlyn\Model\Document;
use Catlyn\Model\Element\ElementInterface;
use Catlyn\Model\Element\Service as ElementService;

/**
 * Turns a cell (text, number, list) into what a field of a class stores, strictly: a value that doesn't fit the
 * field (a word in a number field, an option that the select doesn't have, a path that finds nothing) is refused.
 * Values that operators already converted (numbers, dates, objects) pass through.
 */
class FieldConverter
{
    public function __construct(private readonly ObjectFinder $finder)
    {
    }

    public function convert(Data $field, mixed $value, ?Concrete $object = null): mixed
    {
        return match (true) {
            $field instanceof Data\Numeric, $field instanceof Data\Slider => $this->number($field, $value),
            $field instanceof Data\Checkbox => Values::boolean($value) ?? false,
            $field instanceof Data\BooleanSelect => Values::boolean($value),
            $field instanceof Data\Date, $field instanceof Data\Datetime => Values::date($value),
            $field instanceof Data\Multiselect => $this->multiselect($field, $value, $object),
            $field instanceof Data\Select, $field instanceof Data\Country, $field instanceof Data\Language => $this->select($field, $value, $object),
            $field instanceof Data\AbstractQuantityValue => $this->quantity($field, $value),
            $field instanceof Data\ManyToOneRelation => $this->relations($field, $value, false),
            $field instanceof Data\ManyToManyObjectRelation, $field instanceof Data\ManyToManyRelation => $this->relations($field, $value, true),
            $field instanceof Data\Image => $this->image($value),
            $field instanceof Data\ImageGallery => $this->gallery($value),
            $field instanceof Data\UrlSlug => $this->slug($value),
            $field instanceof Data\Input, $field instanceof Data\Textarea, $field instanceof Data\Wysiwyg, $field instanceof Data\Email => $this->text($field, $value),
            default => $value,
        };
    }

    /** @return list<string>|null the values a select-like field allows */
    public function options(Data $field, ?Concrete $object = null): ?array
    {
        if (!$field instanceof Data\Select && !$field instanceof Data\Multiselect) {
            return null;
        }
        $options = $field->getOptions();
        if ($options === null || $options === []) {
            return null;
        }

        return array_values(array_map(static fn ($o) => (string) ($o['value'] ?? ''), $options));
    }

    /** @return list<string>|null what an editor writes for a select-like field: the option labels (accepted like the values) */
    public function optionLabels(Data $field): ?array
    {
        if (!$field instanceof Data\Select && !$field instanceof Data\Multiselect) {
            return null;
        }
        $options = $field->getOptions() ?? [];

        return $options === [] ? null : array_values(array_unique(array_map(static fn ($o) => (string) (($o['key'] ?? '') !== '' ? $o['key'] : ($o['value'] ?? '')), $options)));
    }

    private function text(Data $field, mixed $value): ?string
    {
        if (\is_array($value)) {
            $value = implode("\n", array_map(Values::text(...), $value));
        }
        if (Values::isEmpty($value)) {
            return null;
        }
        $text = Values::text($value);
        if ($field instanceof Data\Input && $field->getColumnLength() > 0 && mb_strlen($text) > $field->getColumnLength()) {
            throw new ValueRefusedException(\sprintf('is longer than %d characters', $field->getColumnLength()));
        }
        if ($field instanceof Data\Email && !filter_var(trim($text), \FILTER_VALIDATE_EMAIL)) {
            throw new ValueRefusedException('is not an email address');
        }

        return $field instanceof Data\Email ? trim($text) : $text;
    }

    private function number(Data $field, mixed $value): int|float|string|null
    {
        if ($field instanceof Data\Numeric) {
            $min = $field->getMinValue() ?? ($field->getUnsigned() ? 0.0 : null);
            $number = Values::number($value, $min, $field->getMaxValue(), $field->getInteger());
        } else {
            $number = Values::number($value);
        }
        if ($number === null) {
            return null;
        }
        // the generated setter decides: decimals with a precision are strings, others float or int
        $type = method_exists($field, 'getParameterTypeDeclaration') ? (string) $field->getParameterTypeDeclaration() : '';

        return match (true) {
            str_contains($type, 'string') => Values::text($number),
            str_contains($type, 'int') && !str_contains($type, 'float') => (int) $number,
            str_contains($type, 'float') => (float) $number,
            default => $number,
        };
    }

    private function select(Data $field, mixed $value, ?Concrete $object): ?string
    {
        if (\is_array($value)) {
            $value = $value[0] ?? null;
        }
        if (Values::isEmpty($value)) {
            return null;
        }

        return $this->option($field, Values::text($value), $object);
    }

    /** @return list<string>|null */
    private function multiselect(Data $field, mixed $value, ?Concrete $object): ?array
    {
        if (Values::isEmpty($value)) {
            return null;
        }
        $items = \is_array($value) ? $value : explode('|', Values::text($value));
        $out = [];
        foreach ($items as $item) {
            if (!Values::isEmpty($item)) {
                $out[] = $this->option($field, trim(Values::text($item)), $object);
            }
        }

        return array_values(array_unique($out));
    }

    private function option(Data $field, string $text, ?Concrete $object): string
    {
        $text = trim($text);
        $options = $field instanceof Data\Select || $field instanceof Data\Multiselect ? ($field->getOptions() ?? []) : [];
        if ($options === []) {
            return $text;
        }
        foreach ($options as $option) {
            if ((string) ($option['value'] ?? '') === $text) {
                return $text;
            }
        }
        foreach ($options as $option) { // the label, or another case, is fine too
            if (strcasecmp((string) ($option['value'] ?? ''), $text) === 0 || strcasecmp((string) ($option['key'] ?? ''), $text) === 0) {
                return (string) $option['value'];
            }
        }

        throw new ValueRefusedException(\sprintf('is not allowed (allowed: %s)', implode(', ', array_map(static fn ($o) => (string) ($o['key'] ?? $o['value']), $options))));
    }

    private function quantity(Data\AbstractQuantityValue $field, mixed $value): QuantityValue|InputQuantityValue|null
    {
        if ($value instanceof QuantityValue || $value instanceof InputQuantityValue) {
            $unit = $value->getUnit();
            $valid = $field->getValidUnits();
            if ($unit !== null && $valid !== [] && !\in_array((string) $unit->getId(), array_map('strval', $valid), true)) {
                throw new ValueRefusedException(\sprintf('has the unit %s, which this field does not allow', $unit->getAbbreviation()));
            }
            if ($unit === null && $field->getDefaultUnit()) {
                $value->setUnitId($field->getDefaultUnit());
            }

            return $value;
        }
        if (Values::isEmpty($value)) {
            return null;
        }
        $text = trim(Values::text($value));
        $unit = $field->getDefaultUnit() ? QuantityValueOperator::unit((string) $field->getDefaultUnit()) : null;
        if (preg_match('/^([-+]?[\d.,]+)\s*(\S+)$/u', $text, $m)) {
            $text = $m[1];
            $unit = QuantityValueOperator::unit($m[2]) ?? throw new ValueRefusedException(\sprintf('has an unknown unit "%s"', $m[2]));
        }
        if ($field instanceof Data\InputQuantityValue) {
            return $this->quantity($field, new InputQuantityValue($text, $unit));
        }

        return $this->quantity($field, new QuantityValue(Values::number($text), $unit));
    }

    /** @return ElementInterface|list<ElementInterface>|null */
    private function relations(Data $field, mixed $value, bool $many): ElementInterface|array|null
    {
        $items = \is_array($value) ? $value : (Values::isEmpty($value) ? [] : [$value]);
        if (!$many && \count($items) > 1) {
            throw new ValueRefusedException('has several values, the field takes one');
        }
        $out = [];
        foreach ($items as $item) {
            if (Values::isEmpty($item)) {
                continue;
            }
            $element = $item instanceof ElementInterface ? $item : $this->element($field, trim(Values::text($item)));
            if ($element === null) {
                throw new ValueRefusedException('not found', Values::text($item));
            }
            $out[] = $element;
        }

        return $many ? $out : ($out[0] ?? null);
    }

    /** A path ("/Brands/ACME") or an id; for object relations restricted to one class also a key. */
    private function element(Data $field, string $text): ?ElementInterface
    {
        $types = [];
        if ($field instanceof Data\ManyToManyObjectRelation) {
            $types = ['object'];
        } elseif ($field instanceof Data\ManyToOneRelation || $field instanceof Data\ManyToManyRelation) {
            $types = array_keys(array_filter([
                'object' => $field->getObjectsAllowed(),
                'asset' => $field->getAssetsAllowed(),
                'document' => $field->getDocumentsAllowed(),
            ]));
        }
        foreach ($types as $type) {
            $element = ctype_digit($text) ? ElementService::getElementById($type, (int) $text) : ElementService::getElementByPath($type, $text);
            if ($element instanceof ElementInterface) {
                return $element;
            }
        }
        $classes = method_exists($field, 'getClasses') ? array_map(static fn ($c) => (string) ($c['classes'] ?? ''), $field->getClasses()) : [];
        if (\in_array('object', $types, true) && \count($classes) === 1 && $classes[0] !== '') {
            $found = $this->finder->find($text, 'field', $classes[0], 'key');

            return \count($found) === 1 ? $found[0] : null;
        }

        return null;
    }

    private function image(mixed $value): ?Asset\Image
    {
        if (\is_array($value)) {
            $value = $value[0] ?? null;
        }
        if ($value instanceof Asset\Image || Values::isEmpty($value)) {
            return $value ?: null;
        }
        $text = trim(Values::text($value));
        $asset = ctype_digit($text) ? Asset::getById((int) $text) : Asset::getByPath($text);
        if (!$asset instanceof Asset\Image) {
            throw new ValueRefusedException('is not an image in the assets');
        }

        return $asset;
    }

    private function gallery(mixed $value): ?ImageGallery
    {
        if ($value instanceof ImageGallery) {
            return $value;
        }
        if (Values::isEmpty($value)) {
            return null;
        }
        $items = [];
        foreach ((array) $value as $item) {
            $image = $this->image($item);
            if ($image !== null) {
                $items[] = new Hotspotimage($image);
            }
        }

        return new ImageGallery($items);
    }

    /** @return list<UrlSlug>|null */
    private function slug(mixed $value): ?array
    {
        if (Values::isEmpty($value)) {
            return null;
        }
        $slug = '/'.ltrim(trim(Values::text($value)), '/');

        return [new UrlSlug($slug)];
    }

    /** A short text for the preview. */
    public static function display(mixed $value): string
    {
        if ($value instanceof ElementInterface) {
            return $value->getRealFullPath();
        }
        if ($value instanceof ImageGallery) {
            return implode(' | ', array_map(static fn ($i) => $i?->getImage()?->getRealFullPath() ?? '', $value->getItems()));
        }
        if ($value instanceof Document) {
            return $value->getRealFullPath();
        }
        if (\is_array($value)) {
            return implode(' | ', array_map(self::display(...), $value));
        }
        if ($value instanceof UrlSlug) {
            return $value->getSlug();
        }

        return \Catlyn\DataImportBundle\Import\RowProblems::show($value);
    }
}
