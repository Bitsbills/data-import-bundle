<?php

declare(strict_types=1);

namespace Catlyn\DataImportBundle\Message;

/** Download assets from URLs and put them into a field of an object. */
final class DownloadAssets
{
    /** @param list<string> $urls */
    public function __construct(
        public readonly int $objectId,
        public readonly string $field,
        public readonly array $urls,
        public readonly string $folder,
        public readonly string $mode = 'replace',
        public readonly ?string $language = null,
        public readonly ?int $runId = null,
    ) {
    }
}
