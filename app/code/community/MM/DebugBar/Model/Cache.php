<?php

/**
 * Cache model subclass that records per-key operations when the debug bar is active.
 *
 * Wired early through the local.xml models rewrite so it is used by
 * Mage_Core_Model_App::_initCache(), which runs before module configuration.
 *
 * SPDX-FileCopyrightText: 2026 Empiricompany <https://empiricompany.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package MM_DebugBar
 */

declare(strict_types=1);

class MM_DebugBar_Model_Cache extends Mage_Core_Model_Cache
{
    #[\Override]
    public function load(string $id): mixed
    {
        if (!MM_DebugBar_Model_Recorder::isActive()) {
            return parent::load($id);
        }
        $startedAt = microtime(true);
        $callsite = MM_DebugBar_Model_CallSite::capture();
        \Maho\Profiler::start('cache.load', static fn(): array => ['cache.key' => $id]);
        try {
            $item = $this->getCacheAdapter()->getItem($this->_id($id)); // @phpstan-ignore method.internalClass
            $hit = $item->isHit();
            $value = $hit ? $item->get() : false;
            [$tags, $ttl] = $this->metadataFromItem($item, $hit);
            if ($hit) {
                [$metaTags, $metaTtl] = $this->readMeta($id);
                $tags = array_values(array_unique(array_merge($tags, $metaTags)));
                $ttl ??= $metaTtl;
            }
            $this->record('load', $id, $tags, $ttl, $startedAt, $hit, null, $callsite);
            return $value;
        } catch (\Throwable $e) {
            $this->record('load', $id, [], null, $startedAt, null, $e::class . ': ' . $e->getMessage(), $callsite);
            throw $e;
        } finally {
            \Maho\Profiler::stop('cache.load');
        }
    }

    #[\Override]
    public function save(mixed $data, string $id, array $tags = [], ?int $lifeTime = null): bool
    {
        if (!MM_DebugBar_Model_Recorder::isActive()) {
            return parent::save($data, $id, $tags, $lifeTime);
        }
        $startedAt = microtime(true);
        $callsite = MM_DebugBar_Model_CallSite::capture();
        try {
            $result = parent::save($data, $id, $tags, $lifeTime);
            $effectiveLifetime = $lifeTime ?? $this->getDefaultLifetime();
            if ($result) {
                $this->writeMeta($id, $tags, $effectiveLifetime);
            }
            $this->record('save', $id, $tags, $effectiveLifetime, $startedAt, null, null, $callsite, $lifeTime === null);
            return $result;
        } catch (\Throwable $e) {
            $this->record('save', $id, $tags, $lifeTime ?? $this->getDefaultLifetime(), $startedAt, null, $e::class . ': ' . $e->getMessage(), $callsite, $lifeTime === null);
            throw $e;
        }
    }

    #[\Override]
    public function test(string $id): bool
    {
        if (!MM_DebugBar_Model_Recorder::isActive()) {
            return parent::test($id);
        }
        $startedAt = microtime(true);
        $callsite = MM_DebugBar_Model_CallSite::capture();
        try {
            $item = $this->getCacheAdapter()->getItem($this->_id($id)); // @phpstan-ignore method.internalClass
            $hit = $item->isHit();
            [$tags, $ttl] = $this->metadataFromItem($item, $hit);
            if ($hit) {
                [$metaTags, $metaTtl] = $this->readMeta($id);
                $tags = array_values(array_unique(array_merge($tags, $metaTags)));
                $ttl ??= $metaTtl;
            }
            $this->record('test', $id, $tags, $ttl, $startedAt, $hit, null, $callsite);
            return $hit;
        } catch (\Throwable $e) {
            $this->record('test', $id, [], null, $startedAt, null, $e::class . ': ' . $e->getMessage(), $callsite);
            throw $e;
        }
    }

    #[\Override]
    public function remove(string $id): bool
    {
        if (!MM_DebugBar_Model_Recorder::isActive()) {
            return parent::remove($id);
        }
        $startedAt = microtime(true);
        $callsite = MM_DebugBar_Model_CallSite::capture();
        try {
            $result = parent::remove($id);
            try {
                $this->getCacheAdapter()->deleteItem($this->metaKey($id)); // @phpstan-ignore method.internalClass
            } catch (\Throwable) {
            }
            $this->record('remove', $id, [], null, $startedAt, null, null, $callsite);
            return $result;
        } catch (\Throwable $e) {
            $this->record('remove', $id, [], null, $startedAt, null, $e::class . ': ' . $e->getMessage(), $callsite);
            throw $e;
        }
    }

    #[\Override]
    public function clean(array|string $tags = []): bool
    {
        if (!MM_DebugBar_Model_Recorder::isActive()) {
            return parent::clean($tags);
        }
        $startedAt = microtime(true);
        $callsite = MM_DebugBar_Model_CallSite::capture();
        $tagList = is_array($tags) ? array_values($tags) : [$tags];
        try {
            $result = parent::clean($tags);
            $this->record('clean', '', $tagList, null, $startedAt, null, null, $callsite);
            return $result;
        } catch (\Throwable $e) {
            $this->record('clean', '', $tagList, null, $startedAt, null, $e::class . ': ' . $e->getMessage(), $callsite);
            throw $e;
        }
    }

    #[\Override]
    public function flush(): bool
    {
        if (!MM_DebugBar_Model_Recorder::isActive()) {
            return parent::flush();
        }
        $startedAt = microtime(true);
        $callsite = MM_DebugBar_Model_CallSite::capture();
        try {
            $result = parent::flush();
            $this->record('flush', '', [], null, $startedAt, null, null, $callsite);
            return $result;
        } catch (\Throwable $e) {
            $this->record('flush', '', [], null, $startedAt, null, $e::class . ': ' . $e->getMessage(), $callsite);
            throw $e;
        }
    }

    /**
     * @param array<int|string, string> $tags
     * @param list<array<string, mixed>> $callsite
     */
    private function record(
        string $operation,
        string $key,
        array $tags,
        ?int $lifetime,
        float $startedAt,
        ?bool $hit,
        ?string $error,
        array $callsite,
        bool $lifetimeInherited = false,
    ): void {
        MM_DebugBar_Model_Recorder::getInstance()->recordCache(
            $operation,
            $key,
            $tags,
            $lifetime,
            $startedAt,
            (microtime(true) - $startedAt) * 1000,
            $hit,
            $error,
            $callsite,
            $lifetimeInherited,
        );
    }

    /**
     * @return array{0: list<string>, 1: ?int}
     */
    private function metadataFromItem(\Psr\Cache\CacheItemInterface $item, bool $hit): array
    {
        if (!$hit || !$item instanceof \Symfony\Component\Cache\CacheItem) {
            return [[], null];
        }
        $tags = [];
        $ttl = null;
        try {
            $metadata = $item->getMetadata();
            $rawTags = $metadata[\Symfony\Component\Cache\CacheItem::METADATA_TAGS] ?? [];
            if (is_array($rawTags)) {
                $tags = array_values(array_unique(array_map('strval', array_values($rawTags))));
            }
            $expiry = $metadata[\Symfony\Component\Cache\CacheItem::METADATA_EXPIRY] ?? null;
            if (is_numeric($expiry)) {
                $ttl = max(0, (int) ceil((float) $expiry - microtime(true)));
            }
        } catch (\Throwable) {
        }
        return [$tags, $ttl];
    }

    private function metaKey(string $id): string
    {
        return '__mmdb_cache_meta__' . md5($this->_id($id));
    }

    /**
     * @param array<int|string, string> $tags
     */
    private function writeMeta(string $id, array $tags, int $lifetime): void
    {
        try {
            $adapter = $this->getCacheAdapter();
            $item = $adapter->getItem($this->metaKey($id)); // @phpstan-ignore method.internalClass
            $item->set(json_encode([
                'tags' => array_values(array_map('strval', $tags)),
                'expires_at' => microtime(true) + max(1, $lifetime),
            ], JSON_THROW_ON_ERROR));
            if ($tags !== []) {
                $item->tag($this->_tags(array_values($tags)));
            }
            $item->expiresAfter(max(1, $lifetime));
            $adapter->save($item); // @phpstan-ignore method.internalClass
        } catch (\Throwable) {
        }
    }

    /**
     * @return array{0: list<string>, 1: ?int}
     */
    private function readMeta(string $id): array
    {
        try {
            $item = $this->getCacheAdapter()->getItem($this->metaKey($id)); // @phpstan-ignore method.internalClass
            if (!$item->isHit()) {
                return [[], null];
            }
            $data = json_decode((string) $item->get(), true);
            if (!is_array($data)) {
                return [[], null];
            }
            $tags = is_array($data['tags'] ?? null) ? array_values(array_map('strval', $data['tags'])) : [];
            $ttl = null;
            if (isset($data['expires_at']) && is_numeric($data['expires_at'])) {
                $ttl = max(0, (int) ceil((float) $data['expires_at'] - microtime(true)));
            }
            return [$tags, $ttl];
        } catch (\Throwable) {
            return [[], null];
        }
    }

    private function getDefaultLifetime(): int
    {
        try {
            $config = Mage::getConfig();
            $node = $config !== null ? $config->getNode('global/cache/lifetime') : false;
            if ($node && is_numeric((string) $node)) {
                return (int) (string) $node;
            }
        } catch (\Throwable) {
        }
        return self::DEFAULT_LIFETIME;
    }
}
