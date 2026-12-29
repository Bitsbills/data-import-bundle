<?php

declare(strict_types=1);

namespace Catlyn\DataImportBundle\Resolver;

use Catlyn\DataImportBundle\Exception\ValueRefusedException;
use Catlyn\DataImportBundle\Import\RowContext;
use Catlyn\DataImportBundle\Mapping\SettingsField;
use Catlyn\Model\DataObject\Concrete;
use Symfony\Component\DependencyInjection\Attribute\AutoconfigureTag;

/**
 * Finds the object a row belongs to. Services implementing this interface are tagged
 * "catlyn_data_import.match_strategy" automatically.
 */
#[AutoconfigureTag('catlyn_data_import.match_strategy')]
interface MatchStrategyInterface
{
    public static function type(): string;

    public function label(): string;

    /** @return list<SettingsField> */
    public function settings(): array;

    /**
     * The row's identifier, e.g. its SKU. It is also the default object key of new objects.
     *
     * @param array<string, mixed> $settings
     *
     * @throws ValueRefusedException when the row has no usable identifier
     */
    public function identifier(array $settings, RowContext $context): string;

    /**
     * The existing object for this identifier, or null when the row is new.
     *
     * @param array<string, mixed> $settings
     */
    public function find(string $identifier, array $settings, RowContext $context): ?Concrete;

    /**
     * Fills a new object with what makes find() see it next time (e.g. sets the SKU field). Called before the mappings.
     *
     * @param array<string, mixed> $settings
     */
    public function prepareNew(Concrete $object, string $identifier, array $settings, RowContext $context): void;

    /** The name of the identifier in messages, e.g. "SKU". @param array<string, mixed> $settings */
    public function identifierLabel(array $settings): string;
}
