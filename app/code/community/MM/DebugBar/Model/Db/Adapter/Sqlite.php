<?php

/**
 * SQLite adapter subclass that records query timing and errors when the debug bar is active.
 *
 * SPDX-FileCopyrightText: 2026 Empiricompany <https://empiricompany.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package MM_DebugBar
 */

declare(strict_types=1);

class MM_DebugBar_Model_Db_Adapter_Sqlite extends \Maho\Db\Adapter\Pdo\Sqlite
{
    private ?string $_debugBarSql = null;

    /** @var array<mixed> */
    private array $_debugBarBind = [];

    #[\Override]
    protected function _prepareQuery(\Maho\Db\Select|string &$sql, array|float|int|string &$bind = []): static
    {
        $result = parent::_prepareQuery($sql, $bind);
        if (MM_DebugBar_Model_Recorder::isActive()) {
            $this->_debugBarSql = is_string($sql) ? $sql : (string) $sql;
            $this->_debugBarBind = is_array($bind) ? $bind : [$bind];
        }

        return $result;
    }

    #[\Override]
    public function query(string|\Maho\Db\Select $sql, array|int|string|float $bind = []): \Maho\Db\Statement\Pdo\Sqlite
    {
        if (!MM_DebugBar_Model_Recorder::isActive()) {
            return parent::query($sql, $bind);
        }

        $startedAt = microtime(true);
        $callsite = MM_DebugBar_Model_CallSite::capture();
        $this->_debugBarSql = null;
        $this->_debugBarBind = [];

        try {
            $result = parent::query($sql, $bind);
            $this->recordDebugBarQuery(
                $startedAt,
                $this->_debugBarSql ?? (is_string($sql) ? $sql : ''),
                $this->_debugBarBind,
                $result->rowCount(),
                null,
                $callsite,
            );
            return $result;
        } catch (\Throwable $e) {
            $this->recordDebugBarQuery(
                $startedAt,
                $this->_debugBarSql ?? (is_string($sql) ? $sql : ''),
                $this->_debugBarBind,
                null,
                $e::class . ': ' . $e->getMessage(),
                $callsite,
            );
            throw $e;
        }
    }

    /**
     * @param array<mixed> $bindings
     * @param list<array<string, mixed>> $callsite
     */
    private function recordDebugBarQuery(
        float $startedAt,
        string $sql,
        array $bindings,
        ?int $rowCount,
        ?string $error,
        array $callsite,
    ): void {
        MM_DebugBar_Model_Recorder::getInstance()->recordQuery(
            'sqlite',
            $sql,
            $bindings,
            $startedAt,
            (microtime(true) - $startedAt) * 1000,
            $rowCount,
            $error,
            $callsite,
        );
    }
}
