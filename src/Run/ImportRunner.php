<?php

declare(strict_types=1);

namespace Catlyn\DataImportBundle\Run;

use Catlyn\DataImportBundle\Event\RunFinishedEvent;
use Catlyn\DataImportBundle\Exception\InvalidTemplateException;
use Catlyn\DataImportBundle\Import\RowData;
use Catlyn\DataImportBundle\Import\RowImporter;
use Catlyn\DataImportBundle\Import\RowOutcome;
use Catlyn\DataImportBundle\Lookup\ObjectFinder;
use Catlyn\DataImportBundle\Message\PrepareRun;
use Catlyn\DataImportBundle\Message\ProcessBatch;
use Catlyn\DataImportBundle\Resolver\Resolver;
use Catlyn\DataImportBundle\Source\FileReader;
use Catlyn\DataImportBundle\Source\SourceLocator;
use Catlyn\DataImportBundle\Template\Template;
use Catlyn\DataImportBundle\Template\TemplateRepository;
use Catlyn\DataImportBundle\Template\TemplateValidator;
use Psr\EventDispatcher\EventDispatcherInterface;
use Psr\Log\LoggerInterface;
use Psr\Log\NullLogger;
use Symfony\Component\Messenger\MessageBusInterface;

/**
 * Starts and runs imports. A run is prepared (the file is read into the row queue), then imported in batches.
 * Through Messenger the batches run in the background: one after another (sequential) or all at once on as many
 * workers as you run (parallel). Without a bus, or with $sync, everything happens in this process.
 */
class ImportRunner
{
    public function __construct(
        private readonly TemplateRepository $templates,
        private readonly TemplateValidator $validator,
        private readonly RunRepository $runs,
        private readonly RowQueue $queue,
        private readonly SourceLocator $sources,
        private readonly FileReader $reader,
        private readonly RowImporter $importer,
        private readonly Resolver $resolver,
        private readonly ObjectFinder $finder,
        private readonly EventDispatcherInterface $events,
        private readonly ?MessageBusInterface $bus = null,
        private readonly LoggerInterface $logger = new NullLogger(),
    ) {
    }

    /**
     * @param string|null $file a file to import instead of the template's source
     */
    public function start(Template $template, ?string $file = null, string $trigger = 'manual', ?int $userId = null, bool $dryRun = false, ?int $limit = null, bool $sync = false): Run
    {
        $this->validator->assertValid($template);
        $runId = $this->runs->create((int) $template->id, $template->name, $trigger, $dryRun, $limit, $userId);
        try {
            [$path, $name] = $this->sources->fileForRun($template, $runId, $file);
            $this->runs->setFile($runId, $path, $name);
        } catch (\Throwable $e) {
            $this->fail($runId, $e->getMessage());

            return $this->runs->get($runId);
        }

        if ($sync || $this->bus === null) {
            $this->prepare($runId, true);
        } else {
            $this->bus->dispatch(new PrepareRun($runId));
        }

        return $this->runs->get($runId);
    }

    /** Imports the run's file again with the template as it is now. */
    public function rerun(Run $run, ?int $userId = null, bool $sync = false): Run
    {
        $template = $this->templates->get($run->templateId) ?? throw new InvalidTemplateException('The template of this run was deleted.');
        if (!is_file($run->filePath)) {
            throw new InvalidTemplateException('The file of this run is no longer kept. Upload it again.');
        }

        return $this->start($template, $run->filePath, 'rerun', $userId, $run->dryRun, $run->limit, $sync);
    }

    public function cancel(Run $run): void
    {
        if ($this->runs->finish($run->id, Run::CANCELLED, 'Cancelled.')) {
            $this->queue->clear($run->id);
            $this->events->dispatch(new RunFinishedEvent($this->runs->get($run->id)));
        }
    }

    /** Reads the file into the queue. With $inline the batches run right away in this process. */
    public function prepare(int $runId, bool $inline = false): void
    {
        $run = $this->runs->get($runId);
        if ($run === null || $run->status !== Run::PREPARING) {
            return;
        }
        $template = $this->templates->get($run->templateId);
        if ($template === null) {
            $this->fail($runId, 'The template was deleted.');

            return;
        }
        try {
            $table = $this->reader->read($run->filePath, $template->source());
            $this->checkColumns($template, $table->headers);
            $buffer = [];
            $total = 0;
            foreach ($table->rows($run->limit) as $number => $row) {
                $buffer[] = [$number, $row->values];
                ++$total;
                if (\count($buffer) >= 500) {
                    $this->queue->push($runId, $buffer);
                    $buffer = [];
                }
            }
            $this->queue->push($runId, $buffer);
        } catch (\Throwable $e) {
            $this->queue->clear($runId);
            $this->fail($runId, $e->getMessage());

            return;
        }
        $this->runs->markRunning($runId, $total, $table->headers);
        if ($total === 0) {
            $this->complete($runId, 'The file has no rows to import.');

            return;
        }

        if ($inline || $this->bus === null) {
            while ($this->processBatch($runId, false)) {
            }

            return;
        }
        $batches = $template->processing()['mode'] === 'parallel' ? (int) ceil($total / $template->processing()['batchSize']) : 1;
        for ($i = 0; $i < $batches; ++$i) {
            $this->bus->dispatch(new ProcessBatch($runId));
        }
    }

    /**
     * Imports one batch. @return bool whether rows are left
     */
    public function processBatch(int $runId, bool $dispatchNext = true): bool
    {
        $run = $this->runs->get($runId);
        if ($run === null || $run->status !== Run::RUNNING) {
            if ($run !== null && $run->isDone()) {
                $this->queue->clear($runId);
            }

            return false;
        }
        $template = $this->templates->get($run->templateId);
        if ($template === null) {
            $this->queue->clear($runId);
            $this->fail($runId, 'The template was deleted.');

            return false;
        }

        $class = Resolver::classDefinition($template->className);
        $claimed = $this->queue->claim($runId, (int) $template->processing()['batchSize']);
        $counts = [];
        $done = [];
        $this->finder->reset();
        $this->resolver->reset();
        foreach ($claimed as [$number, $values, $queueId]) {
            $row = new RowData($run->headers, $values);
            try {
                $outcome = $this->importer->import($template, $class, $row, $number, $run->dryRun, $runId);
            } catch (\Throwable $e) {
                $this->logger->error('Data import: row {row} of run {run} failed: {error}', ['row' => $number, 'run' => $runId, 'error' => $e->getMessage(), 'exception' => $e]);
                $outcome = new RowOutcome(RowOutcome::REFUSED, $number, '', null, \sprintf('Row %d not imported: %s', $number, $e->getMessage()));
            }
            $counts[$outcome->action] = ($counts[$outcome->action] ?? 0) + 1;
            if ($outcome->action !== RowOutcome::UNCHANGED) {
                $this->runs->logRow($runId, $outcome, $outcome->action === RowOutcome::REFUSED || $run->dryRun ? $row->toAssoc() : []);
            }
            $done[] = $queueId;
        }
        $this->queue->remove($done);
        $this->runs->addCounts($runId, $counts, \count($done));
        \Catlyn::collectGarbage();

        $left = $this->queue->unclaimed($runId);
        if ($left === 0 && $this->queue->remaining($runId) === 0) {
            $this->complete($runId);

            return false;
        }
        if ($left > 0 && $dispatchNext && $this->bus !== null && $template->processing()['mode'] !== 'parallel') {
            $this->bus->dispatch(new ProcessBatch($runId));
        }

        return $left > 0;
    }

    private function complete(int $runId, ?string $message = null): void
    {
        if ($this->runs->finish($runId, Run::FINISHED, $message)) {
            $this->events->dispatch(new RunFinishedEvent($this->runs->get($runId)));
        }
    }

    private function fail(int $runId, string $message): void
    {
        if ($this->runs->finish($runId, Run::FAILED, $message)) {
            $this->events->dispatch(new RunFinishedEvent($this->runs->get($runId)));
        }
    }

    /** @param list<string> $headers */
    private function checkColumns(Template $template, array $headers): void
    {
        $row = new RowData($headers, []);
        $missing = [];
        foreach ($template->mappings() as $mapping) {
            foreach ($mapping['columns'] as $column) {
                if (!$row->has($column) && !(\is_int($column) && $column < \count($headers))) {
                    $missing[] = \is_int($column) ? 'column '.($column + 1) : '"'.$column.'"';
                }
            }
        }
        $matchColumn = $template->resolver()['match']['settings']['column'] ?? null;
        if ($matchColumn !== null && $matchColumn !== '' && !$row->has($matchColumn)) {
            $missing[] = '"'.$matchColumn.'" (identifier)';
        }
        if ($missing !== []) {
            throw new InvalidTemplateException(\sprintf('The file has no %s. Check the header row (row %d) and the sheet, or download the template\'s sheet again.', implode(', ', array_unique($missing)), $template->source()['headerRow']));
        }
    }
}
