<?php
declare(strict_types=1);

namespace App\Core;

use PDO;
use PDOStatement;

final class DB
{
    private static ?PDO $pdo = null;

    public static function setPdo(?PDO $pdo): void
    {
        self::$pdo = $pdo;
    }

    public static function pdo(): PDO
    {
        if (self::$pdo === null) {
            $driver = Config::get('DB_DRIVER', 'mysql');
            if ($driver === 'sqlite') {
                $path = Config::get('DB_PATH', ROOT . '/storage/shipdesk.sqlite');
                self::$pdo = new PDO('sqlite:' . $path);
                self::$pdo->exec('PRAGMA journal_mode = WAL');
            } else {
                $dsn = sprintf(
                    'mysql:host=%s;port=%s;dbname=%s;charset=utf8mb4',
                    Config::get('DB_HOST', 'localhost'),
                    Config::get('DB_PORT', '3306'),
                    Config::get('DB_NAME', '')
                );
                self::$pdo = new PDO($dsn, Config::get('DB_USER', ''), Config::get('DB_PASS', ''));
                self::$pdo->exec("SET time_zone = '+05:30'");
            }
            self::$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
            self::$pdo->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);
            self::$pdo->setAttribute(PDO::ATTR_EMULATE_PREPARES, false);
        }
        return self::$pdo;
    }

    public static function driver(): string
    {
        return self::pdo()->getAttribute(PDO::ATTR_DRIVER_NAME);
    }

    public static function q(string $sql, array $params = []): PDOStatement
    {
        $st = self::pdo()->prepare($sql);
        $st->execute(array_values($params));
        return $st;
    }

    public static function all(string $sql, array $params = []): array
    {
        return self::q($sql, $params)->fetchAll();
    }

    public static function one(string $sql, array $params = []): ?array
    {
        $row = self::q($sql, $params)->fetch();
        return $row === false ? null : $row;
    }

    public static function val(string $sql, array $params = [])
    {
        $row = self::q($sql, $params)->fetch(PDO::FETCH_NUM);
        return $row === false ? null : $row[0];
    }

    public static function insert(string $table, array $data): int
    {
        $cols = array_keys($data);
        $sql = sprintf(
            'INSERT INTO %s (%s) VALUES (%s)',
            $table,
            implode(',', $cols),
            implode(',', array_fill(0, count($cols), '?'))
        );
        self::q($sql, array_values($data));
        return (int) self::pdo()->lastInsertId();
    }

    public static function update(string $table, array $data, string $where, array $params = []): int
    {
        $set = implode(',', array_map(static fn($c) => "$c = ?", array_keys($data)));
        return self::q("UPDATE $table SET $set WHERE $where", array_merge(array_values($data), $params))->rowCount();
    }

    public static function tx(callable $fn)
    {
        $pdo = self::pdo();
        if ($pdo->inTransaction()) {
            return $fn();
        }
        $pdo->beginTransaction();
        try {
            $result = $fn();
            $pdo->commit();
            return $result;
        } catch (\Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $e;
        }
    }

    /** Add a column to an existing table if it is missing (idempotent). */
    public static function ensureColumn(string $table, string $col, string $ddl): void
    {
        if (self::driver() === 'mysql') {
            $has = (int) self::val('SELECT COUNT(1) FROM information_schema.columns WHERE table_schema = DATABASE() AND table_name = ? AND column_name = ?', [$table, $col]) > 0;
        } else {
            $has = false;
            foreach (self::all('PRAGMA table_info(' . $table . ')') as $c) {
                if ($c['name'] === $col) {
                    $has = true;
                }
            }
        }
        if (!$has) {
            self::pdo()->exec("ALTER TABLE $table ADD COLUMN $col $ddl");
        }
    }

    /** Small column additions for databases created before they existed (runs from migrate()). */
    public static function upgrade(): void
    {
        self::ensureColumn('orders', 'to_pay', 'INTEGER NOT NULL DEFAULT 0');
        // old "To-Pay" payment mode -> To-Pay flag + prepaid
        self::q("UPDATE orders SET to_pay = 1, payment_mode = 'prepaid' WHERE payment_mode = 'topay'");
    }

    /** Web boot hook: run migrate() once per schema version (marker file), never break the request. */
    public static function autoUpgrade(): void
    {
        $marker = ROOT . '/storage/cache/schema_' . md5_file(ROOT . '/database/schema.sql') . '_' . md5_file(__FILE__);
        if (is_file($marker)) {
            return;
        }
        try {
            self::migrate();
            if (!is_dir(dirname($marker))) {
                @mkdir(dirname($marker), 0775, true);
            }
            @file_put_contents($marker, date('c'));
        } catch (\Throwable $e) {
            error_log('autoUpgrade failed: ' . $e->getMessage());
        }
    }

    /** Runs database/schema.sql for the active driver. */
    public static function migrate(): void
    {
        $sql = file_get_contents(ROOT . '/database/schema.sql');
        $mysql = self::driver() === 'mysql';
        $sql = str_replace(
            ['{PK}', '{ENGINE}'],
            [
                $mysql ? 'INTEGER NOT NULL AUTO_INCREMENT PRIMARY KEY' : 'INTEGER PRIMARY KEY AUTOINCREMENT',
                $mysql ? 'ENGINE=InnoDB DEFAULT CHARSET=utf8mb4' : '',
            ],
            $sql
        );
        $sql = preg_replace('/^--.*$/m', '', $sql);
        foreach (preg_split('/;\s*\n/', $sql) as $stmt) {
            $stmt = trim($stmt);
            if ($stmt === '') {
                continue;
            }
            if ($mysql && preg_match('/^CREATE (UNIQUE )?INDEX IF NOT EXISTS (\S+) ON (\S+)/i', $stmt, $m)) {
                $exists = self::val(
                    'SELECT COUNT(1) FROM information_schema.statistics WHERE table_schema = DATABASE() AND table_name = ? AND index_name = ?',
                    [$m[3], $m[2]]
                );
                if ((int) $exists > 0) {
                    continue;
                }
                $stmt = str_replace('IF NOT EXISTS ', '', $stmt);
            }
            self::pdo()->exec($stmt);
        }
        self::upgrade();
    }
}
