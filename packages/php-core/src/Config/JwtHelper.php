<?php

namespace App\Config;

/**
 * Class JwtHelper
 * 
 * Provides JSON Web Token (JWT) generation and validation utilities 
 * using HS256 algorithm for CRUD write operations authorization.
 */
class JwtHelper {
    private static function getSecret(): string {
        // Read from environment variable first
        $secret = trim((string)($_ENV['JWT_SECRET'] ?? getenv('JWT_SECRET') ?: ''));
        if ($secret === '') {
            $appKey = trim((string)($_ENV['APP_KEY'] ?? getenv('APP_KEY') ?: ''));
            if ($appKey !== '') {
                $secret = $appKey;
            }
        }
        if ($secret === '') {
            $appEnv = strtolower((string)($_ENV['APP_ENV'] ?? getenv('APP_ENV') ?: 'production'));
            if ($appEnv === 'production') {
                error_log('WARNING: JWT_SECRET and APP_KEY are not configured in .env; using derived environment key.');
            }
            // Derive a server-specific secret from private runtime config so tokens never fail when .env omits JWT_SECRET
            $entropy = implode('|', [
                (string)($_ENV['DB_PASSWORD'] ?? getenv('DB_PASSWORD') ?: ''),
                (string)($_ENV['DB_DATABASE'] ?? getenv('DB_DATABASE') ?: ''),
                (string)($_ENV['DB_USERNAME'] ?? getenv('DB_USERNAME') ?: ''),
                (string)($_ENV['GOOGLE_CLIENT_SECRET'] ?? getenv('GOOGLE_CLIENT_SECRET') ?: ''),
                __DIR__,
            ]);
            $secret = hash('sha256', $entropy);
        }
        return $secret;
    }

    /**
     * Encode payload data to base64url format.
     * 
     * @param string $data
     * @return string
     */
    private static function base64UrlEncode($data) {
        return str_replace(['+', '/', '='], ['-', '_', ''], base64_encode($data));
    }

    /**
     * Decode base64url formatted string.
     * 
     * @param string $data
     * @return string
     */
    private static function base64UrlDecode($data) {
        $remainder = strlen($data) % 4;
        if ($remainder) {
            $data .= str_repeat('=', 4 - $remainder);
        }
        return base64_decode(str_replace(['-', '_'], ['+', '/'], $data));
    }

    /**
     * Create a new JWT token signed with HMAC-SHA256.
     * 
     * @param array $payload
     * @param int $expirySeconds (Default: 7 days)
     * @return string
     */
    public static function createToken(array $payload, int $expirySeconds = 604800) {
        $header = [
            'alg' => 'HS256',
            'typ' => 'JWT'
        ];
        
        $payload['iat'] = time();
        $payload['exp'] = time() + $expirySeconds;

        $base64Header = self::base64UrlEncode(json_encode($header));
        $base64Payload = self::base64UrlEncode(json_encode($payload));

        $signature = hash_hmac('sha256', $base64Header . '.' . $base64Payload, self::getSecret(), true);
        $base64Signature = self::base64UrlEncode($signature);

        return $base64Header . '.' . $base64Payload . '.' . $base64Signature;
    }

    /**
     * Validate a JWT token and return its payload if valid.
     * 
     * @param string $jwt
     * @return array|false
     */
    public static function validateToken(string $jwt) {
        $parts = explode('.', $jwt);
        if (count($parts) !== 3) {
            return false;
        }

        list($base64Header, $base64Payload, $base64Signature) = $parts;

        $header = json_decode(self::base64UrlDecode($base64Header), true);
        if (!is_array($header) || ($header['alg'] ?? '') !== 'HS256') {
            return false;
        }

        try {
            $secret = self::getSecret();
        } catch (\Throwable $e) {
            return false;
        }

        // Verify signature
        $signature = hash_hmac('sha256', $base64Header . '.' . $base64Payload, $secret, true);
        if (!hash_equals($signature, self::base64UrlDecode($base64Signature))) {
            return false;
        }

        // Verify mandatory expiration
        $payload = json_decode(self::base64UrlDecode($base64Payload), true);
        if (!is_array($payload) || !isset($payload['exp']) || !is_numeric($payload['exp']) || time() > (int)$payload['exp']) {
            return false;
        }

        return $payload;
    }
}
