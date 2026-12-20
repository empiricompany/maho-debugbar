<?php

/**
 * Application call-site capture for debug bar records.
 *
 * SPDX-FileCopyrightText: 2026 Empiricompany <https://empiricompany.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package MM_DebugBar
 */

declare(strict_types=1);

class MM_DebugBar_Model_CallSite
{
    private const array INTERNAL_PATH_MARKERS = [
        '/MM/DebugBar/',
        '/maho-debugbar/app/',
        '/lib/Maho/Db/',
        '/lib/Maho/Profiler.php',
        '/app/Mage.php',
    ];

    private const array CORE_PATH_PREFIXES = [
        'localdev/maho/',
        'vendor/mahocommerce/maho/',
        'app/code/core/',
        'lib/Maho/',
    ];

    /**
     * @return list<array{file: string, line: int, function: string}>
     */
    public static function capture(int $maxFrames = 4, int $scan = 40): array
    {
        $frames = [];
        $root = self::getRootDir();
        $trace = debug_backtrace(DEBUG_BACKTRACE_IGNORE_ARGS, $scan);

        foreach ($trace as $frame) {
            $file = $frame['file'] ?? '';
            if ($file === '') {
                continue;
            }

            $normalized = str_replace('\\', '/', $file);
            if (self::isInternal($normalized)) {
                continue;
            }

            $relative = str_starts_with($normalized, $root) ? substr($normalized, strlen($root)) : $normalized;
            $function = $frame['function'];
            if (isset($frame['class'])) {
                $function = $frame['class'] . '::' . $function;
            }

            $frames[] = [
                'file' => $relative,
                'line' => (int) ($frame['line'] ?? 0),
                'function' => $function,
            ];

            if (count($frames) >= $maxFrames) {
                break;
            }
        }

        return $frames;
    }

    public static function isCorePath(string $path): bool
    {
        $normalized = ltrim(str_replace('\\', '/', trim($path)), '/');
        if ($normalized === '') {
            return false;
        }
        foreach (self::CORE_PATH_PREFIXES as $prefix) {
            if (str_starts_with($normalized, $prefix)) {
                return true;
            }
        }
        return false;
    }

    /**
     * @param array<mixed> $frames
     */
    public static function isCoreCallsite(array $frames): bool
    {
        if ($frames === []) {
            return false;
        }
        foreach ($frames as $frame) {
            if (!self::isCorePath((string) ($frame['file'] ?? ''))) {
                return false;
            }
        }
        return true;
    }

    public static function isCoreClass(string $class): bool
    {
        $class = ltrim(trim($class), '\\');
        if ($class === '') {
            return false;
        }
        try {
            if (class_exists($class) || interface_exists($class) || trait_exists($class)) {
                $reflection = new \ReflectionClass($class);
                $file = $reflection->getFileName();
                if (is_string($file) && $file !== '') {
                    return self::isCorePath(self::relativePath($file));
                }
            }
        } catch (\Throwable) {
        }
        return str_starts_with($class, 'Mage_')
            || str_starts_with($class, 'Maho_')
            || str_starts_with($class, 'Maho\\');
    }

    public static function relativePath(string $file): string
    {
        $normalized = str_replace('\\', '/', $file);
        $root = self::getRootDir();
        if ($root !== '/' && str_starts_with($normalized, $root)) {
            return substr($normalized, strlen($root));
        }

        return $normalized;
    }

    private static function getRootDir(): string
    {
        $root = defined('MAHO_ROOT_DIR') ? (string) constant('MAHO_ROOT_DIR') : '';
        if ($root === '') {
            try {
                $root = (string) Mage::getBaseDir();
            } catch (\Throwable) {
            }
        }

        return rtrim(str_replace('\\', '/', $root), '/') . '/';
    }

    private static function isInternal(string $file): bool
    {
        foreach (self::INTERNAL_PATH_MARKERS as $marker) {
            if (str_contains($file, $marker)) {
                return true;
            }
        }

        return false;
    }
}
