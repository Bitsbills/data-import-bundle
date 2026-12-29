<?php

declare(strict_types=1);

namespace Catlyn\DataImportBundle\Migration;

use Symfony\Component\DependencyInjection\Attribute\AutoconfigureTag;

/**
 * Converts project-specific parts of a Pimcore Data Importer configuration (own loading strategies, operators or data
 * targets) while catlyn:data-import:migrate-from-data-importer runs. Converters are asked before the built-in rules,
 * so a project can also change how a built-in Pimcore type is converted.
 *
 * Return null for items the converter does not handle.
 */
#[AutoconfigureTag('catlyn_data_import.pimcore_converter')]
interface PimcoreConverterInterface
{
    public const LOADING_STRATEGY = 'loadingStrategy';
    public const LOCATION = 'createLocationStrategy';
    public const OPERATOR = 'operator';
    public const TARGET = 'target';

    /**
     * @param string               $kind one of the constants: what $item is
     * @param array<string, mixed> $item the Pimcore item ({type, settings})
     *
     * @return array<string, mixed>|list<array<string, mixed>>|null
     *                                                              - LOADING_STRATEGY: the match ({type, settings})
     *                                                              - LOCATION: the folder ({type, path, column})
     *                                                              - OPERATOR: a list of operators ({type, settings}), [] to drop it
     *                                                              - TARGET: the target ({type, settings})
     */
    public function convert(string $kind, array $item, ConversionContext $context): ?array;
}
