<?php

declare(strict_types=1);

namespace Catlyn\DataImportBundle\Command;

use Catlyn\DataImportBundle\Exception\InvalidTemplateException;
use Catlyn\DataImportBundle\Template\TemplateTransfer;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

#[AsCommand(name: 'catlyn:data-import:import-template', description: 'Creates templates from JSON files written by catlyn:data-import:export')]
final class ImportCommand extends Command
{
    public function __construct(private readonly TemplateTransfer $transfer)
    {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this
            ->addArgument('files', InputArgument::REQUIRED | InputArgument::IS_ARRAY, 'JSON files, or a folder')
            ->addOption('overwrite', null, InputOption::VALUE_NONE, 'Replace templates of the same name (otherwise the import gets a new name)');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);
        $files = [];
        foreach ((array) $input->getArgument('files') as $path) {
            $files = [...$files, ...(is_dir($path) ? (glob(rtrim($path, '/').'/*.json') ?: []) : [$path])];
        }
        $failed = 0;
        foreach ($files as $file) {
            try {
                $template = $this->transfer->import((string) file_get_contents($file), (bool) $input->getOption('overwrite'));
                $io->writeln(\sprintf('  %s -> template %d "%s"', $file, $template->id, $template->name));
            } catch (InvalidTemplateException $e) {
                ++$failed;
                $io->writeln(\sprintf('  <error>%s: %s</error>', $file, $e->getMessage()));
            }
        }

        return $failed > 0 ? Command::FAILURE : Command::SUCCESS;
    }
}
