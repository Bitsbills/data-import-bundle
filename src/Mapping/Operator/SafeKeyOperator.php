<?php

declare(strict_types=1);

namespace Catlyn\DataImportBundle\Mapping\Operator;

use Catlyn\DataImportBundle\Import\RowContext;
use Catlyn\DataImportBundle\Mapping\Values;
use Catlyn\Model\Element\Service as ElementService;

/** Makes the text usable as an object key (no slashes, no characters the tree can't show). */
final class SafeKeyOperator extends AbstractOperator
{
    public static function type(): string
    {
        return 'safeKey';
    }

    public function label(): string
    {
        return 'Safe object key';
    }

    public function apply(mixed $value, array $settings, RowContext $context): mixed
    {
        return Values::each($value, static fn ($v) => Values::isEmpty($v) ? $v : self::key(Values::text($v)));
    }

    public static function key(string $text): string
    {
        $text = trim(str_replace(['/', '\\'], '-', $text));

        return class_exists(ElementService::class) ? ElementService::getValidKey($text, 'object') : $text;
    }
}
