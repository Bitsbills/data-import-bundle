<?php

declare(strict_types=1);

namespace Catlyn\DataImportBundle\Mapping\Operator;

use Catlyn\DataImportBundle\Import\RowContext;
use Catlyn\DataImportBundle\Mapping\Values;

/** "<p>Light &amp; strong</p>" -> "Light & strong". Line breaks and paragraphs become new lines. */
final class HtmlToTextOperator extends AbstractOperator
{
    public static function type(): string
    {
        return 'htmlToText';
    }

    public function label(): string
    {
        return 'HTML to text';
    }

    public function apply(mixed $value, array $settings, RowContext $context): mixed
    {
        return Values::each($value, static function ($v) {
            if (!\is_string($v)) {
                return $v;
            }
            $v = preg_replace('#<br\s*/?>|</(p|div|li|h[1-6]|tr)>#i', "\n", $v) ?? $v;
            $v = html_entity_decode(strip_tags($v), \ENT_QUOTES | \ENT_HTML5, 'UTF-8');
            $v = preg_replace("/[ \t\u{00A0}]+/u", ' ', $v) ?? $v;
            $v = preg_replace("/ *\n */", "\n", $v) ?? $v;

            return trim(preg_replace("/\n{3,}/", "\n\n", $v) ?? $v);
        });
    }
}
