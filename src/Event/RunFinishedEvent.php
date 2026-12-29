<?php

declare(strict_types=1);

namespace Catlyn\DataImportBundle\Event;

use Catlyn\DataImportBundle\Run\Run;
use Symfony\Contracts\EventDispatcher\Event;

/** An import run is finished (or cancelled, or failed): see $run->status and the counts. */
final class RunFinishedEvent extends Event
{
    public function __construct(public readonly Run $run)
    {
    }
}
