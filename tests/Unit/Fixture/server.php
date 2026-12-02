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

/*
 * Router for PHP's built-in web server in CurlTransportTest: answers with the status of ?status= (default 200), a
 * retry-after header, and a JSON echo of the method, the request headers and the body.
 */

declare(strict_types=1);

$status = isset($_GET['status']) ? (int) $_GET['status'] : 200;
http_response_code($status);
header('Content-Type: application/json');
header('Retry-After: 7');
echo json_encode([
    'method' => $_SERVER['REQUEST_METHOD'] ?? '',
    'headers' => array_change_key_case(function_exists('getallheaders') ? getallheaders() : [], CASE_LOWER),
    'body' => file_get_contents('php://input'),
]);
