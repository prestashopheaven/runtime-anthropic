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
 * HTTP POST with PHP's curl extension: TLS verified (SEC-04, never turned off), no redirects, a connect timeout of at
 * most 10 seconds and the given total timeout. AI answers take long, so the caller chooses the total (SEC-04's 10 s is
 * for ordinary APIs; the module documents its exception).
 */
final class CurlTransport implements HttpTransportInterface
{
    /** The longest time to open the connection. */
    public const CONNECT_TIMEOUT = 10;

    /** Whether PHP's curl extension can be used. */
    private readonly bool $curlAvailable;

    /**
     * Checks for the curl extension (the PrestaShop validator requires curl_* behind such a check); a test may say it
     * is missing.
     */
    public function __construct(?bool $curlAvailable = null)
    {
        $this->curlAvailable = $curlAvailable ?? function_exists('curl_init');
    }

    /**
     * Posts the body and returns status, headers and body.
     *
     * @param array<string, string> $headers
     *
     * @throws ClaudeApiException (NETWORK) when no answer came or curl is missing
     */
    public function post(string $url, array $headers, string $body, int $timeoutSeconds): HttpResponse
    {
        if (!$this->curlAvailable) {
            throw ClaudeApiException::because('Claude could not be reached: the PHP extension curl is not available.', ClaudeApiException::NETWORK);
        }
        $lines = [];
        foreach ($headers as $name => $value) {
            $lines[] = $name . ': ' . $value;
        }
        $responseHeaders = [];
        $handle = curl_init($url);
        curl_setopt_array($handle, [
            CURLOPT_POST => true,
            CURLOPT_POSTFIELDS => $body,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_HTTPHEADER => $lines,
            CURLOPT_CONNECTTIMEOUT => min(self::CONNECT_TIMEOUT, max(1, $timeoutSeconds)),
            CURLOPT_TIMEOUT => max(1, $timeoutSeconds),
            CURLOPT_SSL_VERIFYPEER => true,
            CURLOPT_SSL_VERIFYHOST => 2,
            CURLOPT_FOLLOWLOCATION => false,
            CURLOPT_HEADERFUNCTION => static function ($curl, string $line) use (&$responseHeaders): int {
                $parts = explode(':', $line, 2);
                if (count($parts) === 2) {
                    $responseHeaders[strtolower(trim($parts[0], " \t\n\r\0\x0B"))] = trim($parts[1], " \t\n\r\0\x0B");
                }

                return strlen($line);
            },
        ]);
        $raw = curl_exec($handle);
        if (!is_string($raw)) {
            throw ClaudeApiException::because(sprintf('Claude could not be reached: %s', SecretMasker::clean(curl_error($handle), '')), ClaudeApiException::NETWORK);
        }

        return new HttpResponse((int) curl_getinfo($handle, CURLINFO_RESPONSE_CODE), $responseHeaders, $raw);
    }
}
