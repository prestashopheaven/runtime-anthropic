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
 * Sends a MessageRequest to the Claude Messages API and returns a usable answer, or a ClaudeApiException with a safe
 * message (no API key). Nothing is retried here: a request costs money, so the caller decides when to try again
 * (isRetryable(), getRetryAfterSeconds()).
 */
final class ClaudeClient
{
    /** The Messages API endpoint. */
    public const URL = 'https://api.anthropic.com/v1/messages';

    /**
     * Uses curl unless a test passes its own transport; the URL can point to a test server.
     */
    public function __construct(
        private readonly HttpTransportInterface $transport = new CurlTransport(),
        private readonly string $url = self::URL,
    ) {
    }

    /**
     * Sends the request with this key and waits at most $timeoutSeconds for the answer.
     *
     * @throws ClaudeApiException
     * @throws \InvalidArgumentException when the timeout is below 1 second
     */
    public function send(MessageRequest $request, string $apiKey, int $timeoutSeconds): MessageResponse
    {
        if ($apiKey === '') {
            throw ClaudeApiException::because('No Claude API key is set.', ClaudeApiException::INVALID_KEY);
        }
        if ($timeoutSeconds < 1) {
            throw new \InvalidArgumentException('The timeout must be at least 1 second.');
        }
        try {
            $json = json_encode($request->body(), JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE | JSON_THROW_ON_ERROR);
        } catch (\JsonException $e) {
            throw ClaudeApiException::because('The request could not be encoded as JSON: ' . $e->getMessage(), ClaudeApiException::INVALID_REQUEST);
        }
        $response = ResponseParser::parse($this->transport->post($this->url, $request->headers($apiKey), $json, $timeoutSeconds), $apiKey);
        if ($request->expectsJson()) {
            $response->json();
        }

        return $response;
    }

    /**
     * Checks that the key and the model work with one tiny request ("Test connection"); an answer cut off at its
     * tiny limit still proves both.
     *
     * @throws ClaudeApiException when they do not
     */
    public function verify(string $apiKey, string $model, ?string $effort = 'low'): void
    {
        $request = MessageRequest::create($model, 64, 'Reply with OK.');
        if ($effort !== null) {
            $request = $request->withEffort($effort);
        }
        try {
            $this->send($request, $apiKey, 30);
        } catch (ClaudeApiException $e) {
            if ($e->getCode() !== ClaudeApiException::TRUNCATED) {
                throw $e;
            }
        }
    }
}
