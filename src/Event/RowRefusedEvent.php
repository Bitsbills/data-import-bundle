<?php

declare(strict_types=1);

namespace Catlyn\DataImportBundle\Event;

use Catlyn\DataImportBundle\Import\RowContext;

/** The row was not saved; $message is what the run log shows. */
final class RowRefusedEvent extends RowEvent
{
    public function __construct(RowContext $context, public readonly string $message)
    {
        parent::__construct($context);
    }
}
