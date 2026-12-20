<?php

/**
 * Request-scoped recorder for the debug bar profile.
 *
 * SPDX-FileCopyrightText: 2026 Empiricompany <https://empiricompany.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package MM_DebugBar
 */

declare(strict_types=1);

class MM_DebugBar_Model_Recorder
{
    private static ?self $_instance = null;

    private bool $_active = false;

    private bool $_finalized = false;

    private bool $_finalizing = false;

    private bool $_shutdownRegistered = false;

    private string $_id = '';

    private float $_startedAt = 0.0;

    private int $_sequence = 0;

    private ?MM_DebugBar_Model_Bounds $_bounds = null;

    private ?Mage_Core_Model_Layout $_layout = null;

    /** @var list<array<string, mixed>> */
    private array $_queries = [];

    private int $_queriesOmitted = 0;

    /** @var list<array<string, mixed>> */
    private array $_cacheOps = [];

    private int $_cacheOmitted = 0;

    /** @var list<array<string, mixed>> */
    private array $_blockStack = [];

    /** @var list<array<string, mixed>> */
    private array $_blocks = [];

    private int $_blocksOmitted = 0;

    /** @var list<array<string, mixed>> */
    private array $_logs = [];

    private int $_logsOmitted = 0;

    /** @var list<array<string, mixed>> */
    private array $_exceptions = [];

    private int $_exceptionsOmitted = 0;

    /** @var array<int, true> */
    private array $_seenExceptions = [];

    /** @var list<array<string, mixed>> */
    private array $_emails = [];

    private int $_emailsOmitted = 0;

    /** @var array<string, array<string, mixed>> */
    private array $_models = [];

    /** @var list<array<string, mixed>> */
    private array $_collections = [];

    /** @var array<int, array<string, mixed>> */
    private array $_collectionStarts = [];

    private int $_modelsOmitted = 0;

    private int $_collectionsOmitted = 0;

    /** @var array<int, array{body: string, truncated: bool}> */
    private array $_emailBodies = [];

    public static function getInstance(): self
    {
        return self::$_instance ??= new self();
    }

    public static function isActive(): bool
    {
        return self::$_instance !== null && self::$_instance->isRecording();
    }

    public function isRecording(): bool
    {
        return $this->_active && !$this->_finalized && !$this->_finalizing;
    }

    public function start(): void
    {
        if ($this->_active && !$this->_finalized) {
            return;
        }

        $helper = Mage::helper('debugbar');
        if (!$helper->isCaptureActive()) {
            return;
        }

        $this->_id = $helper->generateProfileId();
        $this->_startedAt = microtime(true);
        $this->_sequence = 0;
        $this->_bounds = new MM_DebugBar_Model_Bounds($helper);
        $this->_layout = null;
        $this->_queries = [];
        $this->_queriesOmitted = 0;
        $this->_cacheOps = [];
        $this->_cacheOmitted = 0;
        $this->_blockStack = [];
        $this->_blocks = [];
        $this->_blocksOmitted = 0;
        $this->_logs = [];
        $this->_logsOmitted = 0;
        $this->_exceptions = [];
        $this->_exceptionsOmitted = 0;
        $this->_seenExceptions = [];
        $this->_emails = [];
        $this->_emailsOmitted = 0;
        $this->_emailBodies = [];
        $this->_models = [];
        $this->_collections = [];
        $this->_collectionStarts = [];
        $this->_modelsOmitted = 0;
        $this->_collectionsOmitted = 0;
        $this->_finalized = false;
        $this->_finalizing = false;
        $this->_active = true;

        try {
            \Maho\Profiler::enable();
        } catch (\Throwable) {
        }

        if (!$this->_shutdownRegistered) {
            $this->_shutdownRegistered = true;
            register_shutdown_function([$this, 'persistOnShutdown']);
        }
    }

    public function getId(): string
    {
        return $this->_id;
    }

    public function getStartedAt(): float
    {
        return $this->_startedAt;
    }

    public function getBounds(): ?MM_DebugBar_Model_Bounds
    {
        return $this->_bounds;
    }

    public function setLayout(?Mage_Core_Model_Layout $layout): void
    {
        $this->_layout = $layout;
    }

    public function getLayout(): ?Mage_Core_Model_Layout
    {
        return $this->_layout;
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function getQueries(): array
    {
        return $this->_queries;
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function getCacheOps(): array
    {
        return $this->_cacheOps;
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function getBlocks(): array
    {
        return $this->_blocks;
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function getLogs(): array
    {
        return $this->_logs;
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function getExceptions(): array
    {
        return $this->_exceptions;
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function getEmails(): array
    {
        return $this->_emails;
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function getModels(): array
    {
        return array_values($this->_models);
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function getCollections(): array
    {
        $out = $this->_collections;
        foreach ($this->_collectionStarts as $pending) {
            $out[] = [
                'class' => (string) $pending['class'],
                'type' => (string) $pending['type'],
                'rows' => null,
                'duration_ms' => null,
                'start_ms' => (float) $pending['start_ms'],
                'query' => '',
                'callsite' => $pending['callsite'],
                'incomplete' => true,
            ];
        }
        return $out;
    }

    public function recordModel(string $operation, Mage_Core_Model_Abstract $model): void
    {
        if (!$this->isRecording()) {
            return;
        }
        $class = $model::class;
        if (!isset($this->_models[$class])) {
            if (count($this->_models) >= Mage::helper('debugbar')->getMaxItems()) {
                $this->_modelsOmitted++;
                return;
            }
            $resource = '';
            try {
                $resource = (string) $model->getResourceName();
            } catch (\Throwable) {
            }
            $this->_models[$class] = [
                'class' => $class,
                'resource' => $resource,
                'loads' => 0,
                'saves' => 0,
                'deletes' => 0,
            ];
        }
        $key = $operation === 'save' ? 'saves' : ($operation === 'delete' ? 'deletes' : 'loads');
        $this->_models[$class][$key]++;
    }

    public function startCollection(object $collection, string $type): void
    {
        if (!$this->isRecording() || count($this->_collectionStarts) >= Mage::helper('debugbar')->getMaxItems()) {
            return;
        }
        $this->_collectionStarts[spl_object_id($collection)] = [
            'class' => $collection::class,
            'type' => $type,
            'started_at' => microtime(true),
            'start_ms' => round((microtime(true) - $this->_startedAt) * 1000, 3),
            'callsite' => MM_DebugBar_Model_CallSite::capture(3),
        ];
    }

    public function endCollection(object $collection): void
    {
        $id = spl_object_id($collection);
        if (!isset($this->_collectionStarts[$id])) {
            return;
        }
        $entry = $this->_collectionStarts[$id];
        unset($this->_collectionStarts[$id]);
        if (count($this->_collections) >= Mage::helper('debugbar')->getMaxItems()) {
            $this->_collectionsOmitted++;
            return;
        }
        $rows = null;
        try {
            $rows = $collection instanceof \Countable ? count($collection) : null;
        } catch (\Throwable) {
        }
        $query = '';
        try {
            if (method_exists($collection, 'getSelectSql')) {
                $query = (string) $collection->getSelectSql(true);
            } elseif (method_exists($collection, 'getSelect')) {
                $query = (string) $collection->getSelect();
            }
        } catch (\Throwable) {
        }
        $this->_collections[] = [
            'class' => (string) $entry['class'],
            'type' => (string) $entry['type'],
            'rows' => $rows,
            'duration_ms' => round((microtime(true) - (float) $entry['started_at']) * 1000, 3),
            'start_ms' => (float) $entry['start_ms'],
            'query' => $query,
            'callsite' => $entry['callsite'],
            'incomplete' => false,
        ];
    }

    public function setEmailBody(int $templateObjectId, string $body): void
    {
        if (!$this->isRecording() || $body === '') {
            return;
        }
        $helper = Mage::helper('debugbar');
        $bounds = $this->_bounds ?? ($this->_bounds = new MM_DebugBar_Model_Bounds($helper));
        $clean = $bounds->cleanText($body);
        $max = $helper->getMaxBodyBytes();
        $this->_emailBodies[$templateObjectId] = [
            'body' => strlen($clean) > $max ? substr($clean, 0, $max) . '...[truncated]' : $clean,
            'truncated' => strlen($clean) > $max,
        ];
    }

    /**
     * @return array{body: string, truncated: bool}
     */
    public function takeEmailBody(int $templateObjectId): array
    {
        $body = $this->_emailBodies[$templateObjectId] ?? ['body' => '', 'truncated' => false];
        unset($this->_emailBodies[$templateObjectId]);
        return $body;
    }

    /**
     * @return array{models: int, collections: int, queries: int, cache: int, blocks: int, logs: int, exceptions: int, emails: int}
     */
    public function getOmitted(): array
    {
        return [
            'models' => $this->_modelsOmitted,
            'collections' => $this->_collectionsOmitted,
            'queries' => $this->_queriesOmitted,
            'cache' => $this->_cacheOmitted,
            'blocks' => $this->_blocksOmitted,
            'logs' => $this->_logsOmitted,
            'exceptions' => $this->_exceptionsOmitted,
            'emails' => $this->_emailsOmitted,
        ];
    }

    public function recordQuery(
        string $driver,
        string $sql,
        array $bindings,
        float $startedAt,
        float $durationMs,
        ?int $rowCount,
        ?string $error,
        array $callsite,
    ): void {
        if (!$this->isRecording()) {
            return;
        }

        $helper = Mage::helper('debugbar');
        if (count($this->_queries) >= $helper->getMaxItems()) {
            $this->_queriesOmitted++;
            return;
        }

        $bounds = $this->_bounds ?? ($this->_bounds = new MM_DebugBar_Model_Bounds($helper));

        $this->_queries[] = [
            'seq' => ++$this->_sequence,
            'driver' => $driver,
            'sql' => $bounds->sql($sql),
            'bindings' => $bounds->sanitizeValue($bindings, 0, 50),
            'started_at' => $startedAt,
            'start_ms' => round(($startedAt - $this->_startedAt) * 1000, 3),
            'duration_ms' => round(max(0.0, $durationMs), 3),
            'row_count' => $rowCount,
            'error' => $error !== null ? $bounds->message($error) : null,
            'callsite' => $callsite,
        ];
    }

    public function recordCache(
        string $operation,
        string $key,
        array $tags,
        ?int $lifetime,
        float $startedAt,
        float $durationMs,
        ?bool $hit,
        ?string $error,
        array $callsite,
        bool $lifetimeInherited = false,
    ): void {
        if (!$this->isRecording()) {
            return;
        }

        $helper = Mage::helper('debugbar');
        if (count($this->_cacheOps) >= $helper->getMaxItems()) {
            $this->_cacheOmitted++;
            return;
        }

        $bounds = $this->_bounds ?? ($this->_bounds = new MM_DebugBar_Model_Bounds($helper));
        $cleanTags = [];
        foreach (array_slice($tags, 0, 20) as $tag) {
            $cleanTags[] = $bounds->truncate((string) $tag);
        }

        $this->_cacheOps[] = [
            'seq' => ++$this->_sequence,
            'operation' => $operation,
            'key' => $bounds->truncate($key),
            'tags' => $cleanTags,
            'lifetime' => $lifetime,
            'lifetime_inherited' => $lifetimeInherited,
            'start_ms' => round(($startedAt - $this->_startedAt) * 1000, 3),
            'duration_ms' => round(max(0.0, $durationMs), 3),
            'hit' => $hit,
            'error' => $error !== null ? $bounds->message($error) : null,
            'callsite' => $callsite,
        ];
    }

    public function startBlock(Mage_Core_Block_Abstract $block): void
    {
        if (!$this->isRecording()) {
            return;
        }

        $template = $block instanceof Mage_Core_Block_Template ? $block->getTemplate() : (string) $block->getData('template');
        $this->_blockStack[] = [
            'object_id' => spl_object_id($block),
            'name' => (string) $block->getNameInLayout(),
            'class' => $block::class,
            'template' => $template,
            'start' => microtime(true),
            'depth' => count($this->_blockStack),
        ];
    }

    public function endBlock(Mage_Core_Block_Abstract $block): void
    {
        if (!$this->isRecording()) {
            return;
        }

        $objectId = spl_object_id($block);
        $index = null;
        for ($i = count($this->_blockStack) - 1; $i >= 0; $i--) {
            if ($this->_blockStack[$i]['object_id'] === $objectId) {
                $index = $i;
                break;
            }
        }

        if ($index === null) {
            return;
        }

        $entry = $this->_blockStack[$index];
        array_splice($this->_blockStack, $index);
        $durationMs = (microtime(true) - (float) $entry['start']) * 1000;

        $maxItems = Mage::helper('debugbar')->getMaxItems();
        if (count($this->_blocks) >= $maxItems) {
            $this->_blocksOmitted++;
            return;
        }

        $this->_blocks[] = [
            'seq' => ++$this->_sequence,
            'name' => (string) $entry['name'],
            'class' => (string) $entry['class'],
            'template' => (string) $entry['template'],
            'depth' => (int) $entry['depth'],
            'start_ms' => round(((float) $entry['start'] - $this->_startedAt) * 1000, 3),
            'duration_ms' => round(max(0.0, $durationMs), 3),
        ];
    }

    public function recordLog(
        string $levelName,
        int $levelValue,
        string $file,
        string $message,
        array $callsite,
        float $startedAt,
    ): void {
        if (!$this->isRecording()) {
            return;
        }

        $helper = Mage::helper('debugbar');
        if (count($this->_logs) >= $helper->getMaxItems()) {
            $this->_logsOmitted++;
            return;
        }

        $bounds = $this->_bounds ?? ($this->_bounds = new MM_DebugBar_Model_Bounds($helper));

        $this->_logs[] = [
            'seq' => ++$this->_sequence,
            'level' => $levelName,
            'level_value' => $levelValue,
            'file' => $bounds->truncate($file),
            'message' => $bounds->message($message),
            'callsite' => $callsite,
            'start_ms' => round(($startedAt - $this->_startedAt) * 1000, 3),
        ];
    }

    public function recordException(\Throwable $exception): void
    {
        if (!$this->isRecording()) {
            return;
        }

        $objectId = spl_object_id($exception);
        if (isset($this->_seenExceptions[$objectId])) {
            return;
        }
        $this->_seenExceptions[$objectId] = true;

        $helper = Mage::helper('debugbar');
        if (count($this->_exceptions) >= $helper->getMaxItems()) {
            $this->_exceptionsOmitted++;
            return;
        }

        $bounds = $this->_bounds ?? ($this->_bounds = new MM_DebugBar_Model_Bounds($helper));
        $trace = [];
        foreach (array_slice($exception->getTrace(), 0, 20) as $frame) {
            $file = isset($frame['file']) && is_string($frame['file'])
                ? MM_DebugBar_Model_CallSite::relativePath($frame['file'])
                : '';
            $function = (string) ($frame['function'] ?? '');
            if (isset($frame['class']) && $frame['class'] !== '') {
                $function = $frame['class'] . '::' . $function;
            }
            $trace[] = [
                'file' => $bounds->truncate($file),
                'line' => (int) ($frame['line'] ?? 0),
                'function' => $bounds->truncate($function),
            ];
            if (count($trace) >= 12) {
                break;
            }
        }

        $this->_exceptions[] = [
            'class' => $exception::class,
            'message' => $bounds->message($exception->getMessage()),
            'file' => $bounds->truncate(MM_DebugBar_Model_CallSite::relativePath($exception->getFile())),
            'line' => $exception->getLine(),
            'trace' => $trace,
        ];
    }

    public function recordEmail(array $email): void
    {
        if (!$this->isRecording()) {
            return;
        }

        $helper = Mage::helper('debugbar');
        if (count($this->_emails) >= $helper->getMaxItems()) {
            $this->_emailsOmitted++;
            return;
        }

        $this->_emails[] = $email;
    }

    public function finalize(?Mage_Core_Controller_Response_Http $response = null, bool $persist = true): ?string
    {
        if (!$this->_active || $this->_finalized || $this->_finalizing) {
            return null;
        }

        $this->_finalizing = true;
        $profile = null;
        try {
            $profile = (new MM_DebugBar_Model_Profile())->build($this, $response);
        } catch (\Throwable $e) {
            try {
                Mage::logException($e);
            } catch (\Throwable) {
            }
        }

        if ($persist && $profile !== null) {
            try {
                (new MM_DebugBar_Model_Storage())->save($this->_id, $profile);
            } catch (\Throwable $e) {
                try {
                    Mage::logException($e);
                } catch (\Throwable) {
                }
            }
        }

        $this->_finalizing = false;
        $this->_active = false;
        $this->_finalized = true;

        return $this->_id;
    }

    public function persistOnShutdown(): void
    {
        if (!$this->_active || $this->_finalized || $this->_finalizing) {
            return;
        }

        $this->finalize(null, true);
    }
}
