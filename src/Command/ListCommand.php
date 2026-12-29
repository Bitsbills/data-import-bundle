<?php

declare(strict_types=1);

namespace Catlyn\DataImportBundle\Command;

use Catlyn\DataImportBundle\Run\RunRepository;
use Catlyn\DataImportBundle\Template\TemplateRepository;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

#[AsCommand(name: 'catlyn:data-import:list', description: 'Lists the import templates and their last run')]
final class ListCommand extends Command
{
    public function __construct(private readonly TemplateRepository $templates, private readonly RunRepository $runs)
    {
        parent::__construct();
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $last = $this->runs->lastRuns();
        $rows = [];
        foreach ($this->templates->all() as $t) {
            $run = $last[$t->id] ?? null;
            $rows[] = [$t->id, $t->name, $t->group, $t->className, $t->active ? 'yes' : 'no', $t->cron() ?: '-',
                $run ? \sprintf('%s %s: +%d ~%d =%d !%d', date('Y-m-d H:i', $run->startedAt), $run->status, $run->created, $run->updated, $run->unchanged, $run->refused) : '-'];
        }
        (new SymfonyStyle($input, $output))->table(['Id', 'Name', 'Group', 'Class', 'Active', 'Schedule', 'Last run (+new ~updated =unchanged !refused)'], $rows);

        return Command::SUCCESS;
    }
}
