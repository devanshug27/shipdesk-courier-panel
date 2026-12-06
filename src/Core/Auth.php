<?php
declare(strict_types=1);

namespace App\Core;

final class Auth
{
    /** role => module => access ('rw' | 'r') */
    private const MATRIX = [
        'admin' => ['*' => 'rw'],
        'ops' => [
            'orders' => 'rw', 'shipments' => 'rw', 'ndr' => 'rw', 'tools' => 'rw',
            'setup' => 'r', 'finance' => 'r', 'reports' => 'r',
        ],
        'accounts' => [
            'orders' => 'r', 'shipments' => 'r', 'ndr' => 'r', 'tools' => 'r',
            'finance' => 'rw', 'reports' => 'rw', 'setup' => 'r',
        ],
        'viewer' => [
            'orders' => 'r', 'shipments' => 'r', 'ndr' => 'r', 'tools' => 'r',
            'finance' => 'r', 'reports' => 'r', 'setup' => 'r',
        ],
    ];

    public static function roles(): array
    {
        return ['admin' => 'Admin', 'ops' => 'Operations', 'accounts' => 'Accounts', 'viewer' => 'Viewer (read-only)'];
    }

    public static function user(): ?array
    {
        session_boot();
        $id = $_SESSION['uid'] ?? null;
        if (!$id) {
            return null;
        }
        static $cache = [];
        if (!isset($cache[$id])) {
            $cache[$id] = DB::one('SELECT id, name, email, role, active FROM users WHERE id = ?', [$id]);
        }
        $u = $cache[$id];
        return ($u && (int) $u['active'] === 1) ? $u : null;
    }

    public static function id(): ?int
    {
        $u = self::user();
        return $u ? (int) $u['id'] : null;
    }

    public static function attempt(string $email, string $password): bool
    {
        session_boot();
        $_SESSION['login_fail'] = $_SESSION['login_fail'] ?? 0;
        if ($_SESSION['login_fail'] >= 8) {
            return false;
        }
        $u = DB::one('SELECT * FROM users WHERE email = ? AND active = 1', [strtolower(trim($email))]);
        if (!$u || !password_verify($password, $u['password_hash'])) {
            $_SESSION['login_fail']++;
            usleep(300000);
            return false;
        }
        session_regenerate_id(true);
        $_SESSION['uid'] = (int) $u['id'];
        $_SESSION['login_fail'] = 0;
        DB::update('users', ['last_login_at' => now()], 'id = ?', [$u['id']]);
        return true;
    }

    public static function logout(): void
    {
        session_boot();
        $_SESSION = [];
        session_destroy();
    }

    public static function can(string $module, bool $write = false): bool
    {
        $u = self::user();
        if (!$u) {
            return false;
        }
        $m = self::MATRIX[$u['role']] ?? [];
        $level = $m['*'] ?? ($m[$module] ?? null);
        if ($level === null) {
            return false;
        }
        return $write ? $level === 'rw' : true;
    }

    public static function role(): string
    {
        return self::user()['role'] ?? '';
    }
}
