<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\DB;
use App\Core\Request;
use App\Services\Settings;
use App\Services\SlaService;
use App\Services\Wallet;

final class DashboardController extends Controller
{
    public function index(Request $r, array $p): string
    {
        $from30 = date('Y-m-d 00:00:00', strtotime('-30 days'));
        $stats = [
            'today' => (int) DB::val("SELECT COUNT(1) FROM shipments WHERE created_at >= ? AND status <> 'cancelled'", [date('Y-m-d 00:00:00')]),
            'yesterday' => (int) DB::val(
                "SELECT COUNT(1) FROM shipments WHERE created_at >= ? AND created_at < ? AND status <> 'cancelled'",
                [date('Y-m-d 00:00:00', strtotime('-1 day')), date('Y-m-d 00:00:00')]
            ),
            'total30' => (int) DB::val("SELECT COUNT(1) FROM shipments WHERE created_at >= ? AND status <> 'cancelled'", [$from30]),
            'new_orders' => (int) DB::val("SELECT COUNT(1) FROM orders WHERE status = 'new'"),
            'spend30' => (float) DB::val("SELECT COALESCE(SUM(total_charge),0) FROM shipments WHERE created_at >= ? AND status <> 'cancelled'", [$from30]),
            'cod_pending' => (float) DB::val("SELECT COALESCE(SUM(remit_amount),0) FROM cod_remittances WHERE status = 'pending'"),
            'cod_due' => (float) DB::val("SELECT COALESCE(SUM(remit_amount),0) FROM cod_remittances WHERE status = 'pending' AND due_date IS NOT NULL AND due_date <= ?", [today()]),
            'open_ndr' => (int) DB::val("SELECT COUNT(1) FROM ndr_cases WHERE status = 'open'"),
        ];

        $pipeline = [];
        foreach (DB::all("SELECT status, COUNT(1) c FROM shipments WHERE created_at >= ? GROUP BY status", [$from30]) as $row) {
            $pipeline[$row['status']] = (int) $row['c'];
        }

        $couriers = DB::all(
            "SELECT s.courier_code, COUNT(1) total,
                SUM(CASE WHEN s.status = 'delivered' THEN 1 ELSE 0 END) delivered,
                SUM(CASE WHEN s.is_rto = 1 THEN 1 ELSE 0 END) rto,
                SUM(s.total_charge) spend
             FROM shipments s WHERE s.created_at >= ? AND s.status <> 'cancelled' GROUP BY s.courier_code ORDER BY total DESC",
            [$from30]
        );
        $labels = array_column(DB::all('SELECT code, label FROM courier_accounts'), 'label', 'code');

        $recent = DB::all(
            'SELECT s.*, o.order_no, o.consignee_name, o.payment_mode FROM shipments s JOIN orders o ON o.id = s.order_id ORDER BY s.id DESC LIMIT 8'
        );

        return $this->view('dashboard/index', [
            'title' => 'Dashboard',
            'stats' => $stats,
            'pipeline' => $pipeline,
            'couriers' => $couriers,
            'labels' => $labels,
            'recent' => $recent,
            'sla' => SlaService::counts(),
            'balance' => Wallet::balance(),
            'lowBalance' => Wallet::balance() < Settings::num('low_balance_alert'),
        ]);
    }
}
