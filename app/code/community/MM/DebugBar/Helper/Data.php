<?php

/**
 * Debug bar configuration and request gating.
 *
 * SPDX-FileCopyrightText: 2026 Empiricompany <https://empiricompany.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package MM_DebugBar
 */

declare(strict_types=1);

use Symfony\Component\HttpFoundation\IpUtils;

class MM_DebugBar_Helper_Data extends Mage_Core_Helper_Abstract
{
    public const string XML_PATH_PREFIX = 'dev/debugbar/';

    public const string DEFAULT_EXCLUDED_PATHS = 'debugbar/*,skin/*,js/*,media/*';

    public function getConfigValue(string $key, mixed $default = null): mixed
    {
        try {
            $value = Mage::getStoreConfig(self::XML_PATH_PREFIX . $key);
        } catch (\Throwable) {
            return $default;
        }

        if ($value === null || $value === '') {
            return $default;
        }

        return $value;
    }

    public function isEnabled(): bool
    {
        return (bool) $this->getConfigValue('enabled', 0);
    }

    public function isPersistentHistory(): bool
    {
        return (bool) $this->getConfigValue('persistent_history', 1);
    }

    public function isDeveloperMode(): bool
    {
        try {
            return Mage::getIsDeveloperMode();
        } catch (\Throwable) {
            return false;
        }
    }

    /**
     * @return list<string>
     */
    public function getAllowIps(): array
    {
        $raw = (string) $this->getConfigValue('allow_ips', '');
        if ($raw === '') {
            return [];
        }

        return array_values(array_filter(
            array_map('trim', explode(',', $raw)),
            static fn(string $entry): bool => $entry !== '',
        ));
    }

    public function isAuthorized(): bool
    {
        if (PHP_SAPI === 'cli') {
            return false;
        }

        if (!$this->isEnabled() || !$this->isDeveloperMode()) {
            return false;
        }

        return $this->isIpAllowed($this->getClientIp());
    }

    public function isCaptureActive(): bool
    {
        return $this->isAuthorized() && !$this->isPathExcluded();
    }

    public function getClientIp(): string
    {
        try {
            $ip = Mage::helper('core/http')->getRemoteAddr();
            if (is_string($ip) && $ip !== '') {
                return $ip;
            }
        } catch (\Throwable) {
        }

        return (string) ($_SERVER['REMOTE_ADDR'] ?? '');
    }

    public function isIpAllowed(string $ip): bool
    {
        if ($ip === '' || filter_var($ip, FILTER_VALIDATE_IP) === false) {
            return false;
        }

        foreach ($this->getAllowIps() as $allowed) {
            if ($allowed === $ip) {
                return true;
            }

            try {
                if (IpUtils::checkIp($ip, $allowed)) {
                    return true;
                }
            } catch (\Throwable) {
            }
        }

        return false;
    }

    public function isPathExcluded(?string $path = null): bool
    {
        if ($path === null) {
            try {
                $request = Mage::app()->getRequest();
                $path = $request !== null
                    ? (string) $request->getPathInfo()
                    : (string) parse_url((string) ($_SERVER['REQUEST_URI'] ?? ''), PHP_URL_PATH);
            } catch (\Throwable) {
                $path = (string) parse_url((string) ($_SERVER['REQUEST_URI'] ?? ''), PHP_URL_PATH);
            }
        }

        $path = ltrim((string) parse_url($path, PHP_URL_PATH), '/');
        $patterns = (string) $this->getConfigValue('excluded_paths', self::DEFAULT_EXCLUDED_PATHS);

        foreach (explode(',', $patterns) as $pattern) {
            $pattern = ltrim(trim($pattern), '/');
            if ($pattern === '') {
                continue;
            }

            if (str_ends_with($pattern, '*')) {
                $prefix = rtrim(substr($pattern, 0, -1), '/');
                if ($prefix === '' || $path === $prefix || str_starts_with($path, $prefix . '/')) {
                    return true;
                }
                continue;
            }

            if ($path === $pattern || str_starts_with($path, $pattern . '/')) {
                return true;
            }
        }

        return false;
    }

    public function generateProfileId(): string
    {
        $bytes = random_bytes(16);
        $bytes[6] = chr((ord($bytes[6]) & 0x0f) | 0x40);
        $bytes[8] = chr((ord($bytes[8]) & 0x3f) | 0x80);

        return vsprintf('%s%s-%s-%s-%s-%s%s%s', str_split(bin2hex($bytes), 4));
    }

    public function isValidProfileId(string $id): bool
    {
        return preg_match('/^[a-f0-9]{8}-[a-f0-9]{4}-4[a-f0-9]{3}-[89ab][a-f0-9]{3}-[a-f0-9]{12}$/', $id) === 1;
    }



    public function getSlowQueryMs(): int
    {
        return max(1, (int) $this->getConfigValue('slow_query_ms', 100));
    }

    public function getSlowRequestMs(): int
    {
        return max(1, (int) $this->getConfigValue('slow_request_ms', 1000));
    }

    public function getSlowBlockMs(): int
    {
        return max(1, (int) $this->getConfigValue('slow_block_ms', 50));
    }

    public function getRepeatedMinCount(): int
    {
        return max(2, (int) $this->getConfigValue('repeated_min_count', 2));
    }

    public function getNPlusOneMinCount(): int
    {
        return max(2, (int) $this->getConfigValue('n_plus_one_min_count', 5));
    }

    public function getMaxProfiles(): int
    {
        return max(1, (int) $this->getConfigValue('max_profiles', 20));
    }

    public function getMaxAgeMinutes(): int
    {
        return max(1, (int) $this->getConfigValue('max_age_minutes', 60));
    }

    public function getMaxItems(): int
    {
        return max(10, (int) $this->getConfigValue('max_items', 500));
    }

    public function getMaxStringLength(): int
    {
        return max(100, (int) $this->getConfigValue('max_string_length', 2000));
    }

    public function getMaxSqlLength(): int
    {
        return max(500, (int) $this->getConfigValue('max_sql_length', 5000));
    }

    public function getMaxDepth(): int
    {
        return max(1, (int) $this->getConfigValue('max_depth', 5));
    }

    public function getMaxFindings(): int
    {
        return max(1, (int) $this->getConfigValue('max_findings', 50));
    }

    public function getMaxBodyBytes(): int
    {
        return max(1024, (int) $this->getConfigValue('max_body_bytes', 100000));
    }

    public function getMaxLayoutXmlLength(): int
    {
        return max(1000, (int) $this->getConfigValue('max_layout_xml_length', 50000));
    }

    public function getDatabaseBackend(): string
    {
        try {
            $config = Mage::getConfig();
            $engine = $config !== null ? (string) $config->getNode('global/resources/default_setup/connection/engine') : '';
            if ($engine !== '') {
                return $engine;
            }
        } catch (\Throwable) {
        }
        return 'database';
    }

    public function getCacheBackend(): string
    {
        try {
            $cache = Mage::app()->getCache();
            $adapter = $cache->getCacheAdapter();
            $class = $adapter::class;
            if (str_contains($class, 'Redis')) {
                return 'redis';
            }
            if (str_contains($class, 'Filesystem')) {
                return 'file';
            }
            $config = Mage::getConfig();
            $backend = $config !== null ? (string) $config->getNode('global/cache/backend') : '';
            if ($backend !== '') {
                return $backend;
            }
        } catch (\Throwable) {
        }
        return 'file';
    }

    public function getProfileEndpoint(string $id): string
    {
        return rtrim($this->getBaseWebUrl(), '/') . '/debugbar/profile/' . rawurlencode($id) . '/';
    }

    public function getProfilesEndpoint(): string
    {
        return rtrim($this->getBaseWebUrl(), '/') . '/debugbar/profiles/';
    }

    public function getExplainBaseUrl(): string
    {
        return rtrim($this->getBaseWebUrl(), '/') . '/debugbar/explain/';
    }

    public function getPlatformUrl(): string
    {
        return rtrim($this->getBaseWebUrl(), '/') . '/debugbar/platform/';
    }

    public function getResultBaseUrl(): string
    {
        return rtrim($this->getBaseWebUrl(), '/') . '/debugbar/result/';
    }

    public function getToolsBaseUrl(): string
    {
        return rtrim($this->getBaseWebUrl(), '/') . '/debugbar/tool/';
    }

    private function getBaseWebUrl(): string
    {
        return (string) Mage::getBaseUrl(Mage_Core_Model_Store::URL_TYPE_WEB, Mage::app()->isCurrentlySecure());
    }

    /**
     * @return array{js: string, css: string}
     */
    public function getAssetUrls(): array
    {
        $secure = Mage::app()->isCurrentlySecure();
        $skinDir = Mage::getBaseDir('skin');
        $jsFile = dirname($skinDir) . '/js/maho-debugbar/debugbar.js';
        $cssFile = $skinDir . '/frontend/base/default/css/maho-debugbar.css';
        $fallbackVersion = Mage::getVersion();
        $jsVersion = is_file($jsFile) ? (string) filemtime($jsFile) : $fallbackVersion;
        $cssVersion = is_file($cssFile) ? (string) filemtime($cssFile) : $fallbackVersion;

        return [
            'js' => Mage::getBaseUrl(Mage_Core_Model_Store::URL_TYPE_JS, $secure)
                . 'maho-debugbar/debugbar.js?v=' . rawurlencode($jsVersion),
            'css' => Mage::getBaseUrl(Mage_Core_Model_Store::URL_TYPE_SKIN, $secure)
                . 'frontend/base/default/css/maho-debugbar.css?v=' . rawurlencode($cssVersion),
        ];
    }

    public function getToolbarHtml(string $profileId): string
    {
        $assets = $this->getAssetUrls();
        $config = Mage::helper('core')->jsonEncode([
            'profileId' => $profileId,
            'persistentHistory' => $this->isPersistentHistory(),
            'profileUrl' => $this->getProfileEndpoint($profileId),
            'profileBaseUrl' => rtrim($this->getBaseWebUrl(), '/') . '/debugbar/profile/',
            'profilesUrl' => $this->getProfilesEndpoint(),
            'explainBaseUrl' => $this->getExplainBaseUrl(),
            'resultBaseUrl' => $this->getResultBaseUrl(),
            'platformUrl' => $this->getPlatformUrl(),
            'toolsBaseUrl' => $this->getToolsBaseUrl(),
            'actionTokens' => [
                'flush-cache' => MM_DebugBar_Model_ActionToken::create('flush-cache', $profileId),
                'template-hints-on' => MM_DebugBar_Model_ActionToken::create('template-hints-on', $profileId),
                'template-hints-off' => MM_DebugBar_Model_ActionToken::create('template-hints-off', $profileId),
                'clear-history' => MM_DebugBar_Model_ActionToken::create('clear-history', $profileId),
                'persistent-history-on' => MM_DebugBar_Model_ActionToken::create('persistent-history-on', $profileId),
                'persistent-history-off' => MM_DebugBar_Model_ActionToken::create('persistent-history-off', $profileId),
            ],
            'cssUrl' => $assets['css'],
        ]);
        $config = str_replace('</', '<\/', $config);
        $jsUrl = htmlspecialchars($assets['js'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');

        return '<!-- maho-debugbar:start -->'
            . '<div id="maho-debugbar" data-maho-debugbar="1" style="position:fixed;right:16px;bottom:16px;z-index:2147483000;margin:0;padding:0;border:0;background:none;width:auto;height:auto"></div>'
            . '<script type="application/json" id="maho-debugbar-config">' . $config . '</script>'
            . '<script src="' . $jsUrl . '" defer></script>'
            . '<!-- maho-debugbar:end -->';
    }
}
