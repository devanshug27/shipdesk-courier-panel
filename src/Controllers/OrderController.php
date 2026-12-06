<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\DB;
use App\Core\Request;
use App\Services\BookingService;
use App\Services\InsufficientBalance;
use App\Services\OrderService;
use App\Services\RateService;
use App\Services\Wallet;

final class OrderController extends Controller
{
    private const PER_PAGE = 25;

    public function index(Request $r, array $p): string
    {
        $tab = $r->str('tab', 'new');
        $q = $r->str('q');
        $where = ['1=1'];
        $args = [];
        if ($tab === 'new') {
            $where[] = "o.status = 'new'";
        } elseif ($tab === 'booked') {
            $where[] = "o.status = 'booked'";
        }
        if ($q !== '') {
            $where[] = '(o.order_no LIKE ? OR o.consignee_name LIKE ? OR o.phone LIKE ? OR o.invoice_no LIKE ? OR s.awb LIKE ?)';
            $like = '%' . $q . '%';
            array_push($args, $like, $like, $like, $like, $like);
        }
        if ($r->str('boxes') === 'single') {
            $where[] = "o.type = 'b2c'";
        } elseif ($r->str('boxes') === 'multi') {
            $where[] = "o.type = 'b2b'";
        }
        $from = 'FROM orders o LEFT JOIN shipments s ON s.order_id = o.id AND s.status <> \'cancelled\' LEFT JOIN warehouses w ON w.id = o.warehouse_id WHERE ' . implode(' AND ', $where);
        $total = (int) DB::val('SELECT COUNT(1) ' . $from, $args);
        $page = max(1, (int) $r->get('page', 1));
        $rows = DB::all(
            'SELECT o.*, s.id AS shipment_id, s.awb, s.courier_code, s.status AS ship_status, w.name AS warehouse_name ' . $from .
            ' ORDER BY o.id DESC LIMIT ' . self::PER_PAGE . ' OFFSET ' . (($page - 1) * self::PER_PAGE),
            $args
        );
        $counts = [
            'new' => (int) DB::val("SELECT COUNT(1) FROM orders WHERE status = 'new'"),
            'booked' => (int) DB::val("SELECT COUNT(1) FROM orders WHERE status = 'booked'"),
            'all' => (int) DB::val('SELECT COUNT(1) FROM orders'),
        ];
        return $this->view('orders/index', [
            'title' => 'Orders', 'rows' => $rows, 'tab' => $tab, 'q' => $q, 'counts' => $counts,
            'page' => $page, 'pages' => (int) ceil($total / self::PER_PAGE), 'total' => $total, 'boxesF' => $r->str('boxes'),
        ]);
    }

    public function createForm(Request $r, array $p): string
    {
        $wh = DB::all('SELECT * FROM warehouses WHERE active = 1 ORDER BY is_default DESC, name');
        return $this->view('orders/create', [
            'title' => 'New Order', 'warehouses' => $wh, 'states' => indian_states(),
            'zoho' => \App\Services\ZohoInventory::isConfigured(),
        ]);
    }

    public function store(Request $r, array $p): void
    {
        [$errors, $clean] = OrderService::validate($r->body);
        if ($errors) {
            foreach ($errors as $e) {
                flash('error', $e);
            }
            $this->remember($r->body);
            redirect('/orders/create');
        }
        $id = OrderService::create($clean);
        $this->forget();
        audit('order.create', $clean['consignee_name'] . ' #' . $id);
        flash('success', 'Order created. Now choose a courier below and book it.');
        redirect('/orders/' . $id);
    }

    /** JSON: look up a Zoho Inventory document by number and return order-form fields. */
    public function zohoLookup(Request $r, array $p): string
    {
        $no = trim($r->str('no'));
        if ($no === '') {
            return $this->json(['ok' => false, 'error' => 'Enter a number.'], 422);
        }
        if (!\App\Services\ZohoInventory::isConfigured()) {
            return $this->json(['ok' => false, 'error' => 'Zoho Inventory is not connected (Setup > Zoho Inventory).'], 200);
        }
        try {
            $d = \App\Services\ZohoInventory::lookup($no);
        } catch (\Throwable $e) {
            return $this->json(['ok' => false, 'error' => $e->getMessage()]);
        }
        if (!$d) {
            return $this->json(['ok' => false, 'error' => "No invoice, sales order, delivery challan or credit note found for '$no'."]);
        }
        $d['exists'] = (int) DB::val('SELECT COUNT(1) FROM orders WHERE order_no = ?', [$no]) > 0;
        return $this->json(['ok' => true, 'data' => $d]);
    }

    public function editForm(Request $r, array $p): string
    {
        [$order, $boxes, $items] = BookingService::orderParts((int) $p['id']);
        if ($order['status'] !== 'new') {
            flash('error', 'Only a "New" order can be edited.');
            redirect('/orders/' . (int) $order['id']);
        }
        // show the input from the previous validation error if there is one, otherwise the order's data
        if (empty($_SESSION['old'])) {
            $this->remember($order);
        }
        $wh = DB::all('SELECT * FROM warehouses WHERE active = 1 OR id = ? ORDER BY is_default DESC, name', [$order['warehouse_id']]);
        $html = $this->view('orders/create', [
            'title' => 'Order edit: ' . $order['order_no'], 'warehouses' => $wh, 'states' => indian_states(),
            'edit' => $order, 'prefill' => ['boxes' => $boxes, 'items' => $items],
            'zoho' => \App\Services\ZohoInventory::isConfigured(),
        ]);
        $this->forget();
        return $html;
    }

    public function update(Request $r, array $p): void
    {
        $id = (int) $p['id'];
        $cur = DB::one('SELECT * FROM orders WHERE id = ?', [$id]);
        if (!$cur || $cur['status'] !== 'new') {
            flash('error', 'Only a "New" order can be edited.');
            redirect('/orders');
        }
        $in = $r->body;
        [$errors, $clean] = OrderService::validate($in, $id);
        if ($errors) {
            foreach ($errors as $e) {
                flash('error', $e);
            }
            $this->remember($r->body);
            redirect('/orders/' . $id . '/edit');
        }
        OrderService::update($id, $clean);
        $this->forget();
        audit('order.edit', $cur['order_no'] . ' #' . $id);
        flash('success', 'Order updated.');
        redirect('/orders/' . $id);
    }

    public function show(Request $r, array $p): string
    {
        [$order, $boxes, $items, $wh] = BookingService::orderParts((int) $p['id']);
        $shipment = DB::one("SELECT * FROM shipments WHERE order_id = ? AND status <> 'cancelled' ORDER BY id DESC LIMIT 1", [$order['id']]);
        $history = DB::all('SELECT * FROM shipments WHERE order_id = ? ORDER BY id DESC', [$order['id']]);
        $rates = null;
        if ($order['status'] === 'new') {
            $rates = RateService::optionsForOrder($order, $boxes);
        }
        return $this->view('orders/show', [
            'title' => 'Order ' . $order['order_no'], 'order' => $order, 'boxes' => $boxes, 'items' => $items,
            'wh' => $wh, 'shipment' => $shipment, 'history' => $history, 'rates' => $rates, 'balance' => Wallet::balance(),
            'labels' => array_column(DB::all('SELECT code, label FROM courier_accounts'), 'label', 'code'),
        ]);
    }

    public function book(Request $r, array $p): void
    {
        $courier = $r->str('courier');
        try {
            $sid = BookingService::book((int) $p['id'], ($courier === '' || $courier === 'auto') ? null : $courier);
            flash('success', 'Shipment booked.');
            redirect('/shipments/' . $sid);
        } catch (InsufficientBalance $e) {
            flash('error', $e->getMessage());
        } catch (\RuntimeException $e) {
            flash('error', $e->getMessage());
        }
        redirect('/orders/' . (int) $p['id']);
    }

    public function delete(Request $r, array $p): void
    {
        $o = DB::one('SELECT * FROM orders WHERE id = ?', [(int) $p['id']]);
        if (!$o || $o['status'] !== 'new') {
            flash('error', 'Only a "New" order can be deleted.');
            redirect('/orders');
        }
        DB::tx(function () use ($o) {
            DB::q('DELETE FROM order_boxes WHERE order_id = ?', [$o['id']]);
            DB::q('DELETE FROM order_items WHERE order_id = ?', [$o['id']]);
            DB::q('DELETE FROM orders WHERE id = ?', [$o['id']]);
        });
        audit('order.delete', $o['order_no']);
        flash('success', 'Order deleted.');
        redirect('/orders');
    }

    public function importForm(Request $r, array $p): string
    {
        return $this->view('orders/import', ['title' => 'Bulk Order Import', 'result' => null]);
    }

    public function sample(Request $r, array $p): string
    {
        return $this->csv('orders-sample.csv', self::CSV_COLS, [[
            '', 'cod', 1500, 1500, 'Sample Customer', '9876543210', '12 Sample Lane', '141114', 'Ludhiana', 'Punjab',
            1.2, 30, 20, 10, 1, 'Sample item', '', 'Main Warehouse',
        ]]);
    }

    private const CSV_COLS = [
        'order_no', 'payment_mode', 'cod_amount', 'invoice_value', 'consignee_name', 'phone', 'address', 'pincode', 'city', 'state',
        'weight_kg', 'length_cm', 'width_cm', 'height_cm', 'qty', 'product_name', 'ewaybill_no', 'warehouse',
    ];

    public function import(Request $r, array $p): string
    {
        $f = $r->file('csv');
        if (!$f || $f['size'] > 2 * 1024 * 1024) {
            flash('error', 'Choose a CSV file (under 2 MB).');
            redirect('/orders/import');
        }
        $h = fopen($f['tmp_name'], 'r');
        $head = fgetcsv($h);
        if (!$head) {
            flash('error', 'The file is empty.');
            redirect('/orders/import');
        }
        $head = array_map(static fn($x) => strtolower(trim(preg_replace('/^\xEF\xBB\xBF/', '', (string) $x))), $head);
        $warehouses = DB::all('SELECT * FROM warehouses WHERE active = 1 ORDER BY is_default DESC');
        $created = 0;
        $errors = [];
        $line = 1;
        while (($row = fgetcsv($h)) !== false) {
            $line++;
            if (count(array_filter($row, static fn($v) => trim((string) $v) !== '')) === 0) {
                continue;
            }
            $d = [];
            foreach ($head as $i => $col) {
                $d[$col] = $row[$i] ?? '';
            }
            $whId = 0;
            foreach ($warehouses as $w) {
                if (trim((string) ($d['warehouse'] ?? '')) !== '' && strcasecmp($w['name'], trim($d['warehouse'])) === 0) {
                    $whId = (int) $w['id'];
                }
            }
            if (!$whId && $warehouses) {
                $whId = (int) $warehouses[0]['id'];
            }
            $in = [
                'order_no' => $d['order_no'] ?? '', 'payment_mode' => strtolower($d['payment_mode'] ?? 'prepaid'),
                'cod_amount' => $d['cod_amount'] ?? 0, 'invoice_value' => $d['invoice_value'] ?? 0, 'consignee_name' => $d['consignee_name'] ?? '',
                'phone' => $d['phone'] ?? '', 'address' => $d['address'] ?? '', 'pincode' => $d['pincode'] ?? '', 'city' => $d['city'] ?? '',
                'state' => $d['state'] ?? '', 'ewaybill_no' => $d['ewaybill_no'] ?? '', 'warehouse_id' => $whId,
                'boxes' => [[
                    'qty' => $d['qty'] ?? 1, 'weight' => $d['weight_kg'] ?? 0, 'length' => $d['length_cm'] ?? 0,
                    'width' => $d['width_cm'] ?? 0, 'height' => $d['height_cm'] ?? 0,
                ]],
                'items' => [['name' => $d['product_name'] ?? '', 'qty' => 1, 'price' => $d['invoice_value'] ?? 0]],
            ];
            [$errs, $clean] = OrderService::validate($in);
            if ($errs) {
                $errors[] = ['line' => $line, 'errors' => $errs];
                continue;
            }
            OrderService::create($clean, 'import');
            $created++;
        }
        fclose($h);
        audit('order.import', "$created orders, " . count($errors) . ' errors');
        return $this->view('orders/import', ['title' => 'Bulk Order Import', 'result' => ['created' => $created, 'errors' => $errors]]);
    }
}
