<?php

declare(strict_types=1);

namespace Catlyn\DataImportBundle\Tests\Unit\Template;

use Catlyn\DataImportBundle\Template\Template;
use Catlyn\DataImportBundle\Template\TemplateConfig;
use PHPUnit\Framework\TestCase;

final class TemplateConfigTest extends TestCase
{
    public function testDefaultsAreFilledIn(): void
    {
        $config = TemplateConfig::normalize(['mappings' => [['columns' => 'Price', 'target' => ['type' => 'direct', 'settings' => ['field' => 'price']]]]]);
        self::assertSame('upload', $config['source']['type']);
        self::assertSame(1, $config['source']['headerRow']);
        self::assertSame(200, $config['processing']['batchSize']);
        self::assertSame('always', $config['resolver']['publish']);
        self::assertSame(['Price'], $config['mappings'][0]['columns']);
        self::assertSame('Price', $config['mappings'][0]['label'], 'the label defaults to the column');
        self::assertSame([], $config['mappings'][0]['operators']);
        self::assertFalse($config['mappings'][0]['required']);
    }

    public function testValuesAreClamped(): void
    {
        $config = TemplateConfig::normalize(['processing' => ['batchSize' => 0], 'source' => ['headerRow' => -1], 'mappings' => [['columns' => [0, '1'], 'required' => true]]]);
        self::assertSame(1, $config['processing']['batchSize']);
        self::assertSame(0, $config['source']['headerRow']);
        self::assertSame([0, '1'], $config['mappings'][0]['columns'], 'integers are positions, strings are headers');
        self::assertSame('new', $config['mappings'][0]['required']);
    }

    public function testFingerprintIgnoresScheduleAndUpload(): void
    {
        $a = new Template(1, 'a', 'Product', ['schedule' => ['cron' => '']]);
        $b = new Template(1, 'a', 'Product', ['schedule' => ['cron' => '0 6 * * *'], 'source' => ['uploadedFile' => '/x.xlsx']]);
        $c = new Template(1, 'a', 'Product', ['mappings' => [['columns' => ['Price']]]]);
        self::assertSame($a->fingerprint(), $b->fingerprint());
        self::assertNotSame($a->fingerprint(), $c->fingerprint());
    }
}
