<?php

/**
 * Private profile storage under var/debugbar/profiles with retention and pruning.
 *
 * SPDX-FileCopyrightText: 2026 Empiricompany <https://empiricompany.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package MM_DebugBar
 */

declare(strict_types=1);

class MM_DebugBar_Model_Storage
{
    public function getBaseDir(): string
    {
        return Mage::getBaseDir('var') . DIRECTORY_SEPARATOR . 'debugbar';
    }

    public function getProfilesDir(): string
    {
        return $this->getBaseDir() . DIRECTORY_SEPARATOR . 'profiles';
    }

    public function save(string $id, array $profile): bool
    {
        if (!Mage::helper('debugbar')->isValidProfileId($id)) {
            return false;
        }

        $dir = $this->getProfilesDir();
        $this->ensureDir($dir);

        if (!Mage::helper('debugbar')->isPersistentHistory()) {
            $this->clear();
        }

        $file = $this->getProfilePath($id);
        try {
            $json = Mage::helper('core')->jsonEncode($profile);
        } catch (\JsonException) {
            $json = json_encode($profile, JSON_INVALID_UTF8_SUBSTITUTE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
        }

        $tmp = @tempnam($dir, '.profile-');
        if ($tmp === false) {
            return false;
        }

        try {
            if (@file_put_contents($tmp, $json) === false) {
                return false;
            }
            @chmod($tmp, 0600);
            if (!@rename($tmp, $file)) {
                @unlink($tmp);
                return false;
            }
            @chmod($file, 0600);
        } catch (\Throwable) {
            @unlink($tmp);
            return false;
        }

        $this->prune();

        return true;
    }

    public function load(string $id, bool $checkExpiry = true): ?array
    {
        if (!Mage::helper('debugbar')->isValidProfileId($id)) {
            return null;
        }

        $file = $this->getProfilePath($id);
        if (!is_file($file) || !is_readable($file)) {
            return null;
        }

        if ($checkExpiry && $this->isExpired($file)) {
            @unlink($file);
            return null;
        }

        $raw = @file_get_contents($file);
        if ($raw === false || $raw === '') {
            return null;
        }

        try {
            $data = Mage::helper('core')->jsonDecode($raw);
        } catch (\Throwable) {
            return null;
        }

        if (!is_array($data) || !isset($data['id']) || $data['id'] !== $id) {
            return null;
        }

        return $data;
    }

    public function delete(string $id): bool
    {
        if (!Mage::helper('debugbar')->isValidProfileId($id)) {
            return false;
        }

        $file = $this->getProfilePath($id);
        return is_file($file) ? @unlink($file) : true;
    }

    /**
     * @return list<array{id: string, captured_at: int, modified_at: int, size: int, request: array<mixed>, meta: array<mixed>, queries: array{count: int, repeated_groups: int}, findings: int}>
     */
    public function listProfiles(?int $limit = null): array
    {
        $helper = Mage::helper('debugbar');
        $limit ??= $helper->getMaxProfiles();
        $dir = $this->getProfilesDir();
        if (!is_dir($dir)) {
            return [];
        }

        $this->prune();

        $files = glob($dir . DIRECTORY_SEPARATOR . '*.json') ?: [];
        $entries = [];
        foreach ($files as $file) {
            $id = basename($file, '.json');
            if (!$helper->isValidProfileId($id)) {
                continue;
            }

            $mtime = (int) @filemtime($file);
            $entries[] = [
                'id' => $id,
                'modified_at' => $mtime,
                'size' => (int) @filesize($file),
                'file' => $file,
            ];
        }

        usort($entries, static fn(array $a, array $b): int => $b['modified_at'] <=> $a['modified_at']);

        $out = [];
        foreach (array_slice($entries, 0, $limit) as $entry) {
            $profile = $this->load($entry['id'], false);
            if ($profile === null) {
                continue;
            }

            $capturedAt = $profile['captured_at_timestamp'] ?? null;
            if (!is_numeric($capturedAt)) {
                $parsed = isset($profile['captured_at']) && is_string($profile['captured_at'])
                    ? strtotime($profile['captured_at'])
                    : false;
                $capturedAt = $parsed !== false ? $parsed : $entry['modified_at'];
            }

            $out[] = [
                'id' => $entry['id'],
                'captured_at' => (int) $capturedAt,
                'modified_at' => $entry['modified_at'],
                'size' => $entry['size'],
                'request' => is_array($profile['request'] ?? null) ? $profile['request'] : [],
                'meta' => is_array($profile['meta'] ?? null) ? $profile['meta'] : [],
                'queries' => [
                    'count' => (int) ($profile['queries']['count'] ?? 0),
                    'repeated_groups' => count($profile['queries']['repeated_groups'] ?? []),
                ],
                'findings' => count($profile['findings']['items'] ?? []),
            ];
        }

        return $out;
    }

    public function prune(?int $maxProfiles = null, ?int $maxAgeMinutes = null): int
    {
        $helper = Mage::helper('debugbar');
        $maxProfiles ??= $helper->getMaxProfiles();
        $maxAgeMinutes ??= $helper->getMaxAgeMinutes();
        $dir = $this->getProfilesDir();
        if (!is_dir($dir)) {
            return 0;
        }

        $cutoff = time() - ($maxAgeMinutes * 60);
        $files = glob($dir . DIRECTORY_SEPARATOR . '*.json') ?: [];
        $entries = [];
        foreach ($files as $file) {
            $mtime = (int) @filemtime($file);
            if ($mtime < $cutoff) {
                @unlink($file);
                continue;
            }
            $entries[] = ['file' => $file, 'mtime' => $mtime];
        }

        usort($entries, static fn(array $a, array $b): int => $b['mtime'] <=> $a['mtime']);

        $removed = 0;
        foreach (array_slice($entries, max(0, $maxProfiles)) as $entry) {
            if (@unlink($entry['file'])) {
                $removed++;
            }
        }

        return $removed;
    }

    public function clear(): int
    {
        $dir = $this->getProfilesDir();
        if (!is_dir($dir)) {
            return 0;
        }
        $removed = 0;
        $files = glob($dir . DIRECTORY_SEPARATOR . '*.json') ?: [];
        foreach ($files as $file) {
            if (is_file($file) && @unlink($file)) {
                $removed++;
            }
        }
        return $removed;
    }

    public function getProfilePath(string $id): string
    {
        return $this->getProfilesDir() . DIRECTORY_SEPARATOR . $id . '.json';
    }

    private function isExpired(string $file): bool
    {
        $mtime = @filemtime($file);
        if ($mtime === false) {
            return true;
        }

        return $mtime < time() - (Mage::helper('debugbar')->getMaxAgeMinutes() * 60);
    }

    private function ensureDir(string $dir): void
    {
        if (is_dir($dir)) {
            return;
        }

        @mkdir($dir, 0700, true);
        @chmod($dir, 0700);
    }
}
