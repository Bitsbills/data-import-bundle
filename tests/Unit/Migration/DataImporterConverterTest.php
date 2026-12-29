<?php

declare(strict_types=1);

namespace Catlyn\DataImportBundle\Tests\Unit\Migration;

use Catlyn\DataImportBundle\Migration\ConversionContext;
use Catlyn\DataImportBundle\Migration\DataImporterConfigs;
use Catlyn\DataImportBundle\Migration\DataImporterConverter;
use Catlyn\DataImportBundle\Migration\PimcoreConverterInterface;
use PHPUnit\Framework\TestCase;

final class DataImporterConverterTest extends TestCase
{
    private const CLASSES = ['product' => 'Product', 'category' => 'Category'];

    public function testSupplierConfiguration(): void
    {
        $conversion = $this->converter()->convert($this->fixture());
        $config = $conversion->config;

        self::assertSame('supplier_acme', $conversion->name);
        self::assertSame('Supplier imports', $conversion->group);
        self::assertSame('Product', $conversion->className);

        self::assertSame('upload', $config['source']['type']);
        self::assertSame('xlsx', $config['source']['format']);
        self::assertSame('Products', $config['source']['sheet']);
        self::assertSame(1, $config['source']['headerRow']);

        self::assertSame(['type' => 'static', 'path' => '/Catalog/shop/Product/acme', 'column' => null], $config['resolver']['folder']);
        self::assertSame('always', $config['resolver']['publish']);
        self::assertSame(0, $config['resolver']['key']['column'], 'a mapping to "key" names new objects');
        self::assertSame('0 6 * * *', $config['schedule']['cron']);
        self::assertSame(['users' => ['editor'], 'roles' => ['catalog']], $config['permissions']);

        $mappings = array_column($config['mappings'], null, 'label');
        self::assertArrayNotHasKey('Key', $mappings);
        self::assertArrayNotHasKey('Colours', $mappings, 'targets without an equivalent are left out');

        self::assertSame([0], $mappings['SKU']['columns']);
        self::assertSame(['type' => 'direct', 'settings' => ['field' => 'supplierSku', 'language' => '', 'emptyCell' => 'keep']], $mappings['SKU']['target']);
        self::assertSame([['type' => 'trim', 'settings' => ['mode' => 'both']]], $mappings['SKU']['operators']);
        self::assertSame('en', $mappings['Product name']['target']['settings']['language']);

        self::assertSame(['explode', 'lookup'], array_column($mappings['Category']['operators'], 'type'));
        self::assertSame(['by' => 'field', 'class' => 'Category', 'field' => 'path', 'language' => '', 'ignoreMissing' => false], $mappings['Category']['operators'][1]['settings']);
        self::assertSame('direct', $mappings['Category']['target']['type']);

        self::assertSame([['type' => 'numeric', 'settings' => ['min' => null]]], $mappings['Price']['operators'], 'Pimcore did not limit numbers');

        self::assertSame(['type' => 'assetUrl', 'settings' => ['field' => 'images', 'mode' => 'replace']], $mappings['Image URLs']['target']);
        self::assertSame([], $mappings['Image URLs']['operators'], 'the asset target splits URLs itself');

        self::assertSame(['type' => 'classificationStore', 'settings' => ['field' => 'attributes', 'group' => '3', 'key' => '17', 'language' => '', 'emptyCell' => 'keep']], $mappings['Max. weight']['target']);
        self::assertSame(['unitSource' => 'static', 'unit' => 'kg', 'min' => null], $mappings['Max. weight']['operators'][1]['settings']);

        self::assertSame([7], $mappings['Weight with unit']['columns'], 'the unit column moves into the operator');
        self::assertSame(['unitSource' => 'column', 'unitColumn' => 8, 'min' => null], $mappings['Weight with unit']['operators'][0]['settings']);

        $notes = implode("\n", $conversion->notes);
        self::assertStringContainsString('Upload the file again', $notes);
        self::assertStringContainsString('Loading strategy "supplierSku"', $notes);
        self::assertStringContainsString('Mapping "Brand": Operator "brandByName"', $notes);
        self::assertStringContainsString('Mapping "Colours": Data target "classificationstoreBatch"', $notes);
        self::assertStringContainsString('Mapping "Note": Operator "conditionalConversion"', $notes);
        self::assertSame($conversion->notes, $config['notes'], 'the notes are kept in the template');
    }

    public function testProjectConvertersComeFirst(): void
    {
        $converter = new class implements PimcoreConverterInterface {
            public function convert(string $kind, array $item, ConversionContext $context): ?array
            {
                return match ([$kind, $item['type'] ?? '']) {
                    [self::LOADING_STRATEGY, 'supplierSku'] => ['type' => 'field', 'settings' => ['column' => $context->column($item['settings']['dataSourceIndex']), 'field' => 'supplierSku']],
                    [self::OPERATOR, 'brandByName'] => [['type' => 'lookup', 'settings' => ['by' => 'field', 'class' => 'Brand', 'field' => 'name']]],
                    [self::OPERATOR, 'conditionalConversion'] => [],
                    [self::TARGET, 'classificationstoreBatch'] => ['type' => 'direct', 'settings' => ['field' => 'colours']],
                    default => null,
                };
            }
        };
        $conversion = $this->converter([$converter])->convert($this->fixture());
        $mappings = array_column($conversion->config['mappings'], null, 'label');

        self::assertSame(['type' => 'field', 'settings' => ['column' => 0, 'field' => 'supplierSku']], $conversion->config['resolver']['match']);
        self::assertSame(['trim', 'lookup'], array_column($mappings['Brand']['operators'], 'type'));
        self::assertSame('colours', $mappings['Colours']['target']['settings']['field']);
        self::assertSame([], $mappings['Note']['operators']);
        self::assertSame([
            'Data source: Upload the file again (uploaded files are not migrated).',
            'Mapping "Key": Used as the key of new objects (Finding objects › key).',
        ], $conversion->notes);
    }

    public function testOtherSourcesAndStrategies(): void
    {
        $pimcore = [
            'general' => ['name' => 'feed', 'type' => 'dataImporterDataObject'],
            'loaderConfig' => ['type' => 'http', 'settings' => ['schema' => 'https://', 'url' => 'example.com/feed.csv']],
            'interpreterConfig' => ['type' => 'csv', 'settings' => ['skipFirstRow' => false, 'delimiter' => ';', 'enclosure' => '"']],
            'resolverConfig' => [
                'dataObjectClassId' => 'product',
                'loadingStrategy' => ['type' => 'attribute', 'settings' => ['dataSourceIndex' => '2', 'attributeName' => 'sku', 'language' => '']],
                'createLocationStrategy' => ['type' => 'findParent', 'settings' => ['dataSourceIndex' => '3', 'findStrategy' => 'path']],
                'publishingStrategy' => ['type' => 'noChangeUnpublishNew'],
            ],
            'processingConfig' => ['executionType' => 'parallelized', 'doDeltaCheck' => true, 'cleanup' => ['doCleanup' => true, 'strategy' => 'delete']],
            'mappingConfig' => [],
            'executionConfig' => ['scheduleType' => 'job', 'scheduledAt' => '2027-01-05 10:00'],
        ];
        $conversion = $this->converter()->convert($pimcore);
        $config = $conversion->config;

        self::assertSame(['type' => 'url', 'url' => 'https://example.com/feed.csv'], array_intersect_key($config['source'], ['type' => 1, 'url' => 1]));
        self::assertSame(['csv', 0, ';'], [$config['source']['format'], $config['source']['headerRow'], $config['source']['delimiter']]);
        self::assertSame(['type' => 'field', 'settings' => ['column' => 2, 'field' => 'sku', 'language' => '']], $config['resolver']['match']);
        self::assertSame(['type' => 'column', 'path' => '/', 'column' => 3], $config['resolver']['folder']);
        self::assertSame('never', $config['resolver']['publish']);
        self::assertSame(['parallel', true], [$config['processing']['mode'], $config['processing']['skipUnchanged']]);
        self::assertSame('', $config['schedule']['cron']);
        $notes = implode("\n", $conversion->notes);
        self::assertStringContainsString('cleaned up objects', $notes);
        self::assertStringContainsString('single run at 2027-01-05 10:00', $notes);
    }

    public function testMissingClassAndNotLoad(): void
    {
        $conversion = $this->converter()->convert([
            'general' => ['name' => 'x', 'type' => 'dataImporterDataObject'],
            'resolverConfig' => ['dataObjectClassId' => 'gone', 'loadingStrategy' => ['type' => 'notLoad'], 'createLocationStrategy' => ['type' => 'doNotCreate']],
            'loaderConfig' => ['type' => 'sftp', 'settings' => ['host' => 'files.example.com', 'password' => 'secret']],
        ]);
        self::assertSame('', $conversion->className);
        self::assertFalse($conversion->config['resolver']['create']);
        $notes = implode("\n", $conversion->notes);
        self::assertStringContainsString('Class "gone" not found', $notes);
        self::assertStringContainsString('created a new object for every row', $notes);
        self::assertStringContainsString('files.example.com', $notes);
        self::assertStringNotContainsString('secret', $notes, 'passwords are not written into notes');
    }

    public function testConfigFiles(): void
    {
        $dir = sys_get_temp_dir().'/cdi-migrate-'.bin2hex(random_bytes(4));
        mkdir($dir);
        $yaml = "pimcore_data_hub:\n    configurations:\n        from_yaml:\n            general: { type: dataImporterDataObject, name: from_yaml }\n            mappingConfig: []\n        a_graphql_endpoint:\n            general: { type: graphql, name: a_graphql_endpoint }\n";
        file_put_contents($dir.'/data_hub.yaml', $yaml);
        $configs = new DataImporterConfigs($this->createStub(\Doctrine\DBAL\Connection::class));

        self::assertSame(['supplier_acme'], array_keys($configs->fromFile(__DIR__.'/fixtures/supplier.json')));
        self::assertSame(['from_yaml'], array_keys($configs->fromFile($dir.'/data_hub.yaml')), 'other DataHub types are ignored');

        unlink($dir.'/data_hub.yaml');
        rmdir($dir);
    }

    /** @param list<PimcoreConverterInterface> $converters */
    private function converter(array $converters = []): DataImporterConverter
    {
        return new DataImporterConverter($converters, static fn (string $id): ?string => self::CLASSES[$id] ?? null);
    }

    /** @return array<string, mixed> */
    private function fixture(): array
    {
        return json_decode((string) file_get_contents(__DIR__.'/fixtures/supplier.json'), true, flags: \JSON_THROW_ON_ERROR);
    }
}
