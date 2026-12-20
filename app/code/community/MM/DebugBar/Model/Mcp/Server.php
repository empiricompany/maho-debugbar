<?php

/**
 * MCP stdio server exposing retained debug bar profiles to coding agents.
 *
 * SPDX-FileCopyrightText: 2026 Empiricompany <https://empiricompany.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package MM_DebugBar
 */

declare(strict_types=1);

use React\EventLoop\Loop;
use React\EventLoop\LoopInterface;

class MM_DebugBar_Model_Mcp_Server
{
    private const string PROTOCOL_VERSION = '2024-11-05';

    private const string JSONRPC_VERSION = '2.0';

    private const int MAX_BYTES = 100000;

    private const int DEFAULT_LIMIT = 20;

    private const int MAX_LIMIT = 100;

    private LoopInterface $_loop;

    private Maho_Intelligence_Model_Mcp_Transport $_transport;

    /** @var array<string, array{description: string, inputSchema: array<string, mixed>}> */
    private array $_tools = [];

    public function run(): void
    {
        $this->_loop = Loop::get();
        $this->_transport = new Maho_Intelligence_Model_Mcp_Transport($this->_loop);
        $this->registerTools();

        $this->_transport->listen(
            onMessage: $this->handleMessage(...),
            onClose: $this->_loop->stop(...),
        );

        $this->_loop->run();
    }

    private function registerTools(): void
    {
        $this->addTool(
            'list_debug_profiles',
            'List retained Maho Debug Bar request profiles, newest first. Returns id, request summary, duration, query count and findings count.',
            [
                'type' => 'object',
                'properties' => [
                    'limit' => ['type' => 'integer', 'description' => 'Maximum profiles to return (default 20, max 50)'],
                ],
            ],
        );

        $this->addTool(
            'get_debug_profile_inspector',
            'Get one inspector section of a debug profile. Inspectors: overview, request, timeline, queries, layout, cache, session, logs, exceptions, emails, findings. List sections support cursor/limit pagination.',
            [
                'type' => 'object',
                'properties' => [
                    'profile_id' => ['type' => 'string', 'description' => 'Profile UUID'],
                    'inspector' => ['type' => 'string', 'description' => 'Inspector name', 'default' => 'overview'],
                    'cursor' => ['type' => 'integer', 'description' => 'Pagination cursor offset (default 0)'],
                    'limit' => ['type' => 'integer', 'description' => 'Page size (default 20, max 100)'],
                ],
                'required' => ['profile_id'],
            ],
        );

        $this->addTool(
            'inspect_debug_queries',
            'Inspect SQL queries captured in a profile. Filter by all, repeated, slow or error, search SQL and bindings, sort by execution or duration, and paginate the results.',
            [
                'type' => 'object',
                'properties' => [
                    'profile_id' => ['type' => 'string', 'description' => 'Profile UUID'],
                    'filter' => ['type' => 'string', 'description' => 'all, repeated, slow or error', 'default' => 'all'],
                    'search' => ['type' => 'string', 'description' => 'Optional case-insensitive search over SQL, bindings and call site'],
                    'sort' => ['type' => 'string', 'description' => 'execution or duration', 'default' => 'execution'],
                    'cursor' => ['type' => 'integer', 'description' => 'Pagination cursor offset (default 0)'],
                    'limit' => ['type' => 'integer', 'description' => 'Page size (default 20, max 100)'],
                ],
                'required' => ['profile_id'],
            ],
        );

        $this->addTool(
            'get_debug_findings',
            'Get deterministic findings for a profile (repeated queries and N+1 candidates, slow queries, slow request, high cache miss rate, exceptions, error logs, layout warnings).',
            [
                'type' => 'object',
                'properties' => [
                    'profile_id' => ['type' => 'string', 'description' => 'Profile UUID'],
                    'severity' => ['type' => 'string', 'description' => 'Optional filter: error, warning or info'],
                    'cursor' => ['type' => 'integer', 'description' => 'Pagination cursor offset (default 0)'],
                    'limit' => ['type' => 'integer', 'description' => 'Page size (default 20, max 100)'],
                ],
                'required' => ['profile_id'],
            ],
        );

        $this->addTool(
            'get_debug_profile_data',
            'Read a raw profile value by JSON Pointer path (for example /queries/items/0/sql or /layout/handles). Array values are paginated with cursor/limit.',
            [
                'type' => 'object',
                'properties' => [
                    'profile_id' => ['type' => 'string', 'description' => 'Profile UUID'],
                    'path' => ['type' => 'string', 'description' => 'JSON Pointer path inside the profile (empty for root)'],
                    'cursor' => ['type' => 'integer', 'description' => 'Pagination cursor offset for array values (default 0)'],
                    'limit' => ['type' => 'integer', 'description' => 'Page size for array values (default 20, max 100)'],
                ],
                'required' => ['profile_id'],
            ],
        );
    }

    /**
     * @param array<string, mixed> $inputSchema
     */
    private function addTool(string $name, string $description, array $inputSchema): void
    {
        $this->_tools[$name] = [
            'description' => $description,
            'inputSchema' => $inputSchema,
        ];
    }

    /**
     * @param array<string, mixed> $message
     */
    private function handleMessage(array $message): void
    {
        $method = $message['method'] ?? null;
        $id = $message['id'] ?? null;
        $params = is_array($message['params'] ?? null) ? $message['params'] : [];

        if ($id === null) {
            return;
        }

        [$found, $result] = match ($method) {
            'initialize' => [true, $this->handleInitialize()],
            'ping' => [true, new \stdClass()],
            'tools/list' => [true, $this->handleToolsList()],
            'tools/call' => [true, $this->handleToolsCall($params)],
            default => [false, null],
        };

        if (!$found) {
            $this->sendError($id, -32601, 'Method not found: ' . (string) $method);
            return;
        }

        $this->sendResult($id, $result);
    }

    /**
     * @return array<string, mixed>
     */
    private function handleInitialize(): array
    {
        return [
            'protocolVersion' => self::PROTOCOL_VERSION,
            'capabilities' => [
                'tools' => ['listChanged' => false],
            ],
            'serverInfo' => [
                'name' => 'maho-debugbar',
                'version' => Mage::getVersion() . ' (' . \Maho\Build\Info::get()->getBuild() . ')',
            ],
            'instructions' => 'Read-only access to retained Maho Debug Bar profiles. Profiles are short-lived and local to the installation. Start with list_debug_profiles, then get_debug_profile_inspector, inspect_debug_queries or get_debug_findings.',
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function handleToolsList(): array
    {
        $tools = [];
        foreach ($this->_tools as $name => $tool) {
            $tools[] = [
                'name' => $name,
                'description' => $tool['description'],
                'inputSchema' => $tool['inputSchema'],
            ];
        }

        return ['tools' => $tools];
    }

    /**
     * @param array<string, mixed> $params
     * @return array{content: list<array{type: string, text: string}>, isError?: bool}
     */
    private function handleToolsCall(array $params): array
    {
        $name = (string) ($params['name'] ?? '');
        $arguments = is_array($params['arguments'] ?? null) ? $params['arguments'] : [];

        try {
            $result = match ($name) {
                'list_debug_profiles' => $this->toolListProfiles($arguments),
                'get_debug_profile_inspector' => $this->toolGetInspector($arguments),
                'inspect_debug_queries' => $this->toolInspectQueries($arguments),
                'get_debug_findings' => $this->toolGetFindings($arguments),
                'get_debug_profile_data' => $this->toolGetProfileData($arguments),
                default => throw new \InvalidArgumentException('Unknown tool: ' . $name),
            };
            $text = json_encode($result, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR);
            if (strlen($text) > self::MAX_BYTES) {
                $text = json_encode([
                    'version' => 2,
                    'status' => 'partial',
                    'error' => 'Response exceeded the byte limit. Use a lower limit or a more specific JSON Pointer path.',
                    'limit_bytes' => self::MAX_BYTES,
                ], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
            }

            return ['content' => [['type' => 'text', 'text' => $text]]];
        } catch (\Throwable $e) {
            return [
                'content' => [['type' => 'text', 'text' => 'Error: ' . $e->getMessage()]],
                'isError' => true,
            ];
        }
    }

    /**
     * @param array<string, mixed> $args
     * @return array<string, mixed>
     */
    private function toolListProfiles(array $args): array
    {
        $limit = min(50, max(1, (int) ($args['limit'] ?? self::DEFAULT_LIMIT)));
        $profiles = (new MM_DebugBar_Model_Storage())->listProfiles($limit);
        $items = [];
        foreach ($profiles as $profile) {
            $request = $profile['request'];
            $meta = $profile['meta'];
            $queries = $profile['queries'];
            $items[] = [
                'id' => $profile['id'],
                'captured_at' => gmdate('c', (int) $profile['captured_at']),
                'method' => $request['method'] ?? '',
                'path' => $request['path'] ?? '',
                'status_code' => $request['status_code'] ?? 0,
                'area' => $request['area'] ?? '',
                'duration_ms' => $meta['duration_ms'] ?? 0,
                'queries' => $queries['count'] ?? 0,
                'repeated_groups' => $queries['repeated_groups'] ?? 0,
                'findings' => $profile['findings'] ?? 0,
                'size' => $profile['size'] ?? 0,
            ];
        }

        return [
            'version' => 2,
            'status' => 'ok',
            'data' => [
                'profiles' => $items,
                'count' => count($items),
                'limit' => $limit,
            ],
        ];
    }

    /**
     * @param array<string, mixed> $args
     * @return array<string, mixed>
     */
    private function toolGetInspector(array $args): array
    {
        $profileId = (string) ($args['profile_id'] ?? '');
        $inspector = strtolower((string) ($args['inspector'] ?? 'overview'));
        $cursor = max(0, (int) ($args['cursor'] ?? 0));
        $limit = $this->clampLimit($args['limit'] ?? null);
        $loaded = $this->loadProfile($profileId);
        if ($loaded === null) {
            return $this->notFound($profileId);
        }

        $profile = $loaded;
        if ($inspector === 'overview') {
            return [
                'version' => 2,
                'status' => 'ok',
                'data' => [
                    'profile_id' => $profileId,
                    'inspector' => 'overview',
                    'meta' => $profile['meta'] ?? [],
                    'request' => $profile['request'] ?? [],
                    'counts' => [
                        'queries' => $profile['queries']['count'] ?? 0,
                        'repeated_groups' => count($profile['queries']['repeated_groups'] ?? []),
                        'layout_blocks' => $profile['layout']['block_count'] ?? 0,
                        'cache_operations' => $profile['cache']['count'] ?? 0,
                        'logs' => $profile['logs']['count'] ?? 0,
                        'exceptions' => $profile['exceptions']['count'] ?? 0,
                        'emails' => $profile['emails']['count'] ?? 0,
                        'findings' => $profile['findings']['count'] ?? 0,
                    ],
                    'findings' => $profile['findings'] ?? [],
                ],
            ];
        }

        $map = [
            'request' => ['section' => $profile['request'] ?? [], 'list' => null],
            'timeline' => ['section' => $profile['timeline'] ?? [], 'list' => 'blocks'],
            'queries' => ['section' => $profile['queries'] ?? [], 'list' => 'items'],
            'layout' => ['section' => $profile['layout'] ?? [], 'list' => 'blocks'],
            'cache' => ['section' => $profile['cache'] ?? [], 'list' => 'items'],
            'session' => ['section' => $profile['session'] ?? [], 'list' => 'sessions'],
            'logs' => ['section' => $profile['logs'] ?? [], 'list' => 'items'],
            'exceptions' => ['section' => $profile['exceptions'] ?? [], 'list' => 'items'],
            'emails' => ['section' => $profile['emails'] ?? [], 'list' => 'items'],
            'findings' => ['section' => $profile['findings'] ?? [], 'list' => 'items'],
        ];

        if (!isset($map[$inspector])) {
            return [
                'version' => 2,
                'status' => 'error',
                'error' => 'Unknown inspector: ' . $inspector,
                'data' => null,
            ];
        }

        $section = is_array($map[$inspector]['section']) ? $map[$inspector]['section'] : [];
        $listKey = $map[$inspector]['list'];
        if ($listKey !== null && isset($section[$listKey]) && is_array($section[$listKey])) {
            $all = array_values($section[$listKey]);
            $total = count($all);
            $page = array_slice($all, $cursor, $limit);
            $next = $cursor + $limit < $total ? $cursor + $limit : null;
            $section[$listKey] = $page;
            $section['pagination'] = [
                'cursor' => $cursor,
                'limit' => $limit,
                'total' => $total,
                'next_cursor' => $next,
                'truncated' => $next !== null,
            ];
            if ($inspector === 'timeline' && isset($section['timers']) && is_array($section['timers'])) {
                $section['timers'] = array_slice(array_values($section['timers']), 0, 50);
                $section['timers_note'] = 'First 50 timers shown; use get_debug_profile_data /timeline/timers/N for the rest.';
            }
        }

        return [
            'version' => 2,
            'status' => 'ok',
            'data' => [
                'profile_id' => $profileId,
                'inspector' => $inspector,
                ...$section,
            ],
        ];
    }

    /**
     * @param array<string, mixed> $args
     * @return array<string, mixed>
     */
    private function toolInspectQueries(array $args): array
    {
        $profileId = (string) ($args['profile_id'] ?? '');
        $filter = strtolower((string) ($args['filter'] ?? 'all'));
        $search = strtolower(trim((string) ($args['search'] ?? '')));
        $sort = strtolower((string) ($args['sort'] ?? 'execution'));
        $cursor = max(0, (int) ($args['cursor'] ?? 0));
        $limit = $this->clampLimit($args['limit'] ?? null);
        $loaded = $this->loadProfile($profileId);
        if ($loaded === null) {
            return $this->notFound($profileId);
        }

        $queries = is_array($loaded['queries'] ?? null) ? $loaded['queries'] : [];
        $items = is_array($queries['items'] ?? null) ? array_values($queries['items']) : [];
        $groups = is_array($queries['repeated_groups'] ?? null) ? array_values($queries['repeated_groups']) : [];
        $repeatedShapes = [];
        foreach ($groups as $group) {
            if (isset($group['shape'])) {
                $repeatedShapes[(string) $group['shape']] = true;
            }
        }

        $items = array_values(array_filter($items, static function (array $item) use ($filter, $search, $repeatedShapes): bool {
            if ($filter === 'error' && empty($item['error'])) {
                return false;
            }
            if ($filter === 'slow' && (float) ($item['duration_ms'] ?? 0) < 100.0) {
                return false;
            }
            if ($filter === 'repeated' && !isset($repeatedShapes[(string) ($item['sql_shape'] ?? '')])) {
                return false;
            }
            if ($search !== '') {
                $haystack = strtolower(
                    (string) ($item['sql'] ?? '') . ' '
                    . json_encode($item['bindings'] ?? [], JSON_UNESCAPED_SLASHES)
                    . ' ' . json_encode($item['callsite'] ?? [], JSON_UNESCAPED_SLASHES),
                );
                if (!str_contains($haystack, $search)) {
                    return false;
                }
            }
            return true;
        }));

        if ($sort === 'duration') {
            usort($items, static fn(array $a, array $b): int => (float) ($b['duration_ms'] ?? 0) <=> (float) ($a['duration_ms'] ?? 0));
        } else {
            usort($items, static fn(array $a, array $b): int => (int) ($a['seq'] ?? 0) <=> (int) ($b['seq'] ?? 0));
        }

        $total = count($items);
        $page = array_slice($items, $cursor, $limit);
        $next = $cursor + $limit < $total ? $cursor + $limit : null;
        $selectedGroups = array_values(array_filter($groups, static function (array $group) use ($filter, $repeatedShapes): bool {
            return $filter !== 'repeated' || isset($repeatedShapes[(string) ($group['shape'] ?? '')]);
        }));
        $groupsShown = array_slice($selectedGroups, 0, 20);

        return [
            'version' => 2,
            'status' => 'ok',
            'data' => [
                'profile_id' => $profileId,
                'filter' => $filter,
                'sort' => $sort,
                'summary' => [
                    'count' => $queries['count'] ?? 0,
                    'total_duration_ms' => $queries['total_duration_ms'] ?? 0,
                    'omitted' => $queries['omitted'] ?? 0,
                    'repeated_groups' => count($groups),
                    'repeated_groups_total' => $queries['repeated_groups_total'] ?? count($groups),
                ],
                'repeated_groups' => $groupsShown,
                'repeated_groups_omitted' => max(0, count($selectedGroups) - count($groupsShown)),
                'items' => $page,
                'pagination' => [
                    'cursor' => $cursor,
                    'limit' => $limit,
                    'total' => $total,
                    'next_cursor' => $next,
                    'truncated' => $next !== null,
                ],
            ],
        ];
    }

    /**
     * @param array<string, mixed> $args
     * @return array<string, mixed>
     */
    private function toolGetFindings(array $args): array
    {
        $profileId = (string) ($args['profile_id'] ?? '');
        $severity = strtolower((string) ($args['severity'] ?? ''));
        $cursor = max(0, (int) ($args['cursor'] ?? 0));
        $limit = $this->clampLimit($args['limit'] ?? null);
        $loaded = $this->loadProfile($profileId);
        if ($loaded === null) {
            return $this->notFound($profileId);
        }

        $findings = is_array($loaded['findings'] ?? null) ? $loaded['findings'] : [];
        $items = is_array($findings['items'] ?? null) ? array_values($findings['items']) : [];
        if ($severity !== '') {
            $items = array_values(array_filter($items, static fn(array $item): bool => strtolower((string) ($item['severity'] ?? '')) === $severity));
        }

        $total = count($items);
        $page = array_slice($items, $cursor, $limit);
        $next = $cursor + $limit < $total ? $cursor + $limit : null;

        return [
            'version' => 2,
            'status' => 'ok',
            'data' => [
                'profile_id' => $profileId,
                'count' => $findings['count'] ?? $total,
                'omitted' => $findings['omitted'] ?? 0,
                'items' => $page,
                'pagination' => [
                    'cursor' => $cursor,
                    'limit' => $limit,
                    'total' => $total,
                    'next_cursor' => $next,
                    'truncated' => $next !== null,
                ],
            ],
        ];
    }

    /**
     * @param array<string, mixed> $args
     * @return array<string, mixed>
     */
    private function toolGetProfileData(array $args): array
    {
        $profileId = (string) ($args['profile_id'] ?? '');
        $pointer = trim((string) ($args['path'] ?? ''), '/');
        $cursor = max(0, (int) ($args['cursor'] ?? 0));
        $limit = $this->clampLimit($args['limit'] ?? null);
        $loaded = $this->loadProfile($profileId);
        if ($loaded === null) {
            return $this->notFound($profileId);
        }

        $current = $loaded;
        if ($pointer !== '') {
            foreach (explode('/', $pointer) as $rawSegment) {
                $segment = str_replace(['~1', '~0'], ['/', '~'], rawurldecode($rawSegment));
                if (is_array($current) && array_key_exists($segment, $current)) {
                    $current = $current[$segment];
                } elseif (is_array($current) && ctype_digit($segment) && array_key_exists((int) $segment, $current)) {
                    $current = $current[(int) $segment];
                } else {
                    return [
                        'version' => 2,
                        'status' => 'not_found',
                        'error' => 'Path not found: /' . $pointer,
                        'data' => null,
                    ];
                }
            }
        }

        if (is_array($current) && array_is_list($current)) {
            $total = count($current);
            $page = array_slice($current, $cursor, $limit);
            $next = $cursor + $limit < $total ? $cursor + $limit : null;
            return [
                'version' => 2,
                'status' => 'ok',
                'data' => [
                    'profile_id' => $profileId,
                    'path' => '/' . $pointer,
                    'kind' => 'list',
                    'items' => $page,
                    'pagination' => [
                        'cursor' => $cursor,
                        'limit' => $limit,
                        'total' => $total,
                        'next_cursor' => $next,
                        'truncated' => $next !== null,
                    ],
                ],
            ];
        }

        return [
            'version' => 2,
            'status' => 'ok',
            'data' => [
                'profile_id' => $profileId,
                'path' => '/' . $pointer,
                'kind' => is_array($current) ? 'map' : get_debug_type($current),
                'value' => $current,
            ],
        ];
    }

    /**
     * @return array<string, mixed>|null
     */
    private function loadProfile(string $profileId): ?array
    {
        $helper = Mage::helper('debugbar');
        if (!$helper->isValidProfileId($profileId)) {
            return null;
        }

        return (new MM_DebugBar_Model_Storage())->load($profileId);
    }

    /**
     * @return array<string, mixed>
     */
    private function notFound(string $profileId): array
    {
        return [
            'version' => 2,
            'status' => 'not_found',
            'error' => 'Profile not found or expired: ' . $profileId,
            'data' => null,
        ];
    }

    private function clampLimit(mixed $value): int
    {
        if ($value === null || !is_numeric($value)) {
            return self::DEFAULT_LIMIT;
        }

        return min(self::MAX_LIMIT, max(1, (int) $value));
    }

    /**
     * @param array<string, mixed> $result
     */
    private function sendResult(int|string $id, array|\stdClass $result): void
    {
        $this->_transport->send([
            'jsonrpc' => self::JSONRPC_VERSION,
            'id' => $id,
            'result' => $result,
        ]);
    }

    private function sendError(int|string $id, int $code, string $message): void
    {
        $this->_transport->send([
            'jsonrpc' => self::JSONRPC_VERSION,
            'id' => $id,
            'error' => ['code' => $code, 'message' => $message],
        ]);
    }
}
