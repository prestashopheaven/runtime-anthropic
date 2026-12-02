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

namespace PrestaShopHeaven\Runtime\Anthropic\Tests\Unit;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use PrestaShopHeaven\Runtime\Anthropic\ClaudeApiException;

/**
 * A failed request: its code, status, retry-after and whether it may work later.
 */
final class ClaudeApiExceptionTest extends TestCase
{
    public function testBecauseKeepsEverything(): void
    {
        $e = ClaudeApiException::because('Slow down.', ClaudeApiException::RATE_LIMITED, 429, 30);

        self::assertSame('Slow down.', $e->getMessage());
        self::assertSame(ClaudeApiException::RATE_LIMITED, $e->getCode());
        self::assertSame(429, $e->getHttpStatus());
        self::assertSame(30, $e->getRetryAfterSeconds());
    }

    public function testStatusAndRetryAfterAreOptional(): void
    {
        $e = ClaudeApiException::because('No network.', ClaudeApiException::NETWORK);

        self::assertNull($e->getHttpStatus());
        self::assertNull($e->getRetryAfterSeconds());
    }

    /**
     * Every code and whether it may work later.
     *
     * @return iterable<string, array{0: int, 1: bool}>
     */
    public static function codes(): iterable
    {
        yield 'invalid key' => [ClaudeApiException::INVALID_KEY, false];
        yield 'no credit' => [ClaudeApiException::NO_CREDIT, false];
        yield 'model not found' => [ClaudeApiException::MODEL_NOT_FOUND, false];
        yield 'rate limited' => [ClaudeApiException::RATE_LIMITED, true];
        yield 'overloaded' => [ClaudeApiException::OVERLOADED, true];
        yield 'server error' => [ClaudeApiException::SERVER_ERROR, true];
        yield 'network' => [ClaudeApiException::NETWORK, true];
        yield 'invalid request' => [ClaudeApiException::INVALID_REQUEST, false];
        yield 'invalid response' => [ClaudeApiException::INVALID_RESPONSE, true];
        yield 'refused' => [ClaudeApiException::REFUSED, false];
        yield 'truncated' => [ClaudeApiException::TRUNCATED, true];
    }

    #[DataProvider('codes')]
    public function testIsRetryable(int $code, bool $retryable): void
    {
        self::assertSame($retryable, ClaudeApiException::because('x', $code)->isRetryable());
    }
}
