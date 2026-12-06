<?php
declare(strict_types=1);

namespace App\Core;

/** AES-256-GCM encryption for courier credentials stored in the database. Key = APP_KEY from .env */
final class Crypto
{
    private static function key(): string
    {
        $k = Config::get('APP_KEY', '');
        if ($k === null || strlen($k) < 16) {
            throw new \RuntimeException('APP_KEY is not set in .env (at least 16 characters required).');
        }
        return hash('sha256', $k, true);
    }

    public static function encrypt(array $data): string
    {
        $iv = random_bytes(12);
        $tag = '';
        $cipher = openssl_encrypt(json_encode($data), 'aes-256-gcm', self::key(), OPENSSL_RAW_DATA, $iv, $tag);
        return base64_encode($iv . $tag . $cipher);
    }

    public static function decrypt(?string $blob): array
    {
        if (!$blob) {
            return [];
        }
        $raw = base64_decode($blob, true);
        if ($raw === false || strlen($raw) < 29) {
            return [];
        }
        $iv = substr($raw, 0, 12);
        $tag = substr($raw, 12, 16);
        $cipher = substr($raw, 28);
        $plain = openssl_decrypt($cipher, 'aes-256-gcm', self::key(), OPENSSL_RAW_DATA, $iv, $tag);
        return $plain === false ? [] : (json_decode($plain, true) ?: []);
    }
}
