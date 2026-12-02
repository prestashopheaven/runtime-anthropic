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
 * Turns the raw answer of the Messages API into a MessageResponse or a ClaudeApiException (kept out of the client, so
 * every branch has its own unit test). The stop reason is checked before the content: "refusal" (HTTP 200) and
 * "max_tokens" (cut off) are failures.
 */
final class ResponseParser
{
    /**
     * The answer, or the reason it is not usable.
     *
     * @throws ClaudeApiException
     */
    public static function parse(HttpResponse $response, string $apiKey): MessageResponse
    {
        $data = json_decode($response->body, true);
        $data = is_array($data) ? $data : null;
        if ($response->status < 200 || $response->status >= 300) {
            throw self::error($response, $data, $apiKey);
        }
        if ($data === null) {
            throw ClaudeApiException::because('Claude answered without JSON.', ClaudeApiException::INVALID_RESPONSE);
        }
        $stopReason = is_string($data['stop_reason'] ?? null) ? $data['stop_reason'] : '';
        if ($stopReason === 'refusal') {
            $details = is_array($data['stop_details'] ?? null) ? $data['stop_details'] : [];
            $category = is_string($details['category'] ?? null) ? $details['category'] : 'none';

            throw ClaudeApiException::because(SecretMasker::clean(sprintf('Claude declined the request (category: %s).', $category), $apiKey), ClaudeApiException::REFUSED);
        }
        if ($stopReason === 'max_tokens') {
            throw ClaudeApiException::because('The answer was cut off at the output limit (max_tokens).', ClaudeApiException::TRUNCATED);
        }
        if (!is_array($data['content'] ?? null)) {
            throw ClaudeApiException::because('The answer has no content.', ClaudeApiException::INVALID_RESPONSE);
        }
        $text = '';
        foreach ($data['content'] as $block) {
            if (is_array($block) && ($block['type'] ?? null) === 'text' && is_string($block['text'] ?? null)) {
                $text .= $block['text'];
            }
        }
        if (trim($text, " \t\n\r\0\x0B") === '') {
            throw ClaudeApiException::because('The answer holds no text.', ClaudeApiException::INVALID_RESPONSE);
        }
        $usage = is_array($data['usage'] ?? null) ? $data['usage'] : [];

        return new MessageResponse(
            $text,
            $stopReason,
            is_string($data['model'] ?? null) ? $data['model'] : '',
            self::count($usage, 'input_tokens'),
            self::count($usage, 'output_tokens'),
            self::count($usage, 'cache_read_input_tokens'),
            self::count($usage, 'cache_creation_input_tokens'),
        );
    }

    /**
     * The exception of an error answer: its class from the error type and the status, its message from the API.
     *
     * @param array<mixed>|null $data
     */
    private static function error(HttpResponse $response, ?array $data, string $apiKey): ClaudeApiException
    {
        $error = is_array($data['error'] ?? null) ? $data['error'] : [];
        $type = is_string($error['type'] ?? null) ? $error['type'] : '';
        $message = is_string($error['message'] ?? null) ? $error['message'] : '';
        $status = $response->status;
        $code = match (true) {
            $type === 'billing_error' || stripos($message, 'credit balance') !== false => ClaudeApiException::NO_CREDIT,
            $type === 'authentication_error' || $type === 'permission_error' || $status === 401 || $status === 403 => ClaudeApiException::INVALID_KEY,
            $type === 'not_found_error' || $status === 404 => ClaudeApiException::MODEL_NOT_FOUND,
            $type === 'rate_limit_error' || $status === 429 => ClaudeApiException::RATE_LIMITED,
            $type === 'overloaded_error' || $status === 529 => ClaudeApiException::OVERLOADED,
            $type === 'api_error' || $status >= 500 => ClaudeApiException::SERVER_ERROR,
            default => ClaudeApiException::INVALID_REQUEST,
        };
        $retryAfter = $response->header('retry-after');
        $text = sprintf('Claude answered HTTP %d%s', $status, $message !== '' ? ': ' . $message : '.');

        return ClaudeApiException::because(
            SecretMasker::clean($text, $apiKey),
            $code,
            $status,
            $retryAfter !== null && ctype_digit($retryAfter) ? (int) $retryAfter : null,
        );
    }

    /**
     * A token count of the usage object, 0 when missing.
     *
     * @param array<mixed> $usage
     */
    private static function count(array $usage, string $key): int
    {
        return is_int($usage[$key] ?? null) ? $usage[$key] : 0;
    }
}
