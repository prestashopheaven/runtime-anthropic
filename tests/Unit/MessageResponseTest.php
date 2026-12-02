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
use PrestaShopHeaven\Runtime\Anthropic\MessageResponse;

/**
 * A usable answer and its JSON.
 */
final class MessageResponseTest extends TestCase
{
    /**
     * An answer with this text.
     */
    private static function response(string $text): MessageResponse
    {
        return new MessageResponse($text, 'end_turn', 'claude-opus-5-5', 10, 20, 3, 4);
    }

    public function testKeepsItsValues(): void
    {
        $response = self::response('Hi');

        self::assertSame('Hi', $response->text);
        self::assertSame('end_turn', $response->stopReason);
        self::assertSame('claude-opus-5-5', $response->model);
        self::assertSame(10, $response->inputTokens);
        self::assertSame(20, $response->outputTokens);
        self::assertSame(3, $response->cacheReadTokens);
        self::assertSame(4, $response->cacheWriteTokens);
    }

    public function testJsonDecodesAnObject(): void
    {
        self::assertSame(['slug' => 'a', 'n' => 1], self::response('{"slug":"a","n":1}')->json());
    }

    public function testAnEmptyObjectIsAnObject(): void
    {
        self::assertSame([], self::response('{}')->json());
    }

    /**
     * Texts that are no JSON object.
     *
     * @return iterable<string, array{0: string}>
     */
    public static function notAnObject(): iterable
    {
        yield 'plain text' => ['Here you go'];
        yield 'a list' => ['[1,2]'];
        yield 'a number' => ['42'];
        yield 'cut-off JSON' => ['{"slug":'];
    }

    #[DataProvider('notAnObject')]
    public function testJsonRefusesAnythingElse(string $text): void
    {
        $this->expectException(ClaudeApiException::class);
        $this->expectExceptionCode(ClaudeApiException::INVALID_RESPONSE);

        self::response($text)->json();
    }
}
