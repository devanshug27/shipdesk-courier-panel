<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\DB;
use App\Couriers\Registry;

final class TrackingService
{
    /** Pulls tracking from the courier and updates shipment, NDR cases, COD remittance and RTO charges. Returns number of new events. */
    public static function sync(array $s): int
    {
        if (!is_active_shipment_status($s['status'])) {
            return 0;
        }
        $events = Registry::get($s['courier_code'])->track($s);
        $new = 0;
        foreach ($events as $e) {
            $exists = DB::val(
                'SELECT COUNT(1) FROM tracking_events WHERE shipment_id = ? AND event_time = ? AND status = ?',
                [$s['id'], $e['time'], $e['status']]
            );
            if ((int) $exists === 0) {
                DB::insert('tracking_events', [
                    'shipment_id' => $s['id'], 'status' => $e['status'], 'location' => $e['location'] ?? '',
                    'remark' => $e['remark'] ?? '', 'event_time' => $e['time'], 'created_at' => now(),
                ]);
                $new++;
            }
        }
        if (!$events) {
            return 0;
        }
        usort($events, static fn($a, $b) => strcmp($a['time'], $b['time']));
        $last = end($events);

        $attempts = 0;
        $pickedUp = null;
        $deliveredAt = null;
        foreach ($events as $e) {
            if ($e['status'] === 'undelivered') {
                $attempts++;
            }
            if ($e['status'] === 'picked_up' && !$pickedUp) {
                $pickedUp = $e['time'];
            }
            if ($e['status'] === 'delivered') {
                $deliveredAt = $e['time'];
            }
        }
        $isRto = in_array($last['status'], ['rto_initiated', 'rto_in_transit', 'rto_delivered'], true) ? 1 : (int) $s['is_rto'];

        DB::tx(function () use ($s, $last, $attempts, $pickedUp, $deliveredAt, $isRto, $events) {
            DB::update('shipments', [
                'status' => $last['status'],
                'status_text' => status_label($last['status']),
                'last_event_at' => $last['time'],
                'last_remark' => mb_substr((string) ($last['remark'] ?? ''), 0, 255),
                'attempts' => $attempts,
                'picked_up_at' => $s['picked_up_at'] ?: $pickedUp,
                'delivered_at' => $last['status'] === 'delivered' ? $deliveredAt : $s['delivered_at'],
                'is_rto' => $isRto,
                'updated_at' => $s['is_rto'] || !$isRto ? $s['updated_at'] : now(),
            ], 'id = ?', [$s['id']]);

            // One NDR case per failed attempt
            $n = 0;
            foreach ($events as $e) {
                if ($e['status'] !== 'undelivered') {
                    continue;
                }
                $n++;
                $has = DB::val('SELECT COUNT(1) FROM ndr_cases WHERE shipment_id = ? AND attempt_no = ?', [$s['id'], $n]);
                if ((int) $has === 0) {
                    DB::insert('ndr_cases', [
                        'shipment_id' => $s['id'], 'attempt_no' => $n, 'reason' => $e['remark'] ?? 'Delivery failed',
                        'status' => 'open', 'created_at' => $e['time'], 'updated_at' => now(),
                    ]);
                }
            }
            if ($last['status'] === 'delivered') {
                DB::update('ndr_cases', ['status' => 'resolved', 'updated_at' => now()], "shipment_id = ? AND status IN ('open','reattempt')", [$s['id']]);
                $days = (int) Settings::get('cod_remit_days');
                DB::update(
                    'cod_remittances',
                    ['due_date' => date('Y-m-d', strtotime($deliveredAt . " +$days days")), 'updated_at' => now()],
                    "shipment_id = ? AND status = 'pending' AND due_date IS NULL",
                    [$s['id']]
                );
            }
            if ($isRto) {
                DB::update('cod_remittances', ['status' => 'void', 'updated_at' => now()], "shipment_id = ? AND status = 'pending'", [$s['id']]);
                DB::update('ndr_cases', ['status' => 'rto', 'updated_at' => now()], "shipment_id = ? AND status IN ('open','reattempt')", [$s['id']]);
                if (!(int) $s['rto_charged'] && (float) $s['rto_charge'] > 0) {
                    Wallet::debit((float) $s['rto_charge'], 'RTO freight - ' . $s['awb'], 'shipment', (int) $s['id'], true);
                    DB::update('shipments', ['rto_charged' => 1], 'id = ?', [$s['id']]);
                }
            }
        });
        return $new;
    }

    public static function syncAll(int $limit = 300): array
    {
        $rows = DB::all(
            "SELECT * FROM shipments WHERE status NOT IN ('delivered','rto_delivered','cancelled','lost') ORDER BY last_event_at ASC LIMIT " . (int) $limit
        );
        $out = ['checked' => 0, 'events' => 0, 'errors' => []];
        foreach ($rows as $s) {
            $out['checked']++;
            try {
                $out['events'] += self::sync($s);
            } catch (\Throwable $e) {
                $out['errors'][] = $s['awb'] . ': ' . $e->getMessage();
            }
        }
        return $out;
    }
}
