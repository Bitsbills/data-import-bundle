<?php

declare(strict_types=1);

namespace Catlyn\DataImportBundle\Run;

use Doctrine\DBAL\Connection;

/**
 * Rows of a run waiting to be imported. Workers claim a batch atomically (UPDATE ... LIMIT), so several workers can
 * import one run in parallel without importing a row twice. Claims older than an hour (a worker died) are released.
 */
class RowQueue
{
    public const STALE_AFTER = 3600;

    public function __construct(private readonly Connection $db)
    {
    }

    /** @param list<array{0: int, 1: list<mixed>}> $rows row number, values */
    public function push(int $runId, array $rows): void
    {
        if ($rows === []) {
            return;
        }
        $placeholders = [];
        $params = [];
        foreach ($rows as [$number, $values]) {
            $placeholders[] = '(?, ?, ?)';
            array_push($params, $runId, $number, json_encode($values, \JSON_UNESCAPED_UNICODE | \JSON_UNESCAPED_SLASHES | \JSON_PARTIAL_OUTPUT_ON_ERROR | \JSON_PRESERVE_ZERO_FRACTION));
        }
        $this->db->executeStatement('INSERT INTO catlyn_data_import_queue (run_id, row_number, data) VALUES '.implode(',', $placeholders), $params);
    }

    /** @return list<array{0: int, 1: list<mixed>, 2: int}> row number, values, queue id; in file order */
    public function claim(int $runId, int $size): array
    {
        $this->db->executeStatement(
            'UPDATE catlyn_data_import_queue SET claim = NULL, claimed_at = NULL WHERE run_id = ? AND claim IS NOT NULL AND claimed_at < ?',
            [$runId, time() - self::STALE_AFTER],
        );
        $claim = bin2hex(random_bytes(16));
        $this->db->executeStatement(
            'UPDATE catlyn_data_import_queue SET claim = ?, claimed_at = ? WHERE run_id = ? AND claim IS NULL ORDER BY row_number LIMIT '.max(1, $size),
            [$claim, time(), $runId],
        );
        $rows = $this->db->fetchAllAssociative('SELECT id, row_number, data FROM catlyn_data_import_queue WHERE claim = ? ORDER BY row_number', [$claim]);

        return array_map(static fn ($r) => [(int) $r['row_number'], (array) json_decode((string) $r['data'], true), (int) $r['id']], $rows);
    }

    /** @param list<int> $ids */
    public function remove(array $ids): void
    {
        if ($ids !== []) {
            $this->db->executeStatement('DELETE FROM catlyn_data_import_queue WHERE id IN ('.implode(',', array_map('intval', $ids)).')');
        }
    }

    public function remaining(int $runId): int
    {
        return (int) $this->db->fetchOne('SELECT COUNT(*) FROM catlyn_data_import_queue WHERE run_id = ?', [$runId]);
    }

    public function unclaimed(int $runId): int
    {
        return (int) $this->db->fetchOne('SELECT COUNT(*) FROM catlyn_data_import_queue WHERE run_id = ? AND claim IS NULL', [$runId]);
    }

    public function clear(int $runId): void
    {
        $this->db->delete('catlyn_data_import_queue', ['run_id' => $runId]);
    }
}
