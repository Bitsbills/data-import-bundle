<?php

declare(strict_types=1);

namespace Catlyn\DataImportBundle\Installer;

use Doctrine\DBAL\Connection;

/**
 * Plain SQL so the installer and the migration share one definition. Every statement is idempotent.
 */
final class Schema
{
    public const TABLES = [
        'catlyn_data_import_queue',
        'catlyn_data_import_row',
        'catlyn_data_import_row_hash',
        'catlyn_data_import_asset_source',
        'catlyn_data_import_run',
        'catlyn_data_import_template',
    ];

    /** @return list<string> */
    public static function statements(): array
    {
        return [
            <<<'SQL'
CREATE TABLE IF NOT EXISTS catlyn_data_import_template (
    id INT UNSIGNED AUTO_INCREMENT NOT NULL,
    name VARCHAR(190) NOT NULL,
    group_name VARCHAR(190) NOT NULL DEFAULT '',
    description TEXT NULL,
    class_name VARCHAR(190) NOT NULL DEFAULT '',
    active TINYINT(1) NOT NULL DEFAULT 1,
    config MEDIUMTEXT NOT NULL,
    created_at INT UNSIGNED NOT NULL DEFAULT 0,
    updated_at INT UNSIGNED NOT NULL DEFAULT 0,
    updated_by INT UNSIGNED NULL,
    last_scheduled_at INT UNSIGNED NULL,
    PRIMARY KEY (id),
    UNIQUE KEY uniq_name (name)
) DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci ENGINE=InnoDB
SQL,
            <<<'SQL'
CREATE TABLE IF NOT EXISTS catlyn_data_import_run (
    id INT UNSIGNED AUTO_INCREMENT NOT NULL,
    template_id INT UNSIGNED NOT NULL,
    template_name VARCHAR(190) NOT NULL DEFAULT '',
    status VARCHAR(20) NOT NULL DEFAULT 'preparing',
    trigger_type VARCHAR(20) NOT NULL DEFAULT 'manual',
    dry_run TINYINT(1) NOT NULL DEFAULT 0,
    file_name VARCHAR(255) NOT NULL DEFAULT '',
    file_path VARCHAR(1000) NOT NULL DEFAULT '',
    row_limit INT UNSIGNED NULL,
    headers MEDIUMTEXT NULL,
    total INT UNSIGNED NOT NULL DEFAULT 0,
    processed INT UNSIGNED NOT NULL DEFAULT 0,
    created INT UNSIGNED NOT NULL DEFAULT 0,
    updated INT UNSIGNED NOT NULL DEFAULT 0,
    unchanged INT UNSIGNED NOT NULL DEFAULT 0,
    refused INT UNSIGNED NOT NULL DEFAULT 0,
    message TEXT NULL,
    user_id INT UNSIGNED NULL,
    started_at INT UNSIGNED NOT NULL DEFAULT 0,
    finished_at INT UNSIGNED NULL,
    PRIMARY KEY (id),
    KEY idx_template (template_id, id),
    KEY idx_status (status)
) DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci ENGINE=InnoDB
SQL,
            <<<'SQL'
CREATE TABLE IF NOT EXISTS catlyn_data_import_row (
    id INT UNSIGNED AUTO_INCREMENT NOT NULL,
    run_id INT UNSIGNED NOT NULL,
    row_number INT UNSIGNED NOT NULL,
    identifier VARCHAR(255) NOT NULL DEFAULT '',
    outcome VARCHAR(20) NOT NULL DEFAULT 'refused',
    object_id INT UNSIGNED NULL,
    message TEXT NULL,
    raw MEDIUMTEXT NULL,
    PRIMARY KEY (id),
    KEY idx_run (run_id, outcome, row_number)
) DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci ENGINE=InnoDB
SQL,
            <<<'SQL'
CREATE TABLE IF NOT EXISTS catlyn_data_import_queue (
    id BIGINT UNSIGNED AUTO_INCREMENT NOT NULL,
    run_id INT UNSIGNED NOT NULL,
    row_number INT UNSIGNED NOT NULL,
    data MEDIUMTEXT NOT NULL,
    claim VARCHAR(40) NULL,
    claimed_at INT UNSIGNED NULL,
    PRIMARY KEY (id),
    KEY idx_run_claim (run_id, claim, row_number)
) DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci ENGINE=InnoDB
SQL,
            <<<'SQL'
CREATE TABLE IF NOT EXISTS catlyn_data_import_row_hash (
    template_id INT UNSIGNED NOT NULL,
    identifier_hash CHAR(40) NOT NULL,
    row_hash CHAR(40) NOT NULL,
    object_id INT UNSIGNED NOT NULL,
    updated_at INT UNSIGNED NOT NULL DEFAULT 0,
    PRIMARY KEY (template_id, identifier_hash)
) DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci ENGINE=InnoDB
SQL,
            <<<'SQL'
CREATE TABLE IF NOT EXISTS catlyn_data_import_asset_source (
    url_hash CHAR(40) NOT NULL,
    url TEXT NOT NULL,
    asset_id INT UNSIGNED NOT NULL,
    created_at INT UNSIGNED NOT NULL DEFAULT 0,
    PRIMARY KEY (url_hash),
    KEY idx_asset (asset_id)
) DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci ENGINE=InnoDB
SQL,
        ];
    }

    public static function create(Connection $db): void
    {
        foreach (self::statements() as $sql) {
            $db->executeStatement($sql);
        }
    }

    public static function drop(Connection $db): void
    {
        foreach (self::TABLES as $table) {
            $db->executeStatement('DROP TABLE IF EXISTS '.$table);
        }
    }
}
