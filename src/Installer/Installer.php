<?php

declare(strict_types=1);

namespace Catlyn\DataImportBundle\Installer;

use Catlyn\DataImportBundle\Migrations\Version20261229000000;
use Catlyn\DataImportBundle\Security\AccessGuard;
use Catlyn\Extension\Bundle\Installer\SettingsStoreAwareInstaller;
use Doctrine\DBAL\Connection;
use Symfony\Component\HttpKernel\Bundle\BundleInterface;

final class Installer extends SettingsStoreAwareInstaller
{
    public const PERMISSIONS = [
        AccessGuard::PERMISSION_MANAGE => 'Data Import: manage templates',
        AccessGuard::PERMISSION_RUN => 'Data Import: run imports',
    ];

    public function __construct(BundleInterface $bundle, private readonly Connection $db)
    {
        parent::__construct($bundle);
    }

    public function getLastMigrationVersionClassName(): ?string
    {
        return Version20261229000000::class;
    }

    public function install(): void
    {
        Schema::create($this->db);
        self::addPermissions($this->db);
        parent::install();
    }

    public function uninstall(): void
    {
        Schema::drop($this->db);
        $this->db->executeStatement(
            'DELETE FROM users_permission_definitions WHERE `key` IN (?, ?)',
            array_keys(self::PERMISSIONS),
        );
        parent::uninstall();
    }

    public function needsReloadAfterInstall(): bool
    {
        return true;
    }

    public static function addPermissions(Connection $db): void
    {
        foreach (array_keys(self::PERMISSIONS) as $key) {
            $db->executeStatement(
                'INSERT IGNORE INTO users_permission_definitions (`key`, `category`) VALUES (?, ?)',
                [$key, 'Catlyn Data Import'],
            );
        }
    }
}
