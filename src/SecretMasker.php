<?php
/**
 * NOTICE OF LICENSE
 *
 * This source file is subject to the MIT License
 * that is bundled with this package in the file LICENSE.md.
 * It is also available through the world-wide-web at this URL:
 * https://opensource.org/licenses/MIT
 *
 * @author    prestahaven.com
 * @copyright Since 2026 George van Engers
 * @license   https://opensource.org/licenses/MIT MIT License
 */

declare(strict_types=1);

namespace PrestaShopHeaven\Runtime\Anthropic;

if (!defined('_PS_VERSION_')) {
    exit;
}

/**
 * Makes a message from outside safe to store and show (SEC-01): the API key, its URL-encoded form and anything that
 * looks like an Anthropic key become ***, control characters become a space, and the text is one line of at most
 * MAX_LENGTH characters.
 */
final class SecretMasker
{
    /** The longest message kept. */
    public const MAX_LENGTH = 300;

    /**
     * The cleaned message.
     */
    public static function clean(string $message, string $apiKey): string
    {
        if ($apiKey !== '') {
            $message = str_replace([$apiKey, rawurlencode($apiKey)], '***', $message);
        }
        $message = (string) preg_replace('/sk-ant-[A-Za-z0-9_\-]+/', '***', $message);
        $message = (string) preg_replace('/[\x00-\x1F\x7F]+/', ' ', $message);
        $message = trim($message, ' ');
        if (mb_strlen($message, 'UTF-8') > self::MAX_LENGTH) {
            $message = mb_substr($message, 0, self::MAX_LENGTH - 1, 'UTF-8') . '…';
        }

        return $message;
    }
}
