<?php

declare(strict_types=1);

namespace Catlyn\DataImportBundle\Tests\Unit;

use Catlyn\DataImportBundle\Import\RowContext;
use Catlyn\DataImportBundle\Import\RowData;
use Catlyn\DataImportBundle\Template\Template;

final class Support
{
    /** @param array<string, mixed> $row header => value */
    public static function context(array $row = []): RowContext
    {
        return new RowContext(new Template(null, 'test', 'Product'), null, new RowData(array_keys($row), array_values($row)), 2);
    }
}
