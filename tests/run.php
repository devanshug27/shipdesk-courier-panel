<?php
declare(strict_types=1);

/** Run: php tests/run.php   (uses an in-memory SQLite database, never touches your real data) */
require dirname(__DIR__) . '/bootstrap.php';

use App\Core\Config;
use App\Core\Crypto;
use App\Core\DB;
use App\Services\BookingService;
use App\Services\InsufficientBalance;
use App\Services\NdrService;
use App\Services\OrderService;
use App\Services\RateService;
use App\Services\Seeder;
use App\Services\Settings;
use App\Services\SlaService;
use App\Services\TrackingService;
use App\Services\Wallet;
use App\Services\ZohoInventory;
use App\Services\Zones;

Config::set('DB_DRIVER', 'sqlite');
Config::set('APP_KEY', 'test-key-test-key-test-key-1234');
DB::setPdo(null);
$pdo = new PDO('sqlite::memory:');
$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$pdo->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);
DB::setPdo($pdo);

$pass = 0;
$fail = 0;
function check(string $name, bool $ok, string $extra = ''): void
{
    global $pass, $fail;
    if ($ok) {
        $pass++;
        echo "  ok   $name\n";
    } else {
        $fail++;
        echo "  FAIL $name $extra\n";
    }
}
function throws(callable $fn, string $class = \Throwable::class): bool
{
    try {
        $fn();
    } catch (\Throwable $e) {
        return $e instanceof $class;
    }
    return false;
}

echo "Schema + seed\n";
DB::migrate();
DB::migrate(); // idempotent
Seeder::demo();
check('6 courier accounts', (int) DB::val('SELECT COUNT(1) FROM courier_accounts') === 6);
check('rate cards seeded', (int) DB::val('SELECT COUNT(1) FROM rate_cards') === 30);

echo "Crypto\n";
$blob = Crypto::encrypt(['api_token' => 'secret123']);
check('encrypt/decrypt roundtrip', Crypto::decrypt($blob)['api_token'] === 'secret123');
check('blob does not contain plaintext', !str_contains($blob, 'secret123'));
check('garbage decrypts to []', Crypto::decrypt('abcd') === []);

echo "Zones\n";
check('Ludhiana->Ludhiana-ish (same 3 digits) = A', Zones::zone('141002', '141001') === 'A');
check('Punjab->Punjab = B', Zones::zone('141002', '148021') === 'B');
check('Delhi->Mumbai metro = C', Zones::zone('110001', '400001') === 'C');
check('Ludhiana->Kerala = D', Zones::zone('141002', '695001') === 'D');
check('Ludhiana->Srinagar = E', Zones::zone('141002', '190001') === 'E');

echo "Wallet\n";
check('starts at 0', Wallet::balance() === 0.0);
Wallet::credit(10000, 'test recharge');
check('credit', Wallet::balance() === 10000.0);
check('overdraw blocked', throws(fn() => Wallet::debit(20000, 'x'), InsufficientBalance::class));
check('balance unchanged after failed debit', Wallet::balance() === 10000.0);
check('zero amount rejected', throws(fn() => Wallet::credit(0, 'x'), InvalidArgumentException::class));

echo "Rates\n";
$boxB2C = [['qty' => 1, 'length' => 30, 'width' => 20, 'height' => 10, 'weight' => 1.2]];
$w = RateService::weights($boxB2C, 5000, 'b2c');
check('B2C dead 1.2 / vol 1.2 / charge 1.2', $w['dead'] === 1.2 && $w['volumetric'] === 1.2 && $w['chargeable'] === 1.2);
$w2 = RateService::weights([['qty' => 2, 'length' => 50, 'width' => 40, 'height' => 30, 'weight' => 2]], 5000, 'b2c');
check('volumetric beats dead', $w2['volumetric'] === 24.0 && $w2['chargeable'] === 24.0);
check('B2C minimum 0.5kg', RateService::weights([['qty' => 1, 'length' => 1, 'width' => 1, 'height' => 1, 'weight' => 0.1]], 5000, 'b2c')['chargeable'] === 0.5);

$in = ['type' => 'b2c', 'payment_mode' => 'cod', 'cod_amount' => 2000, 'invoice_value' => 2000,
    'from_pin' => '141002', 'to_pin' => '148021', 'to_state' => 'Punjab', 'boxes' => $boxB2C];
$res = RateService::options($in);
$codes = array_column($res['options'], 'code');
check('COD single box: parcel couriers offered', in_array('xpressbees', $codes, true) && in_array('delhivery_b2c', $codes, true), implode(',', $codes));
$pre1 = RateService::options(['payment_mode' => 'prepaid', 'cod_amount' => 0, 'invoice_value' => 2000, 'from_pin' => '141002', 'to_pin' => '148021', 'to_state' => 'Punjab', 'boxes' => $boxB2C]);
check('single box prepaid: parcel AND freight couriers both offered', count($pre1['options']) === 6, (string) count($pre1['options']));
$topay1 = RateService::options(['payment_mode' => 'prepaid', 'to_pay' => true, 'cod_amount' => 0, 'invoice_value' => 2000, 'from_pin' => '141002', 'to_pin' => '148021', 'to_state' => 'Punjab', 'boxes' => $boxB2C]);
check('to-pay flag hides no courier', count($topay1['options']) === 6, (string) count($topay1['options']));
check('to-pay pending marked only on Delhivery B2B + Om', array_column(array_filter($topay1['options'], fn($o) => $o['topay_pending']), 'code') === array_column(array_filter($topay1['options'], fn($o) => in_array($o['code'], ['delhivery_b2b', 'om_logistics'], true)), 'code') && count(array_filter($topay1['options'], fn($o) => $o['topay_pending'])) === 2);
$topayCod = RateService::options(['payment_mode' => 'cod', 'to_pay' => true, 'cod_amount' => 2000, 'invoice_value' => 2000, 'from_pin' => '141002', 'to_pin' => '148021', 'to_state' => 'Punjab', 'boxes' => $boxB2C]);
check('to-pay works with COD too', count($topayCod['options']) === 6);
check('cheapest is recommended + first', $res['options'][0]['recommended'] === true);
$dl = array_values(array_filter($res['options'], fn($o) => $o['code'] === 'delhivery_b2c'))[0]['quote'];
// zone B: 38 first 500g + 2 more slabs(1200g -> ceil(700/500)=2) * 30 = 98; cod max(35, 2000*1.5%=30)=35; gst 18% of 133
check('Delhivery B2C freight = 98', $dl['freight'] === 98.0, (string) $dl['freight']);
check('COD charge = 35', $dl['cod'] === 35.0, (string) $dl['cod']);
check('GST 18% added', abs($dl['gst'] - 23.94) < 0.01 && abs($dl['total'] - 156.94) < 0.01, json_encode($dl));

$heavy = $in;
$heavy['boxes'] = [['qty' => 1, 'length' => 60, 'width' => 40, 'height' => 40, 'weight' => 35]];
$r2 = RateService::options($heavy);
check('Xpressbees excluded above 30kg', !in_array('xpressbees', array_column($r2['options'], 'code'), true));
$limitReason = implode(' ', array_column($r2['rejected'], 'reason'));
check('reason mentions weight limit', str_contains($limitReason, 'Weight limit'));

$b2b = ['type' => 'b2b', 'payment_mode' => 'prepaid', 'cod_amount' => 0, 'invoice_value' => 80000,
    'from_pin' => '141002', 'to_pin' => '400001', 'to_state' => 'Maharashtra',
    'boxes' => [['qty' => 4, 'length' => 60, 'width' => 50, 'height' => 40, 'weight' => 40]]];
$r3 = RateService::options($b2b);
$fr = array_values(array_filter($r3['options'], fn($o) => !$o['per_box']));
check('multi-box: 4 freight couriers on total weight + Delhivery B2C per box', count($fr) === 4 && count($r3['options']) === 5, (string) count($r3['options']));
check('Xpressbees rejected for multi-box', str_contains(implode(' ', array_map(fn($x) => $x['code'] . ':' . $x['reason'], $r3['rejected'])), 'xpressbees:Single-box'));
check('freight couriers use per-kg on total (chargeable 160)', $fr[0]['quote']['chargeable_weight'] === 160.0, (string) $fr[0]['quote']['chargeable_weight']);

// per-box freight: two different boxes = sum of each box quoted on its own
$bx1 = ['qty' => 1, 'length' => 30, 'width' => 20, 'height' => 10, 'weight' => 1.2];
$bx2 = ['qty' => 1, 'length' => 40, 'width' => 40, 'height' => 40, 'weight' => 3];
$base = ['payment_mode' => 'prepaid', 'cod_amount' => 0, 'invoice_value' => 2000, 'from_pin' => '141002', 'to_pin' => '148021', 'to_state' => 'Punjab'];
$pick = fn($r) => array_values(array_filter($r['options'], fn($o) => $o['code'] === 'delhivery_b2c'))[0];
$q1 = $pick(RateService::options($base + ['boxes' => [$bx1]]))['quote'];
$q2 = $pick(RateService::options($base + ['boxes' => [$bx2]]))['quote'];
$qm = $pick(RateService::options($base + ['boxes' => [$bx1, $bx2]]));
check('multi-box parcel freight = sum of per-box freight', abs($qm['quote']['freight'] - ($q1['freight'] + $q2['freight'])) < 0.01, $qm['quote']['freight'] . ' vs ' . ($q1['freight'] + $q2['freight']));
check('multi-box total = sum of per-box totals', abs($qm['quote']['total'] - ($q1['total'] + $q2['total'])) < 0.02);
check('multi-box charged weight = sum of per-box chargeable', abs($qm['quote']['chargeable_weight'] - (1.2 + 12.8)) < 0.001, (string) $qm['quote']['chargeable_weight']);
$qq2 = $pick(RateService::options($base + ['boxes' => [$bx1 + [], ['qty' => 2] + $bx1]]));
$q3 = $pick(RateService::options($base + ['boxes' => [['qty' => 3] + $bx1]]))['quote'];
check('qty rows equal repeated boxes', abs($qq2['quote']['total'] - $q3['total']) < 0.01);
$cod2 = $pick(RateService::options(['payment_mode' => 'cod', 'cod_amount' => 2000] + $base + ['boxes' => [$bx1, $bx1]]))['quote'];
$cod1 = $pick(RateService::options(['payment_mode' => 'cod', 'cod_amount' => 2000] + $base + ['boxes' => [$bx1]]))['quote'];
check('COD fee charged once for multi-box', abs($cod2['cod'] - $cod1['cod']) < 0.01, $cod2['cod'] . ' vs ' . $cod1['cod']);

echo "Rules\n";
DB::insert('courier_rules', ['name' => 'COD B2C -> Xpressbees', 'priority' => 1, 'cond_payment' => 'cod', 'cond_type' => 'b2c',
    'action' => 'prefer', 'courier_code' => 'delhivery_b2c', 'enabled' => 1, 'created_at' => now()]);
$r4 = RateService::options($in);
check('prefer rule puts Delhivery first', $r4['options'][0]['code'] === 'delhivery_b2c' && $r4['options'][0]['preferred']);
DB::insert('courier_rules', ['name' => 'exclude xb', 'priority' => 2, 'cond_payment' => 'cod',
    'action' => 'exclude', 'courier_code' => 'xpressbees', 'enabled' => 1, 'created_at' => now()]);
$r5 = RateService::options($in);
check('exclude rule removes Xpressbees', !in_array('xpressbees', array_column($r5['options'], 'code'), true) && in_array('delhivery_b2c', array_column($r5['options'], 'code'), true));
DB::q('DELETE FROM courier_rules');
DB::insert('courier_rules', ['name' => 'force', 'priority' => 1, 'action' => 'force', 'courier_code' => 'xpressbees', 'enabled' => 1, 'created_at' => now()]);
check('force rule leaves only that courier', array_column(RateService::options($in)['options'], 'code') === ['xpressbees']);
DB::q('DELETE FROM courier_rules');

echo "Serviceability + blocks\n";
DB::insert('pincode_blocks', ['pincode' => '148021', 'courier_code' => 'xpressbees', 'created_at' => now()]);
$blk = array_column(RateService::options($in)['options'], 'code');
check('blocked pincode excludes only that courier', !in_array('xpressbees', $blk, true) && in_array('delhivery_b2c', $blk, true) && count($blk) === 5, implode(',', $blk));
DB::q('DELETE FROM pincode_blocks');
DB::insert('serviceability', ['courier_code' => 'delhivery_b2c', 'pincode' => '148021', 'cod' => 0, 'prepaid' => 1, 'oda' => 0]);
check('COD not serviceable excludes courier', !in_array('delhivery_b2c', array_column(RateService::options($in)['options'], 'code'), true));
$pre = $in;
$pre['payment_mode'] = 'prepaid';
check('same pincode works for prepaid', in_array('delhivery_b2c', array_column(RateService::options($pre)['options'], 'code'), true));
DB::q('DELETE FROM serviceability');

echo "Booking\n";
function makeOrder(array $o = []): int
{
    $id = DB::insert('orders', array_merge([
        'order_no' => 'T' . random_int(100000, 999999), 'type' => 'b2c', 'payment_mode' => 'cod', 'cod_amount' => 2000,
        'invoice_value' => 2000, 'warehouse_id' => 1, 'consignee_name' => 'Test Buyer', 'phone' => '9999999999',
        'address' => 'Test address', 'city' => 'Sangrur', 'state' => 'Punjab', 'pincode' => '148021',
        'dead_weight' => 1.2, 'status' => 'new', 'created_at' => now(), 'updated_at' => now(),
    ], $o));
    DB::insert('order_boxes', ['order_id' => $id, 'qty' => 1, 'length' => 30, 'width' => 20, 'height' => 10, 'weight' => 1.2]);
    DB::insert('order_items', ['order_id' => $id, 'name' => 'Item', 'qty' => 1, 'price' => 2000]);
    return $id;
}
$o1 = makeOrder();
$before = Wallet::balance();
$sid = BookingService::book($o1, null);
$s = DB::one('SELECT * FROM shipments WHERE id = ?', [$sid]);
check('shipment created with AWB', $s && strlen($s['awb']) > 6);
check('cheapest courier auto-chosen (xpressbees)', $s['courier_code'] === 'xpressbees', $s['courier_code']);
check('wallet debited by total', abs($before - Wallet::balance() - (float) $s['total_charge']) < 0.01);
check('order marked booked', DB::val('SELECT status FROM orders WHERE id = ?', [$o1]) === 'booked');
check('COD remittance row created', (int) DB::val('SELECT COUNT(1) FROM cod_remittances WHERE shipment_id = ?', [$sid]) === 1);
check('cannot book twice', throws(fn() => BookingService::book($o1, null), RuntimeException::class));

echo "Cancel\n";
$balBeforeCancel = Wallet::balance();
BookingService::cancel($sid);
check('wallet refunded', abs(Wallet::balance() - $balBeforeCancel - (float) $s['total_charge']) < 0.01);
check('order back to new', DB::val('SELECT status FROM orders WHERE id = ?', [$o1]) === 'new');
check('COD remittance voided', DB::val('SELECT status FROM cod_remittances WHERE shipment_id = ?', [$sid]) === 'void');
$sid = BookingService::book($o1, 'delhivery_b2c');
check('rebook with specific courier', DB::val('SELECT courier_code FROM shipments WHERE id = ?', [$sid]) === 'delhivery_b2c');

echo "Insufficient balance\n";
$o2 = makeOrder();
DB::insert('wallet_txns', ['type' => 'debit', 'amount' => Wallet::balance(), 'balance_after' => 0, 'remark' => 'drain', 'created_at' => now()]);
check('booking blocked on empty wallet', throws(fn() => BookingService::book($o2, null), InsufficientBalance::class));
check('no shipment created for failed booking', (int) DB::val('SELECT COUNT(1) FROM shipments WHERE order_id = ?', [$o2]) === 0);
Wallet::credit(20000, 'topup');

echo "Live-mode safety\n";
DB::update('courier_accounts', ['mode' => 'live'], 'code = ?', ['delhivery_b2c']);
\App\Couriers\Registry::forget();
$o3 = makeOrder();
check('live courier without API wired fails cleanly', throws(fn() => BookingService::book($o3, 'delhivery_b2c'), \App\Couriers\CourierException::class));
check('no wallet debit / shipment on live failure', (int) DB::val('SELECT COUNT(1) FROM shipments WHERE order_id = ?', [$o3]) === 0 && DB::val('SELECT status FROM orders WHERE id = ?', [$o3]) === 'new');
DB::update('courier_accounts', ['mode' => 'mock'], 'code = ?', ['delhivery_b2c']);
\App\Couriers\Registry::forget();

echo "Delhivery B2C adapter (fake HTTP transport, docs-based)\n";
{
    $calls = [];
    \App\Couriers\BaseCourier::$transport = function (string $m, string $u, array $h, ?string $b) use (&$calls, &$respond) {
        $calls[] = compact('m', 'u', 'h', 'b');
        return $respond($m, $u, $b);
    };
    DB::update('courier_accounts', ['mode' => 'live', 'credentials_enc' => Crypto::encrypt(['api_token' => 'TESTTOKEN123', 'environment' => 'staging', 'client_name' => 'X'])], 'code = ?', ['delhivery_b2c']);
    DB::update('warehouses', ['courier_alias' => 'Main_WH'], 'id = ?', [1]);
    \App\Couriers\Registry::forget();

    $respond = fn($m, $u, $b) => [200, json_encode(['success' => true, 'packages' => [['status' => 'Success', 'waybill' => '7035000000011', 'remarks' => []]]])];
    $od = makeOrder(['consignee_name' => 'Ram & Sons #1', 'address' => 'Plot 5; Main %Rd']);
    $sidD = BookingService::book($od, 'delhivery_b2c');
    $sD = DB::one('SELECT * FROM shipments WHERE id = ?', [$sidD]);
    check('delhivery: AWB from response saved', $sD['awb'] === '7035000000011', (string) $sD['awb']);
    $c = array_values(array_filter($calls, fn($x) => str_contains($x['u'], 'create.json')))[0];
    check('delhivery: staging create.json URL', $c['u'] === 'https://staging-express.delhivery.com/api/cmu/create.json', $c['u']);
    check('delhivery: Token auth header', in_array('Authorization: Token TESTTOKEN123', $c['h'], true));
    parse_str($c['b'], $form);
    $data = json_decode($form['data'] ?? '', true);
    check('delhivery: form-encoded format=json&data', ($form['format'] ?? '') === 'json' && is_array($data));
    $ship = $data['shipments'][0] ?? [];
    check('delhivery: pickup_location = courier alias', ($data['pickup_location']['name'] ?? '') === 'Main_WH');
    check('delhivery: COD payment + amount', $ship['payment_mode'] === 'COD' && (float) $ship['cod_amount'] === 2000.0);
    check('delhivery: weight in grams', $ship['weight'] === '1200', (string) $ship['weight']);
    check('delhivery: forbidden chars removed', !preg_match('/[&#%;\\\\]/', $ship['name'] . $ship['add']), $ship['name'] . '|' . $ship['add']);

    $balX = Wallet::balance();
    $respond = fn($m, $u, $b) => [200, json_encode(['success' => false, 'rmk' => 'Pickup location not found', 'packages' => []])];
    $of = makeOrder();
    check('delhivery: API failure -> CourierException', throws(fn() => BookingService::book($of, 'delhivery_b2c'), \App\Couriers\CourierException::class));
    check('delhivery: failure leaves no shipment / debit', (int) DB::val('SELECT COUNT(1) FROM shipments WHERE order_id = ?', [$of]) === 0 && abs($balX - Wallet::balance()) < 0.01);

    $om = makeOrder();
    DB::insert('order_boxes', ['order_id' => $om, 'qty' => 1, 'length' => 10, 'width' => 10, 'height' => 10, 'weight' => 1]);
    check('delhivery: multi-box quote-only, booking refused clearly', throws(fn() => BookingService::book($om, 'delhivery_b2c'), \RuntimeException::class) && (int) DB::val('SELECT COUNT(1) FROM shipments WHERE order_id = ?', [$om]) === 0);
    $omOpt = array_values(array_filter(\App\Services\RateService::optionsForOrder(DB::one('SELECT * FROM orders WHERE id = ?', [$om]), DB::all('SELECT * FROM order_boxes WHERE order_id = ?', [$om]))['options'], fn($o) => $o['code'] === 'delhivery_b2c'));
    check('delhivery: multi-box option flagged not bookable', $omOpt && $omOpt[0]['bookable'] === false && $omOpt[0]['recommended'] === false);
    $ot = makeOrder(['to_pay' => 1, 'cod_amount' => 0, 'payment_mode' => 'prepaid']);
    $otOpt = \App\Services\RateService::optionsForOrder(DB::one('SELECT * FROM orders WHERE id = ?', [$ot]), DB::all('SELECT * FROM order_boxes WHERE order_id = ?', [$ot]));
    check('delhivery: to-pay order still offered Delhivery B2C', in_array('delhivery_b2c', array_column($otOpt['options'], 'code'), true));

    $respond = fn($m, $u, $b) => [200, json_encode(['ShipmentData' => [['Shipment' => [
        'AWB' => '7035000000011',
        'Status' => ['Status' => 'Delivered', 'StatusType' => 'DL', 'StatusDateTime' => '2026-11-25T14:00:00', 'StatusLocation' => 'Sangrur', 'Instructions' => 'Delivered to consignee'],
        'Scans' => [
            ['ScanDetail' => ['Scan' => 'Manifested', 'ScanType' => 'UD', 'ScanDateTime' => '2026-11-21T10:00:00', 'ScannedLocation' => 'Ludhiana', 'Instructions' => 'Manifest uploaded']],
            ['ScanDetail' => ['Scan' => 'In Transit', 'ScanType' => 'UD', 'ScanDateTime' => '2026-11-22T09:00:00', 'ScannedLocation' => 'Ludhiana', 'Instructions' => 'Shipment picked up']],
            ['ScanDetail' => ['Scan' => 'In Transit', 'ScanType' => 'UD', 'ScanDateTime' => '2026-11-23T09:00:00', 'ScannedLocation' => 'Delhi', 'Instructions' => 'Reached hub']],
            ['ScanDetail' => ['Scan' => 'Dispatched', 'ScanType' => 'UD', 'ScanDateTime' => '2026-11-24T08:00:00', 'ScannedLocation' => 'Sangrur', 'Instructions' => 'Out for delivery']],
            ['ScanDetail' => ['Scan' => 'Pending', 'ScanType' => 'UD', 'ScanDateTime' => '2026-11-24T18:00:00', 'ScannedLocation' => 'Sangrur', 'Instructions' => 'Consignee unavailable', 'StatusCode' => 'EOD-74']],
            ['ScanDetail' => ['Scan' => 'Dispatched', 'ScanType' => 'UD', 'ScanDateTime' => '2026-11-25T08:00:00', 'ScannedLocation' => 'Sangrur', 'Instructions' => 'Out for delivery']],
        ],
    ]]]])];
    $ev = \App\Couriers\Registry::get('delhivery_b2c')->track($sD);
    $seq = array_column($ev, 'status');
    check('delhivery: tracking mapped to normalised sequence', $seq === ['booked', 'picked_up', 'in_transit', 'out_for_delivery', 'undelivered', 'out_for_delivery', 'delivered'], implode(',', $seq));
    check('delhivery: event time normalised', $ev[0]['time'] === '2026-11-21 10:00:00');

    $rs = false;
    $rtoSeq = [];
    $p = false;
    foreach ([['RT', 'In Transit'], ['RT', 'Pending'], ['DL', 'RTO']] as [$t, $sc]) {
        $rtoSeq[] = \App\Couriers\DelhiveryB2C::mapStatus($t, $sc, '', '', $rs, $p);
    }
    check('delhivery: RTO mapping', $rtoSeq === ['rto_initiated', 'rto_in_transit', 'rto_delivered'], implode(',', $rtoSeq));

    $respond = fn($m, $u, $b) => [200, json_encode(['status' => true])];
    check('delhivery: cancel ok', \App\Couriers\Registry::get('delhivery_b2c')->cancel($sD) === true);
    check('delhivery: cancel body', str_contains((string) end($calls)['b'], '"cancellation":"true"') && str_ends_with(end($calls)['u'], '/api/p/edit'));
    $respond = fn($m, $u, $b) => [200, json_encode(['status' => true, 'upl' => 'abc'])];
    check('delhivery: reattempt payload', \App\Couriers\Registry::get('delhivery_b2c')->ndrAction($sD, [], 'reattempt', []) === true && str_contains((string) end($calls)['b'], 'RE-ATTEMPT'));
    check('delhivery: RTO via API refused clearly', throws(fn() => \App\Couriers\Registry::get('delhivery_b2c')->ndrAction($sD, [], 'rto', []), \App\Couriers\CourierException::class));


    // rate via API (no manual rate card)
    $savedRates = DB::all('SELECT * FROM rate_cards WHERE courier_code = ?', ['delhivery_b2c']);
    DB::q('DELETE FROM rate_cards WHERE courier_code = ?', ['delhivery_b2c']);
    $respond = fn($m, $u, $b) => str_contains($u, 'expected_tat') ? [200, json_encode(['success' => true, 'data' => ['tat' => 2]])] : [200, json_encode([['gross_amount' => 60.0, 'total_amount' => 70.8, 'charge_DL' => 45.0, 'charge_COD' => 10.0, 'charge_FS' => 5.0, 'tax_data' => ['IGST' => 10.8]]])];
    $qq = \App\Services\RateService::options(['type' => 'b2c', 'payment_mode' => 'cod', 'cod_amount' => 1500, 'invoice_value' => 1500, 'from_pin' => '141002', 'to_pin' => '148021', 'to_state' => 'Punjab', 'boxes' => [['qty' => 1, 'length' => 10, 'width' => 10, 'height' => 10, 'weight' => 1]]]);
    $dq = null;
    foreach ($qq['options'] as $op) {
        if ($op['code'] === 'delhivery_b2c') {
            $dq = $op['quote'];
        }
    }
    check('delhivery: rate comes from API without rate card', $dq && abs($dq['total'] - 70.8) < 0.01 && abs($dq['freight'] - 45) < 0.01 && abs($dq['gst'] - 10.8) < 0.01, json_encode($dq));
    $kc = array_values(array_filter($calls, fn($x) => str_contains($x['u'], 'kinko') && str_contains($x['u'], 'pt=COD')));
    check('delhivery: TAT from API', $dq && (int) $dq['tat_days'] === 2, json_encode($dq['tat_days'] ?? null));
    check('delhivery: kinko URL params', $kc && str_contains(end($kc)['u'], 'o_pin=141002') && str_contains(end($kc)['u'], 'd_pin=148021') && str_contains(end($kc)['u'], 'pt=COD'), $kc ? end($kc)['u'] : 'none');

    foreach ($savedRates as $sr) {
        unset($sr['id']);
        DB::insert('rate_cards', $sr);
    }
    \App\Couriers\BaseCourier::$transport = null;
    DB::update('courier_accounts', ['mode' => 'mock', 'credentials_enc' => null], 'code = ?', ['delhivery_b2c']);
    \App\Couriers\Registry::forget();
}

echo "Order edit\n";
{
    $eo = makeOrder(['order_no' => 'EDIT-1']);
    [$errs, $cl] = OrderService::validate([
        'type' => 'b2c', 'payment_mode' => 'prepaid', 'warehouse_id' => 1, 'order_no' => 'EDIT-1', 'consignee_name' => 'Naya Naam', 'phone' => '9876543210',
        'address' => 'New address line 1', 'pincode' => '141002', 'city' => 'Ludhiana', 'state' => 'Punjab', 'invoice_value' => 500,
        'boxes' => [['qty' => 2, 'length' => 10, 'width' => 10, 'height' => 10, 'weight' => 0.75]],
        'items' => [['name' => 'A', 'qty' => 1, 'price' => 300], ['name' => 'B', 'qty' => 1, 'price' => 200]],
    ], $eo);
    check('edit: own order_no is not a duplicate', !$errs, implode('|', $errs));
    OrderService::update($eo, $cl);
    $row = DB::one('SELECT * FROM orders WHERE id = ?', [$eo]);
    check('edit: fields updated', $row['consignee_name'] === 'Naya Naam' && $row['pincode'] === '141002' && $row['payment_mode'] === 'prepaid' && (float) $row['cod_amount'] === 0.0);
    check('edit: dead weight recomputed', abs((float) $row['dead_weight'] - 1.5) < 0.001);
    check('edit: boxes/items replaced', (int) DB::val('SELECT COUNT(1) FROM order_boxes WHERE order_id = ?', [$eo]) === 1 && (int) DB::val('SELECT COUNT(1) FROM order_items WHERE order_id = ?', [$eo]) === 2);
    $other = makeOrder(['order_no' => 'EDIT-2']);
    [$errs2] = OrderService::validate(['order_no' => 'EDIT-2', 'type' => 'b2c'], $eo);
    check('edit: another order\'s order_no still rejected', (bool) array_filter($errs2, fn($e) => str_contains($e, 'already exists')));
    DB::update('orders', ['status' => 'booked'], 'id = ?', [$eo]);
    check('edit: booked order cannot be edited', throws(fn() => OrderService::update($eo, $cl), \RuntimeException::class));
}

echo "Zoho Inventory lookup (fake transport)\n";
{
    $zc = [];
    $zr = null;
    ZohoInventory::$transport = function (string $m, string $u, array $h, ?string $b) use (&$zc, &$zr) {
        $zc[] = compact('m', 'u', 'h', 'b');
        return $zr($m, $u, $b);
    };
    check('zoho: not configured initially', !ZohoInventory::isConfigured());
    $zr = fn($m, $u, $b) => [200, json_encode(['access_token' => 'AT1', 'refresh_token' => 'RT1', 'expires_in' => 3600])];
    $cfg = ZohoInventory::exchangeGrantCode(['dc' => 'in', 'client_id' => 'cid', 'client_secret' => 'sec'], 'GRANT');
    check('zoho: grant code exchanged to refresh token', ($cfg['refresh_token'] ?? '') === 'RT1' && str_contains($zc[0]['u'], 'accounts.zoho.in/oauth/v2/token') && str_contains((string) $zc[0]['b'], 'grant_type=authorization_code'));
    $cfg['organization_id'] = '999';
    ZohoInventory::saveConfig($cfg);
    check('zoho: configured after save (stored encrypted)', ZohoInventory::isConfigured() && !str_contains(Settings::get(ZohoInventory::SETTING), 'RT1'));

    $zr = function ($m, $u, $b) {
        if (str_contains($u, '/oauth/v2/token')) {
            return [200, json_encode(['access_token' => 'AT2', 'expires_in' => 3600])];
        }
        if (str_contains($u, '/inventory/v1/invoices?') && str_contains($u, 'invoice_number=INV-0001')) {
            return [200, json_encode(['code' => 0, 'invoices' => [['invoice_id' => '55', 'invoice_number' => 'INV-0001', 'customer_id' => 'c9']]])];
        }
        if (str_contains($u, '/inventory/v1/invoices/55')) {
            return [200, json_encode(['code' => 0, 'invoice' => [
                'customer_id' => 'c9', 'customer_name' => 'Shree Agro Traders', 'total' => 2360,
                'shipping_address' => ['attention' => 'Ramesh Kumar', 'address' => 'Main Bazaar', 'street2' => 'Near Bus Stand', 'city' => 'Sangrur', 'state' => 'Punjab', 'zip' => '148001', 'phone' => ''],
                'contact_persons_associated' => [['mobile' => '+91 98765 43210', 'email' => 'r@x.com']],
                'line_items' => [['name' => 'Power Weeder', 'sku' => 'PW1', 'hsn_or_sac' => '8432', 'quantity' => 1, 'rate' => 2000], ['name' => 'Spare Blade', 'quantity' => 2, 'rate' => 180]],
            ]])];
        }
        return [200, json_encode(['code' => 0, 'salesorders' => [], 'deliverychallans' => [], 'creditnotes' => [], 'invoices' => []])];
    };
    $zc = [];
    $d = ZohoInventory::lookup('INV-0001');
    check('zoho: invoice found by number', $d && $d['source'] === 'Invoice' && $d['consignee_name'] === 'Ramesh Kumar');
    check('zoho: address/city/state/pin mapped', $d['address'] === 'Main Bazaar, Near Bus Stand' && $d['city'] === 'Sangrur' && $d['state'] === 'Punjab' && $d['pincode'] === '148001');
    check('zoho: phone from contact person normalised', $d['phone'] === '9876543210' && $d['email'] === 'r@x.com');
    check('zoho: products mapped (hsn, sku, qty, rate)', count($d['items']) === 2 && $d['items'][0]['hsn'] === '8432' && $d['items'][0]['sku'] === 'PW1' && $d['items'][1]['qty'] === 2 && $d['items'][1]['price'] === 180.0);
    check('zoho: invoice value + company', $d['invoice_value'] === 2360.0 && $d['company'] === 'Shree Agro Traders');
    check('zoho: org id + oauth header sent', str_contains($zc[0]['u'], 'organization_id=999') || str_contains($zc[1]['u'] ?? '', 'organization_id=999'));
    $authOk = false;
    foreach ($zc as $c) {
        if (in_array('Authorization: Zoho-oauthtoken AT1', $c['h'], true) || in_array('Authorization: Zoho-oauthtoken AT2', $c['h'], true)) {
            $authOk = true;
        }
    }
    check('zoho: Zoho-oauthtoken auth header', $authOk);
    $none = ZohoInventory::lookup('NOPE-1');
    check('zoho: unknown number returns null after trying all 4 document types', $none === null);
    // retry on 401 with a fresh token
    $n401 = 0;
    $zr = function ($m, $u, $b) use (&$n401) {
        if (str_contains($u, '/oauth/v2/token')) {
            return [200, json_encode(['access_token' => 'AT3', 'expires_in' => 3600])];
        }
        if ($n401++ === 0) {
            return [401, json_encode(['message' => 'invalid token'])];
        }
        return [200, json_encode(['invoices' => []])];
    };
    $thrown = false;
    try {
        ZohoInventory::lookup('SO-77');
    } catch (\Throwable $e) {
        $thrown = true;
    }
    check('zoho: 401 triggers a token refresh and retry (no exception)', !$thrown && $n401 >= 2);
    ZohoInventory::$transport = null;
}

echo "Tracking lifecycle (simulated by backdating)\n";
$o4 = makeOrder();
$s4 = BookingService::book($o4, 'xpressbees');
// find an AWB that will NOT hit the NDR branch, and one that will, by re-rolling bookings
function backdate(int $sid, int $hours): void
{
    DB::update('shipments', ['created_at' => date('Y-m-d H:i:s', time() - $hours * 3600)], 'id = ?', [$sid]);
}
$row = DB::one('SELECT * FROM shipments WHERE id = ?', [$s4]);
$ndrAwb = (crc32($row['awb']) % 7) === 0;
backdate($s4, 7);
TrackingService::sync(DB::one('SELECT * FROM shipments WHERE id = ?', [$s4]));
check('7h old -> picked_up', DB::val('SELECT status FROM shipments WHERE id = ?', [$s4]) === 'picked_up');
backdate($s4, 30);
TrackingService::sync(DB::one('SELECT * FROM shipments WHERE id = ?', [$s4]));
check('30h old -> in_transit', DB::val('SELECT status FROM shipments WHERE id = ?', [$s4]) === 'in_transit');
check('events stored once (idempotent)', (function () use ($s4) {
    TrackingService::sync(DB::one('SELECT * FROM shipments WHERE id = ?', [$s4]));
    return (int) DB::val('SELECT COUNT(1) FROM tracking_events WHERE shipment_id = ? AND status = ?', [$s4, 'in_transit']) === 1;
})());

// Force the NDR branch deterministically: create shipments until we get an AWB with crc32 % 7 == 0
$ndrShip = null;
for ($i = 0; $i < 60 && (!$ndrShip || !isset($deliveredId)); $i++) {
    $oid = makeOrder();
    $sid2 = BookingService::book($oid, 'delhivery_b2c');
    $r = DB::one('SELECT * FROM shipments WHERE id = ?', [$sid2]);
    if (!$ndrShip && (crc32($r['awb']) % 7) === 0) {
        $ndrShip = $sid2;
    } else {
        // make this one deliver, to test delivery + COD due date
        backdate($sid2, 100);
        TrackingService::sync(DB::one('SELECT * FROM shipments WHERE id = ?', [$sid2]));
        if (!isset($deliveredId)) {
            $deliveredId = $sid2;
        }
    }
}
check('delivered shipment status', isset($deliveredId) && DB::val('SELECT status FROM shipments WHERE id = ?', [$deliveredId]) === 'delivered');
check('COD due date set on delivery', isset($deliveredId) && DB::val('SELECT due_date FROM cod_remittances WHERE shipment_id = ?', [$deliveredId]) !== null);
check('found an NDR-type shipment', $ndrShip !== null);

if ($ndrShip) {
    backdate($ndrShip, 80);
    TrackingService::sync(DB::one('SELECT * FROM shipments WHERE id = ?', [$ndrShip]));
    check('NDR: status undelivered', DB::val('SELECT status FROM shipments WHERE id = ?', [$ndrShip]) === 'undelivered');
    $case = DB::one('SELECT * FROM ndr_cases WHERE shipment_id = ?', [$ndrShip]);
    check('NDR case opened', $case && $case['status'] === 'open' && (int) $case['attempt_no'] === 1);
    TrackingService::sync(DB::one('SELECT * FROM shipments WHERE id = ?', [$ndrShip]));
    check('NDR case not duplicated on re-sync', (int) DB::val('SELECT COUNT(1) FROM ndr_cases WHERE shipment_id = ?', [$ndrShip]) === 1);

    $sla = SlaService::counts();
    check('SLA counts return all categories', count($sla) === 5);

    NdrService::act((int) $case['id'], 'reattempt', ['note' => 'call kiya', 'new_phone' => '8888888888']);
    check('NDR reattempt recorded', DB::val('SELECT status FROM ndr_cases WHERE id = ?', [$case['id']]) === 'reattempt');
    check('order phone updated from NDR', DB::val('SELECT phone FROM orders WHERE id = ?', [DB::val('SELECT order_id FROM shipments WHERE id = ?', [$ndrShip])]) === '8888888888');

    // second NDR scenario: RTO
    $balBefore = Wallet::balance();
    NdrService::act((int) $case['id'], 'rto', ['note' => 'customer refused']);
    $sRto = DB::one('SELECT * FROM shipments WHERE id = ?', [$ndrShip]);
    check('RTO: shipment is_rto and status rto_*', (int) $sRto['is_rto'] === 1 && str_starts_with($sRto['status'], 'rto_'), $sRto['status']);
    check('RTO freight charged once', (int) $sRto['rto_charged'] === 1 && abs($balBefore - Wallet::balance() - (float) $sRto['rto_charge']) < 0.01);
    check('RTO voids COD remittance', DB::val('SELECT status FROM cod_remittances WHERE shipment_id = ?', [$ndrShip]) === 'void');
    TrackingService::sync(DB::one('SELECT * FROM shipments WHERE id = ?', [$ndrShip]));
    check('RTO not double charged on re-sync', abs($balBefore - Wallet::balance() - (float) $sRto['rto_charge']) < 0.01);
}

echo "SLA thresholds\n";
$o5 = makeOrder();
$s5 = BookingService::book($o5, 'xpressbees');
DB::update('shipments', ['created_at' => date('Y-m-d H:i:s', time() - 60 * 3600), 'status' => 'booked'], 'id = ?', [$s5]);
check('pickup overdue detected', in_array($s5, array_map('intval', array_column(SlaService::breaches()['pickup_overdue'], 'id')), true));

echo "Settings\n";
check('default gst 18', Settings::get('gst_pct') === '18');
Settings::set('gst_pct', '12');
check('setting persisted', Settings::get('gst_pct') === '12');

echo "\n$pass passed, $fail failed\n";
exit($fail > 0 ? 1 : 0);
