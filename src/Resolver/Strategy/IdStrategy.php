<?php

declare(strict_types=1);

namespace Catlyn\DataImportBundle\Resolver\Strategy;

use Catlyn\DataImportBundle\Exception\ValueRefusedException;
use Catlyn\DataImportBundle\Import\RowContext;
use Catlyn\DataImportBundle\Mapping\SettingsField;
use Catlyn\Model\DataObject;
use Catlyn\Model\DataObject\Concrete;

/** The object with the id in a column. Rows without an existing id are new objects (when creating is allowed). */
final class IdStrategy extends AbstractStrategy
{
    public static function type(): string
    {
        return 'id';
    }

    public function label(): string
    {
        return 'By object id';
    }

    public function settings(): array
    {
        return [
            new SettingsField('column', 'Column', 'column', required: true),
            new SettingsField('label', 'Name in messages', 'text'),
        ];
    }

    public function identifier(array $settings, RowContext $context): string
    {
        $id = $this->cell($settings, $context);
        if (!ctype_digit($id)) {
            throw new ValueRefusedException(\sprintf('"%s" is not an object id', $id));
        }

        return $id;
    }

    public function find(string $identifier, array $settings, RowContext $context): ?Concrete
    {
        $object = DataObject::getById((int) $identifier);
        if ($object instanceof DataObject\AbstractObject && !$object instanceof Concrete) {
            throw new ValueRefusedException(\sprintf('%s is a folder, not an object', $identifier));
        }
        if ($object instanceof Concrete && strcasecmp($object->getClassName(), $context->template->className) !== 0) {
            throw new ValueRefusedException(\sprintf('%s is a %s, not a %s', $identifier, $object->getClassName(), $context->template->className));
        }

        return $object;
    }
}
