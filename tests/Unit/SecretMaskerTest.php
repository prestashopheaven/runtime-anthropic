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
use PrestaShopHeaven\Runtime\Anthropic\SecretMasker;

/**
 * Messages from outside never show the API key, stay on one line and are short.
 */
final class SecretMaskerTest extends TestCase
{
    /**
     * Messages and how they are cleaned.
     *
     * @return iterable<string, array{0: string, 1: string, 2: string}>
     */
    public static function messages(): iterable
    {
        yield 'the key' => ['bad key my-secret-key here', 'my-secret-key', 'bad key *** here'];
        yield 'the key url-encoded' => ['url ?k=a%2Bb', 'a+b', 'url ?k=***'];
        yield 'anything like an Anthropic key' => ['key sk-ant-api03-AbC_d-9 refused', '', 'key *** refused'];
        yield 'control characters become one space' => ["line1\r\n\tline2\0end", '', 'line1 line2 end'];
        yield 'outer spaces trimmed' => ["  \nhello\n  ", '', 'hello'];
        yield 'nothing to clean' => ['Overloaded.', 'k', 'Overloaded.'];
    }

    #[DataProvider('messages')]
    public function testClean(string $message, string $apiKey, string $expected): void
    {
        self::assertSame($expected, SecretMasker::clean($message, $apiKey));
    }

    public function testLongMessagesAreCutWithAnEllipsis(): void
    {
        $clean = SecretMasker::clean(str_repeat('é', 400), '');

        self::assertSame(SecretMasker::MAX_LENGTH, mb_strlen($clean, 'UTF-8'));
        self::assertStringEndsWith('…', $clean);
    }

    public function testAMessageOfExactlyTheMaximumIsKept(): void
    {
        $message = str_repeat('a', SecretMasker::MAX_LENGTH);

        self::assertSame($message, SecretMasker::clean($message, ''));
    }
}
