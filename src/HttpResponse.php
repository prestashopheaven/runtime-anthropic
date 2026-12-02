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
 * The raw answer of an HTTP request: status, headers (names in lower case) and body.
 */
final class HttpResponse
{
    /** @var array<string, string> */
    private readonly array $headers;

    /**
     * Header names are stored in lower case.
     *
     * @param array<string, string> $headers
     */
    public function __construct(public readonly int $status, array $headers, public readonly string $body)
    {
        $lower = [];
        foreach ($headers as $name => $value) {
            $lower[strtolower($name)] = $value;
        }
        $this->headers = $lower;
    }

    /**
     * The value of a header (any case), null when it is missing.
     */
    public function header(string $name): ?string
    {
        return $this->headers[strtolower($name)] ?? null;
    }
}
