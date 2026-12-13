<?php

declare(strict_types=1);

require __DIR__ . '/../vendor/autoload.php';

if (!defined('SICARE_APP_PATH')) {
    define('SICARE_APP_PATH', dirname(__DIR__, 2) . '/sicare');
}

$envDir = is_file(__DIR__ . '/../.env') ? dirname(__DIR__) : dirname(__DIR__, 2) . '/sicare';
if (is_file($envDir . '/.env')) {
    Dotenv\Dotenv::createImmutable($envDir)->safeLoad();
}

date_default_timezone_set($_ENV['APP_TIMEZONE'] ?? 'Asia/Jakarta');
$_SERVER['HTTP_ACCEPT'] = 'application/json';

$headers = function_exists('getallheaders') ? (getallheaders() ?: []) : [];
foreach ($_SERVER as $key => $value) {
    if (str_starts_with($key, 'HTTP_')) {
        $headers[$key] = $value;
    }
}

$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';
$path = (string)(parse_url($_SERVER['REQUEST_URI'] ?? '/health', PHP_URL_PATH) ?? '/health');
$rawBody = file_get_contents('php://input') ?: '';

$gateway = new \App\Api\ApiGateway();
$response = $gateway->dispatch($method, $path, $headers, $rawBody);

http_response_code($response['status']);
header('Content-Type: application/json; charset=utf-8');
header('X-Content-Type-Options: nosniff');
echo json_encode($response['body'], JSON_UNESCAPED_SLASHES);
