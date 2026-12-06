<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\Auth;
use App\Core\DB;
use App\Couriers\CourierException;
use App\Couriers\Registry;

final class BookingService
{
    public static function orderParts(int $orderId): array
    {
        $order = DB::one('SELECT * FROM orders WHERE id = ?', [$orderId]);
        if (!$order) {
            throw new \RuntimeException('Order not found.');
        }
        return [
            $order,
            DB::all('SELECT * FROM order_boxes WHERE order_id = ? ORDER BY id', [$orderId]),
            DB::all('SELECT * FROM order_items WHERE order_id = ? ORDER BY id', [$orderId]),
            DB::one('SELECT * FROM warehouses WHERE id = ?', [$order['warehouse_id']]) ?: [],
        ];
    }

    /** Book an order with a given courier code. Pass null to auto-assign (uses rules + auto_assign_mode). */
    public static function book(int $orderId, ?string $courierCode): int
    {
        [$order, $boxes, $items, $wh] = self::orderParts($orderId);
        if ($order['status'] !== 'new') {
            throw new \RuntimeException('This order is already booked or cancelled.');
        }
        if (!$wh) {
            throw new \RuntimeException('The order\'s pickup warehouse was not found.');
        }

        $res = RateService::optionsForOrder($order, $boxes);
        if (!$res['options']) {
            $why = $res['rejected'] ? ' (' . implode('; ', array_map(static fn($r) => $r['label'] . ': ' . $r['reason'], $res['rejected'])) . ')' : '';
            throw new \RuntimeException('No eligible courier' . $why);
        }
        $chosen = null;
        foreach ($res['options'] as $o) {
            if ($courierCode === null || $o['code'] === $courierCode) {
                $chosen = $o;
                break;
            }
        }
        if (!$chosen) {
            throw new \RuntimeException('The selected courier is not eligible for this order.');
        }

        if (!$chosen['bookable']) {
            throw new \RuntimeException($chosen['label'] . ': multi-box booking is not available yet (quote only). Pick another courier or split into single-box orders.');
        }
        $quote = $chosen['quote'];
        if (Wallet::balance() + 0.0001 < $quote['total']) {
            throw new InsufficientBalance(sprintf(
                'Insufficient wallet balance. This booking needs %s, available %s.',
                money($quote['total']),
                money(Wallet::balance())
            ));
        }

        $courier = Registry::get($chosen['code']);
        $resp = $courier->book($order, $boxes, $items, $wh, $quote);   // external call, outside DB transaction

        try {
            $shipmentId = DB::tx(function () use ($order, $chosen, $quote, $resp) {
                $id = DB::insert('shipments', [
                    'order_id' => $order['id'],
                    'courier_code' => $chosen['code'],
                    'awb' => $resp['awb'],
                    'lr_no' => $resp['lr_no'] ?? null,
                    'status' => 'booked',
                    'status_text' => 'Shipment booked',
                    'charged_weight' => $quote['chargeable_weight'],
                    'freight' => $quote['freight'] + $quote['fuel'],
                    'cod_charge' => $quote['cod'],
                    'other_charges' => $quote['other'],
                    'gst' => $quote['gst'],
                    'total_charge' => $quote['total'],
                    'rto_charge' => round(($quote['freight'] + $quote['fuel']) * ($quote['rto_pct'] ?? 100) / 100, 2),
                    'quote_json' => json_encode($quote),
                    'expected_delivery' => $resp['expected_delivery'] ?? null,
                    'last_event_at' => now(),
                    'last_remark' => 'Shipment booked',
                    'raw_json' => json_encode($resp['raw'] ?? []),
                    'created_by' => Auth::id(),
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
                DB::update('orders', ['status' => 'booked', 'updated_at' => now()], 'id = ?', [$order['id']]);
                Wallet::debit($quote['total'], 'Freight - ' . $resp['awb'] . ' (' . $order['order_no'] . ')', 'shipment', $id);
                DB::insert('tracking_events', [
                    'shipment_id' => $id, 'status' => 'booked', 'location' => '', 'remark' => 'Shipment booked from panel',
                    'event_time' => now(), 'created_at' => now(),
                ]);
                if ($order['payment_mode'] === 'cod' && (float) $order['cod_amount'] > 0) {
                    DB::insert('cod_remittances', [
                        'shipment_id' => $id, 'cod_amount' => $order['cod_amount'], 'deduction' => 0,
                        'remit_amount' => $order['cod_amount'], 'status' => 'pending',
                        'created_at' => now(), 'updated_at' => now(),
                    ]);
                }
                return $id;
            });
        } catch (\Throwable $e) {
            // Courier booking succeeded but our DB failed: try to cancel at the courier so nothing is left dangling.
            try {
                $courier->cancel(['awb' => $resp['awb'], 'lr_no' => $resp['lr_no'] ?? null, 'courier_code' => $chosen['code']]);
            } catch (\Throwable) {
            }
            throw $e;
        }
        audit('shipment.book', $order['order_no'] . ' -> ' . $chosen['code'] . ' ' . $resp['awb']);
        return $shipmentId;
    }

    public static function cancel(int $shipmentId): void
    {
        $s = DB::one('SELECT * FROM shipments WHERE id = ?', [$shipmentId]);
        if (!$s) {
            throw new \RuntimeException('Shipment not found.');
        }
        if (!in_array($s['status'], ['booked', 'pickup_scheduled'], true)) {
            throw new \RuntimeException('A shipment cannot be cancelled after pickup. Please contact the courier.');
        }
        Registry::get($s['courier_code'])->cancel($s);
        DB::tx(function () use ($s) {
            DB::update('shipments', ['status' => 'cancelled', 'status_text' => 'Cancelled', 'cancelled_at' => now(), 'updated_at' => now()], 'id = ?', [$s['id']]);
            DB::update('orders', ['status' => 'new', 'updated_at' => now()], 'id = ?', [$s['order_id']]);
            DB::update('cod_remittances', ['status' => 'void', 'updated_at' => now()], "shipment_id = ? AND status = 'pending'", [$s['id']]);
            DB::insert('tracking_events', [
                'shipment_id' => $s['id'], 'status' => 'cancelled', 'location' => '', 'remark' => 'Cancelled from panel',
                'event_time' => now(), 'created_at' => now(),
            ]);
            if ((float) $s['total_charge'] > 0) {
                Wallet::credit((float) $s['total_charge'], 'Refund - cancelled ' . $s['awb'], 'shipment', (int) $s['id']);
            }
        });
        audit('shipment.cancel', $s['awb']);
    }
}
