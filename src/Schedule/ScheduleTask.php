<?php

declare(strict_types=1);

namespace Catlyn\DataImportBundle\Schedule;

use Catlyn\DataImportBundle\Run\ImportRunner;
use Catlyn\DataImportBundle\Run\RunRepository;
use Catlyn\DataImportBundle\Source\SourceLocator;
use Catlyn\DataImportBundle\Template\TemplateRepository;
use Catlyn\Maintenance\TaskInterface;
use Psr\Log\LoggerInterface;
use Psr\Log\NullLogger;

/**
 * Part of Catlyn's maintenance (bin/console catlyn:maintenance, every 5 minutes by cron):
 * starts the templates whose schedule was due since the last check, and removes old runs with their files.
 */
final class ScheduleTask implements TaskInterface
{
    public function __construct(
        private readonly TemplateRepository $templates,
        private readonly ImportRunner $runner,
        private readonly RunRepository $runs,
        private readonly SourceLocator $sources,
        private readonly int $keepRuns = 30,
        private readonly LoggerInterface $logger = new NullLogger(),
    ) {
    }

    public function execute(): void
    {
        $this->startDue(new \DateTimeImmutable());
        $this->cleanUp();
    }

    /** @return list<int> ids of the runs started */
    public function startDue(\DateTimeImmutable $now): array
    {
        $started = [];
        foreach ($this->templates->all() as $template) {
            $cron = $template->cron();
            if (!$template->active || $cron === '' || !CronExpression::isValid($cron)) {
                continue;
            }
            $last = $template->lastScheduledAt ?? $template->updatedAt;
            $due = (new CronExpression($cron))->wasDueBetween((new \DateTimeImmutable('@'.$last))->setTimezone($now->getTimezone()), $now);
            if (!$due) {
                continue;
            }
            $this->templates->markScheduled($template, $now->getTimestamp());
            try {
                $started[] = $this->runner->start($template, null, 'schedule')->id;
            } catch (\Throwable $e) {
                $this->logger->error('Data import: scheduled run of {template} not started: {error}', ['template' => $template->name, 'error' => $e->getMessage()]);
            }
        }

        return $started;
    }

    public function cleanUp(): void
    {
        $old = $this->runs->runIdsOfDeletedTemplates();
        foreach ($this->runs->templateIdsWithRuns() as $templateId) {
            $old = [...$old, ...$this->runs->oldRunIds($templateId, $this->keepRuns)];
        }
        foreach (array_unique($old) as $runId) {
            $run = $this->runs->get($runId);
            if ($run !== null && !$run->isDone()) {
                continue;
            }
            $this->runs->delete($runId);
            $this->sources->removeRunFiles($runId);
        }
    }
}
