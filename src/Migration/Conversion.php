<?php

declare(strict_types=1);

namespace Catlyn\DataImportBundle\Migration;

/**
 * A converted Pimcore Data Importer configuration: the template's fields, and what could not be converted.
 */
final class Conversion
{
    /**
     * @param array<string, mixed> $config
     * @param list<string>         $notes
     */
    public function __construct(
        public readonly string $name,
        public readonly string $group,
        public readonly string $description,
        public readonly string $className,
        public readonly bool $active,
        public readonly array $config,
        public readonly array $notes,
    ) {
    }
}
