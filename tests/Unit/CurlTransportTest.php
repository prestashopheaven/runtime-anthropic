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
use PrestaShopHeaven\Runtime\Anthropic\CurlTransport;

/**
 * Real HTTP posts with curl against PHP's built-in web server (Fixture/server.php echoes the request).
 */
final class CurlTransportTest extends TestCase
{
    /** @var resource|null the web server process */
    private static $server;

    /** The base URL of the web server. */
    private static string $url = '';

    public static function setUpBeforeClass(): void
    {
        $socket = stream_socket_server('tcp://127.0.0.1:0');
        self::assertIsResource($socket);
        $address = (string) stream_socket_get_name($socket, false);
        fclose($socket);
        self::$url = 'http://' . $address;
        $command = [PHP_BINARY, '-S', $address, __DIR__ . '/Fixture/server.php'];
        $log = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'runtime-anthropic-test-server.log';
        $process = proc_open($command, [1 => ['file', $log, 'a'], 2 => ['file', $log, 'a']], $pipes);
        self::assertIsResource($process);
        self::$server = $process;
        for ($i = 0; $i < 100; ++$i) {
            $connection = @fsockopen('127.0.0.1', (int) substr($address, strrpos($address, ':') + 1), $errno, $error, 0.1);
            if (is_resource($connection)) {
                fclose($connection);

                return;
            }
            usleep(50000);
        }
        self::fail('The test web server did not start.');
    }

    public static function tearDownAfterClass(): void
    {
        if (is_resource(self::$server)) {
            proc_terminate(self::$server);
            proc_close(self::$server);
        }
    }

    public function testPostsTheBodyWithTheHeadersAndReturnsTheAnswer(): void
    {
        $response = (new CurlTransport())->post(self::$url . '/v1/messages', ['x-api-key' => 'k1', 'content-type' => 'application/json'], '{"a":1}', 5);

        self::assertSame(200, $response->status);
        self::assertSame('7', $response->header('retry-after'));
        $echo = json_decode($response->body, true);
        self::assertIsArray($echo);
        self::assertSame('POST', $echo['method']);
        self::assertSame('k1', $echo['headers']['x-api-key']);
        self::assertSame('{"a":1}', $echo['body']);
    }

    public function testAnErrorStatusIsAnAnswerNotAnException(): void
    {
        $response = (new CurlTransport())->post(self::$url . '/?status=529', [], '{}', 5);

        self::assertSame(529, $response->status);
    }

    public function testWithoutCurlNothingIsSent(): void
    {
        $this->expectException(ClaudeApiException::class);
        $this->expectExceptionCode(ClaudeApiException::NETWORK);
        $this->expectExceptionMessage('curl is not available');

        (new CurlTransport(false))->post(self::$url . '/', [], '{}', 5);
    }

    public function testNoServerIsANetworkError(): void
    {
        try {
            (new CurlTransport())->post('http://127.0.0.1:1/', [], '{}', 2);
            self::fail('The post should fail.');
        } catch (ClaudeApiException $e) {
            self::assertSame(ClaudeApiException::NETWORK, $e->getCode());
            self::assertStringStartsWith('Claude could not be reached: ', $e->getMessage());
        }
    }
}
