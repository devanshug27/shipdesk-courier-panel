<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\Crypto;
use App\Core\DB;
use App\Core\Request;
use App\Couriers\Registry;
use App\Services\Zones;

final class SetupController extends Controller
{
    // ----------------------------------------------------------- couriers
    public function couriers(Request $r, array $p): string
    {
        $rows = DB::all('SELECT * FROM courier_accounts ORDER BY priority, id');
        foreach ($rows as &$row) {
            $creds = Crypto::decrypt($row['credentials_enc']);
            $row['creds_set'] = count(array_filter($creds));
            $row['rate_zones'] = (int) DB::val('SELECT COUNT(1) FROM rate_cards WHERE courier_code = ?', [$row['code']]);
            $row['pincodes'] = (int) DB::val('SELECT COUNT(1) FROM serviceability WHERE courier_code = ?', [$row['code']]);
        }
        unset($row);
        return $this->view('setup/couriers', ['title' => 'Couriers', 'rows' => $rows]);
    }

    public function courierForm(Request $r, array $p): string
    {
        $acc = DB::one('SELECT * FROM courier_accounts WHERE code = ?', [$p['code']]);
        $cls = Registry::classFor($p['code']);
        if (!$acc || !$cls) {
            http_response_code(404);
            return 'Courier not found.';
        }
        $creds = Crypto::decrypt($acc['credentials_enc']);
        $cfg = (json_decode((string) $acc['settings_json'], true) ?: []) + $cls::defaultSettings();
        return $this->view('setup/courier_edit', [
            'title' => $acc['label'], 'acc' => $acc, 'fields' => $cls::credentialFields(), 'creds' => $creds, 'cfg' => array_diff_key($cfg, array_flip($cls::apiManagedSettings())), 'apiManaged' => $cls::apiManagedSettings(),
        ]);
    }

    public function courierSave(Request $r, array $p): void
    {
        $acc = DB::one('SELECT * FROM courier_accounts WHERE code = ?', [$p['code']]);
        $cls = Registry::classFor($p['code']);
        if (!$acc || !$cls) {
            redirect('/setup/couriers');
        }
        $old = Crypto::decrypt($acc['credentials_enc']);
        $hasCreds = count(array_filter($old, static fn($v) => trim((string) $v) !== '')) > 0;
        $unlocked = !$hasCreds || $r->post('creds_unlocked') === '1';
        $new = [];
        foreach ($cls::credentialFields() as $key => $meta) {
            if (!$unlocked) {
                // credentials locked: form se aayi values ignore, purani rahengi
                $new[$key] = (string) ($old[$key] ?? '');
                continue;
            }
            $val = trim((string) $r->post('cred_' . $key, ''));
            // secret fields left blank keep the stored value
            $new[$key] = ($val === '' && $meta['secret']) ? ($old[$key] ?? '') : $val;
        }
        $cfg = [];
        $oldCfg = json_decode((string) $acc['settings_json'], true) ?: [];
        foreach (array_keys($cls::defaultSettings()) as $k) {
            if (in_array($k, $cls::apiManagedSettings(), true) || $r->post('cfg_' . $k) === null) {
                // not shown in the form (API-managed): keep the old value
                $cfg[$k] = (float) ($oldCfg[$k] ?? $cls::defaultSettings()[$k] ?? 0);
                continue;
            }
            $cfg[$k] = (float) $r->post('cfg_' . $k, 0);
        }
        $mode = $r->str('mode') === 'live' ? 'live' : 'mock';
        DB::update('courier_accounts', [
            'enabled' => $r->post('enabled') ? 1 : 0,
            'mode' => $mode,
            'priority' => max(1, (int) $r->post('priority', 10)),
            'max_weight' => max(0, $r->num('max_weight')),
            'credentials_enc' => Crypto::encrypt($new),
            'settings_json' => json_encode($cfg),
            'updated_at' => now(),
        ], 'id = ?', [$acc['id']]);
        Registry::forget();
        audit('courier.save', $p['code'] . ' mode=' . $mode . ($unlocked && $hasCreds ? ' credentials=changed' : ''));
        flash('success', $acc['label'] . ' saved.' . ($mode === 'live' ? ' Note: LIVE mode works only once the courier\'s API is connected in the code.' : ''));
        redirect('/setup/couriers');
    }

    public function priorities(Request $r, array $p): void
    {
        foreach ((array) $r->post('priority', []) as $code => $prio) {
            DB::update('courier_accounts', ['priority' => max(1, (int) $prio), 'updated_at' => now()], 'code = ?', [(string) $code]);
        }
        flash('success', 'Priorities saved.');
        redirect('/setup/couriers');
    }

    // --------------------------------------------------------- rate cards
    public function rateCards(Request $r, array $p): string
    {
        $accounts = DB::all('SELECT code, label, kind FROM courier_accounts ORDER BY priority');
        $cards = [];
        foreach (DB::all('SELECT * FROM rate_cards') as $c) {
            $cards[$c['courier_code']][$c['zone']] = $c;
        }
        return $this->view('setup/ratecards', ['title' => 'Rate Cards', 'accounts' => $accounts, 'cards' => $cards, 'zones' => Zones::names()]);
    }

    public function rateCardSave(Request $r, array $p): void
    {
        $acc = DB::one('SELECT * FROM courier_accounts WHERE code = ?', [$p['code']]);
        if (!$acc) {
            redirect('/setup/ratecards');
        }
        foreach (array_keys(Zones::names()) as $z) {
            $in = (array) ($r->post('z')[$z] ?? []);
            $row = [
                'first_slab_g' => max(1, (int) ($in['first_slab_g'] ?? 500)),
                'first_price' => max(0, (float) ($in['first_price'] ?? 0)),
                'add_slab_g' => max(1, (int) ($in['add_slab_g'] ?? 500)),
                'add_price' => max(0, (float) ($in['add_price'] ?? 0)),
                'per_kg' => max(0, (float) ($in['per_kg'] ?? 0)),
                'min_charge' => max(0, (float) ($in['min_charge'] ?? 0)),
                'rto_pct' => max(0, (float) ($in['rto_pct'] ?? 100)),
            ];
            $blank = $row['first_price'] == 0 && $row['per_kg'] == 0 && $row['min_charge'] == 0;
            $exists = (int) DB::val('SELECT COUNT(1) FROM rate_cards WHERE courier_code = ? AND zone = ?', [$p['code'], $z]);
            if ($blank) {
                DB::q('DELETE FROM rate_cards WHERE courier_code = ? AND zone = ?', [$p['code'], $z]);
            } elseif ($exists) {
                DB::update('rate_cards', $row, 'courier_code = ? AND zone = ?', [$p['code'], $z]);
            } else {
                DB::insert('rate_cards', ['courier_code' => $p['code'], 'zone' => $z] + $row);
            }
        }
        audit('ratecard.save', $p['code']);
        flash('success', $acc['label'] . ' rate card saved.');
        redirect('/setup/ratecards#' . $p['code']);
    }

    // -------------------------------------------------------------- rules
    public function rules(Request $r, array $p): string
    {
        return $this->view('setup/rules', [
            'title' => 'Courier Rules',
            'rules' => DB::all('SELECT * FROM courier_rules ORDER BY priority, id'),
            'accounts' => DB::all('SELECT code, label FROM courier_accounts ORDER BY priority'),
            'labels' => array_column(DB::all('SELECT code, label FROM courier_accounts'), 'label', 'code'),
            'states' => indian_states(), 'zones' => Zones::names(),
        ]);
    }

    public function ruleAdd(Request $r, array $p): void
    {
        $action = $r->str('action');
        if (!in_array($action, ['prefer', 'exclude', 'force'], true) || !DB::val('SELECT COUNT(1) FROM courier_accounts WHERE code = ?', [$r->str('courier_code')])) {
            flash('error', 'Choose an action and a courier.');
            redirect('/setup/rules');
        }
        $n = static fn(string $v) => $v === '' ? null : (float) $v;
        DB::insert('courier_rules', [
            'name' => mb_substr($r->str('name') ?: 'Rule', 0, 150),
            'priority' => max(1, (int) $r->post('priority', 10)),
            'cond_payment' => in_array($r->str('cond_payment'), ['prepaid', 'cod', 'topay'], true) ? $r->str('cond_payment') : null,
            'cond_type' => in_array($r->str('cond_type'), ['b2c', 'b2b'], true) ? $r->str('cond_type') : null,
            'cond_weight_min' => $n($r->str('cond_weight_min')),
            'cond_weight_max' => $n($r->str('cond_weight_max')),
            'cond_zone' => in_array($r->str('cond_zone'), ['A', 'B', 'C', 'D', 'E'], true) ? $r->str('cond_zone') : null,
            'cond_state' => $r->str('cond_state') ?: null,
            'cond_value_min' => $n($r->str('cond_value_min')),
            'cond_value_max' => $n($r->str('cond_value_max')),
            'action' => $action,
            'courier_code' => $r->str('courier_code'),
            'enabled' => 1,
            'created_at' => now(),
        ]);
        audit('rule.add', $r->str('name'));
        flash('success', 'Rule added.');
        redirect('/setup/rules');
    }

    public function ruleToggle(Request $r, array $p): void
    {
        DB::q('UPDATE courier_rules SET enabled = 1 - enabled WHERE id = ?', [(int) $p['id']]);
        redirect('/setup/rules');
    }

    public function ruleDelete(Request $r, array $p): void
    {
        DB::q('DELETE FROM courier_rules WHERE id = ?', [(int) $p['id']]);
        audit('rule.delete', (string) $p['id']);
        flash('success', 'Rule deleted.');
        redirect('/setup/rules');
    }

    // ------------------------------------------------------ serviceability
    public function serviceability(Request $r, array $p): string
    {
        $stats = [];
        foreach (DB::all('SELECT courier_code, COUNT(1) c FROM serviceability GROUP BY courier_code') as $row) {
            $stats[$row['courier_code']] = (int) $row['c'];
        }
        return $this->view('setup/serviceability', [
            'title' => 'Serviceability & Pincodes',
            'accounts' => DB::all('SELECT code, label FROM courier_accounts ORDER BY priority'),
            'stats' => $stats,
            'blocks' => DB::all('SELECT * FROM pincode_blocks ORDER BY id DESC LIMIT 200'),
            'pincodes' => (int) DB::val('SELECT COUNT(1) FROM pincodes'),
            'labels' => array_column(DB::all('SELECT code, label FROM courier_accounts'), 'label', 'code'),
        ]);
    }

    /** CSV columns: pincode, cod (1/0), prepaid (1/0), oda (1/0) - header row required */
    public function serviceabilityImport(Request $r, array $p): void
    {
        $code = $r->str('courier');
        $f = $r->file('csv');
        if (!$f || !DB::val('SELECT COUNT(1) FROM courier_accounts WHERE code = ?', [$code]) || $f['size'] > 20 * 1024 * 1024) {
            flash('error', 'Choose a courier and upload a CSV file (up to 20 MB).');
            redirect('/setup/serviceability');
        }
        $h = fopen($f['tmp_name'], 'r');
        $head = array_map(static fn($x) => strtolower(trim(preg_replace('/^\xEF\xBB\xBF/', '', (string) $x))), fgetcsv($h) ?: []);
        $ip = array_search('pincode', $head, true);
        if ($ip === false) {
            flash('error', 'The CSV needs a "pincode" column (optional: cod, prepaid, oda).');
            redirect('/setup/serviceability');
        }
        $ic = array_search('cod', $head, true);
        $ipp = array_search('prepaid', $head, true);
        $io = array_search('oda', $head, true);
        $n = 0;
        DB::tx(function () use ($h, $code, $ip, $ic, $ipp, $io, &$n, $r) {
            if ($r->post('replace')) {
                DB::q('DELETE FROM serviceability WHERE courier_code = ?', [$code]);
            }
            while (($c = fgetcsv($h)) !== false) {
                $pin = trim((string) ($c[$ip] ?? ''));
                if (!preg_match('/^\d{6}$/', $pin)) {
                    continue;
                }
                $vals = [
                    $ic !== false ? (int) ((string) ($c[$ic] ?? '1') !== '0' && strtolower((string) $c[$ic]) !== 'n') : 1,
                    $ipp !== false ? (int) ((string) ($c[$ipp] ?? '1') !== '0' && strtolower((string) $c[$ipp]) !== 'n') : 1,
                    $io !== false ? (int) in_array(strtolower((string) ($c[$io] ?? '0')), ['1', 'y', 'yes', 'true'], true) : 0,
                ];
                $ex = DB::val('SELECT id FROM serviceability WHERE courier_code = ? AND pincode = ?', [$code, $pin]);
                if ($ex) {
                    DB::update('serviceability', ['cod' => $vals[0], 'prepaid' => $vals[1], 'oda' => $vals[2]], 'id = ?', [$ex]);
                } else {
                    DB::insert('serviceability', ['courier_code' => $code, 'pincode' => $pin, 'cod' => $vals[0], 'prepaid' => $vals[1], 'oda' => $vals[2]]);
                }
                $n++;
            }
        });
        fclose($h);
        audit('serviceability.import', "$code $n rows");
        flash('success', "$n pincodes imported.");
        redirect('/setup/serviceability');
    }

    /** CSV columns: pincode, city, state - header required (India Post directory export works) */
    public function pincodeImport(Request $r, array $p): void
    {
        $f = $r->file('csv');
        if (!$f || $f['size'] > 30 * 1024 * 1024) {
            flash('error', 'Upload a CSV (up to 30 MB).');
            redirect('/setup/serviceability');
        }
        $h = fopen($f['tmp_name'], 'r');
        $head = array_map(static fn($x) => strtolower(trim(preg_replace('/^\xEF\xBB\xBF/', '', (string) $x))), fgetcsv($h) ?: []);
        $ip = array_search('pincode', $head, true);
        $ic = array_search('city', $head, true);
        if ($ic === false) {
            $ic = array_search('district', $head, true);
        }
        $is = array_search('state', $head, true);
        if ($ip === false || $ic === false || $is === false) {
            flash('error', 'The CSV needs pincode, city (or district) and state columns.');
            redirect('/setup/serviceability');
        }
        $metro = ['delhi', 'new delhi', 'mumbai', 'kolkata', 'chennai', 'bengaluru', 'bangalore', 'hyderabad', 'ahmedabad', 'pune'];
        $special = ['jammu and kashmir', 'ladakh', 'assam', 'arunachal pradesh', 'manipur', 'meghalaya', 'mizoram', 'nagaland', 'tripura', 'sikkim', 'andaman and nicobar islands', 'lakshadweep'];
        $n = 0;
        DB::tx(function () use ($h, $ip, $ic, $is, $metro, $special, &$n) {
            while (($c = fgetcsv($h)) !== false) {
                $pin = trim((string) ($c[$ip] ?? ''));
                if (!preg_match('/^\d{6}$/', $pin)) {
                    continue;
                }
                $city = trim((string) ($c[$ic] ?? ''));
                $state = trim((string) ($c[$is] ?? ''));
                $row = [
                    'city' => $city, 'state' => $state,
                    'is_metro' => (int) in_array(strtolower($city), $metro, true),
                    'is_special' => (int) in_array(strtolower($state), $special, true),
                ];
                $ex = DB::val('SELECT COUNT(1) FROM pincodes WHERE pincode = ?', [$pin]);
                if ((int) $ex > 0) {
                    DB::update('pincodes', $row, 'pincode = ?', [$pin]);
                } else {
                    DB::insert('pincodes', ['pincode' => $pin] + $row);
                }
                $n++;
            }
        });
        fclose($h);
        audit('pincodes.import', "$n rows");
        flash('success', "$n pincodes (city/state) imported. Zone calculation is now exact.");
        redirect('/setup/serviceability');
    }

    public function blockAdd(Request $r, array $p): void
    {
        $pin = $r->str('pincode');
        if (!preg_match('/^\d{6}$/', $pin)) {
            flash('error', 'Enter a 6-digit pincode.');
            redirect('/setup/serviceability');
        }
        $code = $r->str('courier_code');
        DB::insert('pincode_blocks', [
            'pincode' => $pin, 'courier_code' => $code === '' ? null : $code,
            'reason' => mb_substr($r->str('reason'), 0, 255), 'created_at' => now(),
        ]);
        flash('success', "Pincode $pin blocked.");
        redirect('/setup/serviceability');
    }

    public function blockRemove(Request $r, array $p): void
    {
        DB::q('DELETE FROM pincode_blocks WHERE id = ?', [(int) $p['id']]);
        flash('success', 'Block hata diya.');
        redirect('/setup/serviceability');
    }

    // --------------------------------------------------------- warehouses
    public function warehouses(Request $r, array $p): string
    {
        $edit = $r->get('edit') ? DB::one('SELECT * FROM warehouses WHERE id = ?', [(int) $r->get('edit')]) : null;
        return $this->view('setup/warehouses', [
            'title' => 'Pickup Locations', 'rows' => DB::all('SELECT * FROM warehouses ORDER BY is_default DESC, active DESC, name'),
            'edit' => $edit, 'states' => indian_states(),
        ]);
    }

    public function warehouseSave(Request $r, array $p): void
    {
        $phone = preg_replace('/\D/', '', $r->str('phone'));
        $phone = strlen($phone) === 12 && str_starts_with($phone, '91') ? substr($phone, 2) : $phone;
        $d = [
            'name' => mb_substr($r->str('name'), 0, 120), 'contact_name' => mb_substr($r->str('contact_name'), 0, 120), 'phone' => $phone,
            'email' => $r->str('email') ?: null, 'address' => mb_substr($r->str('address'), 0, 500), 'city' => mb_substr($r->str('city'), 0, 100),
            'state' => mb_substr($r->str('state'), 0, 100), 'pincode' => $r->str('pincode'), 'gstin' => strtoupper($r->str('gstin')) ?: null,
            'courier_alias' => $r->str('courier_alias') ?: null,
        ];
        if ($d['name'] === '' || $d['contact_name'] === '' || !preg_match('/^[6-9]\d{9}$/', $phone) || strlen($d['address']) < 5
            || $d['city'] === '' || $d['state'] === '' || !preg_match('/^[1-9]\d{5}$/', $d['pincode'])) {
            flash('error', 'Fill in a valid name, contact, 10-digit phone, address, city, state and 6-digit pincode.');
            redirect('/setup/warehouses' . ($r->post('id') ? '?edit=' . (int) $r->post('id') : ''));
        }
        $id = (int) $r->post('id', 0);
        if ($id > 0) {
            DB::update('warehouses', $d, 'id = ?', [$id]);
        } else {
            $first = (int) DB::val('SELECT COUNT(1) FROM warehouses') === 0;
            DB::insert('warehouses', $d + ['is_default' => $first ? 1 : 0, 'active' => 1, 'created_at' => now()]);
        }
        audit('warehouse.save', $d['name']);
        flash('success', 'Pickup location saved.');
        redirect('/setup/warehouses');
    }

    public function warehouseDefault(Request $r, array $p): void
    {
        DB::tx(function () use ($p) {
            DB::q('UPDATE warehouses SET is_default = 0');
            DB::update('warehouses', ['is_default' => 1, 'active' => 1], 'id = ?', [(int) $p['id']]);
        });
        redirect('/setup/warehouses');
    }

    public function warehouseToggle(Request $r, array $p): void
    {
        DB::q('UPDATE warehouses SET active = 1 - active WHERE id = ? AND is_default = 0', [(int) $p['id']]);
        redirect('/setup/warehouses');
    }
}
