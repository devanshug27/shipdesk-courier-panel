<?php
declare(strict_types=1);

namespace App\Couriers;

use App\Core\DB;

final class Registry
{
    /** To add a courier: create an adapter class and add it to this list. */
    public const CLASSES = [
        DelhiveryB2C::class,
        Xpressbees::class,
        DelhiveryB2B::class,
        GatiKwe::class,
        OmLogistics::class,
        Safexpress::class,
    ];

    private static array $instances = [];

    /** Adds missing couriers to the accounts table (first run, or after a new courier code is added). */
    public static function ensureAccounts(): void
    {
        $prio = 1;
        foreach (self::CLASSES as $cls) {
            $probe = new $cls(['mode' => 'mock']);
            $exists = DB::val('SELECT COUNT(1) FROM courier_accounts WHERE code = ?', [$probe->code()]);
            if ((int) $exists === 0) {
                DB::insert('courier_accounts', [
                    'code' => $probe->code(),
                    'label' => $probe->label(),
                    'kind' => $probe->kind(),
                    'max_weight' => $cls::defaultMaxWeight(),
                    'enabled' => 1,
                    'mode' => 'mock',
                    'priority' => $prio,
                    'settings_json' => json_encode($cls::defaultSettings()),
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
            }
            $prio++;
        }
    }

    public static function classFor(string $code): ?string
    {
        foreach (self::CLASSES as $cls) {
            if ((new $cls(['mode' => 'mock']))->code() === $code) {
                return $cls;
            }
        }
        return null;
    }

    public static function get(string $code): CourierInterface
    {
        if (!isset(self::$instances[$code])) {
            $row = DB::one('SELECT * FROM courier_accounts WHERE code = ?', [$code]);
            $cls = self::classFor($code);
            if (!$row || !$cls) {
                throw new CourierException("Courier '$code' is not configured in the panel.");
            }
            self::$instances[$code] = new $cls($row);
        }
        return self::$instances[$code];
    }

    /** @return BaseCourier[] enabled couriers, priority order */
    public static function enabled(): array
    {
        $out = [];
        foreach (DB::all('SELECT code FROM courier_accounts WHERE enabled = 1 ORDER BY priority ASC, id ASC') as $r) {
            try {
                $out[] = self::get($r['code']);
            } catch (CourierException) {
            }
        }
        return $out;
    }

    public static function forget(): void
    {
        self::$instances = [];
    }
}
