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
use PrestaShopHeaven\Runtime\Anthropic\HttpResponse;

/**
 * The raw answer: status, body and headers in any case.
 */
final class HttpResponseTest extends TestCase
{
    public function testKeepsStatusAndBody(): void
    {
        $response = new HttpResponse(201, [], '{}');

        self::assertSame(201, $response->status);
        self::assertSame('{}', $response->body);
    }

    public function testHeadersAreFoundInAnyCase(): void
    {
        $response = new HttpResponse(200, ['Retry-After' => '7'], '');

        self::assertSame('7', $response->header('retry-after'));
        self::assertSame('7', $response->header('RETRY-AFTER'));
    }

    public function testAMissingHeaderIsNull(): void
    {
        self::assertNull((new HttpResponse(200, [], ''))->header('retry-after'));
    }
}
