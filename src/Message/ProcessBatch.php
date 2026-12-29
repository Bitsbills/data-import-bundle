<?php

declare(strict_types=1);

namespace Catlyn\DataImportBundle\Message;

/** Import the next batch of rows of a run. */
final class ProcessBatch
{
    public function __construct(public readonly int $runId)
    {
    }
}
