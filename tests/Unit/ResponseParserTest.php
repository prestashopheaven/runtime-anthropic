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
use PrestaShopHeaven\Runtime\Anthropic\HttpResponse;
use PrestaShopHeaven\Runtime\Anthropic\ResponseParser;

/**
 * Every kind of answer of the Messages API: usable, refused, cut off, unusable and each error class.
 */
final class ResponseParserTest extends TestCase
{
    /**
     * A JSON answer with this status.
     *
     * @param array<string, mixed> $data
     * @param array<string, string> $headers
     */
    private static function answer(int $status, array $data, array $headers = []): HttpResponse
    {
        return new HttpResponse($status, $headers, (string) json_encode($data));
    }

    public function testAUsableAnswer(): void
    {
        $response = ResponseParser::parse(self::answer(200, [
            'model' => 'claude-opus-5-5',
            'stop_reason' => 'end_turn',
            'content' => [
                ['type' => 'thinking', 'thinking' => ''],
                ['type' => 'text', 'text' => '{"a":'],
                'not a block',
                ['type' => 'text', 'text' => '1}'],
            ],
            'usage' => ['input_tokens' => 100, 'output_tokens' => 50, 'cache_read_input_tokens' => 80, 'cache_creation_input_tokens' => 20],
        ]), 'k');

        self::assertSame('{"a":1}', $response->text);
        self::assertSame('end_turn', $response->stopReason);
        self::assertSame('claude-opus-5-5', $response->model);
        self::assertSame([100, 50, 80, 20], [$response->inputTokens, $response->outputTokens, $response->cacheReadTokens, $response->cacheWriteTokens]);
    }

    public function testMissingModelStopReasonAndUsageBecomeEmptyAndZero(): void
    {
        $response = ResponseParser::parse(self::answer(200, ['content' => [['type' => 'text', 'text' => 'OK']], 'usage' => ['input_tokens' => '5']]), 'k');

        self::assertSame('', $response->model);
        self::assertSame('', $response->stopReason);
        self::assertSame(0, $response->inputTokens);
        self::assertSame(0, $response->cacheWriteTokens);
    }

    /**
     * HTTP 200 answers that are not usable, with the expected code and message part.
     *
     * @return iterable<string, array{0: HttpResponse, 1: int, 2: string}>
     */
    public static function unusable(): iterable
    {
        yield 'no JSON' => [new HttpResponse(200, [], 'Bad Gateway'), ClaudeApiException::INVALID_RESPONSE, 'without JSON'];
        yield 'refusal with category' => [self::answer(200, ['stop_reason' => 'refusal', 'stop_details' => ['category' => 'cyber']]), ClaudeApiException::REFUSED, 'category: cyber'];
        yield 'refusal without details' => [self::answer(200, ['stop_reason' => 'refusal']), ClaudeApiException::REFUSED, 'category: none'];
        yield 'cut off' => [self::answer(200, ['stop_reason' => 'max_tokens', 'content' => [['type' => 'text', 'text' => '{"a"']]]), ClaudeApiException::TRUNCATED, 'max_tokens'];
        yield 'no content' => [self::answer(200, ['stop_reason' => 'end_turn']), ClaudeApiException::INVALID_RESPONSE, 'no content'];
        yield 'only blank text' => [self::answer(200, ['content' => [['type' => 'text', 'text' => "  \n"]]]), ClaudeApiException::INVALID_RESPONSE, 'no text'];
    }

    #[DataProvider('unusable')]
    public function testUnusableAnswers(HttpResponse $response, int $code, string $message): void
    {
        try {
            ResponseParser::parse($response, 'k');
            self::fail('The answer should be refused.');
        } catch (ClaudeApiException $e) {
            self::assertSame($code, $e->getCode());
            self::assertStringContainsString($message, $e->getMessage());
            self::assertNull($e->getHttpStatus());
        }
    }

    /**
     * Error answers and the code they get.
     *
     * @return iterable<string, array{0: int, 1: string, 2: string, 3: int}>
     */
    public static function errors(): iterable
    {
        yield 'billing error' => [400, 'billing_error', 'Pay up', ClaudeApiException::NO_CREDIT];
        yield 'credit balance message' => [400, 'invalid_request_error', 'Your credit balance is too low', ClaudeApiException::NO_CREDIT];
        yield 'authentication error' => [401, 'authentication_error', 'invalid x-api-key', ClaudeApiException::INVALID_KEY];
        yield 'permission error' => [403, 'permission_error', 'no access', ClaudeApiException::INVALID_KEY];
        yield '401 without type' => [401, '', '', ClaudeApiException::INVALID_KEY];
        yield '403 without type' => [403, '', '', ClaudeApiException::INVALID_KEY];
        yield 'not found' => [404, 'not_found_error', 'model: claude-x', ClaudeApiException::MODEL_NOT_FOUND];
        yield '404 without type' => [404, '', '', ClaudeApiException::MODEL_NOT_FOUND];
        yield 'rate limit' => [429, 'rate_limit_error', 'slow down', ClaudeApiException::RATE_LIMITED];
        yield '429 without type' => [429, '', '', ClaudeApiException::RATE_LIMITED];
        yield 'overloaded' => [529, 'overloaded_error', 'Overloaded', ClaudeApiException::OVERLOADED];
        yield '529 without type' => [529, '', '', ClaudeApiException::OVERLOADED];
        yield 'api error' => [500, 'api_error', 'Internal', ClaudeApiException::SERVER_ERROR];
        yield '503 without type' => [503, '', '', ClaudeApiException::SERVER_ERROR];
        yield 'invalid request' => [400, 'invalid_request_error', 'max_tokens too large', ClaudeApiException::INVALID_REQUEST];
        yield 'a redirect' => [301, '', '', ClaudeApiException::INVALID_REQUEST];
        yield 'no status at all' => [0, '', '', ClaudeApiException::INVALID_REQUEST];
    }

    #[DataProvider('errors')]
    public function testErrorAnswers(int $status, string $type, string $message, int $code): void
    {
        $error = $type === '' && $message === '' ? [] : ['type' => 'error', 'error' => ['type' => $type, 'message' => $message]];
        try {
            ResponseParser::parse(self::answer($status, $error), 'test-key-1');
            self::fail('The answer should be an error.');
        } catch (ClaudeApiException $e) {
            self::assertSame($code, $e->getCode());
            self::assertSame($status, $e->getHttpStatus());
            self::assertSame(sprintf('Claude answered HTTP %d%s', $status, $message !== '' ? ': ' . $message : '.'), $e->getMessage());
        }
    }

    public function testRetryAfterIsReadWhenItIsANumberOfSeconds(): void
    {
        try {
            ResponseParser::parse(self::answer(429, [], ['Retry-After' => '12']), 'k');
            self::fail('The answer should be an error.');
        } catch (ClaudeApiException $e) {
            self::assertSame(12, $e->getRetryAfterSeconds());
        }
    }

    public function testARetryAfterDateIsIgnored(): void
    {
        try {
            ResponseParser::parse(self::answer(429, [], ['retry-after' => 'Wed, 21 Oct 2026 07:28:00 GMT']), 'k');
            self::fail('The answer should be an error.');
        } catch (ClaudeApiException $e) {
            self::assertNull($e->getRetryAfterSeconds());
        }
    }

    public function testTheKeyNeverAppearsInAnErrorMessage(): void
    {
        try {
            ResponseParser::parse(self::answer(401, ['error' => ['type' => 'authentication_error', 'message' => 'invalid x-api-key sk-ant-secret-1']]), 'sk-ant-secret-1');
            self::fail('The answer should be an error.');
        } catch (ClaudeApiException $e) {
            self::assertSame('Claude answered HTTP 401: invalid x-api-key ***', $e->getMessage());
        }
    }

    public function testAnErrorBodyThatIsNoJsonStillGivesTheStatus(): void
    {
        try {
            ResponseParser::parse(new HttpResponse(502, [], '<html>Bad Gateway</html>'), 'k');
            self::fail('The answer should be an error.');
        } catch (ClaudeApiException $e) {
            self::assertSame(ClaudeApiException::SERVER_ERROR, $e->getCode());
            self::assertSame('Claude answered HTTP 502.', $e->getMessage());
        }
    }
}
