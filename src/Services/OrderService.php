<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\Auth;
use App\Core\DB;

final class OrderService
{
    /** @return array{0:array,1:array} [errors, clean data] */
    public static function validate(array $in, ?int $editId = null): array
    {
        $err = [];
        $pay = in_array($in['payment_mode'] ?? '', ['prepaid', 'cod'], true) ? $in['payment_mode'] : 'prepaid';
        $toPay = !empty($in['to_pay']) || ($in['payment_mode'] ?? '') === 'topay' ? 1 : 0;   // To-Pay = consignee pays freight; can be prepaid or COD

        $phone = preg_replace('/\D/', '', (string) ($in['phone'] ?? ''));
        $phone = strlen($phone) === 12 && str_starts_with($phone, '91') ? substr($phone, 2) : $phone;
        if (!preg_match('/^[6-9]\d{9}$/', $phone)) {
            $err[] = 'Enter a valid 10-digit consignee mobile number.';
        }
        $pin = trim((string) ($in['pincode'] ?? ''));
        if (!preg_match('/^[1-9]\d{5}$/', $pin)) {
            $err[] = 'The delivery pincode must be 6 digits.';
        }
        $name = trim((string) ($in['consignee_name'] ?? ''));
        if ($name === '') {
            $err[] = 'Consignee name is required.';
        }
        $address = trim((string) ($in['address'] ?? ''));
        if (mb_strlen($address) < 5) {
            $err[] = 'Enter the full delivery address.';
        }
        $state = trim((string) ($in['state'] ?? ''));
        if ($state === '' && $pin !== '') {
            $state = Zones::info($pin)['state'];
        }
        $city = trim((string) ($in['city'] ?? ''));
        if ($city === '') {
            $err[] = 'City is required.';
        }
        if ($state === '') {
            $err[] = 'State is required.';
        }

        $wh = DB::one('SELECT id FROM warehouses WHERE id = ? AND active = 1', [(int) ($in['warehouse_id'] ?? 0)]);
        if (!$wh) {
            $err[] = 'Choose a pickup warehouse.';
        }

        $boxes = [];
        foreach ((array) ($in['boxes'] ?? []) as $b) {
            $row = [
                'qty' => max(1, (int) ($b['qty'] ?? 1)),
                'length' => (float) ($b['length'] ?? 0),
                'width' => (float) ($b['width'] ?? 0),
                'height' => (float) ($b['height'] ?? 0),
                'weight' => (float) ($b['weight'] ?? 0),
            ];
            if ($row['weight'] <= 0 && $row['length'] <= 0 && $row['width'] <= 0 && $row['height'] <= 0) {
                continue;   // blank row
            }
            if ($row['weight'] <= 0) {
                $err[] = 'Enter the weight (kg) of every box.';
            }
            if ($row['length'] <= 0 || $row['width'] <= 0 || $row['height'] <= 0) {
                $err[] = 'Enter the length, width and height (cm) of every box (for volumetric weight).';
            }
            $boxes[] = $row;
        }
        if (!$boxes) {
            $err[] = 'Enter details for at least one box.';
        }

        // no B2C/B2B choice: 1 box -> parcel + freight couriers, 2+ boxes -> multi-box capable couriers (column kept for rate rules)
        $type = array_sum(array_map(static fn($b) => $b['qty'], $boxes)) > 1 ? 'b2b' : 'b2c';

        $items = [];
        foreach ((array) ($in['items'] ?? []) as $i) {
            $nm = trim((string) ($i['name'] ?? ''));
            if ($nm === '') {
                continue;
            }
            $items[] = [
                'name' => mb_substr($nm, 0, 190),
                'sku' => trim((string) ($i['sku'] ?? '')) ?: null,
                'hsn' => trim((string) ($i['hsn'] ?? '')) ?: null,
                'qty' => max(1, (int) ($i['qty'] ?? 1)),
                'price' => max(0.0, (float) ($i['price'] ?? 0)),
            ];
        }
        if (!$items) {
            $err[] = 'Enter at least one product name.';
        }

        $itemsTotal = array_sum(array_map(static fn($i) => $i['qty'] * $i['price'], $items));
        $invoice = (float) ($in['invoice_value'] ?? 0);
        if ($invoice <= 0) {
            $invoice = $itemsTotal;
        }
        $cod = $pay === 'cod' ? (float) ($in['cod_amount'] ?? 0) : 0.0;
        if ($pay === 'cod' && $cod <= 0) {
            $cod = $invoice;
        }
        if ($pay === 'cod' && $cod <= 0) {
            $err[] = 'Enter the COD amount.';
        }
        if ($invoice <= 0) {
            $err[] = 'Enter the invoice / product value.';
        }
        $ewb = trim((string) ($in['ewaybill_no'] ?? ''));
        if ($invoice > Settings::num('ewaybill_threshold') && $ewb === '') {
            $err[] = 'Invoice value ' . money(Settings::num('ewaybill_threshold')) . ' is above the threshold: an e-way bill number is required.';
        }

        $orderNo = trim((string) ($in['order_no'] ?? ''));
        if ($orderNo !== '' && (int) DB::val('SELECT COUNT(1) FROM orders WHERE order_no = ? AND id <> ?', [$orderNo, (int) $editId]) > 0) {
            $err[] = "Order ID '$orderNo' already exists.";
        }

        $clean = [
            'order_no' => $orderNo,
            'type' => $type,
            'payment_mode' => $pay,
            'to_pay' => $toPay,
            'cod_amount' => round($cod, 2),
            'invoice_value' => round($invoice, 2),
            'invoice_no' => trim((string) ($in['invoice_no'] ?? '')) ?: null,
            'ewaybill_no' => $ewb ?: null,
            'warehouse_id' => (int) ($in['warehouse_id'] ?? 0),
            'consignee_name' => mb_substr($name, 0, 150),
            'consignee_company' => trim((string) ($in['consignee_company'] ?? '')) ?: null,
            'phone' => $phone,
            'alt_phone' => preg_replace('/\D/', '', (string) ($in['alt_phone'] ?? '')) ?: null,
            'email' => trim((string) ($in['email'] ?? '')) ?: null,
            'gstin' => strtoupper(trim((string) ($in['gstin'] ?? ''))) ?: null,
            'address' => mb_substr($address, 0, 500),
            'landmark' => trim((string) ($in['landmark'] ?? '')) ?: null,
            'city' => mb_substr($city, 0, 100),
            'state' => mb_substr($state, 0, 100),
            'pincode' => $pin,
            'remarks' => trim((string) ($in['remarks'] ?? '')) ?: null,
            'boxes' => $boxes,
            'items' => $items,
        ];
        return [array_values(array_unique($err)), $clean];
    }

    public static function create(array $clean, string $source = 'manual'): int
    {
        return DB::tx(function () use ($clean, $source) {
            $dead = array_sum(array_map(static fn($b) => $b['qty'] * $b['weight'], $clean['boxes']));
            $orderNo = $clean['order_no'];
            $row = $clean;
            unset($row['boxes'], $row['items']);
            $row += [
                'dead_weight' => round($dead, 3), 'status' => 'new', 'source' => $source,
                'created_by' => Auth::id(), 'created_at' => now(), 'updated_at' => now(),
            ];
            $row['order_no'] = $orderNo !== '' ? $orderNo : 'TMP' . bin2hex(random_bytes(5));
            $id = DB::insert('orders', $row);
            if ($orderNo === '') {
                DB::update('orders', ['order_no' => 'SD' . date('ymd') . '-' . str_pad((string) $id, 4, '0', STR_PAD_LEFT)], 'id = ?', [$id]);
            }
            foreach ($clean['boxes'] as $b) {
                DB::insert('order_boxes', ['order_id' => $id] + $b);
            }
            foreach ($clean['items'] as $i) {
                DB::insert('order_items', ['order_id' => $id] + $i);
            }
            return $id;
        });
    }

    /** Only orders with status "new" can be edited. An empty order no keeps the old one. */
    public static function update(int $id, array $clean): void
    {
        DB::tx(function () use ($id, $clean) {
            $cur = DB::one('SELECT * FROM orders WHERE id = ?', [$id]);
            if (!$cur || $cur['status'] !== 'new') {
                throw new \RuntimeException('Only a "New" order can be edited.');
            }
            $dead = array_sum(array_map(static fn($b) => $b['qty'] * $b['weight'], $clean['boxes']));
            $row = $clean;
            unset($row['boxes'], $row['items']);
            if ($row['order_no'] === '') {
                $row['order_no'] = $cur['order_no'];
            }
            $row['dead_weight'] = round($dead, 3);
            $row['updated_at'] = now();
            DB::update('orders', $row, 'id = ?', [$id]);
            DB::q('DELETE FROM order_boxes WHERE order_id = ?', [$id]);
            DB::q('DELETE FROM order_items WHERE order_id = ?', [$id]);
            foreach ($clean['boxes'] as $b) {
                DB::insert('order_boxes', ['order_id' => $id] + $b);
            }
            foreach ($clean['items'] as $i) {
                DB::insert('order_items', ['order_id' => $id] + $i);
            }
        });
    }
}
