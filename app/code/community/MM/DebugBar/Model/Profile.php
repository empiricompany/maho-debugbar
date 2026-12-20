<?php

/**
 * Builds the persisted debug bar profile from recorded request data.
 *
 * SPDX-FileCopyrightText: 2026 Empiricompany <https://empiricompany.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package MM_DebugBar
 */

declare(strict_types=1);

class MM_DebugBar_Model_Profile
{
    private const array SESSION_ALIASES = [
        'core/session',
        'customer/session',
        'checkout/session',
        'admin/session',
        'catalog/session',
        'catalogsearch/session',
        'wishlist/session',
        'newsletter/session',
        'review/session',
        'tag/session',
        'sales/session',
        'persistent/session',
        'paypal/session',
    ];

    private const int MAX_TIMELINE_TIMERS = 200;

    private const int MAX_REPEATED_GROUPS = 100;

    private MM_DebugBar_Helper_Data $_helper;

    private MM_DebugBar_Model_Bounds $_bounds;

    public function build(MM_DebugBar_Model_Recorder $recorder, ?Mage_Core_Controller_Response_Http $response = null): array
    {
        $this->_helper = Mage::helper('debugbar');
        $this->_bounds = $recorder->getBounds() ?? new MM_DebugBar_Model_Bounds($this->_helper);

        $rawTimers = $this->getRawTimers();
        $timers = $this->collectTimers($rawTimers);
        $omitted = $recorder->getOmitted();

        $queries = $this->analyzeQueries($recorder->getQueries(), (int) $omitted['queries']);
        $cache = $this->buildCache($recorder->getCacheOps(), (int) $omitted['cache'], $rawTimers);
        $layout = $this->buildLayout($recorder->getLayout(), $rawTimers, $recorder->getCacheOps());
        $models = $this->buildModels($recorder->getModels(), $recorder->getCollections(), (int) ($omitted['models'] ?? 0), (int) ($omitted['collections'] ?? 0));
        $events = $this->buildEvents($rawTimers);
        $blocks = $this->buildBlocks($recorder->getBlocks(), (int) $omitted['blocks']);
        $logs = $this->buildLogs($recorder->getLogs(), (int) $omitted['logs']);
        $exceptions = $this->buildExceptions($recorder->getExceptions(), (int) $omitted['exceptions']);
        $emails = $this->buildEmails($recorder->getEmails(), (int) $omitted['emails']);
        $request = $this->buildRequest($response);
        $session = $this->buildSession();

        $startReference = (float) ($_SERVER['REQUEST_TIME_FLOAT'] ?? $recorder->getStartedAt());
        $durationMs = max(0.0, (microtime(true) - $startReference) * 1000);
        $capturedAt = (int) ($_SERVER['REQUEST_TIME'] ?? time());
        $meta = [
            'duration_ms' => round($durationMs, 3),
            'memory_bytes' => memory_get_usage(true),
            'peak_memory_bytes' => memory_get_peak_usage(true),
            'php_version' => PHP_VERSION,
            'maho_version' => Mage::getVersion(),
            'maho_build' => \Maho\Build\Info::get()->getBuild(),
            'db_backend' => $this->_helper->getDatabaseBackend(),
            'cache_backend' => $this->_helper->getCacheBackend(),
            'area' => $request['area'],
            'profile_truncated' => array_sum($omitted) > 0,
            'omitted' => $omitted,
            'storage_note' => $response === null ? 'shutdown' : 'response',
            'slow_query_ms' => $this->_helper->getSlowQueryMs(),
            'slow_request_ms' => $this->_helper->getSlowRequestMs(),
            'slow_block_ms' => $this->_helper->getSlowBlockMs(),
            'persistent_history' => $this->_helper->isPersistentHistory(),
        ];

        $findings = $this->buildFindings($queries, $cache, $layout, $logs, $exceptions, $meta);

        return [
            'id' => $recorder->getId(),
            'version' => 1,
            'captured_at' => gmdate('c', $capturedAt),
            'captured_at_timestamp' => $capturedAt,
            'meta' => $meta,
            'request' => $request,
            'timeline' => [
                'timers' => $timers['items'],
                'timers_total' => $timers['total'],
                'timers_omitted' => $timers['omitted'],
                'blocks' => $blocks['items'],
                'blocks_total' => $blocks['total'],
                'blocks_omitted' => $blocks['omitted'],
            ],
            'queries' => $queries,
            'layout' => $layout,
            'models' => $models,
            'events' => $events,
            'cache' => $cache,
            'session' => $session,
            'logs' => $logs,
            'exceptions' => $exceptions,
            'emails' => $emails,
            'findings' => $findings,
        ];
    }

    /**
     * @return array<string, array<string, mixed>>
     */
    private function getRawTimers(): array
    {
        try {
            $timers = \Maho\Profiler::getTimers();
        } catch (\Throwable) {
            return [];
        }

        $out = [];
        foreach ($timers as $name => $timer) {
            if (is_array($timer)) {
                $out[(string) $name] = $timer;
            }
        }

        return $out;
    }

    /**
     * @param array<string, array<string, mixed>> $rawTimers
     * @return array{items: list<array<string, mixed>>, total: int, omitted: int}
     */
    private function collectTimers(array $rawTimers): array
    {
        $items = [];
        foreach ($rawTimers as $name => $timer) {
            $sum = (float) ($timer['sum'] ?? 0);
            $count = (int) ($timer['count'] ?? 0);
            if ($count === 0 && $sum <= 0.0) {
                continue;
            }

            $items[] = [
                'name' => $this->_bounds->truncate((string) $name, 300),
                'sum_ms' => round($sum * 1000, 3),
                'count' => $count,
                'realmem' => (int) ($timer['realmem'] ?? 0),
                'emalloc' => (int) ($timer['emalloc'] ?? 0),
            ];
        }

        usort($items, static fn(array $a, array $b): int => $b['sum_ms'] <=> $a['sum_ms']);

        $total = count($items);
        $items = array_slice($items, 0, self::MAX_TIMELINE_TIMERS);

        return [
            'items' => $items,
            'total' => $total,
            'omitted' => max(0, $total - self::MAX_TIMELINE_TIMERS),
        ];
    }

    /**
     * @param list<array<string, mixed>> $rawItems
     * @return array<string, mixed>
     */
    private function analyzeQueries(array $rawItems, int $omitted): array
    {
        $items = [];
        /** @var array<string, array<string, mixed>> $groups */
        $groups = [];
        $totalDuration = 0.0;

        foreach ($rawItems as $raw) {
            $rawBindings = is_array($raw['bindings'] ?? null) ? $raw['bindings'] : [];
            $rawSql = (string) ($raw['sql'] ?? '');
            $shape = $this->normalizeSql($rawSql);
            $bindingHash = $this->bindingHash($rawBindings);
            $valueSignature = $this->queryValueSignature($rawSql, $rawBindings);
            $valueHash = $valueSignature['hash'];
            $durationMs = (float) ($raw['duration_ms'] ?? 0);

            $item = [
                'seq' => (int) ($raw['seq'] ?? 0),
                'driver' => (string) ($raw['driver'] ?? ''),
                'sql' => $this->_bounds->sql((string) ($raw['sql'] ?? '')),
                'sql_shape' => $this->_bounds->truncate($shape, 500),
                'bindings' => $this->_bounds->bindings($rawBindings),
                'start_ms' => (float) ($raw['start_ms'] ?? 0),
                'duration_ms' => round($durationMs, 3),
                'row_count' => isset($raw['row_count']) ? (int) $raw['row_count'] : null,
                'error' => isset($raw['error']) && is_string($raw['error']) ? $raw['error'] : null,
                'callsite' => is_array($raw['callsite'] ?? null) ? $raw['callsite'] : [],
                'core' => MM_DebugBar_Model_CallSite::isCoreCallsite(is_array($raw['callsite'] ?? null) ? $raw['callsite'] : []),
            ];
            $items[] = $item;
            $totalDuration += $durationMs;

            if (!isset($groups[$shape])) {
                $groups[$shape] = [
                    'shape' => $shape,
                    'count' => 0,
                    'total_duration_ms' => 0.0,
                    'max_duration_ms' => 0.0,
                    'min_duration_ms' => null,
                    'first_ms' => (float) ($raw['start_ms'] ?? 0),
                    'binding_hashes' => [],
                    'value_hashes' => [],
                    'values_complete' => true,
                    'core' => true,
                    'callsites' => [],
                    'examples' => [],
                    'first_item' => $item,
                ];
            }

            $group = &$groups[$shape];
            $group['count']++;
            $group['total_duration_ms'] += $durationMs;
            $group['max_duration_ms'] = max((float) $group['max_duration_ms'], $durationMs);
            $currentMin = $group['min_duration_ms'];
            $group['min_duration_ms'] = $currentMin === null
                ? $durationMs
                : min((float) $currentMin, $durationMs);
            $group['binding_hashes'][$bindingHash] = true;
            $group['value_hashes'][$valueHash] = true;
            if (!$valueSignature['complete']) {
                $group['values_complete'] = false;
            }
            if (!$item['core']) {
                $group['core'] = false;
            }

            $callSiteKey = $this->callSiteKey(is_array($raw['callsite'] ?? null) ? $raw['callsite'] : []);
            if (!isset($group['callsites'][$callSiteKey]) && count($group['callsites']) < 3) {
                $group['callsites'][$callSiteKey] = $item['callsite'];
            }
            if (!isset($group['examples'][$valueHash]) && count($group['examples']) < 3) {
                $group['examples'][$valueHash] = [
                    'sql' => $item['sql'],
                    'bindings' => $item['bindings'],
                    'callsite' => $item['callsite'],
                ];
            }
            unset($group);
        }

        /** @var list<array<string, mixed>> $repeated */
        $repeated = [];
        foreach ($groups as $shape => $group) {
            if ($group['count'] < $this->_helper->getRepeatedMinCount()) {
                continue;
            }

            $repeated[] = [
                'shape' => $this->_bounds->truncate((string) $shape, 500),
                'count' => (int) $group['count'],
                'distinct_bindings' => count($group['binding_hashes']),
                'distinct_values' => count($group['value_hashes']),
                'values_complete' => (bool) $group['values_complete'],
                'total_duration_ms' => round((float) $group['total_duration_ms'], 3),
                'max_duration_ms' => round((float) $group['max_duration_ms'], 3),
                'min_duration_ms' => round((float) ($group['min_duration_ms'] ?: 0.0), 3),
                'first_ms' => round((float) $group['first_ms'], 3),
                'n_plus_one_candidate' => $group['count'] >= $this->_helper->getNPlusOneMinCount()
                    && count($group['value_hashes']) > 1
                    && (bool) $group['values_complete'],
                'core' => (bool) ($group['core'] ?? true),
                'callsites' => array_values($group['callsites']),
                'examples' => array_values($group['examples']),
                'sql' => $group['first_item']['sql'],
                'bindings' => $group['first_item']['bindings'],
                'callsite' => $group['first_item']['callsite'],
            ];
        }

        usort($repeated, static function (array $a, array $b): int {
            return ($b['count'] <=> $a['count']) ?: ($b['total_duration_ms'] <=> $a['total_duration_ms']);
        });

        $groupsTotal = count($repeated);
        $repeated = array_slice($repeated, 0, self::MAX_REPEATED_GROUPS);

        return [
            'count' => count($rawItems) + $omitted,
            'captured' => count($rawItems),
            'omitted' => $omitted,
            'total_duration_ms' => round($totalDuration, 3),
            'items' => $items,
            'repeated_groups' => $repeated,
            'repeated_groups_total' => $groupsTotal,
            'repeated_groups_omitted' => max(0, $groupsTotal - self::MAX_REPEATED_GROUPS),
        ];
    }

    /**
     * @param list<array<string, mixed>> $rawOps
     * @param array<string, array<string, mixed>> $rawTimers
     * @return array<string, mixed>
     */
    private function buildCache(array $rawOps, int $omitted, array $rawTimers = []): array
    {
        $items = [];
        $hits = 0;
        $misses = 0;
        $writes = 0;
        $deletes = 0;
        $totalDuration = 0.0;
        $byOperation = [];
        $savedMeta = [];
        foreach ($rawOps as $raw) {
            if (($raw['operation'] ?? '') === 'save') {
                $savedMeta[(string) ($raw['key'] ?? '')] = [
                    'tags' => is_array($raw['tags'] ?? null) ? $raw['tags'] : [],
                    'lifetime' => isset($raw['lifetime']) ? (int) $raw['lifetime'] : null,
                    'lifetime_inherited' => (bool) ($raw['lifetime_inherited'] ?? false),
                ];
            }
        }

        foreach ($rawOps as $raw) {
            $operation = (string) ($raw['operation'] ?? '');
            $byOperation[$operation] = ($byOperation[$operation] ?? 0) + 1;

            $hit = isset($raw['hit']) ? (bool) $raw['hit'] : null;
            if ($hit !== null) {
                $hit ? $hits++ : $misses++;
            }
            if ($operation === 'save') {
                $writes++;
            }
            if (in_array($operation, ['remove', 'clean', 'flush'], true)) {
                $deletes++;
            }

            $durationMs = (float) ($raw['duration_ms'] ?? 0);
            $totalDuration += $durationMs;

            $tags = [];
            foreach (is_array($raw['tags'] ?? null) ? $raw['tags'] : [] as $tag) {
                $tags[] = $this->_bounds->truncate((string) $tag, 200);
            }

            $rawKey = (string) ($raw['key'] ?? '');
            $known = $savedMeta[$rawKey] ?? null;
            if ($tags === [] && $known !== null) {
                foreach ($known['tags'] as $tag) {
                    $tags[] = $this->_bounds->truncate((string) $tag, 200);
                }
            }
            $lifetime = isset($raw['lifetime']) ? (int) $raw['lifetime'] : null;
            $lifetimeInherited = (bool) ($raw['lifetime_inherited'] ?? false);
            if ($lifetime === null && $known !== null) {
                $lifetime = $known['lifetime'];
                $lifetimeInherited = $known['lifetime_inherited'];
            }
            $items[] = [
                'seq' => (int) ($raw['seq'] ?? 0),
                'operation' => $operation,
                'key' => $this->_bounds->key($rawKey),
                'tags' => $tags,
                'lifetime' => $lifetime,
                'lifetime_inherited' => $lifetimeInherited,
                'start_ms' => (float) ($raw['start_ms'] ?? 0),
                'duration_ms' => round($durationMs, 3),
                'hit' => $hit,
                'error' => isset($raw['error']) && is_string($raw['error']) ? $raw['error'] : null,
                'callsite' => is_array($raw['callsite'] ?? null) ? $raw['callsite'] : [],
                'core' => MM_DebugBar_Model_CallSite::isCoreCallsite(is_array($raw['callsite'] ?? null) ? $raw['callsite'] : []),
            ];
        }

        $reads = $hits + $misses;
        $profilerOperations = [];
        $source = 'collector';
        $note = '';
        $count = count($rawOps) + $omitted;
        $totalDuration = round($totalDuration, 3);
        $byOperationCounts = $byOperation;

        if ($rawOps === []) {
            foreach ($rawTimers as $name => $timer) {
                if (!str_starts_with((string) $name, 'cache.')) {
                    continue;
                }

                $operation = substr((string) $name, 6);
                if ($operation === '') {
                    continue;
                }

                $operationCount = (int) ($timer['count'] ?? 0);
                $operationTime = round(((float) ($timer['sum'] ?? 0)) * 1000, 3);
                $profilerOperations[] = [
                    'operation' => $operation,
                    'count' => $operationCount,
                    'total_duration_ms' => $operationTime,
                ];
                $count += $operationCount;
                $totalDuration += $operationTime;
                $byOperationCounts[$operation] = $operationCount;
            }

            usort($profilerOperations, static fn(array $a, array $b): int => $b['total_duration_ms'] <=> $a['total_duration_ms']);
            $source = 'profiler_timers';
            $note = 'Per-key cache capture is inactive: declare the core/cache rewrite in app/etc/local.xml inside <global> and clear the cache to enable per-key operations; showing aggregate Profiler cache timers.';
            $totalDuration = round($totalDuration, 3);
        }

        $cacheInfo = [];
        try {
            $cache = Mage::app()->getCache();
            $cacheInfo['adapter_class'] = $cache->getCacheAdapter()::class;
            $config = Mage::getConfig();
            $node = $config !== null ? $config->getNode('global/cache') : false;
            $cacheInfo['config'] = $node ? $this->_bounds->sanitizeValue($node->asArray(), 0, 30) : [];
            $types = [];
            foreach ($cache->getTypes() as $code => $type) {
                $types[] = [
                    'code' => (string) $code,
                    'label' => (string) $type->getData('cache_type'),
                    'description' => (string) $type->getData('description'),
                    'tags' => (string) $type->getData('tags'),
                    'status' => (bool) $type->getData('status'),
                ];
            }
            $cacheInfo['types'] = $types;
            $cacheInfo['cache_dir'] = (string) Mage::getBaseDir('cache');
        } catch (\Throwable) {
        }

        return [
            'count' => $count,
            'captured' => count($rawOps),
            'omitted' => $omitted,
            'adapter_class' => $cacheInfo['adapter_class'] ?? '',
            'config' => $cacheInfo['config'] ?? [],
            'types' => $cacheInfo['types'] ?? [],
            'cache_dir' => $cacheInfo['cache_dir'] ?? '',
            'source' => $source,
            'note' => $note,
            'profiler_operations' => $profilerOperations,
            'hits' => $hits,
            'misses' => $misses,
            'reads' => $reads,
            'writes' => $writes,
            'deletes' => $deletes,
            'miss_rate' => $reads > 0 ? round($misses / $reads, 3) : 0.0,
            'total_duration_ms' => $totalDuration,
            'by_operation' => $byOperationCounts,
            'items' => $items,
        ];
    }

    /**
     * @param array<string, array<string, mixed>> $rawTimers
     * @return array<string, mixed>
     */
    private function buildLayout(?Mage_Core_Model_Layout $layout, array $rawTimers, array $rawCacheOps = []): array
    {
        $cacheOpsByKey = [];
        foreach ($rawCacheOps as $cacheOp) {
            $cacheOpKey = (string) ($cacheOp['key'] ?? '');
            if ($cacheOpKey !== '') {
                $cacheOpsByKey[$cacheOpKey][] = $cacheOp;
            }
        }
        if ($layout === null) {
            try {
                $front = Mage::app()->getFrontController();
                if ($front !== null) {
                    $action = $front->getAction();
                    if ($action !== null) {
                        $layout = $action->getLayout();
                    }
                }
            } catch (\Throwable) {
            }
        }

        if ($layout === null) {
            return [
                'area' => '',
                'package' => '',
                'theme' => '',
                'handles' => [],
                'design_chain' => [],
                'xml_files' => [],
                'removed_blocks' => [],
                'blocks' => [],
                'update_chunks' => 0,
                'update_xml' => '',
                'block_count' => 0,
                'template_count' => 0,
                'blocks_omitted' => 0,
                'warnings' => [],
            ];
        }

        $area = 'frontend';
        $package = '';
        $theme = '';
        $storeId = 0;
        $handles = [];
        $rawHandles = [];
        $xmlFiles = [];
        $removedBlocks = [];
        $blocks = [];
        $warnings = [];
        $updateChunks = 0;
        $updateXml = '';
        $designChain = [];

        try {
            $layoutArea = (string) ($layout->getArea() ?? '');
            if ($layoutArea !== '') {
                $area = $layoutArea;
            }
            $store = Mage::app()->getStore();
            $storeId = (int) $store->getId();
            if ($layoutArea === '') {
                $area = $store->isAdmin() ? 'adminhtml' : 'frontend';
            }
        } catch (\Throwable) {
        }

        $design = null;
        try {
            $design = Mage::getSingleton('core/design_package');
            $package = (string) $design->getPackageName();
            $theme = (string) ($design->getTheme('layout') ?: 'default');
            $defaultTheme = (string) ($design->getTheme('default') ?: $theme);
            $designChain = $this->resolveThemeChain($package, $defaultTheme);
        } catch (\Throwable) {
        }

        $update = $layout->getUpdate();
        if ($update !== null) {
            foreach ($update->getHandles() as $handle) {
                $handleName = (string) $handle;
                $rawHandles[] = $handleName;
                $handles[] = $this->_bounds->truncate($handleName, 200);
            }
            $updateChunks = count($update->asArray());
            $updateXml = $this->_bounds->truncate($update->asString(), $this->_helper->getMaxLayoutXmlLength());
            try {
                $updateXmlObject = $update->asSimplexml();
                if ($updateXmlObject instanceof \SimpleXMLElement) {
                    $removeNodes = $updateXmlObject->xpath('//remove[@name]');
                    if (is_array($removeNodes)) {
                        foreach ($removeNodes as $removeNode) {
                            $removedName = (string) ($removeNode['name'] ?? '');
                            if ($removedName !== '' && !in_array($removedName, $removedBlocks, true)) {
                                $removedBlocks[] = $this->_bounds->truncate($removedName, 300);
                            }
                            if (count($removedBlocks) >= 200) {
                                break;
                            }
                        }
                    }
                }
            } catch (\Throwable) {
            }

            if ($design !== null) {
                try {
                    $files = $update->getLayoutUpdateFiles($area, $package, $theme, $storeId);
                    foreach (array_slice($files, 0, 300) as $file) {
                        $resolved = $design->getLayoutFilename((string) $file, [
                            '_area' => $area,
                            '_package' => $package,
                            '_theme' => $theme,
                        ]);
                        $exists = is_string($resolved) && $resolved !== '' && is_readable($resolved);
                        $fileHandles = [];
                        if ($exists) {
                            $content = file_get_contents($resolved);
                            if (is_string($content) && $content !== '') {
                                $previousUseErrors = libxml_use_internal_errors(true);
                                $fileXml = simplexml_load_string($content);
                                libxml_clear_errors();
                                libxml_use_internal_errors($previousUseErrors);
                                if ($fileXml instanceof \SimpleXMLElement) {
                                    foreach ($fileXml->children() as $handleNode) {
                                        $fileHandles[] = $handleNode->getName();
                                    }
                                }
                            }
                        }
                        $activeHandles = array_values(array_unique(array_intersect($fileHandles, $rawHandles)));
                        $xmlFiles[] = [
                            'file' => $this->_bounds->truncate((string) $file, 300),
                            'path' => is_string($resolved) && $resolved !== ''
                                ? $this->_bounds->truncate(MM_DebugBar_Model_CallSite::relativePath($resolved), 300)
                                : '',
                            'exists' => $exists,
                            'handles' => array_slice(array_map(
                                fn(string $value): string => $this->_bounds->truncate($value, 200),
                                $fileHandles,
                            ), 0, 50),
                            'active_handles' => array_slice(array_map(
                                fn(string $value): string => $this->_bounds->truncate($value, 200),
                                $activeHandles,
                            ), 0, 50),
                        ];
                    }
                } catch (\Throwable) {
                }
            }
        }

        $allBlocks = $layout->getAllBlocks();
        $defaultCacheLifetime = $this->resolveDefaultCacheLifetime();
        $templateCount = 0;
        foreach ($allBlocks as $block) {
            if ($block instanceof Mage_Core_Block_Template && $block->getTemplate()) {
                $templateCount++;
            }
        }
        $maxItems = $this->_helper->getMaxItems();
        foreach ($allBlocks as $name => $block) {
            if (count($blocks) >= $maxItems) {
                break;
            }

            if (!$block instanceof Mage_Core_Block_Abstract) {
                continue;
            }

            $blockName = $this->_bounds->truncate((string) ($name !== '' ? $name : $block->getNameInLayout()), 300);
            $template = $block instanceof Mage_Core_Block_Template
                ? $block->getTemplate()
                : (string) $block->getData('template');
            $templateFile = '';
            if ($template !== '') {
                try {
                    $resolvedTemplate = $block->getTemplateFile();
                } catch (\Throwable) {
                    $resolvedTemplate = false;
                }

                if (is_string($resolvedTemplate) && $resolvedTemplate !== '') {
                    $templateFile = $this->_bounds->truncate(MM_DebugBar_Model_CallSite::relativePath($resolvedTemplate), 300);
                    if (!is_readable($resolvedTemplate) && count($warnings) < 30) {
                        $warnings[] = [
                            'block' => $blockName,
                            'message' => 'Template file not readable: ' . $template,
                        ];
                    }
                } elseif (count($warnings) < 30) {
                    $warnings[] = [
                        'block' => $blockName,
                        'message' => 'Template not found: ' . $template,
                    ];
                }
            }

            $parentName = '';
            try {
                $parent = $block->getParentBlock();
                if ($parent !== null) {
                    $parentName = (string) $parent->getNameInLayout();
                }
            } catch (\Throwable) {
            }

            try {
                $alias = $block->getBlockAlias();
            } catch (\Throwable) {
                $alias = (string) $block->getData('alias');
            }

            $timer = $rawTimers['BLOCK:render:' . $blockName] ?? null;
            $renderMs = is_array($timer) ? round(((float) ($timer['sum'] ?? 0)) * 1000, 3) : null;
            $renderCount = is_array($timer) ? (int) ($timer['count'] ?? 0) : 0;

            $blockClass = $block::class;
            $blockType = (string) ($block->getData('type') ?: $blockClass);
            $coreBlock = MM_DebugBar_Model_CallSite::isCoreClass($blockClass)
                && ($templateFile === '' || MM_DebugBar_Model_CallSite::isCorePath($templateFile));
            $cacheLifetime = null;
            $cacheScope = 'none';
            $cacheKey = '';
            $cacheStatus = 'unknown';
            $cacheTtl = null;
            $cacheTtlDefault = false;
            $cacheTtlRemaining = null;
            try {
                $cacheLifetime = $block->getCacheLifetime();
                if ($cacheLifetime !== null) {
                    $cacheScope = 'self';
                    try {
                        $cacheKey = (string) $block->getCacheKey();
                    } catch (\Throwable) {
                    }
                } else {
                    $ancestor = $block->getParentBlock();
                    $steps = 0;
                    while ($ancestor instanceof Mage_Core_Block_Abstract && $steps++ < 20) {
                        if ($ancestor->getCacheLifetime() !== null) {
                            $cacheScope = 'ancestor';
                            break;
                        }
                        $ancestor = $ancestor->getParentBlock();
                    }
                }
            } catch (\Throwable) {
            }
            if ($cacheScope === 'self') {
                if ($cacheLifetime === false || (is_numeric($cacheLifetime) && (int) $cacheLifetime <= 0)) {
                    $cacheTtl = $defaultCacheLifetime;
                    $cacheTtlDefault = true;
                } elseif (is_numeric($cacheLifetime)) {
                    $cacheTtl = (int) $cacheLifetime;
                }
            }
            if ($cacheScope === 'self' && $cacheKey !== '' && isset($cacheOpsByKey[$cacheKey])) {
                foreach ($cacheOpsByKey[$cacheKey] as $cacheOp) {
                    $operation = (string) ($cacheOp['operation'] ?? '');
                    if ($operation === 'load') {
                        if (($cacheOp['hit'] ?? null) === true) {
                            $cacheStatus = 'hit';
                            if (isset($cacheOp['lifetime']) && is_numeric($cacheOp['lifetime'])) {
                                $cacheTtlRemaining = max(0, (int) $cacheOp['lifetime']);
                            }
                            break;
                        }
                        if (($cacheOp['hit'] ?? null) === false) {
                            $cacheStatus = 'miss';
                        }
                    } elseif ($operation === 'save' && $cacheStatus === 'unknown') {
                        $cacheStatus = 'saved';
                    }
                }
            }
            $blocks[] = [
                'name' => $blockName,
                'type' => $this->_bounds->truncate($blockType, 300),
                'class' => $blockClass,
                'core' => $coreBlock,
                'alias' => $this->_bounds->truncate($alias, 300),
                'parent' => $this->_bounds->truncate($parentName, 300),
                'template' => $this->_bounds->truncate($template, 500),
                'template_file' => $templateFile,
                'render_ms' => $renderMs,
                'render_count' => $renderCount,
                'cache_lifetime' => $cacheLifetime,
                'cacheable' => $cacheLifetime !== null,
                'cache_scope' => $cacheScope,
                'cache_key' => $cacheKey,
                'cache_status' => $cacheStatus,
                'cache_ttl' => $cacheTtl,
                'cache_ttl_default' => $cacheTtlDefault,
                'cache_ttl_remaining' => $cacheTtlRemaining,
            ];
        }

        $childTimeByParent = [];
        foreach ($blocks as $block) {
            if ($block['parent'] !== '' && $block['render_ms'] !== null) {
                $childTimeByParent[$block['parent']] = ($childTimeByParent[$block['parent']] ?? 0.0) + (float) $block['render_ms'];
            }
        }
        foreach ($blocks as &$block) {
            if ($block['render_ms'] === null) {
                $block['self_render_ms'] = null;
            } else {
                $block['self_render_ms'] = round(max(0.0, (float) $block['render_ms'] - ($childTimeByParent[$block['name']] ?? 0.0)), 3);
            }
        }
        unset($block);

        return [
            'area' => $area,
            'package' => $package,
            'theme' => $theme,
            'handles' => $handles,
            'design_chain' => $designChain,
            'xml_files' => $xmlFiles,
            'removed_blocks' => $removedBlocks,
            'blocks' => $blocks,
            'update_chunks' => $updateChunks,
            'update_xml' => $updateXml,
            'block_count' => count($allBlocks),
            'template_count' => $templateCount,
            'blocks_omitted' => max(0, count($allBlocks) - count($blocks)),
            'warnings' => $warnings,
        ];
    }

    private function resolveDefaultCacheLifetime(): int
    {
        try {
            $config = Mage::getConfig();
            if ($config !== null) {
                $node = $config->getNode('global/cache/lifetime');
                if ($node !== false && is_numeric((string) $node)) {
                    return (int) (string) $node;
                }
            }
        } catch (\Throwable) {
        }
        return Mage_Core_Model_Cache::DEFAULT_LIFETIME;
    }

    /**
     * @return list<string>
     */
    private function resolveThemeChain(string $package, string $theme): array
    {
        $chain = [];
        $seen = [];
        while ($package !== '' && $theme !== '' && !isset($seen[$package . '/' . $theme])) {
            $seen[$package . '/' . $theme] = true;
            $chain[] = $package . '/' . $theme;
            $themeXmlPath = \Maho::findFile('app/design/frontend/' . $package . '/' . $theme . '/etc/theme.xml');
            if (!is_string($themeXmlPath) || $themeXmlPath === '' || !is_readable($themeXmlPath)) {
                break;
            }
            $previousUseErrors = libxml_use_internal_errors(true);
            $xml = simplexml_load_file($themeXmlPath);
            libxml_clear_errors();
            libxml_use_internal_errors($previousUseErrors);
            if (!$xml instanceof \SimpleXMLElement || !isset($xml->parent)) {
                break;
            }
            $parent = (string) $xml->parent;
            if ($parent === '' || !str_contains($parent, '/')) {
                break;
            }
            [$package, $theme] = explode('/', $parent, 2);
        }
        if ($chain !== [] && end($chain) !== 'base/default') {
            $chain[] = 'base/default';
        }
        return array_values(array_unique($chain));
    }

    /**
     * @param list<array<string, mixed>> $rawBlocks
     * @return array{items: list<array<string, mixed>>, total: int, omitted: int}
     */
    private function buildBlocks(array $rawBlocks, int $omitted): array
    {
        $items = [];
        foreach ($rawBlocks as $raw) {
            $items[] = [
                'seq' => (int) ($raw['seq'] ?? 0),
                'name' => $this->_bounds->truncate((string) ($raw['name'] ?? ''), 300),
                'class' => (string) ($raw['class'] ?? ''),
                'template' => $this->_bounds->truncate((string) ($raw['template'] ?? ''), 500),
                'depth' => (int) ($raw['depth'] ?? 0),
                'start_ms' => (float) ($raw['start_ms'] ?? 0),
                'duration_ms' => round((float) ($raw['duration_ms'] ?? 0), 3),
            ];
        }

        return [
            'items' => $items,
            'total' => count($rawBlocks) + $omitted,
            'omitted' => $omitted,
        ];
    }

    /**
     * @param list<array<string, mixed>> $rawLogs
     * @return array<string, mixed>
     */
    private function buildLogs(array $rawLogs, int $omitted): array
    {
        $items = [];
        foreach ($rawLogs as $raw) {
            $items[] = [
                'seq' => (int) ($raw['seq'] ?? 0),
                'level' => (string) ($raw['level'] ?? ''),
                'level_value' => (int) ($raw['level_value'] ?? 0),
                'file' => (string) ($raw['file'] ?? ''),
                'message' => (string) ($raw['message'] ?? ''),
                'callsite' => is_array($raw['callsite'] ?? null) ? $raw['callsite'] : [],
                'core' => MM_DebugBar_Model_CallSite::isCoreCallsite(is_array($raw['callsite'] ?? null) ? $raw['callsite'] : []),
                'start_ms' => (float) ($raw['start_ms'] ?? 0),
            ];
        }

        return [
            'count' => count($rawLogs) + $omitted,
            'omitted' => $omitted,
            'items' => $items,
        ];
    }

    /**
     * @param list<array<string, mixed>> $rawExceptions
     * @return array<string, mixed>
     */
    private function buildExceptions(array $rawExceptions, int $omitted): array
    {
        $items = [];
        foreach ($rawExceptions as $raw) {
            $items[] = [
                'class' => (string) ($raw['class'] ?? ''),
                'message' => (string) ($raw['message'] ?? ''),
                'file' => (string) ($raw['file'] ?? ''),
                'line' => (int) ($raw['line'] ?? 0),
                'trace' => is_array($raw['trace'] ?? null) ? $raw['trace'] : [],
            ];
        }

        return [
            'count' => count($rawExceptions) + $omitted,
            'omitted' => $omitted,
            'items' => $items,
        ];
    }

    /**
     * @param list<array<string, mixed>> $rawEmails
     * @return array<string, mixed>
     */
    private function buildEmails(array $rawEmails, int $omitted): array
    {
        return [
            'count' => count($rawEmails) + $omitted,
            'omitted' => $omitted,
            'items' => array_values($rawEmails),
        ];
    }

    /**
     * @param list<array<string, mixed>> $rawModels
     * @param list<array<string, mixed>> $rawCollections
     * @return array<string, mixed>
     */
    private function buildModels(array $rawModels, array $rawCollections, int $omittedModels, int $omittedCollections): array
    {
        $models = [];
        $modelEvents = 0;
        foreach ($rawModels as $model) {
            $loads = (int) ($model['loads'] ?? 0);
            $saves = (int) ($model['saves'] ?? 0);
            $deletes = (int) ($model['deletes'] ?? 0);
            $modelEvents += $loads + $saves + $deletes;
            $models[] = [
                'class' => (string) ($model['class'] ?? ''),
                'resource' => (string) ($model['resource'] ?? ''),
                'loads' => $loads,
                'saves' => $saves,
                'deletes' => $deletes,
                'core' => MM_DebugBar_Model_CallSite::isCoreClass((string) ($model['class'] ?? '')),
            ];
        }
        usort($models, static fn(array $a, array $b): int => ($b['loads'] <=> $a['loads']) ?: strcmp($a['class'], $b['class']));
        $modelsTotal = count($models);
        $models = array_slice($models, 0, 200);

        $groups = [];
        $collectionLoads = 0;
        foreach ($rawCollections as $collection) {
            $class = (string) ($collection['class'] ?? '');
            $type = (string) ($collection['type'] ?? 'db');
            $query = $this->_bounds->truncate((string) ($collection['query'] ?? ''), 4000);
            $shape = $query !== '' ? $this->normalizeSql($query) : '';
            $key = $class . '|' . $type . '|' . md5($shape);
            $classification = $this->classifyCollectionQuery($query);
            $collectionLoads++;
            if (!isset($groups[$key])) {
                $groups[$key] = [
                    'class' => $class,
                    'core' => MM_DebugBar_Model_CallSite::isCoreClass($class),
                    'type' => $type,
                    'query_type' => $classification['query_type'],
                    'main_table' => $classification['main_table'],
                    'joins' => $classification['joins'],
                    'loads' => 0,
                    'rows_total' => 0,
                    'rows_max' => 0,
                    'total_duration_ms' => 0.0,
                    'max_duration_ms' => 0.0,
                    'incomplete' => 0,
                    'query' => $query,
                    'callsite' => is_array($collection['callsite'] ?? null) ? $collection['callsite'] : [],
                ];
            }
            $group = &$groups[$key];
            $group['loads']++;
            if (($collection['rows'] ?? null) !== null) {
                $rows = max(0, (int) $collection['rows']);
                $group['rows_total'] += $rows;
                $group['rows_max'] = max((int) $group['rows_max'], $rows);
            }
            if (($collection['duration_ms'] ?? null) !== null) {
                $duration = (float) $collection['duration_ms'];
                $group['total_duration_ms'] += $duration;
                $group['max_duration_ms'] = max((float) $group['max_duration_ms'], $duration);
            }
            if (!empty($collection['incomplete'])) {
                $group['incomplete']++;
            }
            unset($group);
        }
        $collections = array_values($groups);
        usort($collections, static fn(array $a, array $b): int => ($b['loads'] <=> $a['loads']) ?: ($b['total_duration_ms'] <=> $a['total_duration_ms']));
        $groupsTotal = count($collections);
        $collections = array_slice($collections, 0, 200);
        foreach ($collections as &$collection) {
            $collection['total_duration_ms'] = round((float) $collection['total_duration_ms'], 3);
            $collection['max_duration_ms'] = round((float) $collection['max_duration_ms'], 3);
        }
        unset($collection);

        return [
            'count' => $modelEvents + $collectionLoads,
            'models_count' => $modelsTotal,
            'model_events' => $modelEvents,
            'collections_count' => $groupsTotal,
            'collection_loads' => $collectionLoads,
            'omitted' => $omittedModels + $omittedCollections + max(0, $modelsTotal - 200) + max(0, $groupsTotal - 200),
            'models' => $models,
            'collections' => $collections,
        ];
    }

    /**
     * @return array{query_type: string, main_table: string, joins: int}
     */
    private function classifyCollectionQuery(string $query): array
    {
        $trimmed = trim($query);
        if ($trimmed === '') {
            return ['query_type' => 'unknown', 'main_table' => '', 'joins' => 0];
        }
        $command = 'select';
        if (preg_match('/^(?:\s|--[^\n]*\n|\/\*.*?\*\/)*([a-z]+)/is', $trimmed, $match)) {
            $command = strtolower($match[1]);
        }
        $normalized = (string) preg_replace('/\s+/', ' ', $trimmed);
        $joins = (int) preg_match_all('/\bJOIN\b/i', $normalized);
        if (in_array($command, ['select', 'with'], true)) {
            $tags = [$command];
            if ($joins > 0) {
                $tags[] = 'join';
            }
            if (preg_match('/\b(COUNT|SUM|AVG|MIN|MAX)\s*\(/i', $normalized)) {
                $tags[] = 'aggregate';
            }
            if (preg_match('/\bDISTINCT\b/i', $normalized)) {
                $tags[] = 'distinct';
            }
            $queryType = implode('+', $tags);
        } else {
            $queryType = $command;
        }
        $mainTable = '';
        if (preg_match('/\bFROM\s+`?([A-Za-z0-9_.]+)`?/i', $trimmed, $tableMatch)) {
            $mainTable = (string) $tableMatch[1];
        }
        return ['query_type' => $queryType, 'main_table' => $mainTable, 'joins' => $joins];
    }

    /**
     * @param array<string, array<string, mixed>> $rawTimers
     * @return array<string, mixed>
     */
    private function buildEvents(array $rawTimers): array
    {
        $timers = [];
        foreach ($rawTimers as $name => $timer) {
            if (!str_starts_with((string) $name, 'OBSERVER: ')) {
                continue;
            }
            $observerName = trim(substr((string) $name, 10));
            if ($observerName === '') {
                continue;
            }
            if (!isset($timers[$observerName])) {
                $timers[$observerName] = ['count' => 0, 'sum_ms' => 0.0];
            }
            $timers[$observerName]['count'] += (int) ($timer['count'] ?? 0);
            $timers[$observerName]['sum_ms'] += ((float) ($timer['sum'] ?? 0)) * 1000;
        }

        $observerEvents = [];
        $configuredEvents = 0;
        if (class_exists('Maho_Intelligence_Model_Provider_Event')) {
            try {
                $provider = new \Maho_Intelligence_Model_Provider_Event();
                foreach ($provider->getAllEvents() as $area => $events) {
                    foreach ($events as $eventName => $info) {
                        $configuredEvents++;
                        foreach ($info['observers'] as $observer) {
                            $name = (string) ($observer['name'] ?? '');
                            if ($name === '') {
                                continue;
                            }
                            $observerEvents[$name][] = [
                                'event' => (string) $eventName,
                                'area' => (string) $area,
                                'class' => (string) ($observer['class'] ?? ''),
                                'method' => (string) ($observer['method'] ?? ''),
                            ];
                        }
                    }
                }
            } catch (\Throwable) {
            }
        }

        $rows = [];
        $matched = 0;
        foreach ($timers as $name => $timer) {
            $links = $observerEvents[$name] ?? [];
            if ($links !== []) {
                $matched++;
            }
            $areas = [];
            foreach ($links as $link) {
                $area = (string) $link['area'];
                if ($area !== '') {
                    $areas[$area] = true;
                }
            }
            $coreObserver = $links !== [];
            foreach ($links as $link) {
                if (!MM_DebugBar_Model_CallSite::isCoreClass((string) $link['class'])) {
                    $coreObserver = false;
                    break;
                }
            }
            $rows[] = [
                'observer' => $name,
                'core' => $coreObserver,
                'events' => $links,
                'areas' => array_keys($areas),
                'count' => (int) $timer['count'],
                'sum_ms' => round((float) $timer['sum_ms'], 3),
            ];
        }
        usort($rows, static fn(array $a, array $b): int => ($b['count'] <=> $a['count']) ?: ($b['sum_ms'] <=> $a['sum_ms']));
        $total = count($rows);
        $rows = array_slice($rows, 0, 200);

        return [
            'count' => $total,
            'configured_events' => $configuredEvents,
            'configured_observers' => count($observerEvents),
            'matched_observers' => $matched,
            'omitted' => max(0, $total - 200),
            'observers' => $rows,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function buildRequest(?Mage_Core_Controller_Response_Http $response): array
    {
        $request = null;
        try {
            $request = Mage::app()->getRequest();
        } catch (\Throwable) {
        }

        $uri = '';
        $path = '';
        $originalPath = '';
        $method = '';
        $routeName = '';
        $module = '';
        $controllerModule = '';
        $controller = '';
        $action = '';
        $ajax = false;
        $params = [];
        $queryParams = [];
        $postParams = [];
        $requestHeaders = [];
        if ($request !== null) {
            try {
                $uri = (string) ($request->getRequestUri() ?? '');
                $path = (string) $request->getPathInfo();
                $originalPath = (string) $request->getOriginalPathInfo();
                $method = (string) $request->getMethod();
                $routeName = (string) ($request->getRouteName() ?? '');
                $module = (string) ($request->getModuleName() ?? '');
                $controllerModule = (string) ($request->getControllerModule() ?? '');
                $controller = (string) ($request->getControllerName() ?? '');
                $action = (string) ($request->getActionName() ?? '');
                $ajax = $request->isAjax();
                $params = $request->getParams();
                $queryValue = $request->getQuery();
                $queryParams = is_array($queryValue) ? $queryValue : [];
                $postValue = $request->getPost();
                $postParams = is_array($postValue) ? $postValue : [];
                $requestHeaders = $request->getHeaders();
            } catch (\Throwable) {
            }
        } else {
            $uri = (string) ($_SERVER['REQUEST_URI'] ?? '');
            $method = (string) ($_SERVER['REQUEST_METHOD'] ?? '');
            $parsedPath = parse_url($uri, PHP_URL_PATH);
            $path = is_string($parsedPath) ? $parsedPath : '';
            $originalPath = $path;
        }

        $controllerClass = '';
        $controllerMethod = '';
        try {
            $front = Mage::app()->getFrontController();
            $actionInstance = $front !== null ? $front->getAction() : null;
            if ($actionInstance !== null) {
                $controllerClass = $actionInstance::class;
                $actionName = $request !== null ? (string) ($request->getActionName() ?? '') : '';
                if ($actionName !== '') {
                    $controllerMethod = (string) $actionInstance->getActionMethodName($actionName);
                }
            }
        } catch (\Throwable) {
        }
        $controllerReference = $controllerClass !== ''
            ? $controllerClass . ($controllerMethod !== '' ? '::' . $controllerMethod : '')
            : '';

        $storeId = null;
        $storeCode = '';
        $websiteId = null;
        $websiteCode = '';
        $websiteName = '';
        $groupId = null;
        $groupName = '';
        $rootCategoryId = null;
        $storeName = '';
        $isAdmin = false;
        $locale = '';
        try {
            $store = Mage::app()->getStore();
            $storeId = (int) $store->getId();
            $storeCode = (string) $store->getCode();
            $websiteId = (int) $store->getWebsiteId();
            $storeName = (string) $store->getName();
            $isAdmin = (bool) $store->isAdmin();
            $rootCategoryId = $store->getRootCategoryId();
            $website = $store->getWebsite();
            if ($website !== null) {
                $websiteCode = (string) $website->getCode();
                $websiteName = (string) $website->getName();
            }
            $group = $store->getGroup();
            if ($group !== false) {
                $groupId = (int) $group->getId();
                $groupName = (string) $group->getName();
            }
            $localeValue = Mage::getStoreConfig('general/locale/code', $storeId);
            $locale = is_string($localeValue) ? $localeValue : '';
        } catch (\Throwable) {
        }

        $designPackage = '';
        $designTheme = '';
        try {
            $design = Mage::getSingleton('core/design_package');
            $designPackage = (string) $design->getPackageName();
            $designTheme = (string) ($design->getTheme('layout') ?? '');
        } catch (\Throwable) {
        }

        $statusCode = 0;
        $contentType = '';
        $redirect = false;
        $responseHeaders = [];
        if ($response !== null) {
            try {
                $statusCode = (int) $response->getHttpResponseCode();
                $redirect = (bool) $response->isRedirect();
                foreach ($response->getHeaders() as $header) {
                    $name = (string) ($header['name'] ?? '');
                    if ($name === '') {
                        continue;
                    }
                    $value = (string) ($header['value'] ?? '');
                    $responseHeaders[$name] = $value;
                    if (strtolower($name) === 'content-type') {
                        $contentType = $value;
                    }
                }
            } catch (\Throwable) {
            }
        } else {
            $statusCode = (int) (http_response_code() ?: 0);
        }

        $https = false;
        try {
            $https = Mage::app()->isCurrentlySecure();
        } catch (\Throwable) {
        }

        $fullAction = trim($module . '_' . $controller . '_' . $action, '_');
        $userAgent = (string) ($_SERVER['HTTP_USER_AGENT'] ?? '');
        $referer = (string) ($_SERVER['HTTP_REFERER'] ?? '');

        return [
            'method' => $this->_bounds->truncate($method, 20),
            'uri' => $this->_bounds->url($uri),
            'path' => $this->_bounds->url($path),
            'original_path' => $this->_bounds->url($originalPath),
            'route_name' => $this->_bounds->truncate($routeName, 200),
            'module' => $this->_bounds->truncate($module, 200),
            'controller_module' => $this->_bounds->truncate($controllerModule, 200),
            'controller' => $this->_bounds->truncate($controller, 200),
            'action' => $this->_bounds->truncate($action, 200),
            'full_action_name' => $this->_bounds->truncate($fullAction, 300),
            'controller_class' => $this->_bounds->truncate($controllerClass, 300),
            'controller_method' => $this->_bounds->truncate($controllerMethod, 200),
            'controller_reference' => $this->_bounds->truncate($controllerReference, 400),
            'area' => $isAdmin ? 'adminhtml' : 'frontend',
            'status_code' => $statusCode,
            'content_type' => $this->_bounds->truncate($contentType, 200),
            'redirect' => $redirect,
            'ajax' => $ajax,
            'https' => $https,
            'store_id' => $storeId,
            'store_code' => $this->_bounds->truncate($storeCode, 100),
            'website_id' => $websiteId,
            'website_code' => $this->_bounds->truncate($websiteCode, 100),
            'website_name' => $this->_bounds->truncate($websiteName, 200),
            'group_id' => $groupId,
            'group_name' => $this->_bounds->truncate($groupName, 200),
            'root_category_id' => $rootCategoryId,
            'store_name' => $this->_bounds->truncate($storeName, 200),
            'locale' => $this->_bounds->truncate($locale, 50),
            'design_package' => $this->_bounds->truncate($designPackage, 200),
            'design_theme' => $this->_bounds->truncate($designTheme, 200),
            'client_ip' => $this->_bounds->truncate($this->_helper->getClientIp(), 100),
            'user_agent' => $this->_bounds->truncate($userAgent, 400),
            'referer' => $this->_bounds->url($referer),
            'params' => $this->_bounds->sanitizeValue($params, 0, 50),
            'query_params' => $this->_bounds->sanitizeValue($queryParams, 0, 50),
            'post_params' => $this->_bounds->sanitizeValue($postParams, 0, 50),
            'request_headers' => $this->_bounds->sanitizeValue($requestHeaders, 0, 30),
            'response_headers' => $this->_bounds->sanitizeValue($responseHeaders, 0, 30),
            'user' => $this->resolveUser(),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function resolveUser(): array
    {
        try {
            $adminSession = Mage::registry('_singleton/admin/session');
            if ($adminSession instanceof Mage_Admin_Model_Session) {
                $user = $adminSession->getUser();
                if ($user !== null && $user->getId()) {
                    return [
                        'type' => 'admin',
                        'id' => (int) $user->getId(),
                        'username' => (string) $user->getUsername(),
                    ];
                }
                return ['type' => 'admin', 'id' => null, 'username' => ''];
            }

            $customerSession = Mage::registry('_singleton/customer/session');
            if ($customerSession instanceof Mage_Customer_Model_Session) {
                $customerId = $customerSession->getCustomerId();
                if ($customerId) {
                    return ['type' => 'customer', 'id' => (int) $customerId];
                }
            }
        } catch (\Throwable) {
        }

        return ['type' => 'guest'];
    }

    /**
     * @return array<string, mixed>
     */
    private function buildSession(): array
    {
        $backend = $this->buildSessionBackend();
        $sessions = [];
        foreach (self::SESSION_ALIASES as $alias) {
            try {
                $session = Mage::registry('_singleton/' . $alias);
            } catch (\Throwable) {
                $session = null;
            }

            if (!$session instanceof Mage_Core_Model_Session_Abstract) {
                continue;
            }

            if (count($sessions) >= 8) {
                break;
            }

            $entry = [
                'alias' => $alias,
                'class' => $session::class,
            ];

            try {
                $entry['session_name'] = (string) $session->getSessionName();
                $sessionId = $session->getSessionId();
                $entry['session_id'] = is_string($sessionId) ? $sessionId : '';
                $entry['cookie_lifetime'] = (int) $session->getCookieLifetime();
                $cookie = $session->getCookie();
                $entry['cookie'] = [
                    'domain' => (string) $cookie->getDomain(),
                    'path' => (string) $cookie->getPath(),
                    'lifetime' => (int) $cookie->getLifetime(),
                    'secure' => (bool) $cookie->isSecure(),
                    'httponly' => (bool) $cookie->getHttponly(),
                    'samesite' => (string) $cookie->getSameSite(),
                ];
                $entry['session_lifetime'] = $this->resolveSessionLifetime($entry['session_name']);
                $entry['storage_target'] = $this->sessionStorageTarget(
                    (string) $backend['save_method'],
                    (string) $backend['save_path'],
                    (string) $backend['key_prefix'],
                    $entry['session_name'],
                );
                $entry['validate'] = [
                    'remote_addr' => (bool) $session->useValidateRemoteAddr(),
                    'http_via' => (bool) $session->useValidateHttpVia(),
                    'x_forwarded_for' => (bool) $session->useValidateHttpXForwardedFor(),
                    'user_agent' => (bool) $session->useValidateHttpUserAgent(),
                ];
            } catch (\Throwable) {
            }

            $messages = [];
            $data = [];
            try {
                $rawData = $session->getData();
                if (is_array($rawData)) {
                    $data = $rawData;
                    $collection = $data['messages'] ?? null;
                    unset($data['messages']);
                    if ($collection instanceof Mage_Core_Model_Message_Collection) {
                        foreach (array_slice($collection->getItems(), 0, 20) as $message) {
                            $messages[] = [
                                'type' => (string) $message->getType(),
                                'text' => $this->_bounds->truncate($message->getText()),
                            ];
                        }
                    }
                }
            } catch (\Throwable) {
            }

            $entry['messages'] = $messages;
            $entry['data_keys'] = count($data);
            $entry['data'] = $this->_bounds->sanitizeValue($data, 0, 30);
            $sessions[] = $entry;
        }

        return [
            'count' => count($sessions),
            'backend' => $backend,
            'sessions' => $sessions,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function buildSessionBackend(): array
    {
        $saveMethod = 'files';
        $savePath = (string) Mage::getBaseDir('session');
        $redisDsn = '';
        $keyPrefix = '';
        $handler = \Symfony\Component\HttpFoundation\Session\Storage\Handler\NativeFileSessionHandler::class;
        try {
            if (Mage::isInstalled()) {
                $config = Mage::getConfig();
                if ($config !== null) {
                    $saveNode = $config->getNode(Mage_Core_Model_Session_Abstract::XML_NODE_SESSION_SAVE);
                    if ($saveNode instanceof Mage_Core_Model_Config_Element && (string) $saveNode !== '') {
                        $saveMethod = (string) $saveNode;
                    }
                    $pathNode = $config->getNode(Mage_Core_Model_Session_Abstract::XML_NODE_SESSION_SAVE_PATH);
                    if ($pathNode instanceof Mage_Core_Model_Config_Element && (string) $pathNode !== '') {
                        $savePath = (string) $pathNode;
                    }
                    if ($saveMethod === 'redis') {
                        $handler = \Symfony\Component\HttpFoundation\Session\Storage\Handler\RedisSessionHandler::class;
                        $redisNode = $config->getNode('global/redis_session');
                        if ($redisNode instanceof Mage_Core_Model_Config_Element) {
                            $redisDsn = $this->maskSessionDsn((string) $redisNode->dsn);
                            $keyPrefix = (string) $redisNode->key_prefix;
                        }
                    }
                }
            }
        } catch (\Throwable) {
        }

        $lazyStart = false;
        try {
            $lazyStart = Mage::getStoreConfigFlag(Mage_Core_Model_Session_Abstract::XML_PATH_LAZY);
        } catch (\Throwable) {
        }

        return [
            'save_method' => $saveMethod,
            'handler' => $handler,
            'save_path' => $savePath,
            'redis_dsn' => $redisDsn,
            'key_prefix' => $keyPrefix,
            'frontend_lifetime' => $this->resolveSessionLifetime(Mage_Core_Controller_Front_Action::SESSION_NAMESPACE),
            'admin_lifetime' => $this->resolveSessionLifetime(Mage_Adminhtml_Controller_Action::SESSION_NAMESPACE),
            'lazy_start' => $lazyStart,
        ];
    }

    private function resolveSessionLifetime(string $sessionName): int
    {
        try {
            $store = $sessionName === Mage_Adminhtml_Controller_Action::SESSION_NAMESPACE
                ? Mage_Core_Model_Store::ADMIN_CODE
                : null;
            return Mage_Core_Model_Session_Abstract::resolveConfiguredSessionLifetime($sessionName, false, $store);
        } catch (\Throwable) {
            return 0;
        }
    }

    private function sessionStorageTarget(string $saveMethod, string $savePath, string $keyPrefix, string $sessionName): string
    {
        $keyspace = $sessionName === Mage_Core_Controller_Front_Action::SESSION_NAMESPACE ? '' : $sessionName;
        if ($saveMethod === 'redis') {
            return $keyPrefix . ($keyspace !== '' ? $keyspace . ':' : '');
        }
        return $savePath !== '' ? $savePath . ($keyspace !== '' ? DIRECTORY_SEPARATOR . $keyspace : '') : '';
    }

    private function maskSessionDsn(string $dsn): string
    {
        return (string) preg_replace('#(://)[^/@]+@#', '$1***@', $dsn);
    }

    /**
     * @param array<string, mixed> $queries
     * @param array<string, mixed> $cache
     * @param array<string, mixed> $layout
     * @param array<string, mixed> $logs
     * @param array<string, mixed> $exceptions
     * @param array<string, mixed> $meta
     * @return array{items: list<array<string, mixed>>, count: int, omitted: int}
     */
    private function buildFindings(
        array $queries,
        array $cache,
        array $layout,
        array $logs,
        array $exceptions,
        array $meta,
    ): array {
        $items = [];

        $repeatedGroups = is_array($queries['repeated_groups'] ?? null) ? $queries['repeated_groups'] : [];
        $groupFindings = 0;
        foreach ($repeatedGroups as $group) {
            if ($groupFindings >= 10) {
                break;
            }

            if (!(bool) ($group['n_plus_one_candidate'] ?? false)) {
                continue;
            }
            $items[] = [
                'id' => 'n_plus_one_candidate',
                'severity' => 'warning',
                'core' => (bool) ($group['core'] ?? false),
                'title' => 'Repeated query: N+1 candidate',
                'message' => sprintf(
                    '%d executions of the same SQL shape (%d distinct value sets).',
                    (int) ($group['count'] ?? 0),
                    (int) ($group['distinct_values'] ?? $group['distinct_bindings'] ?? 0),
                ),
                'evidence' => [
                    'count' => (int) ($group['count'] ?? 0),
                    'distinct_values' => (int) ($group['distinct_values'] ?? $group['distinct_bindings'] ?? 0),
                    'distinct_bindings' => (int) ($group['distinct_bindings'] ?? 0),
                    'total_duration_ms' => $group['total_duration_ms'] ?? 0,
                    'max_duration_ms' => $group['max_duration_ms'] ?? 0,
                    'sql' => $group['sql'] ?? '',
                    'shape' => $group['shape'] ?? '',
                    'callsite' => $group['callsite'] ?? [],
                ],
                'next_check' => 'Load the related records in one query or eager-load them around the call site.',
            ];
            $groupFindings++;
        }

        $slowThreshold = (float) $this->_helper->getSlowQueryMs();
        $slowQueries = [];
        foreach (is_array($queries['items'] ?? null) ? $queries['items'] : [] as $query) {
            if ((float) ($query['duration_ms'] ?? 0) >= $slowThreshold) {
                $slowQueries[] = $query;
            }
        }
        usort($slowQueries, static fn(array $a, array $b): int => (float) $b['duration_ms'] <=> (float) $a['duration_ms']);
        foreach (array_slice($slowQueries, 0, 10) as $query) {
            $items[] = [
                'id' => 'slow_query',
                'severity' => 'warning',
                'core' => (bool) ($query['core'] ?? false),
                'title' => 'Slow query',
                'message' => sprintf('Query took %.2f ms (threshold %d ms).', (float) $query['duration_ms'], (int) $slowThreshold),
                'evidence' => [
                    'seq' => $query['seq'] ?? 0,
                    'duration_ms' => $query['duration_ms'] ?? 0,
                    'sql' => $query['sql'] ?? '',
                    'bindings' => $query['bindings'] ?? [],
                    'callsite' => $query['callsite'] ?? [],
                ],
                'next_check' => 'Inspect the query plan and the call site; check indexes on the filtered columns.',
            ];
        }

        if ((float) ($meta['duration_ms'] ?? 0) >= (float) $this->_helper->getSlowRequestMs()) {
            $items[] = [
                'id' => 'slow_request',
                'severity' => 'warning',
                'title' => 'Slow request',
                'message' => sprintf(
                    'Request took %.2f ms (threshold %d ms).',
                    (float) $meta['duration_ms'],
                    $this->_helper->getSlowRequestMs(),
                ),
                'evidence' => [
                    'duration_ms' => $meta['duration_ms'],
                    'queries' => $queries['count'] ?? 0,
                    'query_time_ms' => $queries['total_duration_ms'] ?? 0,
                ],
                'next_check' => 'Use the timeline to find the dominant block, query or external call.',
            ];
        }

        $slowBlockThreshold = (float) $this->_helper->getSlowBlockMs();
        $slowUncachedBlocks = [];
        foreach (is_array($layout['blocks'] ?? null) ? $layout['blocks'] : [] as $block) {
            if ((string) ($block['cache_scope'] ?? '') !== 'none') {
                continue;
            }
            if ((string) ($block['name'] ?? '') === 'root') {
                continue;
            }
            if (($block['template'] ?? '') === '' && ($block['template_file'] ?? '') === '') {
                continue;
            }
            $selfMs = (float) ($block['self_render_ms'] ?? $block['render_ms'] ?? 0);
            if ($selfMs >= $slowBlockThreshold) {
                $slowUncachedBlocks[] = $block + ['finding_ms' => $selfMs];
            }
        }
        usort($slowUncachedBlocks, static fn(array $a, array $b): int => (float) $b['finding_ms'] <=> (float) $a['finding_ms']);
        foreach (array_slice($slowUncachedBlocks, 0, 10) as $block) {
            $items[] = [
                'id' => 'slow_uncached_block',
                'severity' => 'warning',
                'core' => (bool) ($block['core'] ?? false),
                'title' => 'Slow uncached template block',
                'message' => sprintf(
                    'Block "%s" rendered %.2f ms of own work without cache (%.2f ms including children; threshold %d ms).',
                    (string) ($block['name'] ?? ''),
                    (float) ($block['self_render_ms'] ?? $block['render_ms'] ?? 0),
                    (float) ($block['render_ms'] ?? 0),
                    (int) $slowBlockThreshold,
                ),
                'evidence' => [
                    'name' => $block['name'] ?? '',
                    'class' => $block['class'] ?? '',
                    'template' => $block['template'] ?? '',
                    'template_file' => $block['template_file'] ?? '',
                    'self_render_ms' => $block['self_render_ms'] ?? $block['render_ms'] ?? 0,
                    'render_ms' => $block['render_ms'] ?? 0,
                    'cache_scope' => 'none',
                    'core' => (bool) ($block['core'] ?? false),
                ],
                'next_check' => 'Check whether the block can declare cache_lifetime and cache tags, or move expensive work out of its template and child blocks.',
            ];
        }

        if ((int) ($cache['reads'] ?? 0) >= 5 && (float) ($cache['miss_rate'] ?? 0) >= 0.8) {
            $items[] = [
                'id' => 'high_cache_miss_rate',
                'severity' => 'warning',
                'title' => 'High cache miss rate',
                'message' => sprintf(
                    '%d cache misses out of %d reads (%.0f%%).',
                    (int) $cache['misses'],
                    (int) $cache['reads'],
                    ((float) $cache['miss_rate']) * 100,
                ),
                'evidence' => [
                    'hits' => $cache['hits'] ?? 0,
                    'misses' => $cache['misses'] ?? 0,
                    'miss_rate' => $cache['miss_rate'] ?? 0,
                ],
                'next_check' => 'Inspect the cache operations tab and verify warm-up or tagging of the missing keys.',
            ];
        }

        foreach (array_slice(is_array($exceptions['items'] ?? null) ? $exceptions['items'] : [], 0, 5) as $exception) {
            $items[] = [
                'id' => 'exception',
                'severity' => 'error',
                'title' => 'Exception captured',
                'message' => sprintf('%s: %s', (string) ($exception['class'] ?? ''), (string) ($exception['message'] ?? '')),
                'evidence' => [
                    'class' => $exception['class'] ?? '',
                    'file' => $exception['file'] ?? '',
                    'line' => $exception['line'] ?? 0,
                ],
                'next_check' => 'Open the exceptions tab for the stack trace and fix the root cause.',
            ];
        }

        $errorLogs = [];
        foreach (is_array($logs['items'] ?? null) ? $logs['items'] : [] as $log) {
            $level = strtoupper((string) ($log['level'] ?? ''));
            if (in_array($level, ['ERROR', 'CRITICAL', 'ALERT', 'EMERGENCY'], true)
                || (int) ($log['level_value'] ?? 0) >= 400
            ) {
                $errorLogs[] = $log;
            }
        }
        if ($errorLogs !== []) {
            $first = $errorLogs[0];
            $items[] = [
                'id' => 'error_logs',
                'severity' => 'error',
                'title' => 'Error log entries',
                'message' => sprintf('%d error log entries written during the request.', count($errorLogs)),
                'evidence' => [
                    'count' => count($errorLogs),
                    'file' => $first['file'] ?? '',
                    'message' => $first['message'] ?? '',
                    'callsite' => $first['callsite'] ?? [],
                ],
                'next_check' => 'Inspect the logs tab and the originating call site.',
            ];
        }

        $warnings = is_array($layout['warnings'] ?? null) ? $layout['warnings'] : [];
        if ($warnings !== []) {
            $items[] = [
                'id' => 'layout_warnings',
                'severity' => 'warning',
                'title' => 'Layout warnings',
                'message' => sprintf('%d layout blocks with unresolved templates.', count($warnings)),
                'evidence' => [
                    'count' => count($warnings),
                    'first' => $warnings[0],
                ],
                'next_check' => 'Check the layout tab and the template fallback chain for the listed blocks.',
            ];
        }

        $severityOrder = ['error' => 0, 'warning' => 1, 'info' => 2];
        usort($items, static fn(array $a, array $b): int => ($severityOrder[$a['severity']] ?? 9) <=> ($severityOrder[$b['severity']] ?? 9));
        $total = count($items);
        $maxFindings = $this->_helper->getMaxFindings();
        $items = array_slice($items, 0, $maxFindings);

        return [
            'items' => $items,
            'count' => $total,
            'omitted' => max(0, $total - $maxFindings),
        ];
    }

    private function normalizeSql(string $sql): string
    {
        $shape = (string) preg_replace("/'(?:[^'\\\\]|\\\\.|'')*'/s", '?', $sql);
        $shape = (string) preg_replace('/\b0x[0-9a-f]+\b/i', '?', $shape);
        $shape = (string) preg_replace('/(?<![\w?])-?\d+(?:\.\d+)?(?![\w?])/', '?', $shape);
        $shape = (string) preg_replace('/\s+/', ' ', trim($shape));

        return $shape;
    }

    /**
     * @param array<mixed> $bindings
     * @return array{hash: string, complete: bool}
     */
    private function queryValueSignature(string $sql, array $bindings): array
    {
        $literals = [];
        $work = preg_replace_callback(
            "/'(?:[^'\\\\]|\\\\.|'')*'/s",
            static function (array $match) use (&$literals): string {
                $literals[] = 's:' . substr($match[0], 1, -1);
                return '?';
            },
            $sql,
        );
        $work = preg_replace_callback(
            '/\b0x[0-9a-f]+\b/i',
            static function (array $match) use (&$literals): string {
                $literals[] = 'h:' . strtolower($match[0]);
                return '?';
            },
            $work ?? $sql,
        );
        preg_replace_callback(
            '/(?<![\w?])-?\d+(?:\.\d+)?(?![\w?])/',
            static function (array $match) use (&$literals): string {
                $literals[] = 'n:' . $match[0];
                return '?';
            },
            $work ?? $sql,
        );

        return [
            'hash' => md5(serialize(['literals' => $literals, 'bindings' => $bindings])),
            'complete' => !str_contains($sql, '...[truncated]'),
        ];
    }

    private function bindingHash(array $bindings): string
    {
        return md5(serialize($bindings));
    }

    /**
     * @param array<mixed> $callsite
     */
    private function callSiteKey(array $callsite): string
    {
        $first = $callsite[0] ?? null;
        if (!is_array($first)) {
            return 'unknown';
        }

        return (string) ($first['file'] ?? '') . ':' . (string) ($first['line'] ?? '');
    }
}
