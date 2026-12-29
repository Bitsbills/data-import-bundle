<?php

declare(strict_types=1);

namespace Catlyn\DataImportBundle\MessageHandler;

use Catlyn\DataImportBundle\Message\PrepareRun;
use Catlyn\DataImportBundle\Message\ProcessBatch;
use Catlyn\DataImportBundle\Run\ImportRunner;
use Symfony\Component\Messenger\Attribute\AsMessageHandler;

final class RunHandlers
{
    public function __construct(private readonly ImportRunner $runner)
    {
    }

    #[AsMessageHandler]
    public function prepare(PrepareRun $message): void
    {
        $this->runner->prepare($message->runId);
    }

    #[AsMessageHandler]
    public function batch(ProcessBatch $message): void
    {
        $this->runner->processBatch($message->runId);
    }
}
