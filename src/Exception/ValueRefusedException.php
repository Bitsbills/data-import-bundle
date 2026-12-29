<?php

declare(strict_types=1);

namespace Catlyn\DataImportBundle\Exception;

/**
 * Thrown by an operator, target or match strategy when a cell can't be read. The row is refused with this message,
 * after the column label and the value ("Price "abc" is not a number"). Pass $value when the message is about one
 * item of a list ("Categories "Shoes" not found" for the cell "Walkers | Shoes").
 */
class ValueRefusedException extends \RuntimeException
{
    public function __construct(string $message, public readonly ?string $value = null)
    {
        parent::__construct($message);
    }
}
