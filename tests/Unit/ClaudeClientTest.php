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

use PHPUnit\Framework\TestCase;
use PrestaShopHeaven\Runtime\Anthropic\ClaudeApiException;
use PrestaShopHeaven\Runtime\Anthropic\ClaudeClient;
use PrestaShopHeaven\Runtime\Anthropic\HttpResponse;
use PrestaShopHeaven\Runtime\Anthropic\HttpTransportInterface;
use PrestaShopHeaven\Runtime\Anthropic\MessageRequest;

/**
 * The client with a recording transport: what it sends, what it returns and when it refuses.
 */
final class ClaudeClientTest extends TestCase
{
    /** @var list<array{url: string, headers: array<string, string>, body: string, timeout: int}> the posts of the last client */
    private array $sent = [];

    /**
     * A client whose transport records the post in $this->sent and answers with these responses (or throws them), in
     * order.
     */
    private function client(HttpResponse|ClaudeApiException ...$answers): ClaudeClient
    {
        $record = function (string $url, array $headers, string $body, int $timeout): void {
            $this->sent[] = ['url' => $url, 'headers' => $headers, 'body' => $body, 'timeout' => $timeout];
        };
        $transport = new class($answers, $record) implements HttpTransportInterface {
            /**
             * @param array<int, HttpResponse|ClaudeApiException> $answers
             */
            public function __construct(private array $answers, private readonly \Closure $record)
            {
            }

            public function post(string $url, array $headers, string $body, int $timeoutSeconds): HttpResponse
            {
                ($this->record)($url, $headers, $body, $timeoutSeconds);
                $answer = array_shift($this->answers);
                if ($answer instanceof ClaudeApiException) {
                    throw $answer;
                }

                return $answer ?? new HttpResponse(500, [], '');
            }
        };

        return new ClaudeClient($transport, 'http://test/v1/messages');
    }

    /**
     * An HTTP 200 answer with this text and stop reason.
     */
    private static function text(string $text, string $stopReason = 'end_turn'): HttpResponse
    {
        return new HttpResponse(200, [], (string) json_encode(['stop_reason' => $stopReason, 'model' => 'claude-opus-5-5', 'content' => [['type' => 'text', 'text' => $text]]]));
    }

    public function testSendPostsTheRequestAndReturnsTheAnswer(): void
    {
        $request = MessageRequest::create('claude-opus-5-5', 100, 'Hallo é');

        $response = $this->client(self::text('Hi'))->send($request, 'key-1', 120);

        self::assertSame('Hi', $response->text);
        self::assertCount(1, $this->sent);
        self::assertSame('http://test/v1/messages', $this->sent[0]['url']);
        self::assertSame('key-1', $this->sent[0]['headers']['x-api-key']);
        self::assertSame(120, $this->sent[0]['timeout']);
        self::assertSame($request->body(), json_decode($this->sent[0]['body'], true));
        self::assertStringContainsString('Hallo é', $this->sent[0]['body']);
    }

    public function testAJsonRequestNeedsAJsonObjectAnswer(): void
    {
        $request = MessageRequest::create('claude-opus-5-5', 100, 'x')->withJsonSchema(['type' => 'object']);

        self::assertSame(['a' => 1], $this->client(self::text('{"a":1}'))->send($request, 'k', 10)->json());

        $this->expectException(ClaudeApiException::class);
        $this->expectExceptionCode(ClaudeApiException::INVALID_RESPONSE);
        $this->client(self::text('not json'))->send($request, 'k', 10);
    }

    public function testWithoutAKeyNothingIsSent(): void
    {
        try {
            $this->client(self::text('Hi'))->send(MessageRequest::create('claude-opus-5-5', 10, 'x'), '', 10);
            self::fail('The send should be refused.');
        } catch (ClaudeApiException $e) {
            self::assertSame(ClaudeApiException::INVALID_KEY, $e->getCode());
            self::assertSame([], $this->sent);
        }
    }

    public function testATimeoutBelowOneSecondIsRefused(): void
    {
        $this->expectException(\InvalidArgumentException::class);

        $this->client()->send(MessageRequest::create('claude-opus-5-5', 10, 'x'), 'k', 0);
    }

    public function testARequestThatCannotBeEncodedIsAnInvalidRequest(): void
    {
        $request = MessageRequest::create('claude-opus-5-5', 10, 'x')->withJsonSchema(['type' => 'object', 'minimum' => NAN]);

        try {
            $this->client()->send($request, 'k', 10);
            self::fail('The send should be refused.');
        } catch (ClaudeApiException $e) {
            self::assertSame(ClaudeApiException::INVALID_REQUEST, $e->getCode());
            self::assertSame([], $this->sent);
        }
    }

    public function testATransportFailureIsPassedOn(): void
    {
        $this->expectException(ClaudeApiException::class);
        $this->expectExceptionCode(ClaudeApiException::NETWORK);

        $this->client(ClaudeApiException::because('down', ClaudeApiException::NETWORK))->send(MessageRequest::create('claude-opus-5-5', 10, 'x'), 'k', 10);
    }

    public function testVerifySendsATinyRequestWithLowEffort(): void
    {
        $this->client(self::text('OK'))->verify('k', 'claude-opus-5-5');

        $body = json_decode($this->sent[0]['body'], true);
        self::assertIsArray($body);
        self::assertSame(64, $body['max_tokens']);
        self::assertSame(['effort' => 'low'], $body['output_config']);
        self::assertSame(30, $this->sent[0]['timeout']);
    }

    public function testVerifyWithoutEffort(): void
    {
        $this->client(self::text('OK'))->verify('k', 'claude-haiku-4-5', null);

        self::assertArrayNotHasKey('output_config', (array) json_decode($this->sent[0]['body'], true));
    }

    public function testACutOffVerificationStillProvesKeyAndModel(): void
    {
        $this->client(self::text('O', 'max_tokens'))->verify('k', 'claude-opus-5-5');

        self::assertCount(1, $this->sent);
    }

    public function testVerifyPassesOtherFailuresOn(): void
    {
        $this->expectException(ClaudeApiException::class);
        $this->expectExceptionCode(ClaudeApiException::INVALID_KEY);

        $this->client(new HttpResponse(401, [], '{}'))->verify('k', 'claude-opus-5-5');
    }

    public function testTheDefaultClientUsesTheRealEndpoint(): void
    {
        self::assertSame('https://api.anthropic.com/v1/messages', ClaudeClient::URL);
        self::assertInstanceOf(ClaudeClient::class, new ClaudeClient());
    }
}
