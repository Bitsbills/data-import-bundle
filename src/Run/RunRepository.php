<?php

declare(strict_types=1);

namespace Catlyn\DataImportBundle\Run;

use Catlyn\DataImportBundle\Import\RowOutcome;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\ParameterType;

/**
 * The run log: one row per import in catlyn_data_import_run, the outcome of each row in catlyn_data_import_row,
 * the rows waiting to be imported in catlyn_data_import_queue.
 */
class RunRepository
{
    public function __construct(private readonly Connection $db)
    {
    }

    public function create(int $templateId, string $templateName, string $trigger, bool $dryRun, ?int $limit, ?int $userId): int
    {
        $this->db->insert('catlyn_data_import_run', [
            'template_id' => $templateId,
            'template_name' => $templateName,
            'status' => Run::PREPARING,
            'trigger_type' => $trigger,
            'dry_run' => $dryRun ? 1 : 0,
            'row_limit' => $limit,
            'user_id' => $userId,
            'started_at' => time(),
        ]);

        return (int) $this->db->lastInsertId();
    }

    public function get(int $id): ?Run
    {
        $row = $this->db->fetchAssociative('SELECT * FROM catlyn_data_import_run WHERE id = ?', [$id]);

        return $row ? Run::fromRow($row) : null;
    }

    /** @return list<Run> newest first */
    public function forTemplate(int $templateId, int $limit = 50): array
    {
        return array_map(Run::fromRow(...), $this->db->fetchAllAssociative(
            'SELECT * FROM catlyn_data_import_run WHERE template_id = ? ORDER BY id DESC LIMIT '.max(1, $limit),
            [$templateId],
        ));
    }

    /** @return array<int, Run> the last real (not dry) run of each template, by template id */
    public function lastRuns(): array
    {
        $rows = $this->db->fetchAllAssociative(
            'SELECT r.* FROM catlyn_data_import_run r JOIN (SELECT template_id, MAX(id) id FROM catlyn_data_import_run WHERE dry_run = 0 GROUP BY template_id) l ON l.id = r.id',
        );
        $out = [];
        foreach ($rows as $row) {
            $out[(int) $row['template_id']] = Run::fromRow($row);
        }

        return $out;
    }

    /** @param list<string> $headers */
    public function setFile(int $id, string $path, string $name): void
    {
        $this->db->update('catlyn_data_import_run', ['file_path' => $path, 'file_name' => mb_substr($name, 0, 255)], ['id' => $id]);
    }

    /** @param list<string> $headers */
    public function markRunning(int $id, int $total, array $headers): void
    {
        $this->db->update('catlyn_data_import_run', [
            'status' => Run::RUNNING,
            'total' => $total,
            'headers' => json_encode($headers, \JSON_UNESCAPED_UNICODE),
        ], ['id' => $id, 'status' => Run::PREPARING]);
    }

    /** @param array<string, int> $counts created, updated, unchanged, refused */
    public function addCounts(int $id, array $counts, int $processed): void
    {
        $this->db->executeStatement(
            'UPDATE catlyn_data_import_run SET processed = processed + ?, created = created + ?, updated = updated + ?, unchanged = unchanged + ?, refused = refused + ? WHERE id = ?',
            [$processed, $counts[RowOutcome::CREATED] ?? 0, $counts[RowOutcome::UPDATED] ?? 0, ($counts[RowOutcome::UNCHANGED] ?? 0) + ($counts[RowOutcome::SKIPPED] ?? 0), $counts[RowOutcome::REFUSED] ?? 0, $id],
        );
    }

    /** Ends a run once. @return bool whether this call ended it */
    public function finish(int $id, string $status, ?string $message = null): bool
    {
        return $this->db->executeStatement(
            'UPDATE catlyn_data_import_run SET status = ?, finished_at = ?, message = COALESCE(?, message) WHERE id = ? AND status IN (?, ?)',
            [$status, time(), $message, $id, Run::PREPARING, Run::RUNNING],
        ) > 0;
    }

    public function logRow(int $runId, RowOutcome $outcome, array $raw): void
    {
        $message = $outcome->message;
        if ($message === '' && $outcome->changes !== []) {
            $message = json_encode($outcome->changes, \JSON_UNESCAPED_UNICODE | \JSON_UNESCAPED_SLASHES) ?: '';
        }
        $this->db->insert('catlyn_data_import_row', [
            'run_id' => $runId,
            'row_number' => $outcome->rowNumber,
            'identifier' => mb_substr($outcome->identifier, 0, 255),
            'outcome' => $outcome->action,
            'object_id' => $outcome->objectId,
            'message' => $message,
            'raw' => json_encode($raw, \JSON_UNESCAPED_UNICODE | \JSON_UNESCAPED_SLASHES | \JSON_PARTIAL_OUTPUT_ON_ERROR),
        ]);
    }

    public function logWarning(int $runId, string $identifier, ?int $objectId, string $message): void
    {
        $this->db->insert('catlyn_data_import_row', [
            'run_id' => $runId,
            'row_number' => 0,
            'identifier' => mb_substr($identifier, 0, 255),
            'outcome' => 'warning',
            'object_id' => $objectId,
            'message' => $message,
        ]);
    }

    /**
     * @param list<string> $outcomes empty: all
     *
     * @return list<array<string, mixed>>
     */
    public function rows(int $runId, array $outcomes = [], int $limit = 500, int $offset = 0): array
    {
        $sql = 'SELECT row_number, identifier, outcome, object_id, message, raw FROM catlyn_data_import_row WHERE run_id = ?';
        $params = [$runId];
        $types = [ParameterType::INTEGER];
        if ($outcomes !== []) {
            $sql .= ' AND outcome IN ('.implode(',', array_fill(0, \count($outcomes), '?')).')';
            foreach ($outcomes as $o) {
                $params[] = $o;
                $types[] = ParameterType::STRING;
            }
        }
        $sql .= ' ORDER BY row_number, id LIMIT '.max(1, $limit).' OFFSET '.max(0, $offset);

        return array_map(static function (array $r) {
            $r['row_number'] = (int) $r['row_number'];
            $r['object_id'] = $r['object_id'] !== null ? (int) $r['object_id'] : null;
            $r['raw'] = json_decode((string) $r['raw'], true);

            return $r;
        }, $this->db->fetchAllAssociative($sql, $params, $types));
    }

    public function delete(int $runId): void
    {
        $this->db->delete('catlyn_data_import_queue', ['run_id' => $runId]);
        $this->db->delete('catlyn_data_import_row', ['run_id' => $runId]);
        $this->db->delete('catlyn_data_import_run', ['id' => $runId]);
    }

    /** @return list<int> ids of runs of a template beyond the newest $keep */
    public function oldRunIds(int $templateId, int $keep): array
    {
        return array_map('intval', $this->db->fetchFirstColumn(
            'SELECT id FROM catlyn_data_import_run WHERE template_id = ? ORDER BY id DESC LIMIT 1000000 OFFSET '.max(0, $keep),
            [$templateId],
        ));
    }

    /** @return list<int> */
    public function runIdsOfDeletedTemplates(): array
    {
        return array_map('intval', $this->db->fetchFirstColumn(
            'SELECT r.id FROM catlyn_data_import_run r LEFT JOIN catlyn_data_import_template t ON t.id = r.template_id WHERE t.id IS NULL',
        ));
    }

    /** @return list<int> template ids that have runs */
    public function templateIdsWithRuns(): array
    {
        return array_map('intval', $this->db->fetchFirstColumn('SELECT DISTINCT template_id FROM catlyn_data_import_run'));
    }

    /** @return list<Run> runs that are still preparing or running */
    public function active(): array
    {
        return array_map(Run::fromRow(...), $this->db->fetchAllAssociative(
            'SELECT * FROM catlyn_data_import_run WHERE status IN (?, ?) ORDER BY id',
            [Run::PREPARING, Run::RUNNING],
        ));
    }
}
