<?php
declare(strict_types=1);

/**
 * Command line setup.
 *   php bin/setup.php                      -> tables + couriers
 *   php bin/setup.php admin@example.com    -> + admin user (random password printed once)
 *   php bin/setup.php admin@example.com 'MyPass#123' --demo   -> + sample warehouses/rates
 */
require dirname(__DIR__) . '/bootstrap.php';

use App\Core\DB;
use App\Services\Seeder;

if (PHP_SAPI !== 'cli') {
    exit('CLI only');
}
$args = array_values(array_filter(array_slice($argv, 1), static fn($a) => !str_starts_with($a, '--')));
$demo = in_array('--demo', $argv, true);

DB::migrate();
echo "Tables ready.\n";
Seeder::base();
echo "Couriers registered.\n";
if ($demo) {
    Seeder::demo();
    echo "Demo warehouses + SAMPLE rate cards added (replace with your real rates).\n";
}
if (!empty($args[0])) {
    $pass = $args[1] ?? rtrim(strtr(base64_encode(random_bytes(12)), '+/', 'Ab'), '=');
    Seeder::createAdmin('Admin', $args[0], $pass);
    echo "Admin: {$args[0]}\n";
    if (empty($args[1])) {
        echo "Password (shown only now, please save it): $pass\n";
    }
}
