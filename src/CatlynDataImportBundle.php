<?php

declare(strict_types=1);

namespace Catlyn\DataImportBundle;

use Catlyn\DataImportBundle\Installer\Installer;
use Catlyn\Extension\Bundle\AbstractCatlynBundle;
use Catlyn\Extension\Bundle\CatlynBundleAdminClassicInterface;
use Catlyn\Extension\Bundle\Installer\InstallerInterface;
use Catlyn\Extension\Bundle\Traits\BundleAdminClassicTrait;

final class CatlynDataImportBundle extends AbstractCatlynBundle implements CatlynBundleAdminClassicInterface
{
    use BundleAdminClassicTrait;

    public const VERSION = '1.0.0';

    public function getNiceName(): string
    {
        return 'Catlyn Data Import';
    }

    public function getDescription(): string
    {
        return 'Import Excel, CSV and JSON files into data objects through saved templates.';
    }

    public function getVersion(): string
    {
        return self::VERSION;
    }

    public function getPath(): string
    {
        return \dirname(__DIR__);
    }

    public function getJsPaths(): array
    {
        return ['/bundles/catlyndataimport/js/classic-admin.js'];
    }

    public function getCssPaths(): array
    {
        return ['/bundles/catlyndataimport/css/classic-admin.css'];
    }

    public function getInstaller(): ?InstallerInterface
    {
        return $this->container->get(Installer::class);
    }
}
