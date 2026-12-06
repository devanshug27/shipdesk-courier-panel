<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\DB;
use App\Core\Request;
use App\Couriers\Registry;
use App\Services\BookingService;
use App\Services\TrackingService;

final class ShipmentController extends Controller
{
    private const PER_PAGE = 25;

    public function index(Request $r, array $p): string
    {
        $where = ['1=1'];
        $args = [];
        $status = $r->str('status');
        if ($status === 'active') {
            $where[] = "s.status NOT IN ('delivered','rto_delivered','cancelled','lost')";
        } elseif ($status === 'rto') {
            $where[] = 's.is_rto = 1';
        } elseif ($status !== '') {
            $where[] = 's.status = ?';
            $args[] = $status;
        }
        if ($r->str('courier') !== '') {
            $where[] = 's.courier_code = ?';
            $args[] = $r->str('courier');
        }
        if ($r->str('payment') !== '') {
            $where[] = 'o.payment_mode = ?';
            $args[] = $r->str('payment');
        }
        if ($r->str('from') !== '') {
            $where[] = 's.created_at >= ?';
            $args[] = $r->str('from') . ' 00:00:00';
        }
        if ($r->str('to') !== '') {
            $where[] = 's.created_at <= ?';
            $args[] = $r->str('to') . ' 23:59:59';
        }
        $q = $r->str('q');
        if ($q !== '') {
            $where[] = '(s.awb LIKE ? OR s.lr_no LIKE ? OR o.order_no LIKE ? OR o.consignee_name LIKE ? OR o.phone LIKE ?)';
            $like = '%' . $q . '%';
            array_push($args, $like, $like, $like, $like, $like);
        }
        $from = 'FROM shipments s JOIN orders o ON o.id = s.order_id WHERE ' . implode(' AND ', $where);
        $total = (int) DB::val('SELECT COUNT(1) ' . $from, $args);
        $page = max(1, (int) $r->get('page', 1));
        $rows = DB::all(
            'SELECT s.*, o.order_no, o.consignee_name, o.city, o.pincode, o.payment_mode, o.cod_amount, o.type ' . $from .
            ' ORDER BY s.id DESC LIMIT ' . self::PER_PAGE . ' OFFSET ' . (($page - 1) * self::PER_PAGE),
            $args
        );
        return $this->view('shipments/index', [
            'title' => 'Shipments', 'rows' => $rows, 'page' => $page, 'pages' => (int) ceil($total / self::PER_PAGE), 'total' => $total,
            'f' => ['status' => $status, 'courier' => $r->str('courier'), 'payment' => $r->str('payment'), 'from' => $r->str('from'), 'to' => $r->str('to'), 'q' => $q],
            'couriers' => DB::all('SELECT code, label FROM courier_accounts ORDER BY priority'),
        ]);
    }

    public function show(Request $r, array $p): string
    {
        $s = $this->find((int) $p['id']);
        $order = DB::one('SELECT * FROM orders WHERE id = ?', [$s['order_id']]);
        return $this->view('shipments/show', [
            'title' => 'Shipment ' . $s['awb'], 's' => $s, 'order' => $order,
            'events' => DB::all('SELECT * FROM tracking_events WHERE shipment_id = ? ORDER BY event_time DESC, id DESC', [$s['id']]),
            'ndr' => DB::all('SELECT * FROM ndr_cases WHERE shipment_id = ? ORDER BY attempt_no', [$s['id']]),
            'courier' => DB::one('SELECT label, mode FROM courier_accounts WHERE code = ?', [$s['courier_code']]),
            'cod' => DB::one('SELECT * FROM cod_remittances WHERE shipment_id = ?', [$s['id']]),
            'quote' => json_decode((string) $s['quote_json'], true) ?: [],
        ]);
    }

    public function cancel(Request $r, array $p): void
    {
        try {
            BookingService::cancel((int) $p['id']);
            flash('success', 'Shipment cancelled and the amount refunded to the wallet.');
        } catch (\Throwable $e) {
            flash('error', $e->getMessage());
        }
        redirect('/shipments/' . (int) $p['id']);
    }

    public function refresh(Request $r, array $p): void
    {
        $s = $this->find((int) $p['id']);
        try {
            $n = TrackingService::sync($s);
            flash('success', $n > 0 ? "$n new tracking updates received." : 'Tracking is already up to date.');
        } catch (\Throwable $e) {
            flash('error', 'Tracking refresh failed: ' . $e->getMessage());
        }
        redirect('/shipments/' . $s['id']);
    }

    public function refreshAll(Request $r, array $p): void
    {
        $res = TrackingService::syncAll();
        flash($res['errors'] ? 'error' : 'success', "{$res['checked']} shipments checked, {$res['events']} new updates." .
            ($res['errors'] ? ' Errors: ' . implode(' | ', array_slice($res['errors'], 0, 3)) : ''));
        redirect('/shipments');
    }

    public function label(Request $r, array $p): string
    {
        $s = $this->find((int) $p['id']);
        $order = DB::one('SELECT * FROM orders WHERE id = ?', [$s['order_id']]);
        $wh = DB::one('SELECT * FROM warehouses WHERE id = ?', [$order['warehouse_id']]) ?: [];
        $custom = Registry::get($s['courier_code'])->labelHtml($s, $order);
        if ($custom !== null) {
            return $custom;
        }
        return \App\Core\View::render('shipments/label', [
            's' => $s, 'order' => $order, 'wh' => $wh, 'boxes' => DB::all('SELECT * FROM order_boxes WHERE order_id = ?', [$order['id']]),
            'items' => DB::all('SELECT * FROM order_items WHERE order_id = ?', [$order['id']]),
            'courierLabel' => (string) DB::val('SELECT label FROM courier_accounts WHERE code = ?', [$s['courier_code']]),
        ], '');
    }

    /** Printable pickup manifest: ?ids=1,2,3 or ?date=YYYY-MM-DD&courier=code */
    public function manifest(Request $r, array $p): string
    {
        $where = "s.status <> 'cancelled'";
        $args = [];
        $ids = array_filter(array_map('intval', explode(',', $r->str('ids'))));
        if ($ids) {
            $where .= ' AND s.id IN (' . implode(',', $ids) . ')';
        } else {
            $date = $r->str('date', today());
            $where .= ' AND s.created_at >= ? AND s.created_at <= ?';
            array_push($args, $date . ' 00:00:00', $date . ' 23:59:59');
            if ($r->str('courier') !== '') {
                $where .= ' AND s.courier_code = ?';
                $args[] = $r->str('courier');
            }
        }
        $rows = DB::all(
            "SELECT s.*, o.order_no, o.consignee_name, o.pincode, o.city, o.payment_mode, o.cod_amount, o.dead_weight FROM shipments s JOIN orders o ON o.id = s.order_id WHERE $where ORDER BY s.courier_code, s.id",
            $args
        );
        return \App\Core\View::render('shipments/manifest', [
            'rows' => $rows, 'date' => $r->str('date', today()),
            'labels' => array_column(DB::all('SELECT code, label FROM courier_accounts'), 'label', 'code'),
        ], '');
    }

    private function find(int $id): array
    {
        $s = DB::one('SELECT * FROM shipments WHERE id = ?', [$id]);
        if (!$s) {
            http_response_code(404);
            exit('Shipment not found.');
        }
        return $s;
    }
}
