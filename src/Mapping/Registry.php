<?php

declare(strict_types=1);

namespace Catlyn\DataImportBundle\Mapping;

use Catlyn\DataImportBundle\Exception\InvalidTemplateException;

/**
 * Operators, targets or match strategies by type.
 *
 * @template T of object
 */
abstract class Registry
{
    /** @var array<string, T> */
    private array $items = [];

    /** @param iterable<T> $items */
    public function __construct(iterable $items)
    {
        foreach ($items as $item) {
            $this->items[$item::type()] = $item;
        }
        ksort($this->items);
    }

    abstract protected function kind(): string;

    /** @return T */
    public function get(string $type): object
    {
        return $this->items[$type] ?? throw new InvalidTemplateException(\sprintf('Unknown %s "%s". Is the bundle or service that provides it installed?', $this->kind(), $type));
    }

    public function has(string $type): bool
    {
        return isset($this->items[$type]);
    }

    /** @return array<string, T> */
    public function all(): array
    {
        return $this->items;
    }

    /** @return list<array<string, mixed>> type, label and settings of each, for the editor */
    public function describe(): array
    {
        $out = [];
        foreach ($this->items as $type => $item) {
            $out[] = [
                'type' => $type,
                'label' => $item->label(),
                'settings' => array_map(static fn (SettingsField $f) => $f->toArray(), $item->settings()),
            ];
        }
        usort($out, static fn ($a, $b) => strcasecmp($a['label'], $b['label']));

        return $out;
    }
}
