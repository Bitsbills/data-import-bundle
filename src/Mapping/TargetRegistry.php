<?php

declare(strict_types=1);

namespace Catlyn\DataImportBundle\Mapping;

use Symfony\Component\DependencyInjection\Attribute\AutowireIterator;

/** @extends Registry<TargetInterface> */
class TargetRegistry extends Registry
{
    /** @param iterable<TargetInterface> $items */
    public function __construct(#[AutowireIterator('catlyn_data_import.target')] iterable $items)
    {
        parent::__construct($items);
    }

    protected function kind(): string
    {
        return 'target';
    }
}
