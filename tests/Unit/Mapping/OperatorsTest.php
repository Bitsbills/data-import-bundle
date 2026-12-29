<?php

declare(strict_types=1);

namespace Catlyn\DataImportBundle\Tests\Unit\Mapping;

use Catlyn\DataImportBundle\Exception\ValueRefusedException;
use Catlyn\DataImportBundle\Mapping\ColumnHint;
use Catlyn\DataImportBundle\Mapping\Operator\BooleanOperator;
use Catlyn\DataImportBundle\Mapping\Operator\CombineOperator;
use Catlyn\DataImportBundle\Mapping\Operator\DateOperator;
use Catlyn\DataImportBundle\Mapping\Operator\DefaultOperator;
use Catlyn\DataImportBundle\Mapping\Operator\ExplodeOperator;
use Catlyn\DataImportBundle\Mapping\Operator\HtmlToTextOperator;
use Catlyn\DataImportBundle\Mapping\Operator\NumericOperator;
use Catlyn\DataImportBundle\Mapping\Operator\StaticOperator;
use Catlyn\DataImportBundle\Mapping\Operator\TrimOperator;
use Catlyn\DataImportBundle\Mapping\Operator\ValueMapOperator;
use Catlyn\DataImportBundle\Mapping\OperatorRegistry;
use Catlyn\DataImportBundle\Tests\Unit\Support;
use PHPUnit\Framework\TestCase;

final class OperatorsTest extends TestCase
{
    public function testTrim(): void
    {
        $op = new TrimOperator();
        self::assertSame('a b', $op->apply("  a b\u{00A0} ", [], Support::context()));
        self::assertSame(['a', 'b'], $op->apply([' a', 'b '], [], Support::context()));
        self::assertSame('a ', $op->apply(' a ', ['mode' => 'left'], Support::context()));
        self::assertSame(5, $op->apply(5, [], Support::context()));
    }

    public function testExplode(): void
    {
        $op = new ExplodeOperator();
        self::assertSame(['a', 'b', 'c'], $op->apply('a | b || c', ['separator' => '|'], Support::context()));
        self::assertSame(['x', 'y'], $op->apply("x\ny", ['separator' => '\n'], Support::context()));
        self::assertSame([], $op->apply('', [], Support::context()));
    }

    public function testCombine(): void
    {
        $op = new CombineOperator();
        self::assertSame('Walker Light', $op->apply(['Walker', '', 'Light'], [], Support::context()));
        self::assertSame('a, b', $op->apply(['a', 'b'], ['glue' => ', '], Support::context()));
        self::assertNull($op->apply(['', ''], [], Support::context()));
    }

    public function testStaticAndDefault(): void
    {
        self::assertSame('fixed', (new StaticOperator())->apply('cell', ['value' => 'fixed'], Support::context()));
        self::assertSame('none', (new DefaultOperator())->apply('', ['value' => 'none'], Support::context()));
        self::assertSame('cell', (new DefaultOperator())->apply('cell', ['value' => 'none'], Support::context()));
    }

    public function testNumericIsStrictAndAtLeastZeroByDefault(): void
    {
        $op = new NumericOperator();
        self::assertSame(12.5, $op->apply('12.5', [], Support::context()));
        self::assertNull($op->apply('', [], Support::context()), 'an empty cell stays empty');
        self::assertSame([1, 2], $op->apply(['1', '2'], [], Support::context()));
        self::assertSame(-5, $op->apply('-5', ['min' => ''], Support::context()));
        try {
            $op->apply('abc', [], Support::context());
            self::fail('abc must be refused');
        } catch (ValueRefusedException $e) {
            self::assertSame('is not a number of 0 or more', $e->getMessage());
        }
        $hint = new ColumnHint();
        $op->sheetHint(['integer' => true], null, $hint);
        self::assertTrue($hint->number);
        self::assertTrue($hint->integer);
        self::assertSame(0.0, $hint->min);
    }

    public function testBoolean(): void
    {
        $op = new BooleanOperator();
        self::assertTrue($op->apply('Yes', [], Support::context()));
        self::assertFalse($op->apply('nicht', ['falseWords' => 'nicht, kein'], Support::context()));
        $hint = new ColumnHint();
        $op->sheetHint([], null, $hint);
        self::assertSame(['Yes', 'No'], $hint->list);
        $this->expectException(ValueRefusedException::class);
        $op->apply('perhaps', [], Support::context());
    }

    public function testDate(): void
    {
        $op = new DateOperator();
        self::assertSame('2026-12-31', $op->apply('31/12/2026', ['formats' => 'd/m/Y'], Support::context())->format('Y-m-d'));
        $this->expectException(ValueRefusedException::class);
        $op->apply('2026-12-31', ['formats' => 'd/m/Y'], Support::context());
    }

    public function testValueMap(): void
    {
        $op = new ValueMapOperator();
        $map = "Rot => red\nBlau => blue";
        self::assertSame('red', $op->apply('ROT', ['map' => $map], Support::context()));
        self::assertSame('Grün', $op->apply('Grün', ['map' => $map], Support::context()), 'not strict: unknown values pass');
        $hint = new ColumnHint();
        $op->sheetHint(['map' => $map, 'strict' => true], null, $hint);
        self::assertSame(['Rot', 'Blau'], $hint->list);
        $this->expectExceptionMessage('is not allowed (allowed: rot, blau)');
        $op->apply('Grün', ['map' => $map, 'strict' => true], Support::context());
    }

    public function testHtmlToText(): void
    {
        self::assertSame("Light & strong\nFoldable", (new HtmlToTextOperator())->apply('<p>Light &amp; strong</p><p>Foldable</p>', [], Support::context()));
    }

    public function testRegistry(): void
    {
        $registry = new OperatorRegistry([new TrimOperator(), new NumericOperator()]);
        self::assertTrue($registry->has('numeric'));
        self::assertSame(['Number (strict)', 'Trim spaces'], array_column($registry->describe(), 'label'));
        $this->expectExceptionMessage('Unknown operator "nope"');
        $registry->get('nope');
    }
}
