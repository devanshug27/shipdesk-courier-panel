<?php
declare(strict_types=1);

namespace App\Core;

final class Request
{
    public function __construct(
        public string $method,
        public string $path,
        public array $query,
        public array $body,
        public array $files
    ) {
    }

    public static function capture(): self
    {
        $method = strtoupper($_SERVER['REQUEST_METHOD'] ?? 'GET');
        $path = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: '/';
        $path = rawurldecode($path);
        $base = base_path();
        if ($base !== '' && str_starts_with($path, $base)) {
            $path = substr($path, strlen($base));
        }
        if (str_starts_with($path, '/public')) {
            $path = substr($path, 7);
        }
        $path = preg_replace('#^/index\.php#', '', $path);
        $path = '/' . trim($path, '/');
        return new self($method, $path, $_GET, $_POST, $_FILES);
    }

    public function get(string $k, $default = null)
    {
        return $this->query[$k] ?? $default;
    }

    public function post(string $k, $default = null)
    {
        return $this->body[$k] ?? $default;
    }

    public function input(string $k, $default = null)
    {
        return $this->body[$k] ?? $this->query[$k] ?? $default;
    }

    public function str(string $k, string $default = ''): string
    {
        $v = $this->input($k, $default);
        return is_string($v) ? trim($v) : $default;
    }

    public function num(string $k, float $default = 0.0): float
    {
        $v = $this->input($k, $default);
        return is_numeric($v) ? (float) $v : $default;
    }

    public function file(string $k): ?array
    {
        $f = $this->files[$k] ?? null;
        return ($f && ($f['error'] ?? 4) === UPLOAD_ERR_OK) ? $f : null;
    }
}
