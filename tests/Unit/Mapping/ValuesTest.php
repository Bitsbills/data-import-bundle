<?php

declare(strict_types=1);

namespace Catlyn\DataImportBundle\Tests\Unit\Mapping;

use Catlyn\DataImportBundle\Exception\ValueRefusedException;
use Catlyn\DataImportBundle\Mapping\Values;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class ValuesTest extends TestCase
{
    public static function numbers(): iterable
    {
        yield ['12', 12];
        yield ['12.5', 12.5];
        yield [' 1 234.50 ', 1234.5];
        yield ['1,234.50', 1234.5];
        yield [7, 7];
        yield [7.25, 7.25];
        yield ['', null];
        yield [null, null];
        yield ['-3', -3];
    }

    #[DataProvider('numbers')]
    public function testNumber(mixed $in, int|float|null $out): void
    {
        self::assertSame($out, Values::number($in));
    }

    public function testDecimalComma(): void
    {
        self::assertSame(1234.5, Values::number('1.234,5', decimalSeparator: ','));
    }

    public static function wrongNumbers(): iterable
    {
        yield ['abc', 0.0, null, false, 'is not a number of 0 or more'];
        yield ['-1', 0.0, null, false, 'is not a number of 0 or more'];
        yield ['1.5', null, null, true, 'is not a whole number'];
        yield ['11', 1.0, 10.0, false, 'is not a number from 1 to 10'];
        yield ['12abc', null, null, false, 'is not a number'];
        yield ['INF', null, null, false, 'is not a number'];
    }

    #[DataProvider('wrongNumbers')]
    public function testWrongNumbersAreRefusedNotNulled(string $in, ?float $min, ?float $max, bool $integer, string $message): void
    {
        $this->expectException(ValueRefusedException::class);
        $this->expectExceptionMessage($message);
        Values::number($in, $min, $max, $integer);
    }

    public function testBoolean(): void
    {
        foreach (['yes', 'Yes', 'Y', 'true', '1', 'x', 'Ja'] as $word) {
            self::assertTrue(Values::boolean($word), $word);
        }
        foreach (['no', 'NO', 'false', '0', 'n'] as $word) {
            self::assertFalse(Values::boolean($word), $word);
        }
        self::assertNull(Values::boolean(''));
        self::assertTrue(Values::boolean('available', ['available']));
        $this->expectExceptionMessage('is not Yes or No');
        Values::boolean('maybe');
    }

    public function testDate(): void
    {
        self::assertSame('2026-03-01', Values::date('2026-03-01')->format('Y-m-d'));
        self::assertSame('2026-03-01', Values::date('01.03.2026')->format('Y-m-d'));
        self::assertSame('2023-03-15', Values::date(45000)->format('Y-m-d'), 'Excel day number');
        self::assertNull(Values::date(''));
        $this->expectExceptionMessage('is not a date (write it as YYYY-MM-DD)');
        Values::date('31.02.2026', ['Y-m-d']);
    }

    public function testImpossibleDateIsRefused(): void
    {
        $this->expectException(ValueRefusedException::class);
        Values::date('2026-02-31');
    }

    public function testText(): void
    {
        self::assertSame('4006381333931', Values::text(4006381333931.0), 'long codes read as numbers keep their digits');
        self::assertSame('12', Values::text(12.0));
        self::assertSame('12.5', Values::text(12.5));
    }

    public function testIsEmpty(): void
    {
        self::assertTrue(Values::isEmpty(null));
        self::assertTrue(Values::isEmpty('  '));
        self::assertTrue(Values::isEmpty(['', null]));
        self::assertFalse(Values::isEmpty('0'));
        self::assertFalse(Values::isEmpty(0));
    }
}
