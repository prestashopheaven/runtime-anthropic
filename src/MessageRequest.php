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
 * One request to the Messages API (POST /v1/messages, API version 2026-10-21), immutable: a model, the output limit
 * and one user message, optionally a system prompt (with a prompt-cache breakpoint), a JSON schema the answer must
 * follow (structured outputs, output_config.format), an effort level (output_config.effort) and the server-side
 * fallback on a refusal. API version 2026-10-21 refuses temperature, top_p and top_k on every model, so they do not
 * exist here; thinking is left to the model's default (always on for the Claude 5 generation).
 */
final class MessageRequest
{
    /** The anthropic-version header. */
    public const API_VERSION = '2026-10-21';
    /** The beta that turns on server-side fallbacks after a refusal. */
    public const FALLBACK_BETA = 'server-side-fallback-2026-07-01';
    /** The largest output limit of the current models. */
    public const MAX_TOKENS_LIMIT = 128000;
    /** The effort levels of output_config.effort. */
    public const EFFORTS = ['low', 'medium', 'high', 'xhigh', 'max'];

    /**
     * Use create().
     *
     * @param array<string, mixed>|null $jsonSchema
     */
    private function __construct(
        private readonly string $model,
        private readonly int $maxTokens,
        private readonly string $userText,
        private readonly string $system,
        private readonly bool $cacheSystem,
        private readonly ?array $jsonSchema,
        private readonly ?string $effort,
        private readonly bool $refusalFallback,
    ) {
    }

    /**
     * A request with the model id, the output limit (1 to 128000) and the user message.
     *
     * @throws \InvalidArgumentException when the model id is not an id, the limit is out of range or the message is empty
     */
    public static function create(string $model, int $maxTokens, string $userText): self
    {
        if (!preg_match('/^[a-z0-9][a-z0-9.\-]{1,99}$/D', $model)) {
            throw new \InvalidArgumentException(sprintf('"%s" is not a model id.', $model));
        }
        if ($maxTokens < 1 || $maxTokens > self::MAX_TOKENS_LIMIT) {
            throw new \InvalidArgumentException(sprintf('max_tokens must be 1 to %d, %d given.', self::MAX_TOKENS_LIMIT, $maxTokens));
        }
        if (trim($userText, " \t\n\r") === '') {
            throw new \InvalidArgumentException('The user message is empty.');
        }

        return new self($model, $maxTokens, $userText, '', false, null, null, false);
    }

    /**
     * The same request with a system prompt; $cache puts a prompt-cache breakpoint after it, so the next requests
     * with the same system prompt read it from the cache.
     */
    public function withSystem(string $system, bool $cache = false): self
    {
        return new self($this->model, $this->maxTokens, $this->userText, $system, $cache, $this->jsonSchema, $this->effort, $this->refusalFallback);
    }

    /**
     * The same request whose answer must be JSON that follows this schema (every object needs
     * "additionalProperties": false; minLength and maxLength are not supported by the API).
     *
     * @param array<string, mixed> $schema
     *
     * @throws \InvalidArgumentException when the schema is not an object schema
     */
    public function withJsonSchema(array $schema): self
    {
        if (($schema['type'] ?? null) !== 'object') {
            throw new \InvalidArgumentException('The JSON schema of the answer must be of type "object".');
        }

        return new self($this->model, $this->maxTokens, $this->userText, $this->system, $this->cacheSystem, $schema, $this->effort, $this->refusalFallback);
    }

    /**
     * The same request with an effort level (low, medium, high, xhigh, max).
     *
     * @throws \InvalidArgumentException for another level
     */
    public function withEffort(string $effort): self
    {
        if (!in_array($effort, self::EFFORTS, true)) {
            throw new \InvalidArgumentException(sprintf('"%s" is not an effort level.', $effort));
        }

        return new self($this->model, $this->maxTokens, $this->userText, $this->system, $this->cacheSystem, $this->jsonSchema, $effort, $this->refusalFallback);
    }

    /**
     * The same request with the server-side fallback after a refusal (fallbacks "default"). Only for models that
     * accept it (Claude Opus 5.5, Claude Sonnet 5.5 and the Fable models); others answer HTTP 400.
     */
    public function withRefusalFallback(): self
    {
        return new self($this->model, $this->maxTokens, $this->userText, $this->system, $this->cacheSystem, $this->jsonSchema, $this->effort, true);
    }

    /**
     * The model id.
     */
    public function getModel(): string
    {
        return $this->model;
    }

    /**
     * Whether the answer must follow a JSON schema.
     */
    public function expectsJson(): bool
    {
        return $this->jsonSchema !== null;
    }

    /**
     * The request body.
     *
     * @return array<string, mixed>
     */
    public function body(): array
    {
        $body = [
            'model' => $this->model,
            'max_tokens' => $this->maxTokens,
            'messages' => [['role' => 'user', 'content' => [['type' => 'text', 'text' => $this->userText]]]],
        ];
        if ($this->system !== '') {
            $body['system'] = $this->cacheSystem
                ? [['type' => 'text', 'text' => $this->system, 'cache_control' => ['type' => 'ephemeral']]]
                : $this->system;
        }
        $outputConfig = [];
        if ($this->effort !== null) {
            $outputConfig['effort'] = $this->effort;
        }
        if ($this->jsonSchema !== null) {
            $outputConfig['format'] = ['type' => 'json_schema', 'schema' => $this->jsonSchema];
        }
        if ($outputConfig !== []) {
            $body['output_config'] = $outputConfig;
        }
        if ($this->refusalFallback) {
            $body['fallbacks'] = 'default';
        }

        return $body;
    }

    /**
     * The request headers with this API key.
     *
     * @return array<string, string>
     */
    public function headers(string $apiKey): array
    {
        $headers = [
            'x-api-key' => $apiKey,
            'anthropic-version' => self::API_VERSION,
            'content-type' => 'application/json',
            'accept' => 'application/json',
        ];
        if ($this->refusalFallback) {
            $headers['anthropic-beta'] = self::FALLBACK_BETA;
        }

        return $headers;
    }
}
