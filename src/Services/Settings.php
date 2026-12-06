<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\DB;

final class Settings
{
    private static ?array $cache = null;

    public const DEFAULTS = [
        'company_name' => 'Your Company',
        'gst_pct' => '18',
        'rates_include_gst' => '0',
        'auto_assign_mode' => 'cheapest',      // cheapest | priority
        'cod_remit_days' => '8',               // delivered + N days
        'sla_pickup_hours' => '24',
        'sla_transit_hours' => '72',
        'sla_ndr_hours' => '24',
        'sla_rto_days' => '10',
        'low_balance_alert' => '1000',
        'ewaybill_threshold' => '50000',
    ];

    private static function load(): array
    {
        if (self::$cache === null) {
            self::$cache = self::DEFAULTS;
            foreach (DB::all('SELECT k, v FROM settings') as $r) {
                self::$cache[$r['k']] = (string) $r['v'];
            }
        }
        return self::$cache;
    }

    public static function get(string $k, ?string $default = null): string
    {
        $all = self::load();
        return $all[$k] ?? ($default ?? '');
    }

    public static function num(string $k): float
    {
        return (float) self::get($k, '0');
    }

    public static function set(string $k, string $v): void
    {
        $exists = DB::val('SELECT COUNT(1) FROM settings WHERE k = ?', [$k]);
        if ((int) $exists > 0) {
            DB::update('settings', ['v' => $v], 'k = ?', [$k]);
        } else {
            DB::insert('settings', ['k' => $k, 'v' => $v]);
        }
        self::$cache = null;
    }

    public static function reset(): void
    {
        self::$cache = null;
    }
}
