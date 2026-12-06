<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\DB;
use App\Couriers\Registry;

final class Seeder
{
    public static function createAdmin(string $name, string $email, string $password): int
    {
        $email = strtolower(trim($email));
        $row = DB::one('SELECT id FROM users WHERE email = ?', [$email]);
        if ($row) {
            DB::update('users', ['password_hash' => password_hash($password, PASSWORD_DEFAULT), 'role' => 'admin', 'active' => 1], 'id = ?', [$row['id']]);
            return (int) $row['id'];
        }
        return DB::insert('users', [
            'name' => $name, 'email' => $email, 'password_hash' => password_hash($password, PASSWORD_DEFAULT),
            'role' => 'admin', 'active' => 1, 'created_at' => now(),
        ]);
    }

    /** First run only: courier accounts. Rates / warehouses are entered by the user (or come from the demo seed). */
    public static function base(): void
    {
        Registry::ensureAccounts();
    }

    /**
     * SAMPLE data so every screen can be tried. The rates here are samples only - enter your own
     * contract rates under Setup > Rate Cards.
     */
    public static function demo(): void
    {
        self::base();
        if ((int) DB::val('SELECT COUNT(1) FROM warehouses') === 0) {
            DB::insert('warehouses', [
                'name' => 'Main Warehouse', 'contact_name' => 'Warehouse Manager', 'phone' => '9000000001',
                'address' => '1 Example Road',
                'city' => 'Ludhiana', 'state' => 'Punjab', 'pincode' => '141002', 'is_default' => 1, 'active' => 1, 'created_at' => now(),
            ]);
            DB::insert('warehouses', [
                'name' => 'Branch Warehouse', 'contact_name' => 'Branch Manager', 'phone' => '9000000002',
                'address' => '2 Sample Street',
                'city' => 'Sangrur', 'state' => 'Punjab', 'pincode' => '148021', 'is_default' => 0, 'active' => 1, 'created_at' => now(),
            ]);
        }
        $b2c = [
            'A' => [30, 25], 'B' => [38, 30], 'C' => [45, 38], 'D' => [55, 45], 'E' => [85, 70],
        ];
        $b2b = [
            'A' => [4.5, 350], 'B' => [6, 400], 'C' => [7.5, 450], 'D' => [9, 500], 'E' => [14, 700],
        ];
        foreach (Registry::CLASSES as $cls) {
            $c = new $cls(['mode' => 'mock']);
            $mult = match ($c->code()) {
                'xpressbees' => 0.95, 'gati_kwe' => 1.05, 'om_logistics' => 0.92, 'safexpress' => 1.08, default => 1.0,
            };
            foreach (['A', 'B', 'C', 'D', 'E'] as $z) {
                $has = DB::val('SELECT COUNT(1) FROM rate_cards WHERE courier_code = ? AND zone = ?', [$c->code(), $z]);
                if ((int) $has > 0) {
                    continue;
                }
                DB::insert('rate_cards', [
                    'courier_code' => $c->code(), 'zone' => $z,
                    'first_slab_g' => 500, 'first_price' => $c->kind() === 'b2c' ? round($b2c[$z][0] * $mult, 2) : 0,
                    'add_slab_g' => 500, 'add_price' => $c->kind() === 'b2c' ? round($b2c[$z][1] * $mult, 2) : 0,
                    'per_kg' => $c->kind() === 'b2b' ? round($b2b[$z][0] * $mult, 2) : 0,
                    'min_charge' => $c->kind() === 'b2b' ? round($b2b[$z][1] * $mult, 2) : 0,
                    'rto_pct' => 100,
                ]);
            }
            $acc = DB::one('SELECT * FROM courier_accounts WHERE code = ?', [$c->code()]);
            $cfg = json_decode((string) $acc['settings_json'], true) ?: [];
            if ($c->kind() === 'b2c') {
                $cfg = array_merge($cfg, ['cod_fixed' => 35, 'cod_pct' => 1.5, 'fuel_pct' => 0]);
            } else {
                $cfg = array_merge($cfg, ['handling' => 50, 'fov_pct' => 0.1, 'fuel_pct' => 0, 'oda_fee' => 300]);
            }
            DB::update('courier_accounts', ['settings_json' => json_encode($cfg)], 'id = ?', [$acc['id']]);
        }
    }
}
