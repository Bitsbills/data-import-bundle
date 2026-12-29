<?php

declare(strict_types=1);

namespace Catlyn\DataImportBundle\Mapping;

use Symfony\Component\DependencyInjection\Attribute\AutowireIterator;

/** @extends Registry<OperatorInterface> */
class OperatorRegistry extends Registry
{
    /** @param iterable<OperatorInterface> $items */
    public function __construct(#[AutowireIterator('catlyn_data_import.operator')] iterable $items)
    {
        parent::__construct($items);
    }

    protected function kind(): string
    {
        return 'operator';
    }
}
