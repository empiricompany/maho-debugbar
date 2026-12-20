<?php

/**
 * Signed tokens for explicit developer actions exposed by the toolbar.
 *
 * SPDX-FileCopyrightText: 2026 Empiricompany <https://empiricompany.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package MM_DebugBar
 */

declare(strict_types=1);

class MM_DebugBar_Model_ActionToken
{
    public static function create(string $action, string $profileId): string
    {
        return hash_hmac('sha256', $action . '|' . $profileId, self::getKey());
    }

    public static function verify(string $action, string $profileId, string $token): bool
    {
        return hash_equals(self::create($action, $profileId), $token);
    }

    private static function getKey(): string
    {
        $config = Mage::getConfig();
        $key = $config !== null ? (string) $config->getNode('global/crypt/key') : '';
        if ($key === '') {
            $key = 'maho-debugbar-development-key';
        }
        return $key;
    }
}
