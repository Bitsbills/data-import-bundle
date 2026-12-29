<?php

declare(strict_types=1);

namespace Catlyn\DataImportBundle\Asset;

use Catlyn\DataImportBundle\Message\DownloadAssets;
use Catlyn\Model\Asset;
use Catlyn\Model\DataObject;
use Catlyn\Model\DataObject\ClassDefinition\Data;
use Catlyn\Model\DataObject\Concrete;
use Catlyn\Model\DataObject\Data\Hotspotimage;
use Catlyn\Model\DataObject\Data\ImageGallery;
use Catlyn\Model\Element\Service as ElementService;
use Doctrine\DBAL\Connection;
use Psr\Log\LoggerInterface;
use Psr\Log\NullLogger;
use Symfony\Component\Messenger\MessageBusInterface;
use Symfony\Contracts\HttpClient\HttpClientInterface;

/**
 * Downloads assets for the "Assets from URLs" target. Every URL is downloaded once: the asset is remembered by its
 * source URL (catlyn_data_import_asset_source) and reused by later imports.
 */
class AssetDownloads
{
    public const MAX_BYTES = 100 * 1024 * 1024;

    public function __construct(
        private readonly Connection $db,
        private readonly HttpClientInterface $http,
        private readonly ?MessageBusInterface $bus = null,
        private readonly LoggerInterface $logger = new NullLogger(),
        private readonly bool $background = true,
    ) {
    }

    public static function supports(Data $field): bool
    {
        return $field instanceof Data\Image
            || $field instanceof Data\ImageGallery
            || $field instanceof Data\Hotspotimage
            || ($field instanceof Data\ManyToManyRelation && $field->getAssetsAllowed())
            || ($field instanceof Data\ManyToOneRelation && $field->getAssetsAllowed())
            || $field instanceof Data\AdvancedManyToManyRelation;
    }

    /** @param list<string> $urls */
    public function queue(int $objectId, string $field, array $urls, string $folder, string $mode, ?string $language, ?int $runId): void
    {
        $message = new DownloadAssets($objectId, $field, $urls, $folder, $mode, $language, $runId);
        if ($this->background && $this->bus !== null) {
            $this->bus->dispatch($message);

            return;
        }
        $this->handle($message);
    }

    /** @return list<string> problems (URLs that could not be downloaded) */
    public function handle(DownloadAssets $message): array
    {
        $assets = [];
        $problems = [];
        foreach ($message->urls as $url) {
            try {
                $assets[] = $this->asset($url, $message->folder);
            } catch (\Throwable $e) {
                $problems[] = \sprintf('%s: %s', $url, $e->getMessage());
                $this->logger->warning('Data import: asset {url} not downloaded: {error}', ['url' => $url, 'error' => $e->getMessage(), 'object' => $message->objectId]);
            }
        }
        if ($assets === []) {
            return $problems;
        }

        // The latest object: the import (or an editor) may have saved it again since the job was queued.
        $object = DataObject\Concrete::getById($message->objectId, ['force' => true]);
        if (!$object instanceof Concrete) {
            return [...$problems, 'object '.$message->objectId.' no longer exists'];
        }
        $definition = $object->getClass()->getFieldDefinition($message->field)
            ?? $object->getClass()->getFieldDefinition('localizedfields')?->getFieldDefinition($message->field);
        if (!$definition instanceof Data) {
            return [...$problems, 'field '.$message->field.' not found'];
        }
        $current = $object->get($message->field, $message->language);
        $value = $this->value($definition, $assets, $current, $message->mode);
        $object->set($message->field, $value, $message->language);
        $object->setOmitMandatoryCheck(true);
        $object->save(['versionNote' => 'Data import: assets downloaded']);

        return $problems;
    }

    /** @param list<Asset> $assets */
    private function value(Data $definition, array $assets, mixed $current, string $mode): mixed
    {
        $images = array_values(array_filter($assets, static fn ($a) => $a instanceof Asset\Image));
        if ($definition instanceof Data\Image) {
            return $images[0] ?? $current;
        }
        if ($definition instanceof Data\Hotspotimage) {
            return isset($images[0]) ? new Hotspotimage($images[0]) : $current;
        }
        if ($definition instanceof Data\ImageGallery) {
            $items = [];
            if ($mode === 'append' && $current instanceof ImageGallery) {
                foreach ($current->getItems() as $item) {
                    if ($item?->getImage()) {
                        $items[(int) $item->getImage()->getId()] = $item;
                    }
                }
            }
            foreach ($images as $image) {
                $items[(int) $image->getId()] ??= new Hotspotimage($image);
            }

            return new ImageGallery(array_values($items));
        }
        if ($definition instanceof Data\ManyToOneRelation) {
            return $assets[0];
        }
        $list = $mode === 'append' ? array_values((array) ($current ?? [])) : [];
        $seen = [];
        $out = [];
        foreach ([...$list, ...$assets] as $element) {
            $key = $element->getType().$element->getId();
            if (!isset($seen[$key])) {
                $seen[$key] = true;
                $out[] = $element;
            }
        }

        return $out;
    }

    /** The asset for a URL: reused when it was downloaded before, downloaded otherwise. */
    public function asset(string $url, string $folder): Asset
    {
        $hash = sha1($url);
        $id = $this->db->fetchOne('SELECT asset_id FROM catlyn_data_import_asset_source WHERE url_hash = ?', [$hash]);
        if ($id !== false && ($existing = Asset::getById((int) $id)) instanceof Asset) {
            return $existing;
        }

        $response = $this->http->request('GET', $url, ['timeout' => 30, 'max_redirects' => 5]);
        if ($response->getStatusCode() !== 200) {
            throw new \RuntimeException('the server answered '.$response->getStatusCode());
        }
        $length = (int) ($response->getHeaders()['content-length'][0] ?? 0);
        if ($length > self::MAX_BYTES) {
            throw new \RuntimeException('the file is larger than 100 MB');
        }
        $data = $response->getContent();
        if ($data === '') {
            throw new \RuntimeException('the file is empty');
        }

        $parent = Asset\Service::createFolderByPath('/'.trim($folder, '/') ?: '/');
        $name = $this->filename($url, (string) ($response->getHeaders()['content-type'][0] ?? ''));
        $asset = Asset::create((int) $parent->getId(), [
            'filename' => $this->freeName((int) $parent->getId(), $name),
            'data' => $data,
        ], false);
        $asset->setCustomSetting('catlynDataImportSource', $url);
        $asset->save();

        $this->db->executeStatement(
            'REPLACE INTO catlyn_data_import_asset_source (url_hash, url, asset_id, created_at) VALUES (?, ?, ?, ?)',
            [$hash, $url, (int) $asset->getId(), time()],
        );

        return $asset;
    }

    private function filename(string $url, string $contentType): string
    {
        $base = basename((string) parse_url($url, \PHP_URL_PATH)) ?: 'file';
        $base = ElementService::getValidKey(rawurldecode($base), 'asset');
        if (!str_contains($base, '.')) {
            $extension = match (true) {
                str_contains($contentType, 'jpeg') => 'jpg',
                str_contains($contentType, 'png') => 'png',
                str_contains($contentType, 'webp') => 'webp',
                str_contains($contentType, 'gif') => 'gif',
                str_contains($contentType, 'pdf') => 'pdf',
                default => 'bin',
            };
            $base .= '.'.$extension;
        }

        return $base;
    }

    private function freeName(int $parentId, string $name): string
    {
        $parent = Asset::getById($parentId);
        $path = rtrim((string) $parent?->getRealFullPath(), '/');
        $info = pathinfo($name);
        $candidate = $name;
        for ($i = 2; Asset::getByPath($path.'/'.$candidate) !== null; ++$i) {
            $candidate = $info['filename'].'-'.$i.(isset($info['extension']) ? '.'.$info['extension'] : '');
        }

        return $candidate;
    }
}
