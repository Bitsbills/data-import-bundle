<?php

declare(strict_types=1);

namespace Catlyn\DataImportBundle\Resolver\Strategy;

use Catlyn\DataImportBundle\Exception\ValueRefusedException;
use Catlyn\DataImportBundle\Import\RowContext;
use Catlyn\DataImportBundle\Mapping\Values;
use Catlyn\DataImportBundle\Resolver\MatchStrategyInterface;
use Catlyn\Model\DataObject\Concrete;

abstract class AbstractStrategy implements MatchStrategyInterface
{
    public function prepareNew(Concrete $object, string $identifier, array $settings, RowContext $context): void
    {
    }

    public function identifierLabel(array $settings): string
    {
        $column = $settings['column'] ?? '';

        return trim((string) ($settings['label'] ?? '')) ?: (\is_int($column) || ctype_digit((string) $column) ? 'Column '.((int) $column + 1) : rtrim(trim((string) $column), ' *')) ?: 'Row';
    }

    /** @param array<string, mixed> $settings */
    protected function cell(array $settings, RowContext $context): string
    {
        $column = $settings['column'] ?? '';
        $ref = \is_int($column) ? $column : (string) $column;
        if ($ref === '') {
            throw new ValueRefusedException('has no identifier column (template: Resolver)');
        }
        if (!$context->row->has($ref)) {
            throw new ValueRefusedException(\sprintf('has no column "%s"', $ref));
        }
        $value = trim(Values::text($context->row->get($ref)));
        if ($value === '') {
            throw new ValueRefusedException('is empty');
        }

        return $value;
    }
}
