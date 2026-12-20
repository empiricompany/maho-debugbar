<?php

/**
 * Read-only platform information and explicit developer tool actions.
 *
 * SPDX-FileCopyrightText: 2026 Empiricompany <https://empiricompany.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package MM_DebugBar
 */

declare(strict_types=1);

class MM_DebugBar_Model_Platform
{
    private const array HINT_PATHS = [
        'dev/debug/template_hints',
        'dev/debug/template_hints_blocks',
        'dev/debug/template_hints_admin',
        'dev/debug/template_hints_blocks_admin',
    ];

    /**
     * @return array<string, mixed>
     */
    public function getInfo(): array
    {
        $extensions = get_loaded_extensions();
        sort($extensions);

        $modules = [];
        try {
            $config = Mage::getConfig();
            $modulesNode = $config !== null ? $config->getNode('modules') : false;
            if ($modulesNode) {
                foreach ($modulesNode->children() as $moduleName => $moduleConfig) {
                    $active = strtolower((string) ($moduleConfig->active ?? ''));
                    if (!in_array($active, ['true', '1'], true)) {
                        continue;
                    }
                    $depends = [];
                    if (isset($moduleConfig->depends)) {
                        foreach ($moduleConfig->depends->children() as $dependency) {
                            $depends[] = $dependency->getName();
                        }
                    }
                    $modules[] = [
                        'name' => (string) $moduleName,
                        'version' => (string) ($moduleConfig->version ?? ''),
                        'code_pool' => (string) ($moduleConfig->codePool ?? ''),
                        'depends' => $depends,
                    ];
                }
            }
        } catch (\Throwable) {
        }
        usort($modules, static fn(array $a, array $b): int => strcmp($a['name'], $b['name']));

        $stores = $this->getStores();
        $rewrites = $this->getRewrites();
        $cronJobs = $this->getCronJobs();

        $hints = [];
        foreach (self::HINT_PATHS as $path) {
            try {
                $hints[$path] = Mage::getStoreConfigFlag($path);
            } catch (\Throwable) {
                $hints[$path] = false;
            }
        }

        return [
            'php' => [
                'version' => PHP_VERSION,
                'sapi' => PHP_SAPI,
                'memory_limit' => (string) ini_get('memory_limit'),
                'max_execution_time' => (string) ini_get('max_execution_time'),
                'extensions' => $extensions,
            ],
            'maho' => [
                'version' => (string) Mage::getVersion(),
                'build' => \Maho\Build\Info::get()->getBuild(),
                'commit' => \Maho\Build\Info::get()->getCommit(),
                'developer_mode' => (bool) Mage::getIsDeveloperMode(),
            ],
            'database' => [
                'backend' => Mage::helper('debugbar')->getDatabaseBackend(),
            ],
            'cache' => [
                'backend' => Mage::helper('debugbar')->getCacheBackend(),
            ],
            'template_hints' => $hints,
            'modules' => $modules,
            'module_count' => count($modules),
            'stores' => $stores,
            'store_count' => count($stores),
            'website_count' => count(array_unique(array_column($stores, 'website_id'))),
            'store_group_count' => count(array_unique(array_map(
                static fn(array $store): string => $store['website_id'] . ':' . $store['group_id'],
                $stores,
            ))),
            'rewrites' => $rewrites,
            'rewrite_count' => count($rewrites),
            'rewrite_conflicts' => count(array_filter($rewrites, static fn(array $rewrite): bool => (bool) $rewrite['conflict'])),
            'cron_jobs' => $cronJobs,
            'cron_job_count' => count($cronJobs),
            'extension_count' => count($extensions),
            'health' => $this->getHealthResults(),
        ];
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function getStores(): array
    {
        $stores = [];
        try {
            foreach (Mage::app()->getWebsites() as $website) {
                $groups = $website->getGroups();
                if (!is_array($groups)) {
                    continue;
                }
                foreach ($groups as $group) {
                    $groupStores = $group->getStores();
                    if (!is_array($groupStores)) {
                        continue;
                    }
                    foreach ($groupStores as $store) {
                        $stores[] = [
                            'website_id' => (int) $website->getId(),
                            'website_code' => (string) $website->getCode(),
                            'website_name' => (string) $website->getName(),
                            'website_default' => (bool) $website->getIsDefault(),
                            'group_id' => (int) $group->getId(),
                            'group_name' => (string) $group->getName(),
                            'store_id' => (int) $store->getId(),
                            'store_code' => (string) $store->getCode(),
                            'store_name' => (string) $store->getName(),
                            'store_active' => (bool) $store->getIsActive(),
                        ];
                    }
                }
            }
        } catch (\Throwable) {
        }
        usort($stores, static fn(array $a, array $b): int => [$a['website_id'], $a['group_id'], $a['store_id']] <=> [$b['website_id'], $b['group_id'], $b['store_id']]);
        return $stores;
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function getRewrites(): array
    {
        $rewrites = [];
        try {
            $config = Mage::getConfig();
            if ($config === null) {
                return [];
            }
            foreach (['model', 'block', 'helper'] as $type) {
                $groupsNode = $config->getNode("global/{$type}s");
                if (!$groupsNode) {
                    continue;
                }
                foreach ($groupsNode->children() as $group => $groupConfig) {
                    if (!isset($groupConfig->rewrite)) {
                        continue;
                    }
                    $groupNode = $config->getNode("global/{$type}s/{$group}");
                    $groupClass = $groupNode ? $groupNode->getClassName() : 'mage_' . $group . '_' . $type;
                    foreach ($groupConfig->rewrite->children() as $class => $rewriteClass) {
                        $alias = $group . '/' . $class;
                        if (!isset($rewrites[$alias])) {
                            $rewrites[$alias] = [
                                'alias' => $alias,
                                'type' => $type,
                                'original_class' => uc_words($groupClass . '_' . $class),
                                'rewrites' => [],
                                'conflict' => false,
                            ];
                        }
                        $rewrites[$alias]['rewrites'][] = (string) $rewriteClass;
                        $rewrites[$alias]['conflict'] = count($rewrites[$alias]['rewrites']) > 1;
                    }
                }
            }
        } catch (\Throwable) {
        }
        ksort($rewrites);
        return array_values($rewrites);
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function getCronJobs(): array
    {
        $jobs = [];
        $result = [];
        try {
            $config = Mage::getConfig();
            if ($config === null) {
                return [];
            }
            foreach (['crontab/jobs', 'default/crontab/jobs'] as $path) {
                $node = $config->getNode($path);
                if ($node) {
                    $nodeJobs = $node->asArray();
                    if (is_array($nodeJobs)) {
                        $jobs = array_merge($jobs, $nodeJobs);
                    }
                }
            }
            foreach ($jobs as $jobName => $jobConfig) {
                if (!is_array($jobConfig)) {
                    continue;
                }
                $configPath = $jobConfig['schedule']['config_path'] ?? null;
                $schedule = (string) ($jobConfig['schedule']['cron_expr'] ?? '');
                if ($schedule === '' && is_string($configPath) && $configPath !== '') {
                    $resolved = Mage::getStoreConfig($configPath);
                    $schedule = is_string($resolved) ? $resolved : '';
                }
                $result[(string) $jobName] = [
                    'name' => (string) $jobName,
                    'model' => (string) ($jobConfig['run']['model'] ?? ''),
                    'schedule' => $schedule,
                    'config_path' => $configPath,
                    'module' => null,
                    'source' => 'xml',
                ];
            }
            $compiledCron = \Maho::getCompiledAttributes()['crontab'] ?? [];
            foreach ($compiledCron as $jobName => $jobConfig) {
                if (!is_array($jobConfig)) {
                    continue;
                }
                $alias = (string) ($jobConfig['alias'] ?? '');
                $method = (string) ($jobConfig['method'] ?? '');
                $schedule = (string) ($jobConfig['schedule'] ?? '');
                $configPath = $jobConfig['config_path'] ?? ($jobConfig['configPath'] ?? null);
                if ($schedule === '' && is_string($configPath) && $configPath !== '') {
                    $resolved = Mage::getStoreConfig($configPath);
                    $schedule = is_string($resolved) ? $resolved : '';
                }
                $result[(string) $jobName] = [
                    'name' => (string) $jobName,
                    'model' => $alias !== '' && $method !== '' ? $alias . '::' . $method : '',
                    'schedule' => $schedule,
                    'config_path' => $configPath,
                    'module' => $jobConfig['module'] ?? null,
                    'source' => 'attribute',
                ];
            }
        } catch (\Throwable) {
        }
        ksort($result, SORT_NATURAL | SORT_FLAG_CASE);
        return array_values($result);
    }

    /**
     * @return array{checks: array<int, array{check: string, severity: string, details: string}>, summary: array{total: int, ok: int, warning: int, error: int}}
     */
    private function getHealthResults(): array
    {
        $checks = [];
        try {
            if (!defined('MAHO_ROOT_DIR')) {
                define('MAHO_ROOT_DIR', \Maho::getBasePath());
            }
            if (!defined('MAHO_PUBLIC_DIR')) {
                define('MAHO_PUBLIC_DIR', \Maho::getBasePath() . '/public');
            }
            if (class_exists(\MahoCLI\Commands\HealthCheck::class)) {
                $checks = \MahoCLI\Commands\HealthCheck::getCheckResults();
            }
        } catch (\Throwable) {
        }
        $summary = ['total' => count($checks), 'ok' => 0, 'warning' => 0, 'error' => 0];
        foreach ($checks as $check) {
            $severity = strtolower((string) ($check['severity'] ?? 'ok'));
            if (isset($summary[$severity])) {
                $summary[$severity]++;
            }
        }
        return ['checks' => $checks, 'summary' => $summary];
    }

    /**
     * @return array{message: string}
     */
    public function runAction(string $action): array
    {
        if ($action === 'persistent-history-on' || $action === 'persistent-history-off') {
            $value = $action === 'persistent-history-on' ? '1' : '0';
            $config = Mage::getConfig();
            if ($config === null) {
                throw new \RuntimeException('Configuration is not available.');
            }
            $config->saveConfig('dev/debugbar/persistent_history', $value);
            Mage::app()->getCache()->flush();
            Mage::app()->cleanCache();
            return ['message' => $value === '1'
                ? 'Persistent history enabled; captured requests will stay in History.'
                : 'Persistent history disabled; only the latest captured request profile will remain in History.'];
        }
        if ($action === 'clear-history') {
            $removed = (new MM_DebugBar_Model_Storage())->clear();
            return ['message' => 'Cleared ' . $removed . ' retained request profile' . ($removed === 1 ? '' : 's') . '.'];
        }
        if ($action === 'flush-cache') {
            Mage::app()->getCache()->flush();
            Mage::app()->cleanCache();
            return ['message' => 'Cache flushed.'];
        }
        if ($action === 'template-hints-on' || $action === 'template-hints-off') {
            $value = $action === 'template-hints-on' ? '1' : '0';
            $config = Mage::getConfig();
            if ($config === null) {
                throw new \RuntimeException('Configuration is not available.');
            }
            foreach (self::HINT_PATHS as $path) {
                $config->saveConfig($path, $value);
            }
            Mage::app()->getCache()->flush();
            Mage::app()->cleanCache();
            return ['message' => $action === 'template-hints-on'
                ? 'Template hints enabled for frontend and admin.'
                : 'Template hints disabled for frontend and admin.'];
        }
        throw new \InvalidArgumentException('Unknown developer tool action.');
    }
}
