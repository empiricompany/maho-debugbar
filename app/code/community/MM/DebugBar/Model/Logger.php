<?php

/**
 * Logger model subclass that captures log records when the debug bar is active.
 *
 * SPDX-FileCopyrightText: 2026 Empiricompany <https://empiricompany.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package MM_DebugBar
 */

declare(strict_types=1);

class MM_DebugBar_Model_Logger extends Mage_Core_Model_Logger
{
    #[\Override]
    public function log(array|object|string $message, \Monolog\Level|int|null $level = null, ?string $file = '', bool $forceLog = false): void
    {
        if (MM_DebugBar_Model_Recorder::isActive()) {
            try {
                $startedAt = microtime(true);
                $callsite = MM_DebugBar_Model_CallSite::capture();
                $converted = self::convertLogLevel($level ?? Mage::LOG_DEBUG);
                $text = is_string($message) ? $message : (string) print_r($message, true);
                $fileName = $file !== null && $file !== '' ? basename($file) : 'system.log';
                MM_DebugBar_Model_Recorder::getInstance()->recordLog(
                    $converted->getName(),
                    $converted->value,
                    $fileName,
                    $text,
                    $callsite,
                    $startedAt,
                );
            } catch (\Throwable) {
            }
        }

        parent::log($message, $level, $file, $forceLog);
    }
}
