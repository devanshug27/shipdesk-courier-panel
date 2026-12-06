<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\DB;
use App\Core\Request;

final class ReportController extends Controller
{
    private const REPORTS = [
        'orders' => 'Orders (all orders)',
        'shipments' => 'Shipments (AWB, courier, status, charges)',
        'courier-performance' => 'Courier performance (delivery %, RTO %, spend)',
        'cod' => 'COD remittance',
        'wallet' => 'Wallet ledger',
        'ndr' => 'NDR cases',
    ];

    public function index(Request $r, array $p): string
    {
        return $this->view('reports/index', ['title' => 'Reports', 'reports' => self::REPORTS]);
    }

    public function download(Request $r, array $p): string
    {
        $from = $r->str('from') !== '' ? $r->str('from') . ' 00:00:00' : '2000-01-01 00:00:00';
        $to = $r->str('to') !== '' ? $r->str('to') . ' 23:59:59' : '2999-12-31 23:59:59';
        $name = $p['name'];
        switch ($name) {
            case 'orders':
                $rows = DB::all('SELECT o.order_no, o.type, o.payment_mode, o.cod_amount, o.invoice_value, o.consignee_name, o.phone, o.city, o.state, o.pincode, o.dead_weight, o.status, w.name AS warehouse, o.created_at
                    FROM orders o LEFT JOIN warehouses w ON w.id = o.warehouse_id WHERE o.created_at BETWEEN ? AND ? ORDER BY o.id', [$from, $to]);
                $head = ['Order', 'Type', 'Payment', 'COD', 'Invoice value', 'Consignee', 'Phone', 'City', 'State', 'Pincode', 'Dead wt (kg)', 'Status', 'Warehouse', 'Created'];
                break;
            case 'shipments':
                $rows = DB::all('SELECT s.awb, s.lr_no, o.order_no, s.courier_code, o.consignee_name, o.pincode, o.payment_mode, o.cod_amount, s.status, s.charged_weight, s.freight, s.cod_charge, s.other_charges, s.gst, s.total_charge, s.rto_charge, s.created_at, s.picked_up_at, s.delivered_at, s.attempts
                    FROM shipments s JOIN orders o ON o.id = s.order_id WHERE s.created_at BETWEEN ? AND ? ORDER BY s.id', [$from, $to]);
                $head = ['AWB', 'LR', 'Order', 'Courier', 'Consignee', 'Pincode', 'Payment', 'COD', 'Status', 'Charged wt', 'Freight', 'COD charge', 'Other', 'GST', 'Total', 'RTO charge', 'Booked', 'Picked up', 'Delivered', 'Attempts'];
                break;
            case 'courier-performance':
                $rows = DB::all("SELECT courier_code, COUNT(1) AS total,
                    SUM(CASE WHEN status = 'delivered' THEN 1 ELSE 0 END) AS delivered,
                    SUM(CASE WHEN is_rto = 1 THEN 1 ELSE 0 END) AS rto,
                    SUM(CASE WHEN attempts > 0 THEN 1 ELSE 0 END) AS ndr_shipments,
                    ROUND(SUM(total_charge), 2) AS spend
                    FROM shipments WHERE status <> 'cancelled' AND created_at BETWEEN ? AND ? GROUP BY courier_code", [$from, $to]);
                $head = ['Courier', 'Total', 'Delivered', 'RTO', 'Shipments with NDR', 'Spend'];
                break;
            case 'cod':
                $rows = DB::all('SELECT s.awb, o.order_no, c.cod_amount, c.deduction, c.remit_amount, c.status, c.utr, c.due_date, c.received_at
                    FROM cod_remittances c JOIN shipments s ON s.id = c.shipment_id JOIN orders o ON o.id = s.order_id WHERE c.created_at BETWEEN ? AND ? ORDER BY c.id', [$from, $to]);
                $head = ['AWB', 'Order', 'COD', 'Deduction', 'Remit', 'Status', 'UTR', 'Due', 'Received'];
                break;
            case 'wallet':
                $rows = DB::all('SELECT created_at, type, amount, balance_after, remark FROM wallet_txns WHERE created_at BETWEEN ? AND ? ORDER BY id', [$from, $to]);
                $head = ['Date', 'Type', 'Amount', 'Balance after', 'Remark'];
                break;
            case 'ndr':
                $rows = DB::all('SELECT s.awb, o.order_no, n.attempt_no, n.reason, n.status, n.action_note, n.created_at, n.actioned_at
                    FROM ndr_cases n JOIN shipments s ON s.id = n.shipment_id JOIN orders o ON o.id = s.order_id WHERE n.created_at BETWEEN ? AND ? ORDER BY n.id', [$from, $to]);
                $head = ['AWB', 'Order', 'Attempt', 'Reason', 'Status', 'Action note', 'Created', 'Actioned'];
                break;
            default:
                http_response_code(404);
                return 'Report not found.';
        }
        audit('report.download', $name);
        return $this->csv($name . '-' . date('Ymd') . '.csv', $head, array_map('array_values', $rows));
    }
}
