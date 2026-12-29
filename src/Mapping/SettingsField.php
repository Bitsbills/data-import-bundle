<?php

declare(strict_types=1);

namespace Catlyn\DataImportBundle\Mapping;

/**
 * Describes one setting of an operator, target or match strategy, so the template editor can show a form for it
 * without knowing the class. Types: text, number, checkbox, select, field (a field of the template's class),
 * class (a data object class), column (a column of the file), unit (a quantity value unit), language, textarea,
 * csGroup / csKey (a group / key of the Classification Store field chosen in the same form).
 */
final class SettingsField
{
    /**
     * @param array<string, string>|list<string> $options for select: value => label
     */
    public function __construct(
        public readonly string $name,
        public readonly string $label,
        public readonly string $type = 'text',
        public readonly mixed $default = null,
        public readonly array $options = [],
        public readonly string $help = '',
        public readonly bool $required = false,
    ) {
    }

    /** @return array<string, mixed> */
    public function toArray(): array
    {
        $options = [];
        foreach ($this->options as $value => $label) {
            $options[] = ['value' => \is_int($value) && array_is_list($this->options) ? $label : (string) $value, 'label' => $label];
        }

        return [
            'name' => $this->name,
            'label' => $this->label,
            'type' => $this->type,
            'default' => $this->default,
            'options' => $options,
            'help' => $this->help,
            'required' => $this->required,
        ];
    }
}
