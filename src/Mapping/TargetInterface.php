<?php

declare(strict_types=1);

namespace Catlyn\DataImportBundle\Mapping;

use Catlyn\DataImportBundle\Exception\InvalidTemplateException;
use Catlyn\DataImportBundle\Exception\ValueRefusedException;
use Catlyn\DataImportBundle\Import\RowContext;
use Catlyn\Model\DataObject\ClassDefinition;
use Catlyn\Model\DataObject\Concrete;
use Symfony\Component\DependencyInjection\Attribute\AutoconfigureTag;

/**
 * Where a mapping's value ends up: a field, a Classification Store key, relations, assets...
 *
 * Services implementing this interface are tagged "catlyn_data_import.target" automatically.
 */
#[AutoconfigureTag('catlyn_data_import.target')]
interface TargetInterface
{
    public static function type(): string;

    public function label(): string;

    /** @return list<SettingsField> */
    public function settings(): array;

    /**
     * Checks the settings against the class when the template is saved.
     *
     * @param array<string, mixed> $settings
     *
     * @throws InvalidTemplateException
     */
    public function validate(array $settings, ClassDefinition $class): void;

    /**
     * Writes the value to the object. In a dry run ($context->dryRun) nothing may be stored outside the object.
     *
     * @param array<string, mixed> $settings
     *
     * @throws ValueRefusedException when the value doesn't fit the target
     */
    public function assign(Concrete $object, mixed $value, array $settings, RowContext $context): void;
}
