<?php

declare(strict_types=1);

namespace Catlyn\DataImportBundle\Migrations;

use Catlyn\DataImportBundle\Installer\Installer;
use Catlyn\DataImportBundle\Installer\Schema;
use Doctrine\DBAL\Schema\Schema as DbalSchema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261229000000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Catlyn Data Import: templates, runs, row log, queue and permissions';
    }

    public function up(DbalSchema $schema): void
    {
        Schema::create($this->connection);
        Installer::addPermissions($this->connection);
    }

    public function down(DbalSchema $schema): void
    {
        Schema::drop($this->connection);
    }

    public function isTransactional(): bool
    {
        return false;
    }
}
