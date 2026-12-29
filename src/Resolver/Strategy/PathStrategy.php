<?php

declare(strict_types=1);

namespace Catlyn\DataImportBundle\Resolver\Strategy;

use Catlyn\DataImportBundle\Import\RowContext;
use Catlyn\DataImportBundle\Mapping\SettingsField;
use Catlyn\Model\DataObject;
use Catlyn\Model\DataObject\Concrete;

/**
 * The object at a path. A full path ("/Products/A-1") is used as it is; a key ("A-1") is looked up in the folder
 * where new objects go.
 */
final class PathStrategy extends AbstractStrategy
{
    public static function type(): string
    {
        return 'path';
    }

    public function label(): string
    {
        return 'By path or key';
    }

    public function settings(): array
    {
        return [
            new SettingsField('column', 'Column', 'column', help: 'A full path, or a key in the folder of new objects.', required: true),
            new SettingsField('label', 'Name in messages', 'text'),
        ];
    }

    public function identifier(array $settings, RowContext $context): string
    {
        return $this->cell($settings, $context);
    }

    public function find(string $identifier, array $settings, RowContext $context): ?Concrete
    {
        $path = str_starts_with($identifier, '/') ? $identifier : rtrim((string) ($context->template->resolver()['folder']['path'] ?? ''), '/').'/'.$identifier;
        $object = DataObject::getByPath($path);

        return $object instanceof Concrete && strcasecmp($object->getClassName(), $context->template->className) === 0 ? $object : null;
    }
}
