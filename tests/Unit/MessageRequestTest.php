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
use PrestaShopHeaven\Runtime\Anthropic\MessageRequest;

/**
 * The request body and headers, and what create() and the with-methods refuse.
 */
final class MessageRequestTest extends TestCase
{
    public function testAPlainRequest(): void
    {
        $request = MessageRequest::create('claude-opus-5-5', 1000, 'Hello');

        self::assertSame('claude-opus-5-5', $request->getModel());
        self::assertFalse($request->expectsJson());
        self::assertSame([
            'model' => 'claude-opus-5-5',
            'max_tokens' => 1000,
            'messages' => [['role' => 'user', 'content' => [['type' => 'text', 'text' => 'Hello']]]],
        ], $request->body());
        self::assertSame([
            'x-api-key' => 'key',
            'anthropic-version' => '2026-10-21',
            'content-type' => 'application/json',
            'accept' => 'application/json',
        ], $request->headers('key'));
    }

    public function testEverythingTogether(): void
    {
        $schema = ['type' => 'object', 'properties' => ['a' => ['type' => 'string']], 'required' => ['a'], 'additionalProperties' => false];
        $request = MessageRequest::create('claude-sonnet-5-5', 32000, 'Article')
            ->withSystem('You transcreate.', true)
            ->withJsonSchema($schema)
            ->withEffort('high')
            ->withRefusalFallback();

        self::assertTrue($request->expectsJson());
        $body = $request->body();
        self::assertSame([['type' => 'text', 'text' => 'You transcreate.', 'cache_control' => ['type' => 'ephemeral']]], $body['system']);
        self::assertSame(['effort' => 'high', 'format' => ['type' => 'json_schema', 'schema' => $schema]], $body['output_config']);
        self::assertSame('default', $body['fallbacks']);
        self::assertSame('server-side-fallback-2026-07-01', $request->headers('k')['anthropic-beta']);
    }

    public function testASystemPromptWithoutCacheIsAString(): void
    {
        self::assertSame('Be brief.', MessageRequest::create('claude-haiku-5-5', 10, 'x')->withSystem('Be brief.')->body()['system']);
    }

    public function testAnEmptySystemPromptIsLeftOut(): void
    {
        self::assertArrayNotHasKey('system', MessageRequest::create('claude-haiku-5-5', 10, 'x')->withSystem('', true)->body());
    }

    public function testOnlyTheEffortGivesOutputConfigWithoutFormat(): void
    {
        self::assertSame(['effort' => 'low'], MessageRequest::create('claude-haiku-5-5', 10, 'x')->withEffort('low')->body()['output_config']);
    }

    public function testWithMethodsLeaveTheOriginalUnchanged(): void
    {
        $request = MessageRequest::create('claude-haiku-5-5', 10, 'x');
        $request->withEffort('max');

        self::assertArrayNotHasKey('output_config', $request->body());
    }

    /**
     * Invalid create() arguments.
     *
     * @return iterable<string, array{0: string, 1: int, 2: string}>
     */
    public static function invalidCreate(): iterable
    {
        yield 'model with a space' => ['claude opus', 10, 'x'];
        yield 'model with capitals' => ['Claude-Opus', 10, 'x'];
        yield 'empty model' => ['', 10, 'x'];
        yield 'model of one character' => ['c', 10, 'x'];
        yield 'model with a newline at the end' => ["claude-opus-5-5\n", 10, 'x'];
        yield 'zero tokens' => ['claude-opus-5-5', 0, 'x'];
        yield 'too many tokens' => ['claude-opus-5-5', 128001, 'x'];
        yield 'empty message' => ['claude-opus-5-5', 10, ''];
        yield 'blank message' => ['claude-opus-5-5', 10, " \n\t"];
    }

    #[DataProvider('invalidCreate')]
    public function testCreateRefusesInvalidArguments(string $model, int $maxTokens, string $text): void
    {
        $this->expectException(\InvalidArgumentException::class);

        MessageRequest::create($model, $maxTokens, $text);
    }

    public function testTheLimitsThemselvesAreAccepted(): void
    {
        self::assertSame(128000, MessageRequest::create('claude-opus-5-5', 128000, 'x')->body()['max_tokens']);
        self::assertSame(1, MessageRequest::create('claude-opus-5-5', 1, 'x')->body()['max_tokens']);
    }

    public function testASchemaMustBeAnObjectSchema(): void
    {
        $this->expectException(\InvalidArgumentException::class);

        MessageRequest::create('claude-opus-5-5', 10, 'x')->withJsonSchema(['type' => 'array']);
    }

    public function testAnUnknownEffortIsRefused(): void
    {
        $this->expectException(\InvalidArgumentException::class);

        MessageRequest::create('claude-opus-5-5', 10, 'x')->withEffort('extreme');
    }
}
