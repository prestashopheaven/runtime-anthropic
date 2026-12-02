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
 * A failed Claude request. The code says what went wrong (the constants), the message is safe to store and show
 * (no API key, one line, at most SecretMasker::MAX_LENGTH characters).
 */
final class ClaudeApiException extends \RuntimeException
{
    /** HTTP 401/403, authentication_error or permission_error, or no key at all. */
    public const INVALID_KEY = 1;
    /** billing_error, or "credit balance" in the message. */
    public const NO_CREDIT = 2;
    /** HTTP 404 or not_found_error: usually an unknown model id. */
    public const MODEL_NOT_FOUND = 3;
    /** HTTP 429 or rate_limit_error; see getRetryAfterSeconds(). */
    public const RATE_LIMITED = 4;
    /** HTTP 529 or overloaded_error. */
    public const OVERLOADED = 5;
    /** HTTP 5xx or api_error. */
    public const SERVER_ERROR = 6;
    /** No answer: DNS, connection, TLS or timeout. */
    public const NETWORK = 7;
    /** Any other 4xx: the request itself is wrong. */
    public const INVALID_REQUEST = 8;
    /** HTTP 200 with a body that is not a usable answer (no JSON, no text, not the asked JSON). */
    public const INVALID_RESPONSE = 9;
    /** stop_reason "refusal": the model declined. */
    public const REFUSED = 10;
    /** stop_reason "max_tokens": the answer was cut off. */
    public const TRUNCATED = 11;

    /**
     * Use because().
     */
    private function __construct(string $message, int $code, private readonly ?int $httpStatus, private readonly ?int $retryAfterSeconds)
    {
        parent::__construct($message, $code);
    }

    /**
     * A failure with one of the code constants; the HTTP status and the retry-after seconds when the API gave them.
     */
    public static function because(string $message, int $code, ?int $httpStatus = null, ?int $retryAfterSeconds = null): self
    {
        return new self($message, $code, $httpStatus, $retryAfterSeconds);
    }

    /**
     * The HTTP status of the answer, null when there was none (network) or it was 200.
     */
    public function getHttpStatus(): ?int
    {
        return $this->httpStatus;
    }

    /**
     * The seconds the API asked to wait (retry-after header), null when it did not say.
     */
    public function getRetryAfterSeconds(): ?int
    {
        return $this->retryAfterSeconds;
    }

    /**
     * Whether the same request may work later without a change by the merchant: rate limits, overload, server and
     * network errors, and unusable or cut-off answers. Not: key, credit, model, invalid request, refusal.
     */
    public function isRetryable(): bool
    {
        return in_array($this->getCode(), [self::RATE_LIMITED, self::OVERLOADED, self::SERVER_ERROR, self::NETWORK, self::INVALID_RESPONSE, self::TRUNCATED], true);
    }
}
