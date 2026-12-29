<?php

declare(strict_types=1);

namespace Catlyn\DataImportBundle\Message;

/** Read the run's file into the row queue, then start the batches. */
final class PrepareRun
{
    public function __construct(public readonly int $runId)
    {
    }
}
