<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\DB;
use App\Core\Request;
use App\Services\Settings;
use App\Services\Wallet;

final class FinanceController extends Controller
{
    // ------------------------------------------------------------ wallet
    public function wallet(Request $r, array $p): string
    {
        $page = max(1, (int) $r->get('page', 1));
        $per = 30;
        $total = (int) DB::val('SELECT COUNT(1) FROM wallet_txns');
        return $this->view('finance/wallet', [
            'title' => 'Wallet', 'balance' => Wallet::balance(),
            'rows' => DB::all('SELECT t.*, u.name AS user_name FROM wallet_txns t LEFT JOIN users u ON u.id = t.created_by ORDER BY t.id DESC LIMIT ' . $per . ' OFFSET ' . (($page - 1) * $per)),
            'page' => $page, 'pages' => (int) ceil($total / $per),
            'recharged' => (float) DB::val("SELECT COALESCE(SUM(amount),0) FROM wallet_txns WHERE type = 'credit' AND ref_type IS NULL"),
            'used' => (float) DB::val("SELECT COALESCE(SUM(amount),0) FROM wallet_txns WHERE type = 'debit'"),
            'low' => Settings::num('low_balance_alert'),
        ]);
    }

    public function recharge(Request $r, array $p): void
    {
        $amt = $r->num('amount');
        if ($amt <= 0 || $amt > 10000000) {
            flash('error', 'Enter a valid amount.');
            redirect('/finance/wallet');
        }
        $ref = $r->str('reference');
        Wallet::credit($amt, 'Recharge' . ($ref !== '' ? ' - ' . $ref : '') . ($r->str('note') !== '' ? ' (' . $r->str('note') . ')' : ''));
        audit('wallet.credit', (string) $amt . ' ' . $ref);
        flash('success', money($amt) . ' added to wallet.');
        redirect('/finance/wallet');
    }

    // --------------------------------------------------------------- COD
    public function cod(Request $r, array $p): string
    {
        $tab = $r->str('tab', 'pending');
        $statuses = $tab === 'received' ? ['received'] : ($tab === 'void' ? ['void'] : ['pending']);
        $rows = DB::all(
            'SELECT c.*, s.awb, s.courier_code, s.status AS ship_status, s.delivered_at, o.order_no, o.consignee_name
             FROM cod_remittances c JOIN shipments s ON s.id = c.shipment_id JOIN orders o ON o.id = s.order_id
             WHERE c.status = ? ORDER BY c.due_date IS NULL, c.due_date, c.id DESC LIMIT 300',
            [$statuses[0]]
        );
        return $this->view('finance/cod', [
            'title' => 'COD Remittance', 'rows' => $rows, 'tab' => $tab,
            'sum' => [
                'pending' => (float) DB::val("SELECT COALESCE(SUM(remit_amount),0) FROM cod_remittances WHERE status = 'pending'"),
                'due' => (float) DB::val("SELECT COALESCE(SUM(remit_amount),0) FROM cod_remittances WHERE status = 'pending' AND due_date IS NOT NULL AND due_date <= ?", [today()]),
                'received' => (float) DB::val("SELECT COALESCE(SUM(remit_amount),0) FROM cod_remittances WHERE status = 'received'"),
            ],
            'labels' => array_column(DB::all('SELECT code, label FROM courier_accounts'), 'label', 'code'),
        ]);
    }

    public function codReceive(Request $r, array $p): void
    {
        $c = DB::one('SELECT * FROM cod_remittances WHERE id = ?', [(int) $p['id']]);
        if (!$c || $c['status'] !== 'pending') {
            flash('error', 'This remittance is not pending.');
            redirect('/finance/cod');
        }
        $ded = max(0.0, $r->num('deduction'));
        $amt = max(0.0, round((float) $c['cod_amount'] - $ded, 2));
        DB::update('cod_remittances', [
            'deduction' => $ded, 'remit_amount' => $amt, 'status' => 'received', 'utr' => mb_substr($r->str('utr'), 0, 60),
            'received_at' => now(), 'updated_at' => now(),
        ], 'id = ?', [$c['id']]);
        audit('cod.receive', 'remit ' . $c['id'] . ' ' . $amt);
        flash('success', 'COD ' . money($amt) . ' marked as received.');
        redirect('/finance/cod');
    }

    public function codExport(Request $r, array $p): string
    {
        $rows = DB::all("SELECT s.awb, s.courier_code, o.order_no, o.consignee_name, c.cod_amount, c.deduction, c.remit_amount, c.status, c.utr, c.due_date, c.received_at
            FROM cod_remittances c JOIN shipments s ON s.id = c.shipment_id JOIN orders o ON o.id = s.order_id ORDER BY c.id DESC");
        return $this->csv('cod-remittance.csv', ['AWB', 'Courier', 'Order', 'Consignee', 'COD', 'Deduction', 'Remit', 'Status', 'UTR', 'Due', 'Received'], array_map('array_values', $rows));
    }

    // ----------------------------------------------------- weight disputes
    public function weight(Request $r, array $p): string
    {
        $tab = $r->str('tab', 'open');
        $rows = DB::all(
            'SELECT w.*, s.awb, s.courier_code, o.order_no FROM weight_disputes w JOIN shipments s ON s.id = w.shipment_id JOIN orders o ON o.id = s.order_id
             WHERE w.status = ? ORDER BY w.id DESC LIMIT 300',
            [in_array($tab, ['open', 'disputed', 'accepted', 'rejected'], true) ? $tab : 'open']
        );
        return $this->view('finance/weight', [
            'title' => 'Weight Discrepancy', 'rows' => $rows, 'tab' => $tab,
            'labels' => array_column(DB::all('SELECT code, label FROM courier_accounts'), 'label', 'code'),
        ]);
    }

    public function weightAdd(Request $r, array $p): void
    {
        $s = DB::one('SELECT * FROM shipments WHERE awb = ?', [$r->str('awb')]);
        if (!$s) {
            flash('error', 'No shipment with this AWB in the panel.');
            redirect('/finance/weight');
        }
        $charged = $r->num('charged_weight');
        $extra = $r->num('extra_charge');
        if ($charged <= 0 || $extra < 0) {
            flash('error', 'Enter the courier\'s charged weight and the extra charge.');
            redirect('/finance/weight');
        }
        DB::insert('weight_disputes', [
            'shipment_id' => $s['id'], 'declared_weight' => $s['charged_weight'], 'charged_weight' => $charged,
            'extra_charge' => $extra, 'status' => 'open', 'note' => mb_substr($r->str('note'), 0, 500),
            'created_at' => now(), 'updated_at' => now(),
        ]);
        audit('weight.add', $s['awb']);
        flash('success', 'Weight discrepancy added.');
        redirect('/finance/weight');
    }

    public function weightAct(Request $r, array $p): void
    {
        $w = DB::one('SELECT * FROM weight_disputes WHERE id = ?', [(int) $p['id']]);
        $action = $r->str('action');
        if (!$w || !in_array($w['status'], ['open', 'disputed'], true) || !in_array($action, ['dispute', 'accept', 'reject'], true)) {
            flash('error', 'This dispute can no longer be changed.');
            redirect('/finance/weight');
        }
        DB::tx(function () use ($w, $action, $r) {
            $new = ['dispute' => 'disputed', 'accept' => 'accepted', 'reject' => 'rejected'][$action];
            DB::update('weight_disputes', ['status' => $new, 'note' => mb_substr($r->str('note') ?: (string) $w['note'], 0, 500), 'updated_at' => now()], 'id = ?', [$w['id']]);
            if ($action === 'accept' && (float) $w['extra_charge'] > 0) {
                $awb = DB::val('SELECT awb FROM shipments WHERE id = ?', [$w['shipment_id']]);
                Wallet::debit((float) $w['extra_charge'], 'Weight discrepancy - ' . $awb, 'weight', (int) $w['id'], true);
            }
        });
        audit('weight.' . $action, 'dispute ' . $w['id']);
        flash('success', 'Updated.');
        redirect('/finance/weight?tab=' . $r->str('tab', 'open'));
    }

    // ------------------------------------------------------ freight audit
    public function audit(Request $r, array $p): string
    {
        return $this->view('finance/audit', ['title' => 'Freight Audit', 'result' => null]);
    }

    public function auditRun(Request $r, array $p): string
    {
        $f = $r->file('csv');
        if (!$f || $f['size'] > 3 * 1024 * 1024) {
            flash('error', 'Choose a courier invoice CSV (under 3 MB). Columns: awb, amount');
            redirect('/finance/audit');
        }
        $h = fopen($f['tmp_name'], 'r');
        $head = array_map(static fn($x) => strtolower(trim(preg_replace('/^\xEF\xBB\xBF/', '', (string) $x))), fgetcsv($h) ?: []);
        $ia = array_search('awb', $head, true);
        $im = array_search('amount', $head, true);
        $iw = array_search('weight', $head, true);
        if ($ia === false || $im === false) {
            flash('error', 'The CSV must have "awb" and "amount" columns (optional: weight).');
            redirect('/finance/audit');
        }
        $rows = [];
        $tot = ['invoice' => 0.0, 'ours' => 0.0, 'flag' => 0.0];
        while (($c = fgetcsv($h)) !== false) {
            $awb = trim((string) ($c[$ia] ?? ''));
            if ($awb === '') {
                continue;
            }
            $inv = (float) ($c[$im] ?? 0);
            $s = DB::one('SELECT * FROM shipments WHERE awb = ? OR lr_no = ?', [$awb, $awb]);
            $row = ['awb' => $awb, 'invoice' => $inv, 'ours' => null, 'diff' => null, 'note' => '', 'level' => 'ok'];
            if (!$s) {
                $row['note'] = 'This AWB is not in the panel';
                $row['level'] = 'bad';
                $tot['flag'] += $inv;
            } else {
                $ours = (float) $s['total_charge'] + ((int) $s['rto_charged'] ? (float) $s['rto_charge'] : 0);
                $row['ours'] = $ours;
                $row['diff'] = round($inv - $ours, 2);
                if ($row['diff'] > 1) {
                    $row['note'] = 'Courier charged more';
                    $row['level'] = 'bad';
                    $tot['flag'] += $row['diff'];
                } elseif ($row['diff'] < -1) {
                    $row['note'] = 'Courier charged less';
                    $row['level'] = 'warn';
                }
                if ($iw !== false && (float) ($c[$iw] ?? 0) > (float) $s['charged_weight'] + 0.001) {
                    $row['note'] .= ($row['note'] ? '; ' : '') . 'Higher weight (' . $c[$iw] . ' vs ' . $s['charged_weight'] . ' kg)';
                    $row['level'] = 'bad';
                }
                $tot['ours'] += $ours;
            }
            $tot['invoice'] += $inv;
            $rows[] = $row;
        }
        fclose($h);
        audit('freight.audit', count($rows) . ' rows');
        return $this->view('finance/audit', ['title' => 'Freight Audit', 'result' => ['rows' => $rows, 'tot' => $tot]]);
    }
}
