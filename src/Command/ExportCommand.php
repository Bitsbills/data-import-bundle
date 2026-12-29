<?php

declare(strict_types=1);

namespace Catlyn\DataImportBundle\Command;

use Catlyn\DataImportBundle\Template\TemplateRepository;
use Catlyn\DataImportBundle\Template\TemplateTransfer;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

#[AsCommand(name: 'catlyn:data-import:export', description: 'Writes templates as JSON files (to keep them in git or move them)')]
final class ExportCommand extends Command
{
    public function __construct(private readonly TemplateRepository $templates, private readonly TemplateTransfer $transfer)
    {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this
            ->addArgument('dir', InputArgument::REQUIRED, 'Folder for the files')
            ->addArgument('template', InputArgument::OPTIONAL | InputArgument::IS_ARRAY, 'Names or ids (default: all)');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);
        $dir = rtrim((string) $input->getArgument('dir'), '/');
        if (!is_dir($dir) && !mkdir($dir, 0o775, true) && !is_dir($dir)) {
            $io->error('Can\'t create '.$dir);

            return Command::FAILURE;
        }
        $names = (array) $input->getArgument('template');
        $list = $names === [] ? $this->templates->all() : array_filter(array_map(fn ($n) => $this->templates->find((string) $n), $names));
        foreach ($list as $template) {
            $file = $dir.'/'.(preg_replace('/[^\w.-]+/u', '-', $template->name) ?: 'template').'.json';
            file_put_contents($file, $this->transfer->export($template));
            $io->writeln('  '.$file);
        }
        $io->success(\sprintf('%d template(s) exported.', \count($list)));

        return Command::SUCCESS;
    }
}
