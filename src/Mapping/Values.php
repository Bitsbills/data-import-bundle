<?php

declare(strict_types=1);

namespace Catlyn\DataImportBundle\Mapping;

use Carbon\Carbon;
use Catlyn\DataImportBundle\Exception\ValueRefusedException;
use PhpOffice\PhpSpreadsheet\Shared\Date as ExcelDate;

/**
 * Strict readers for cell values, shared by the operators and the field converter. Each returns null for an empty
 * cell and throws ValueRefusedException for a value it can't read: a wrong value is never turned into null.
 */
final class Values
{
    public const TRUE_WORDS = ['yes', 'y', 'true', '1', 'on', 'x', 'ja', 'oui', 'si', 'sí'];
    public const FALSE_WORDS = ['no', 'n', 'false', '0', 'off', 'nein', 'non'];
    public const DATE_FORMATS = ['Y-m-d', 'Y-m-d H:i:s', 'Y-m-d H:i', 'Y-m-d\TH:i:sP', 'Y-m-d\TH:i:s', 'd.m.Y', 'd.m.Y H:i', 'd/m/Y', 'd-m-Y'];

    public static function isEmpty(mixed $value): bool
    {
        if (\is_array($value)) {
            foreach ($value as $item) {
                if (!self::isEmpty($item)) {
                    return false;
                }
            }

            return true;
        }

        return $value === null || (\is_string($value) && trim($value) === '');
    }

    /** Runs $fn on the value, or on each item of a list. */
    public static function each(mixed $value, callable $fn): mixed
    {
        return \is_array($value) ? array_map($fn, $value) : $fn($value);
    }

    public static function text(mixed $value): string
    {
        if ($value === null) {
            return '';
        }
        if (\is_bool($value)) {
            return $value ? '1' : '0';
        }
        if (\is_float($value)) {
            // 12.0 -> "12", no scientific notation for long codes read as numbers by Excel
            return rtrim(rtrim(number_format($value, 10, '.', ''), '0'), '.');
        }
        if (\is_scalar($value) || $value instanceof \Stringable) {
            return (string) $value;
        }
        if ($value instanceof \DateTimeInterface) {
            return $value->format('Y-m-d H:i:s');
        }

        throw new ValueRefusedException('is not a text');
    }

    /**
     * @param string $decimalSeparator "." or "," ("1.234,5" with ",")
     */
    public static function number(mixed $value, ?float $min = null, ?float $max = null, bool $integer = false, string $decimalSeparator = '.'): int|float|null
    {
        if (self::isEmpty($value)) {
            return null;
        }
        if (\is_int($value) || \is_float($value)) {
            $number = $value;
        } else {
            $text = str_replace([' ', "\u{00A0}", "'"], '', trim(self::text($value)));
            if ($decimalSeparator === ',') {
                $text = str_replace(['.', ','], ['', '.'], $text);
            } elseif (preg_match('/^-?\d{1,3}(,\d{3})+(\.\d+)?$/', $text)) {
                $text = str_replace(',', '', $text); // 1,234.50
            }
            if (!is_numeric($text) || preg_match('/^[+-]?(inf|nan)/i', $text)) {
                throw new ValueRefusedException(self::numberRule($min, $max, $integer));
            }
            $number = str_contains($text, '.') || stripos($text, 'e') !== false ? (float) $text : (int) $text;
        }
        if ($integer && (float) $number !== floor((float) $number)) {
            throw new ValueRefusedException(self::numberRule($min, $max, $integer));
        }
        if (($min !== null && $number < $min) || ($max !== null && $number > $max)) {
            throw new ValueRefusedException(self::numberRule($min, $max, $integer));
        }

        return $integer ? (int) $number : $number;
    }

    public static function numberRule(?float $min, ?float $max, bool $integer): string
    {
        $kind = $integer ? 'a whole number' : 'a number';

        return match (true) {
            $min !== null && $max !== null => \sprintf('is not %s from %s to %s', $kind, self::short($min), self::short($max)),
            $min !== null => \sprintf('is not %s of %s or more', $kind, self::short($min)),
            $max !== null => \sprintf('is not %s of %s or less', $kind, self::short($max)),
            default => 'is not '.$kind,
        };
    }

    /**
     * @param list<string> $trueWords  extra words read as Yes
     * @param list<string> $falseWords extra words read as No
     */
    public static function boolean(mixed $value, array $trueWords = [], array $falseWords = []): ?bool
    {
        if (\is_bool($value)) {
            return $value;
        }
        if (self::isEmpty($value)) {
            return null;
        }
        $word = mb_strtolower(trim(self::text($value)));
        if (\in_array($word, [...self::TRUE_WORDS, ...array_map('mb_strtolower', $trueWords)], true)) {
            return true;
        }
        if (\in_array($word, [...self::FALSE_WORDS, ...array_map('mb_strtolower', $falseWords)], true)) {
            return false;
        }

        throw new ValueRefusedException('is not Yes or No');
    }

    /** @param list<string> $formats PHP date formats tried in this order */
    public static function date(mixed $value, array $formats = []): ?Carbon
    {
        if ($value instanceof \DateTimeInterface) {
            return Carbon::instance(\DateTime::createFromInterface($value));
        }
        if (self::isEmpty($value)) {
            return null;
        }
        // Excel stores dates as day numbers (45000 = 2023-03-15)
        if (\is_int($value) || \is_float($value) || (\is_string($value) && preg_match('/^\d{5}(\.\d+)?$/', trim($value)))) {
            $number = (float) $value;
            if ($number > 0 && $number < 2958466) {
                return Carbon::instance(ExcelDate::excelToDateTimeObject($number));
            }
        }
        $text = trim(self::text($value));
        foreach ($formats !== [] ? $formats : self::DATE_FORMATS as $format) {
            $date = \DateTime::createFromFormat('!'.$format, $text);
            $errors = \DateTime::getLastErrors();
            if ($date !== false && ($errors === false || ($errors['warning_count'] === 0 && $errors['error_count'] === 0))) {
                return Carbon::instance($date);
            }
        }

        throw new ValueRefusedException(\sprintf('is not a date (write it as %s)', self::formatExample($formats[0] ?? 'Y-m-d')));
    }

    private static function formatExample(string $format): string
    {
        return strtr($format, ['Y' => 'YYYY', 'm' => 'MM', 'd' => 'DD', 'H' => 'hh', 'i' => 'mm', 's' => 'ss']);
    }

    private static function short(float $number): string
    {
        return rtrim(rtrim(number_format($number, 6, '.', ''), '0'), '.');
    }
}
