<?php

declare(strict_types=1);

namespace Catlyn\DataImportBundle\Tests\Unit\Mapping;

use Catlyn\DataImportBundle\Import\RowData;
use Catlyn\DataImportBundle\Import\RowProblems;
use PHPUnit\Framework\TestCase;

final class RowDataTest extends TestCase
{
    public function testColumnsByHeaderOrPosition(): void
    {
        $row = new RowData(['SKU *', 'Price', ' name '], ['A-1', '10', 'Walker']);
        self::assertSame('A-1', $row->get('SKU'), 'the * of required columns is ignored');
        self::assertSame('A-1', $row->get('sku *'));
        self::assertSame('Walker', $row->get('Name'));
        self::assertSame('10', $row->get(1));
        self::assertNull($row->get('Missing'));
        self::assertTrue($row->has('price'));
        self::assertFalse($row->has('Stock'));
        self::assertSame(['SKU *' => 'A-1', 'Price' => '10', 'name' => 'Walker'], $row->toAssoc());
    }

    public function testEmptyRow(): void
    {
        self::assertTrue((new RowData(['a', 'b'], ['', null]))->isEmpty());
        self::assertFalse((new RowData(['a'], ['0']))->isEmpty());
    }

    public function testProblems(): void
    {
        $problems = new RowProblems();
        $problems->addForColumn('Price', 'abc', 'is not a number');
        $problems->addForColumn('Name', '', 'is required');
        $problems->add('Price "abc" is not a number');
        self::assertSame(['Price "abc" is not a number', 'Name is required'], $problems->all(), 'duplicates are dropped');
        self::assertCount(2, $problems);
        self::assertSame('a | b', RowProblems::show(['a', 'b']));
        self::assertSame('Yes', RowProblems::show(true));
    }
}
