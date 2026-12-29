<?php

declare(strict_types=1);

namespace Catlyn\DataImportBundle\DependencyInjection;

use Symfony\Component\Config\Definition\Builder\TreeBuilder;
use Symfony\Component\Config\Definition\ConfigurationInterface;

final class Configuration implements ConfigurationInterface
{
    public function getConfigTreeBuilder(): TreeBuilder
    {
        $tree = new TreeBuilder('catlyn_data_import');
        $tree->getRootNode()
            ->children()
                ->scalarNode('transport_dsn')
                    ->info('Messenger transport of the imports and asset downloads. Run a worker: bin/console messenger:consume catlyn_data_import')
                    ->defaultValue('doctrine://default?queue_name=catlyn_data_import')
                ->end()
                ->scalarNode('storage_dir')
                    ->info('Uploaded files and the file of each run')
                    ->defaultValue('%kernel.project_dir%/var/catlyn-data-import')
                ->end()
                ->booleanNode('assets_in_background')
                    ->info('Download assets from URLs through Messenger (true) or during the import (false)')
                    ->defaultTrue()
                ->end()
                ->integerNode('keep_runs')
                    ->info('Runs kept per template (with their log and file); older ones are removed by the maintenance job')
                    ->defaultValue(30)->min(1)
                ->end()
            ->end();

        return $tree;
    }
}
