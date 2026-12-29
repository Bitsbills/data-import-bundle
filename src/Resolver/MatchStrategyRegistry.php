<?php

declare(strict_types=1);

namespace Catlyn\DataImportBundle\Resolver;

use Catlyn\DataImportBundle\Mapping\Registry;
use Symfony\Component\DependencyInjection\Attribute\AutowireIterator;

/** @extends Registry<MatchStrategyInterface> */
class MatchStrategyRegistry extends Registry
{
    /** @param iterable<MatchStrategyInterface> $items */
    public function __construct(#[AutowireIterator('catlyn_data_import.match_strategy')] iterable $items)
    {
        parent::__construct($items);
    }

    protected function kind(): string
    {
        return 'match strategy';
    }
}
