<?php

declare(strict_types=1);

namespace Catlyn\DataImportBundle\MessageHandler;

use Catlyn\DataImportBundle\Asset\AssetDownloads;
use Catlyn\DataImportBundle\Message\DownloadAssets;
use Catlyn\DataImportBundle\Run\RunRepository;
use Symfony\Component\Messenger\Attribute\AsMessageHandler;

#[AsMessageHandler]
final class DownloadAssetsHandler
{
    public function __construct(private readonly AssetDownloads $downloads, private readonly RunRepository $runs)
    {
    }

    public function __invoke(DownloadAssets $message): void
    {
        $problems = $this->downloads->handle($message);
        if ($problems !== [] && $message->runId !== null) {
            foreach ($problems as $problem) {
                $this->runs->logWarning($message->runId, '', $message->objectId, 'Asset not downloaded: '.$problem);
            }
        }
    }
}
