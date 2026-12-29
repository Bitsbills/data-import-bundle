<?php

declare(strict_types=1);

namespace Catlyn\DataImportBundle\Command;

use Catlyn\DataImportBundle\Exception\InvalidTemplateException;
use Catlyn\DataImportBundle\Migration\DataImporterConfigs;
use Catlyn\DataImportBundle\Migration\DataImporterConverter;
use Catlyn\DataImportBundle\Template\Template;
use Catlyn\DataImportBundle\Template\TemplateRepository;
use Catlyn\DataImportBundle\Template\TemplateValidator;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

#[AsCommand(
    name: 'catlyn:data-import:migrate-from-data-importer',
    description: 'Creates templates from Pimcore Data Importer configurations (database migrated from Pimcore, or exported files)',
)]
final class MigrateCommand extends Command
{
    public function __construct(
        private readonly DataImporterConfigs $configs,
        private readonly DataImporterConverter $converter,
        private readonly TemplateRepository $templates,
        private readonly TemplateValidator $validator,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this
            ->addArgument('names', InputArgument::IS_ARRAY, 'Only these configurations (default: all)')
            ->addOption('file', 'f', InputOption::VALUE_REQUIRED | InputOption::VALUE_IS_ARRAY, 'Read from a DataHub JSON export or a var/config/data_hub YAML file instead of the database')
            ->addOption('overwrite', null, InputOption::VALUE_NONE, 'Replace templates of the same name (otherwise they are skipped)')
            ->addOption('dry-run', null, InputOption::VALUE_NONE, 'Show what would be created, save nothing')
            ->setHelp(<<<'TXT'
                Converts each Data Importer configuration into a template of the same name. What has no equivalent
                (project-specific strategies, operators or targets without a converter, cleanup, ...) is listed here and
                kept in the template's notes, which the editor shows until they are dismissed.

                Project-specific types are converted by services implementing
                Catlyn\DataImportBundle\Migration\PimcoreConverterInterface.

                  bin/console catlyn:data-import:migrate-from-data-importer --dry-run
                  bin/console catlyn:data-import:migrate-from-data-importer supplier_acme --overwrite
                  bin/console catlyn:data-import:migrate-from-data-importer -f export/products.json
                TXT);
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);
        $dryRun = (bool) $input->getOption('dry-run');
        $overwrite = (bool) $input->getOption('overwrite');

        try {
            $files = (array) $input->getOption('file');
            $configs = [];
            foreach ($files as $file) {
                $configs += $this->configs->fromFile((string) $file);
            }
            if ($files === []) {
                $configs = $this->configs->fromDatabase();
            }
        } catch (\RuntimeException $e) {
            $io->error($e->getMessage());

            return Command::FAILURE;
        }
        $names = (array) $input->getArgument('names');
        if ($names !== []) {
            foreach (array_diff($names, array_keys($configs)) as $missing) {
                $io->warning(\sprintf('No Data Importer configuration "%s".', $missing));
            }
            $configs = array_intersect_key($configs, array_flip($names));
        }
        if ($configs === []) {
            $io->writeln('No Data Importer configurations found.');

            return Command::SUCCESS;
        }

        $created = $skipped = $failed = 0;
        foreach ($configs as $name => $pimcore) {
            $conversion = $this->converter->convert($pimcore);
            $name = $conversion->name !== '' ? $conversion->name : (string) $name;
            $io->section($name);
            $existing = $this->templates->getByName($name);
            if ($existing !== null && !$overwrite) {
                ++$skipped;
                $io->writeln(\sprintf('  Skipped: template %d has this name (--overwrite replaces it).', $existing->id));
                continue;
            }

            $template = new Template($existing?->id, $name, $conversion->className, $conversion->config, $conversion->group, $conversion->description, $conversion->active);
            $io->writeln(\sprintf('  Class %s, %d mapping(s), match by %s', $conversion->className ?: '?', \count($conversion->config['mappings']), $conversion->config['resolver']['match']['type']));
            foreach ($conversion->notes as $note) {
                $io->writeln('  <comment>! '.$note.'</comment>');
            }
            $problems = $conversion->className === '' ? [] : $this->validator->problems($template);
            foreach ($problems as $problem) {
                $io->writeln('  <comment>- '.$problem.'</comment>');
            }
            if ($problems !== []) {
                $io->writeln('  Saved anyway: fix the template in the editor before running it.');
            }
            if ($dryRun) {
                continue;
            }
            try {
                $saved = $this->templates->save($template);
                ++$created;
                $io->writeln(\sprintf('  <info>%s template %d.</info>', $existing ? 'Replaced' : 'Created', $saved->id));
            } catch (InvalidTemplateException $e) {
                ++$failed;
                $io->writeln('  <error>'.$e->getMessage().'</error>');
            }
        }

        $io->newLine();
        $io->writeln($dryRun
            ? \sprintf('Dry run: %d configuration(s) converted, nothing saved.', \count($configs))
            : \sprintf('%d template(s) saved, %d skipped, %d failed.', $created, $skipped, $failed));

        return $failed > 0 ? Command::FAILURE : Command::SUCCESS;
    }
}
