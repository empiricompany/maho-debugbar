<?php

/**
 * Size bounds and UTF-8 cleanup for debug bar profiles.
 *
 * SPDX-FileCopyrightText: 2026 Empiricompany <https://empiricompany.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package MM_DebugBar
 */

declare(strict_types=1);

class MM_DebugBar_Model_Bounds
{
    private int $_maxStringLength;

    private int $_maxSqlLength;

    private int $_maxDepth;

    public function __construct(
        private readonly MM_DebugBar_Helper_Data $helper,
    ) {
        $this->_maxStringLength = $helper->getMaxStringLength();
        $this->_maxSqlLength = $helper->getMaxSqlLength();
        $this->_maxDepth = $helper->getMaxDepth();
    }

    public function getMaxStringLength(): int
    {
        return $this->_maxStringLength;
    }

    public function getMaxDepth(): int
    {
        return $this->_maxDepth;
    }

    public function bindings(array $bindings): array
    {
        return $this->sanitizeValue($bindings, 0, 50);
    }

    public function sql(string $sql): string
    {
        return $this->truncate($sql, $this->_maxSqlLength);
    }

    public function key(string $key): string
    {
        return $this->truncate($key);
    }

    public function url(string $url): string
    {
        return $this->truncate($url);
    }

    public function message(string $message): string
    {
        return $this->truncate($message);
    }

    public function sanitizeValue(mixed $value, int $depth = 0, int $maxItems = 50): mixed
    {
        if ($depth > $this->_maxDepth) {
            return '[max depth]';
        }

        if (is_array($value)) {
            $out = [];
            $count = 0;
            $total = count($value);
            foreach ($value as $key => $item) {
                if (is_string($key)) {
                    $key = $this->cleanText($key);
                }
                if ($count >= $maxItems) {
                    $out['__omitted__'] = $total - $count;
                    break;
                }

                $out[$key] = $this->sanitizeValue($item, $depth + 1, $maxItems);
                $count++;
            }

            return $out;
        }

        if ($value instanceof \DateTimeInterface) {
            return $value->format('Y-m-d H:i:s');
        }

        if (is_object($value)) {
            return '[' . $value::class . ']';
        }

        if (is_string($value)) {
            return $this->truncate($value);
        }

        if (is_resource($value)) {
            return '[' . get_resource_type($value) . ']';
        }

        return $value;
    }

    public function cleanText(string $value): string
    {
        if ($value === '' || preg_match('//u', $value) === 1) {
            return $value;
        }

        if (function_exists('mb_convert_encoding')) {
            $converted = mb_convert_encoding($value, 'UTF-8', 'UTF-8');
            if (is_string($converted) && $converted !== '' && preg_match('//u', $converted) === 1) {
                return $converted;
            }
        }

        return '[binary:' . strlen($value) . ' bytes]';
    }

    public function truncate(string $value, ?int $max = null): string
    {
        $value = $this->cleanText($value);
        $max ??= $this->_maxStringLength;
        if (strlen($value) <= $max) {
            return $value;
        }

        $cut = function_exists('mb_strcut') ? mb_strcut($value, 0, $max, 'UTF-8') : substr($value, 0, $max);

        return $cut . '...[truncated]';
    }
}
