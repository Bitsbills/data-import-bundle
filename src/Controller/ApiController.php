<?php

declare(strict_types=1);

namespace Catlyn\DataImportBundle\Controller;

use Catlyn\DataImportBundle\Admin\ClassCatalog;
use Catlyn\DataImportBundle\Exception\InvalidTemplateException;
use Catlyn\DataImportBundle\Exception\SourceException;
use Catlyn\DataImportBundle\Import\RowImporter;
use Catlyn\DataImportBundle\Mapping\OperatorRegistry;
use Catlyn\DataImportBundle\Mapping\TargetRegistry;
use Catlyn\DataImportBundle\Resolver\MatchStrategyRegistry;
use Catlyn\DataImportBundle\Resolver\Resolver;
use Catlyn\DataImportBundle\Run\ImportRunner;
use Catlyn\DataImportBundle\Run\Run;
use Catlyn\DataImportBundle\Run\RunRepository;
use Catlyn\DataImportBundle\Security\AccessGuard;
use Catlyn\DataImportBundle\Security\CsrfGuard;
use Catlyn\DataImportBundle\Sheet\SheetBuilder;
use Catlyn\DataImportBundle\Source\FileReader;
use Catlyn\DataImportBundle\Source\SourceLocator;
use Catlyn\DataImportBundle\Template\Template;
use Catlyn\DataImportBundle\Template\TemplateRepository;
use Catlyn\DataImportBundle\Template\TemplateTransfer;
use Catlyn\DataImportBundle\Template\TemplateValidator;
use Catlyn\Model\User;
use Doctrine\DBAL\Connection;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\ResponseHeaderBag;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\Routing\Attribute\Route;

/**
 * The JSON API of the Data Import screen. Every request needs the admin session; changes also the CSRF header.
 */
#[Route('/api', name: 'catlyn_data_import_api_')]
final class ApiController
{
    public function __construct(
        private readonly AccessGuard $access,
        private readonly CsrfGuard $csrf,
        private readonly TemplateRepository $templates,
        private readonly TemplateValidator $validator,
        private readonly TemplateTransfer $transfer,
        private readonly RunRepository $runs,
        private readonly ImportRunner $runner,
        private readonly SourceLocator $sources,
        private readonly FileReader $reader,
        private readonly RowImporter $importer,
        private readonly OperatorRegistry $operators,
        private readonly TargetRegistry $targets,
        private readonly MatchStrategyRegistry $strategies,
        private readonly ClassCatalog $catalog,
        private readonly SheetBuilder $sheets,
        private readonly Connection $db,
    ) {
    }

    #[Route('/meta', name: 'meta', methods: ['GET'])]
    public function meta(Request $request): JsonResponse
    {
        return $this->guard($request, function (User $user) {
            $principals = $this->db->fetchAllAssociative("SELECT id, name, type FROM users WHERE type IN ('user', 'role') AND name <> 'system' AND id > 0 ORDER BY type, name");

            return [
                'operators' => $this->operators->describe(),
                'targets' => $this->targets->describe(),
                'strategies' => $this->strategies->describe(),
                'classes' => $this->catalog->classes(),
                'units' => $this->catalog->units(),
                'languages' => $this->catalog->languages(),
                'users' => array_values(array_map(static fn ($p) => $p['name'], array_filter($principals, static fn ($p) => $p['type'] === 'user'))),
                'roles' => array_values(array_map(static fn ($p) => $p['name'], array_filter($principals, static fn ($p) => $p['type'] === 'role'))),
                'canManage' => AccessGuard::canManage($user),
            ];
        });
    }

    #[Route('/classes/{name}', name: 'class', methods: ['GET'])]
    public function classInfo(Request $request, string $name): JsonResponse
    {
        return $this->guard($request, function () use ($name) {
            $fields = $this->catalog->fields($name);
            $stores = [];
            foreach ($fields as $field) {
                if (isset($field['storeId'])) {
                    $stores[$field['name']] = $this->catalog->classificationStore((int) $field['storeId']);
                }
            }

            return ['fields' => $fields, 'stores' => $stores];
        });
    }

    #[Route('/templates', name: 'templates', methods: ['GET'])]
    public function list(Request $request): JsonResponse
    {
        return $this->guard($request, function (User $user) {
            $last = $this->runs->lastRuns();
            $out = [];
            foreach ($this->templates->all() as $template) {
                if (!AccessGuard::canManage($user) && !AccessGuard::canRun($user, $template)) {
                    continue;
                }
                $out[] = $this->summary($template, $last[$template->id] ?? null, $user);
            }

            return ['templates' => $out];
        });
    }

    #[Route('/templates', name: 'create', methods: ['POST'])]
    public function create(Request $request): JsonResponse
    {
        return $this->guard($request, function (User $user) use ($request) {
            $this->access->requireManage($request);
            $data = $this->json($request);
            $template = new Template(null, (string) ($data['name'] ?? ''), (string) ($data['className'] ?? ''), (array) ($data['config'] ?? []), (string) ($data['group'] ?? ''), (string) ($data['description'] ?? ''));
            $this->clearUpload($template);
            $this->templates->save($template, $user->getId());

            return $this->detail($template, $user);
        }, true);
    }

    #[Route('/templates/import', name: 'import', methods: ['POST'])]
    public function importJson(Request $request): JsonResponse
    {
        return $this->guard($request, function (User $user) use ($request) {
            $this->access->requireManage($request);
            $file = $request->files->get('file');
            $json = $file ? (string) file_get_contents($file->getPathname()) : $request->getContent();
            $template = $this->transfer->import($json, $request->query->getBoolean('overwrite'), $user->getId());

            return $this->detail($template, $user);
        }, true);
    }

    #[Route('/templates/{id<\d+>}', name: 'get', methods: ['GET'])]
    public function get(Request $request, int $id): JsonResponse
    {
        return $this->guard($request, fn (User $user) => $this->detail($this->template($id, $user), $user));
    }

    #[Route('/templates/{id<\d+>}', name: 'save', methods: ['PUT'])]
    public function save(Request $request, int $id): JsonResponse
    {
        return $this->guard($request, function (User $user) use ($request, $id) {
            $this->access->requireManage($request);
            $template = $this->template($id, $user);
            $data = $this->json($request);
            $this->apply($template, $data);
            $this->templates->save($template, $user->getId());

            return $this->detail($template, $user);
        }, true);
    }

    #[Route('/templates/{id<\d+>}', name: 'delete', methods: ['DELETE'])]
    public function delete(Request $request, int $id): JsonResponse
    {
        return $this->guard($request, function (User $user) use ($request, $id) {
            $this->access->requireManage($request);
            $this->templates->delete($this->template($id, $user));

            return ['deleted' => $id];
        }, true);
    }

    #[Route('/templates/{id<\d+>}/copy', name: 'copy', methods: ['POST'])]
    public function copy(Request $request, int $id): JsonResponse
    {
        return $this->guard($request, function (User $user) use ($request, $id) {
            $this->access->requireManage($request);

            return $this->detail($this->templates->copy($this->template($id, $user), $user->getId()), $user);
        }, true);
    }

    #[Route('/templates/{id<\d+>}/export', name: 'export', methods: ['GET'])]
    public function export(Request $request, int $id): Response
    {
        $user = $this->access->requireManage($request);
        $template = $this->template($id, $user);
        $response = new Response($this->transfer->export($template), 200, ['Content-Type' => 'application/json']);
        $response->headers->set('Content-Disposition', $response->headers->makeDisposition(ResponseHeaderBag::DISPOSITION_ATTACHMENT, $this->fileName($template->name).'.json'));

        return $response;
    }

    #[Route('/templates/{id<\d+>}/sheet', name: 'sheet', methods: ['GET'])]
    public function sheet(Request $request, int $id): Response
    {
        $user = $this->access->requireView($request);
        $template = $this->template($id, $user);
        $content = $this->sheets->build($template);
        $response = new Response($content, 200, ['Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet']);
        $response->headers->set('Content-Disposition', $response->headers->makeDisposition(ResponseHeaderBag::DISPOSITION_ATTACHMENT, $this->fileName($template->name).'.xlsx'));
        $response->headers->set('Cache-Control', 'no-store');

        return $response;
    }

    /**
     * Stores the file at once and writes its path into the template on the server, so saving the editor before or
     * after the upload can never lose it.
     */
    #[Route('/templates/{id<\d+>}/upload', name: 'upload', methods: ['POST'])]
    public function upload(Request $request, int $id): JsonResponse
    {
        return $this->guard($request, function (User $user) use ($request, $id) {
            $template = $this->template($id, $user);
            if (!AccessGuard::canRun($user, $template)) {
                throw new AccessDeniedHttpException('You may not upload files for this template.');
            }
            $file = $request->files->get('file');
            if ($file === null || !$file->isValid()) {
                throw new SourceException($file?->getErrorMessage() ?: 'No file received. Is it larger than the upload limit of the server ('.\ini_get('upload_max_filesize').')?');
            }
            $original = SourceLocator::cleanName($file->getClientOriginalName());
            $path = $this->sources->storeUpload($template, $file);
            $config = $template->config();
            $config['source']['uploadedFile'] = $path;
            $config['source']['uploadedName'] = $original;
            $config['source']['uploadedAt'] = time();
            if ($config['source']['type'] === 'upload') {
                $config['source']['format'] = FileReader::format($path, (string) $config['source']['format']);
            }
            $template->setConfig($config);
            $this->templates->save($template, $user->getId());

            return ['template' => $this->detail($template, $user)['template'], 'preview' => $this->preview($template, $path, 10)];
        }, true);
    }

    /** The first rows of the file, with the source settings sent by the editor (not saved yet). */
    #[Route('/templates/{id<\d+>}/preview', name: 'preview', methods: ['POST'])]
    public function previewFile(Request $request, int $id): JsonResponse
    {
        return $this->guard($request, function (User $user) use ($request, $id) {
            $template = $this->template($id, $user);
            $data = $this->json($request);
            if (isset($data['config']) && AccessGuard::canManage($user)) {
                $this->apply($template, $data);
            }

            return $this->preview($template, null, max(1, min(100, (int) ($data['rows'] ?? 10))));
        }, true);
    }

    /** A dry run of the first rows with the template as it is in the editor: what would be created, changed, refused. */
    #[Route('/templates/{id<\d+>}/dry-run', name: 'dry_run', methods: ['POST'])]
    public function dryRun(Request $request, int $id): JsonResponse
    {
        return $this->guard($request, function (User $user) use ($request, $id) {
            $template = $this->template($id, $user);
            $data = $this->json($request);
            if (isset($data['config']) && AccessGuard::canManage($user)) {
                $this->apply($template, $data);
            }
            $problems = $this->validator->problems($template);
            if ($problems !== []) {
                return ['problems' => $problems, 'rows' => []];
            }
            $path = $this->currentFile($template);
            $table = $this->reader->read($path, $template->source());
            $class = Resolver::classDefinition($template->className);
            $rows = [];
            foreach ($table->rows(max(1, min(200, (int) ($data['rows'] ?? 20)))) as $number => $row) {
                $rows[] = $this->importer->import($template, $class, $row, $number, true)->toArray();
            }

            return ['problems' => [], 'headers' => $table->headers, 'rows' => $rows];
        }, true);
    }

    #[Route('/templates/{id<\d+>}/run', name: 'run', methods: ['POST'])]
    public function run(Request $request, int $id): JsonResponse
    {
        return $this->guard($request, function (User $user) use ($request, $id) {
            $template = $this->template($id, $user);
            $this->access->requireRun($request, $template);
            $data = $this->json($request);
            $limit = isset($data['limit']) && (int) $data['limit'] > 0 ? (int) $data['limit'] : null;
            $run = $this->runner->start($template, null, 'manual', $user->getId(), (bool) ($data['dryRun'] ?? false), $limit);

            return ['run' => $run->toArray()];
        }, true);
    }

    #[Route('/templates/{id<\d+>}/runs', name: 'runs', methods: ['GET'])]
    public function runs(Request $request, int $id): JsonResponse
    {
        return $this->guard($request, fn (User $user) => ['runs' => array_map(static fn (Run $r) => $r->toArray(), $this->runs->forTemplate($this->template($id, $user)->id, 50))]);
    }

    #[Route('/runs/{id<\d+>}', name: 'run_get', methods: ['GET'])]
    public function runGet(Request $request, int $id): JsonResponse
    {
        return $this->guard($request, function (User $user) use ($request, $id) {
            $run = $this->findRun($id, $user);
            $outcomes = array_values(array_filter(explode(',', (string) $request->query->get('outcome', ''))));

            return [
                'run' => $run->toArray(),
                'rows' => $this->runs->rows($run->id, $outcomes, max(1, min(1000, $request->query->getInt('limit', 200))), max(0, $request->query->getInt('offset'))),
                'hasFile' => is_file($run->filePath),
            ];
        });
    }

    #[Route('/runs/{id<\d+>}/cancel', name: 'run_cancel', methods: ['POST'])]
    public function cancel(Request $request, int $id): JsonResponse
    {
        return $this->guard($request, function (User $user) use ($id) {
            $run = $this->findRun($id, $user);
            $this->runner->cancel($run);

            return ['run' => $this->runs->get($id)->toArray()];
        }, true);
    }

    #[Route('/runs/{id<\d+>}/rerun', name: 'run_again', methods: ['POST'])]
    public function rerun(Request $request, int $id): JsonResponse
    {
        return $this->guard($request, function (User $user) use ($id) {
            $run = $this->findRun($id, $user);

            return ['run' => $this->runner->rerun($run, $user->getId())->toArray()];
        }, true);
    }

    #[Route('/runs/{id<\d+>}/file', name: 'run_file', methods: ['GET'])]
    public function runFile(Request $request, int $id): Response
    {
        $user = $this->access->requireView($request);
        $run = $this->findRun($id, $user);
        if (!is_file($run->filePath)) {
            throw new NotFoundHttpException('The file of this run is no longer kept.');
        }

        return (new BinaryFileResponse($run->filePath))->setContentDisposition(ResponseHeaderBag::DISPOSITION_ATTACHMENT, $run->fileName ?: basename($run->filePath));
    }

    /** The refused rows of a run as CSV, with their message and the cells of the file. */
    #[Route('/runs/{id<\d+>}/refused.csv', name: 'run_refused', methods: ['GET'])]
    public function refusedCsv(Request $request, int $id): Response
    {
        $user = $this->access->requireView($request);
        $run = $this->findRun($id, $user);
        $rows = $this->runs->rows($run->id, ['refused'], 1000000);
        $response = new StreamedResponse(static function () use ($rows, $run) {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF");
            fputcsv($out, ['Row', 'Identifier', 'Message', ...$run->headers], ',', '"', '');
            foreach ($rows as $row) {
                $raw = (array) ($row['raw'] ?? []);
                fputcsv($out, [$row['row_number'], $row['identifier'], $row['message'], ...array_map(static fn ($v) => \is_scalar($v) || $v === null ? $v : json_encode($v), array_values($raw))], ',', '"', '');
            }
            fclose($out);
        });
        $response->headers->set('Content-Type', 'text/csv; charset=UTF-8');
        $response->headers->set('Content-Disposition', $response->headers->makeDisposition(ResponseHeaderBag::DISPOSITION_ATTACHMENT, 'run-'.$run->id.'-refused.csv'));

        return $response;
    }

    // ---------------------------------------------------------------------------------------------------------------

    /** @param callable(User): array<string, mixed> $action */
    private function guard(Request $request, callable $action, bool $write = false): JsonResponse
    {
        try {
            $user = $this->access->requireView($request);
            if ($write) {
                $this->csrf->check($request);
            }
            $response = new JsonResponse($action($user));
        } catch (InvalidTemplateException $e) {
            $response = new JsonResponse(['error' => $e->getMessage(), 'problems' => $e->problems()], 400);
        } catch (SourceException $e) {
            $response = new JsonResponse(['error' => $e->getMessage()], 400);
        } catch (AccessDeniedHttpException|\Symfony\Component\Security\Core\Exception\AccessDeniedException $e) {
            $response = new JsonResponse(['error' => $e->getMessage()], 403);
        } catch (NotFoundHttpException $e) {
            $response = new JsonResponse(['error' => $e->getMessage()], 404);
        }
        $response->headers->set('Cache-Control', 'no-store');

        return $response;
    }

    /** @return array<string, mixed> */
    private function json(Request $request): array
    {
        $data = json_decode($request->getContent() ?: '{}', true);

        return \is_array($data) ? $data : [];
    }

    private function template(int $id, User $user): Template
    {
        $template = $this->templates->get($id) ?? throw new NotFoundHttpException('Template not found. It may have been deleted.');
        if (!AccessGuard::canManage($user) && !AccessGuard::canRun($user, $template)) {
            throw new AccessDeniedHttpException('You may not open this template.');
        }

        return $template;
    }

    private function findRun(int $id, User $user): Run
    {
        $run = $this->runs->get($id) ?? throw new NotFoundHttpException('Run not found.');
        $template = $this->templates->get($run->templateId);
        if ($template !== null) {
            if (!AccessGuard::canRun($user, $template)) {
                throw new AccessDeniedHttpException('You may not see this run.');
            }
        } elseif (!AccessGuard::canManage($user)) {
            throw new AccessDeniedHttpException('You may not see this run.');
        }

        return $run;
    }

    /** Applies what the editor sent; the uploaded file stays as the server knows it. @param array<string, mixed> $data */
    private function apply(Template $template, array $data): void
    {
        $current = $template->source();
        foreach (['name', 'group', 'description', 'className'] as $field) {
            if (isset($data[$field]) && \is_string($data[$field])) {
                $template->{$field} = $data[$field];
            }
        }
        if (isset($data['active'])) {
            $template->active = (bool) $data['active'];
        }
        if (isset($data['config']) && \is_array($data['config'])) {
            $config = $data['config'];
            $config['source'] = array_replace((array) ($config['source'] ?? []), [
                'uploadedFile' => $current['uploadedFile'],
                'uploadedName' => $current['uploadedName'],
                'uploadedAt' => $current['uploadedAt'] ?? null,
            ]);
            $template->setConfig($config);
        }
    }

    private function clearUpload(Template $template): void
    {
        $config = $template->config();
        $config['source']['uploadedFile'] = '';
        $config['source']['uploadedName'] = '';
        $template->setConfig($config);
    }

    private function currentFile(Template $template): string
    {
        $source = $template->source();

        return match ($source['type']) {
            'path' => $this->sources->serverPath((string) $source['path']),
            'url' => $this->sources->fileForRun($template, 0)[0],
            default => (string) $source['uploadedFile'] !== '' ? (string) $source['uploadedFile'] : throw new SourceException('Upload a file first (Source tab).'),
        };
    }

    /** @return array<string, mixed> */
    private function preview(Template $template, ?string $path, int $rows): array
    {
        $path ??= $this->currentFile($template);
        $table = $this->reader->read($path, $template->source());
        $out = [];
        foreach ($table->rows($rows) as $number => $row) {
            $out[] = ['row' => $number, 'values' => array_map(static fn ($v) => \is_scalar($v) || $v === null ? $v : json_encode($v), $row->values)];
        }

        return [
            'headers' => $table->headers,
            'rows' => $out,
            'sheets' => FileReader::format($path) === 'xlsx' ? $this->reader->sheetNames($path) : [],
        ];
    }

    /** @return array<string, mixed> */
    private function summary(Template $template, ?Run $last, User $user): array
    {
        $source = $template->source();

        return [
            'id' => $template->id,
            'name' => $template->name,
            'group' => $template->group,
            'description' => $template->description,
            'className' => $template->className,
            'active' => $template->active,
            'cron' => $template->cron(),
            'mappings' => \count($template->mappings()),
            'file' => $source['type'] === 'upload' ? $source['uploadedName'] : ($source['type'] === 'path' ? $source['path'] : $source['url']),
            'lastRun' => $last?->toArray(),
            'canRun' => AccessGuard::canRun($user, $template),
            'updatedAt' => $template->updatedAt,
        ];
    }

    /** @return array<string, mixed> */
    private function detail(Template $template, User $user): array
    {
        $runs = $this->runs->forTemplate((int) $template->id, 20);
        $config = $template->config();
        $config['source']['hasUpload'] = $config['source']['uploadedFile'] !== '' && is_file($config['source']['uploadedFile']);
        unset($config['source']['uploadedFile']); // the server path is not the editor's business

        return [
            'template' => ['config' => $config, 'problems' => $this->validator->problems($template)] + $this->summary($template, $runs[0] ?? null, $user),
            'runs' => array_map(static fn (Run $r) => $r->toArray(), $runs),
        ];
    }

    private function fileName(string $name): string
    {
        return trim((string) preg_replace('/[^\w.-]+/u', '-', $name), '-') ?: 'template';
    }
}
