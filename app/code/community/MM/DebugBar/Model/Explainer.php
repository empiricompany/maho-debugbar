<?php

/**
 * Runs an explicit read-only EXPLAIN for one retained SQL query.
 *
 * SPDX-FileCopyrightText: 2026 Empiricompany <https://empiricompany.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package MM_DebugBar
 */

declare(strict_types=1);

class MM_DebugBar_Model_Explainer
{
    private const array DRIVERS = ['mysql', 'pgsql', 'sqlite'];

    private const array MUTATING_KEYWORDS = [
        'INSERT',
        'UPDATE',
        'DELETE',
        'REPLACE',
        'MERGE',
        'DROP',
        'ALTER',
        'CREATE',
        'TRUNCATE',
        'GRANT',
        'REVOKE',
        'CALL',
        'EXECUTE',
        'LOCK',
        'UNLOCK',
        'SET',
        'HANDLER',
        'LOAD',
    ];

    private const array INCOMPLETE_MARKERS = [
        '...[truncated]',
        '[binary:',
        '__omitted__',
    ];

    /**
     * @param array<string, mixed> $profile
     * @return array<string, mixed>
     */
    public function explain(array $profile, int $sequence): array
    {
        [$sql, $bindings, $driver, $connection] = $this->resolve($profile, $sequence);
        $explainSql = match ($driver) {
            'mysql' => 'EXPLAIN ' . $sql,
            'pgsql' => 'EXPLAIN (FORMAT JSON) ' . $sql,
            'sqlite' => 'EXPLAIN QUERY PLAN ' . $sql,
            default => throw new \RuntimeException('EXPLAIN is not supported for this database driver.'),
        };

        $startedAt = microtime(true);
        $rows = $connection->fetchAll($explainSql, $bindings);
        $durationMs = (microtime(true) - $startedAt) * 1000;

        $totalRows = count($rows);
        $rows = array_slice($rows, 0, 200);
        $columns = [];
        if (isset($rows[0]) && is_array($rows[0])) {
            $columns = array_map('strval', array_keys($rows[0]));
        }

        return [
            'driver' => $driver,
            'sql' => $sql,
            'columns' => $columns,
            'rows' => $rows,
            'total_rows' => $totalRows,
            'omitted' => max(0, $totalRows - count($rows)),
            'duration_ms' => round($durationMs, 3),
            'note' => 'Requested now on the read connection. The plan is not stored in the profile or available through MCP.',
        ];
    }

    /**
     * @param array<string, mixed> $profile
     * @return array<string, mixed>
     */
    public function runQuery(array $profile, int $sequence, int $limit = 100): array
    {
        [$sql, $bindings, $driver, $connection] = $this->resolve($profile, $sequence);
        $limit = max(1, min(500, $limit));
        $startedAt = microtime(true);
        $statement = $connection->query($sql, $bindings);
        $rows = [];
        $truncated = false;
        $columns = [];
        try {
            while (count($rows) < $limit) {
                $row = $statement->fetch(\Maho\Db\Statement\StatementInterface::FETCH_ASSOC);
                if ($row === false) {
                    break;
                }
                if ($columns === []) {
                    $columns = array_map('strval', array_keys($row));
                }
                $rows[] = $row;
            }
            if (count($rows) === $limit) {
                $truncated = $statement->fetch(\Maho\Db\Statement\StatementInterface::FETCH_ASSOC) !== false;
            }
        } finally {
            try {
                $statement->closeCursor();
            } catch (\Throwable) {
            }
        }
        $durationMs = (microtime(true) - $startedAt) * 1000;

        return [
            'driver' => $driver,
            'sql' => $sql,
            'columns' => $columns,
            'rows' => $rows,
            'limit' => $limit,
            'truncated' => $truncated,
            'duration_ms' => round($durationMs, 3),
            'note' => 'Requested now on the read connection. Showing up to ' . $limit
                . ' rows; the result is not stored in the profile or available through MCP.',
        ];
    }

    /**
     * @param array<string, mixed> $profile
     * @return array{0: string, 1: array<mixed>, 2: string, 3: \Maho\Db\Adapter\AdapterInterface}
     */
    private function resolve(array $profile, int $sequence): array
    {

        $queries = is_array($profile['queries'] ?? null) ? $profile['queries'] : [];
        $items = is_array($queries['items'] ?? null) ? $queries['items'] : [];
        $item = null;
        foreach ($items as $candidate) {
            if (is_array($candidate) && (int) ($candidate['seq'] ?? 0) === $sequence) {
                $item = $candidate;
                break;
            }
        }
        if ($item === null) {
            throw new \InvalidArgumentException('Query not found in the retained profile.');
        }

        $sql = trim((string) ($item['sql'] ?? ''));
        if ($sql === '' || $this->containsIncompleteMarker($sql)) {
            throw new \RuntimeException('The retained SQL is incomplete and cannot be executed.');
        }
        if (!$this->isReadOnlySql($sql)) {
            throw new \InvalidArgumentException(
                'Only a single read-only SELECT or WITH query without locking clauses can be executed.',
            );
        }

        $bindings = is_array($item['bindings'] ?? null) ? $item['bindings'] : [];
        if ($this->hasIncompleteValue($bindings)) {
            throw new \RuntimeException(
                'The retained bindings are incomplete (truncated or omitted), so the query cannot run safely.',
            );
        }

        $driver = strtolower((string) ($item['driver'] ?? ''));
        if (!in_array($driver, self::DRIVERS, true)) {
            throw new \RuntimeException('Query execution is not supported for this database driver.');
        }

        $connection = Mage::getSingleton('core/resource')->getConnection('core_read');
        if ($connection === false || $connection === null) {
            throw new \RuntimeException('The read database connection is not available.');
        }

        return [$sql, $bindings, $driver, $connection];
    }

    public function isReadOnlySql(string $sql): bool
    {
        $sql = trim($sql);
        if ($sql === '') {
            return false;
        }

        while (true) {
            if (preg_match('/^--[^\n]*\n?/', $sql, $match) === 1) {
                $sql = ltrim(substr($sql, strlen($match[0])));
                continue;
            }
            if (preg_match('/^\/\*[\s\S]*?\*\//', $sql, $match) === 1) {
                $sql = ltrim(substr($sql, strlen($match[0])));
                continue;
            }
            break;
        }

        $sql = rtrim($sql, "; \t\n\r\0\x0B");
        if ($sql === '' || str_contains($sql, ';')) {
            return false;
        }
        if (preg_match('/^(SELECT|WITH)\b/i', $sql) !== 1) {
            return false;
        }

        $stripped = preg_replace("/'(?:[^'\\\\]|\\\\.|'')*'/s", "''", $sql);
        if (!is_string($stripped)) {
            return false;
        }
        $stripped = preg_replace('/"(?:[^"\\\\]|\\\\.|"")*"/s', '""', $stripped);
        $stripped = is_string($stripped) ? preg_replace('/`[^`]*`/', '``', $stripped) : null;
        $stripped = is_string($stripped) ? preg_replace('/--[^\n]*/', ' ', $stripped) : null;
        $stripped = is_string($stripped) ? preg_replace('/\/\*[\s\S]*?\*\//', ' ', $stripped) : null;
        if (!is_string($stripped)) {
            return false;
        }

        foreach (self::MUTATING_KEYWORDS as $keyword) {
            if (preg_match('/\b' . $keyword . '\b/i', $stripped) === 1) {
                return false;
            }
        }
        if (preg_match('/\bFOR\s+(UPDATE|SHARE|NO\s+KEY\s+UPDATE|KEY\s+SHARE)\b/i', $stripped) === 1) {
            return false;
        }
        if (preg_match('/\bINTO\s+(OUTFILE|DUMPFILE)\b/i', $stripped) === 1) {
            return false;
        }

        return true;
    }

    private function containsIncompleteMarker(string $value): bool
    {
        foreach (self::INCOMPLETE_MARKERS as $marker) {
            if (str_contains($value, $marker)) {
                return true;
            }
        }

        return false;
    }

    private function hasIncompleteValue(mixed $value, int $depth = 0): bool
    {
        if ($depth > 8) {
            return true;
        }
        if (is_array($value)) {
            if (array_key_exists('__omitted__', $value)) {
                return true;
            }
            foreach ($value as $item) {
                if ($this->hasIncompleteValue($item, $depth + 1)) {
                    return true;
                }
            }
            return false;
        }
        if (is_string($value)) {
            return $this->containsIncompleteMarker($value);
        }

        return false;
    }
}
