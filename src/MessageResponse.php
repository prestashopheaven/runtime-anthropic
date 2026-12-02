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
 * A usable answer: the joined text blocks, the stop reason (end_turn, stop_sequence; refusals and cut-off answers are
 * exceptions instead), the model that answered (a fallback model after a refusal) and the token usage.
 */
final class MessageResponse
{
    /**
     * The values of the answer.
     */
    public function __construct(
        public readonly string $text,
        public readonly string $stopReason,
        public readonly string $model,
        public readonly int $inputTokens,
        public readonly int $outputTokens,
        public readonly int $cacheReadTokens,
        public readonly int $cacheWriteTokens,
    ) {
    }

    /**
     * The text as a JSON object (structured outputs).
     *
     * @return array<string, mixed>
     *
     * @throws ClaudeApiException (INVALID_RESPONSE) when the text is not a JSON object
     */
    public function json(): array
    {
        $data = json_decode($this->text, true);
        if (!is_array($data) || ($data !== [] && array_is_list($data))) {
            throw ClaudeApiException::because('The answer is not a JSON object.', ClaudeApiException::INVALID_RESPONSE);
        }

        return $data;
    }
}
