<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\Auth;
use App\Core\DB;
use App\Couriers\Registry;

final class NdrService
{
    /** $action: reattempt | rto | update */
    public static function act(int $caseId, string $action, array $payload): void
    {
        $case = DB::one('SELECT * FROM ndr_cases WHERE id = ?', [$caseId]);
        if (!$case) {
            throw new \RuntimeException('NDR case not found.');
        }
        if (!in_array($case['status'], ['open', 'reattempt'], true)) {
            throw new \RuntimeException('An action has already been taken on this NDR.');
        }
        $s = DB::one('SELECT * FROM shipments WHERE id = ?', [$case['shipment_id']]);
        $order = DB::one('SELECT * FROM orders WHERE id = ?', [$s['order_id']]);
        if (!in_array($action, ['reattempt', 'rto', 'update'], true)) {
            throw new \RuntimeException('Galat action.');
        }
        if ($action === 'reattempt' && empty($payload['date'])) {
            $payload['date'] = date('Y-m-d', strtotime('+1 day'));
        }

        Registry::get($s['courier_code'])->ndrAction($s, $case, $action, $payload);

        DB::tx(function () use ($case, $s, $order, $action, $payload) {
            $upd = [
                'action_note' => mb_substr((string) ($payload['note'] ?? ''), 0, 500),
                'actioned_by' => Auth::id(),
                'actioned_at' => now(),
                'updated_at' => now(),
            ];
            if (!empty($payload['new_phone'])) {
                $upd['new_phone'] = $payload['new_phone'];
                DB::update('orders', ['phone' => $payload['new_phone'], 'updated_at' => now()], 'id = ?', [$order['id']]);
            }
            if (!empty($payload['new_address'])) {
                $upd['new_address'] = $payload['new_address'];
                DB::update('orders', ['address' => $payload['new_address'], 'updated_at' => now()], 'id = ?', [$order['id']]);
            }
            if ($action === 'reattempt') {
                $upd['status'] = 'reattempt';
                $upd['reattempt_date'] = $payload['date'];
            } elseif ($action === 'rto') {
                $upd['status'] = 'rto';
                DB::update('shipments', [
                    'is_rto' => 1, 'status' => 'rto_initiated', 'status_text' => status_label('rto_initiated'),
                    'updated_at' => now(), 'last_event_at' => now(), 'last_remark' => 'RTO requested from panel',
                ], 'id = ?', [$s['id']]);
                DB::insert('tracking_events', [
                    'shipment_id' => $s['id'], 'status' => 'rto_initiated', 'location' => '',
                    'remark' => 'RTO requested from panel', 'event_time' => now(), 'created_at' => now(),
                ]);
            }
            DB::update('ndr_cases', $upd, 'id = ?', [$case['id']]);
        });

        if ($action === 'rto') {
            $fresh = DB::one('SELECT * FROM shipments WHERE id = ?', [$s['id']]);
            TrackingService::sync($fresh);   // charges RTO freight and voids COD remittance
        }
        audit('ndr.' . $action, $s['awb'] . ' case ' . $caseId);
    }
}
