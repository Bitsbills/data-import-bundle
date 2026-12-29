<?php

declare(strict_types=1);

namespace Catlyn\DataImportBundle\Command;

use Catlyn\DataImportBundle\Exception\InvalidTemplateException;
use Catlyn\DataImportBundle\Run\ImportRunner;
use Catlyn\DataImportBundle\Run\Run;
use Catlyn\DataImportBundle\Run\RunRepository;
use Catlyn\DataImportBundle\Template\TemplateRepository;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

#[AsCommand(name: 'catlyn:data-import:run', description: 'Imports a file with a template (or previews it with --dry-run)')]
final class RunCommand extends Command
{
    public function __construct(
        private readonly TemplateRepository $templates,
        private readonly ImportRunner $runner,
        private readonly RunRepository $runs,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this
            ->addArgument('template', InputArgument::REQUIRED, 'Name or id of the template')
            ->addOption('file', 'f', InputOption::VALUE_REQUIRED, 'The file to import (default: the template\'s source)')
            ->addOption('dry-run', null, InputOption::VALUE_NONE, 'Check every row and show what would change, without saving')
            ->addOption('limit', 'l', InputOption::VALUE_REQUIRED, 'Import only the first N rows')
            ->addOption('queue', null, InputOption::VALUE_NONE, 'Hand the import to the Messenger workers instead of running it here')
            ->addOption('show', null, InputOption::VALUE_REQUIRED, 'How many rows of the log to show', '50')
            ->setHelp(<<<'HELP'
Runs in this process by default and prints the run log:

  <info>bin/console catlyn:data-import:run "Supplier ACME" --file=var/acme.xlsx --dry-run</info>

With <comment>--queue</comment> the run is prepared and imported by the workers of the "catlyn_data_import" transport
(<info>bin/console messenger:consume catlyn_data_import</info>), as when started in the admin.
HELP);
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);
        $template = $this->templates->find((string) $input->getArgument('template'));
        if ($template === null) {
            $io->error(\sprintf('Template "%s" not found. bin/console catlyn:data-import:list shows the templates.', $input->getArgument('template')));

            return Command::FAILURE;
        }
        $file = $input->getOption('file');
        if ($file !== null && !is_file($file)) {
            $io->error(\sprintf('File "%s" not found.', $file));

            return Command::FAILURE;
        }
        $limit = $input->getOption('limit') !== null ? max(1, (int) $input->getOption('limit')) : null;
        $dryRun = (bool) $input->getOption('dry-run');

        try {
            $run = $this->runner->start($template, $file !== null ? realpath($file) : null, 'console', null, $dryRun, $limit, !$input->getOption('queue'));
        } catch (InvalidTemplateException $e) {
            $io->error($e->getMessage());

            return Command::FAILURE;
        }

        if ($input->getOption('queue') && !$run->isDone()) {
            $io->success(\sprintf('Run %d queued. Follow it in the admin or with: bin/console messenger:consume catlyn_data_import', $run->id));

            return Command::SUCCESS;
        }

        return $this->report($io, $this->runs->get($run->id), (int) $input->getOption('show'));
    }

    private function report(SymfonyStyle $io, Run $run, int $show): int
    {
        $io->title(\sprintf('%s run %d: %s%s', $run->dryRun ? 'Dry' : 'Import', $run->id, $run->templateName, $run->fileName !== '' ? ' – '.$run->fileName : ''));
        $io->definitionList(
            ['Status' => $run->status],
            ['Rows' => $run->total],
            [$run->dryRun ? 'Would be created' : 'Created' => $run->created],
            [$run->dryRun ? 'Would be updated' : 'Updated' => $run->updated],
            ['Unchanged / skipped' => $run->unchanged],
            ['Refused' => $run->refused],
        );
        if ($run->message) {
            $run->status === Run::FAILED ? $io->error($run->message) : $io->note($run->message);
        }
        $rows = $this->runs->rows($run->id, $run->dryRun ? [] : ['refused', 'skipped', 'warning'], max(1, $show));
        if ($rows !== []) {
            $io->table(['Row', 'Identifier', 'Outcome', 'Message'], array_map(static fn ($r) => [$r['row_number'] ?: '', $r['identifier'], $r['outcome'], mb_strimwidth((string) $r['message'], 0, 160, '...')], $rows));
        }

        return $run->status === Run::FAILED ? Command::FAILURE : Command::SUCCESS;
    }
}
