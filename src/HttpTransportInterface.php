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
 * Sends one HTTP POST. CurlTransport is the real one; a test passes its own.
 */
interface HttpTransportInterface
{
    /**
     * Posts the body and returns the answer, whatever its status.
     *
     * @param array<string, string> $headers
     *
     * @throws ClaudeApiException (NETWORK) when no answer came: DNS, connection, TLS or timeout
     */
    public function post(string $url, array $headers, string $body, int $timeoutSeconds): HttpResponse;
}
