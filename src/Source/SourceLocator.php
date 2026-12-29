<?php

declare(strict_types=1);

namespace Catlyn\DataImportBundle\Source;

use Catlyn\DataImportBundle\Exception\SourceException;
use Catlyn\DataImportBundle\Template\Template;
use Symfony\Component\Filesystem\Filesystem;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use Symfony\Contracts\HttpClient\HttpClientInterface;

/**
 * Where the files of the bundle live (var/catlyn-data-import): uploads per template, a copy per run (for "run again"),
 * downloads from URLs. Hands the run a local file whatever the source type.
 */
class SourceLocator
{
    public const ALLOWED_EXTENSIONS = ['xlsx', 'xls', 'xlsm', 'ods', 'csv', 'txt', 'tsv', 'json'];

    private readonly Filesystem $fs;

    public function __construct(
        private readonly string $storageDir,
        private readonly ?HttpClientInterface $http = null,
        private readonly string $projectDir = '',
    ) {
        $this->fs = new Filesystem();
    }

    public function storageDir(): string
    {
        return rtrim($this->storageDir, '/');
    }

    /** Stores an upload for a template and returns its path. */
    public function storeUpload(Template $template, UploadedFile $file): string
    {
        $name = self::cleanName($file->getClientOriginalName());
        $extension = strtolower(pathinfo($name, \PATHINFO_EXTENSION));
        if (!\in_array($extension, self::ALLOWED_EXTENSIONS, true)) {
            throw new SourceException(\sprintf('"%s" files can\'t be imported. Use xlsx, csv or json.', $extension ?: 'These'));
        }
        $dir = $this->storageDir().'/uploads/'.(int) $template->id;
        $this->fs->mkdir($dir);
        // only the latest upload of a template is kept
        foreach (glob($dir.'/*') ?: [] as $old) {
            $this->fs->remove($old);
        }
        $target = $dir.'/'.bin2hex(random_bytes(4)).'-'.$name;
        $file->move($dir, basename($target));

        return $target;
    }

    /**
     * The file a run of this template imports, copied into the run's folder.
     *
     * @return array{0: string, 1: string} path of the copy, file name shown in the log
     */
    public function fileForRun(Template $template, int $runId, ?string $file = null): array
    {
        $source = $template->source();
        $name = '';
        if ($file !== null && $file !== '') {
            $path = $file;
            $name = basename($file);
        } else {
            switch ($source['type']) {
                case 'path':
                    $path = $this->serverPath((string) $source['path']);
                    $name = basename($path);
                    break;
                case 'url':
                    [$path, $name] = $this->download((string) $source['url'], $runId);
                    break;
                default:
                    $path = (string) $source['uploadedFile'];
                    $name = (string) $source['uploadedName'] ?: basename($path);
                    if ($path === '') {
                        throw new SourceException('No file was uploaded for this template yet. Upload one on the Source tab.');
                    }
            }
        }
        if (!is_file($path)) {
            throw new SourceException(\sprintf('The file "%s" can\'t be found.', $name ?: $path));
        }
        $dir = $this->storageDir().'/runs/'.$runId;
        $this->fs->mkdir($dir);
        $target = $dir.'/'.self::cleanName($name ?: basename($path));
        if (realpath($path) !== realpath($target)) {
            $this->fs->copy($path, $target, true);
        }

        return [$target, preg_replace('/^[0-9a-f]{8}-/', '', $name) ?? $name];
    }

    public function serverPath(string $path): string
    {
        $path = trim($path);
        if ($path === '') {
            throw new SourceException('Enter the path of the file on the server.');
        }
        if (!str_starts_with($path, '/') && $this->projectDir !== '') {
            $path = rtrim($this->projectDir, '/').'/'.$path;
        }
        if (str_contains($path, '*')) {
            $matches = glob($path) ?: [];
            usort($matches, static fn ($a, $b) => filemtime($b) <=> filemtime($a));
            $path = $matches[0] ?? throw new SourceException(\sprintf('No file matches %s.', $path));
        }

        return $path;
    }

    /** @return array{0: string, 1: string} */
    private function download(string $url, int $runId): array
    {
        if (!preg_match('#^https?://#i', $url)) {
            throw new SourceException('The URL must start with http:// or https://.');
        }
        if ($this->http === null) {
            throw new SourceException('Downloads need symfony/http-client.');
        }
        try {
            $response = $this->http->request('GET', $url, ['timeout' => 120]);
            $content = $response->getContent();
        } catch (\Throwable $e) {
            throw new SourceException('The file could not be downloaded: '.$e->getMessage());
        }
        $name = self::cleanName(basename((string) parse_url($url, \PHP_URL_PATH)) ?: 'download');
        if (!str_contains($name, '.')) {
            $type = (string) ($response->getHeaders(false)['content-type'][0] ?? '');
            $name .= str_contains($type, 'json') ? '.json' : (str_contains($type, 'csv') || str_contains($type, 'text') ? '.csv' : '.xlsx');
        }
        $dir = $this->storageDir().'/runs/'.$runId;
        $this->fs->mkdir($dir);
        $this->fs->dumpFile($dir.'/'.$name, $content);

        return [$dir.'/'.$name, $name];
    }

    public function removeRunFiles(int $runId): void
    {
        $this->fs->remove($this->storageDir().'/runs/'.$runId);
    }

    public static function cleanName(string $name): string
    {
        $name = basename(str_replace('\\', '/', $name));
        $name = preg_replace('/[^\w.\- ]+/u', '_', $name) ?? 'file';

        return trim($name, '. ') ?: 'file';
    }
}
