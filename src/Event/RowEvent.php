<?php

declare(strict_types=1);

namespace Catlyn\DataImportBundle\Event;

use Catlyn\DataImportBundle\Import\RowContext;
use Catlyn\Model\DataObject\Concrete;
use Symfony\Contracts\EventDispatcher\Event;

abstract class RowEvent extends Event
{
    public function __construct(public readonly RowContext $context)
    {
    }

    public function getObject(): ?Concrete
    {
        return $this->context->object;
    }

    public function getTemplateName(): string
    {
        return $this->context->template->name;
    }
}
