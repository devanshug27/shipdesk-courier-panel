<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\DB;
use App\Core\Request;
use App\Services\NdrService;
use App\Services\SlaService;

final class NdrController extends Controller
{
    public function index(Request $r, array $p): string
    {
        $tab = $r->str('tab', 'open');
        $map = ['open' => ['open'], 'reattempt' => ['reattempt'], 'rto' => ['rto'], 'resolved' => ['resolved']];
        $statuses = $map[$tab] ?? $map['open'];
        $rows = DB::all(
            'SELECT n.*, s.awb, s.courier_code, s.status AS ship_status, o.order_no, o.consignee_name, o.phone, o.address, o.city, o.pincode, o.payment_mode, o.cod_amount
             FROM ndr_cases n JOIN shipments s ON s.id = n.shipment_id JOIN orders o ON o.id = s.order_id
             WHERE n.status IN (' . implode(',', array_fill(0, count($statuses), '?')) . ') ORDER BY n.created_at DESC LIMIT 200',
            $statuses
        );
        $counts = [];
        foreach (DB::all('SELECT status, COUNT(1) c FROM ndr_cases GROUP BY status') as $c) {
            $counts[$c['status']] = (int) $c['c'];
        }
        return $this->view('ndr/index', [
            'title' => 'NDR', 'rows' => $rows, 'tab' => $tab, 'counts' => $counts,
            'labels' => array_column(DB::all('SELECT code, label FROM courier_accounts'), 'label', 'code'),
        ]);
    }

    public function act(Request $r, array $p): void
    {
        $action = $r->str('action');
        try {
            NdrService::act((int) $p['id'], $action, [
                'note' => $r->str('note'),
                'new_phone' => preg_replace('/\D/', '', $r->str('new_phone')),
                'new_address' => $r->str('new_address'),
                'date' => $r->str('date'),
            ]);
            flash('success', match ($action) {
                'reattempt' => 'Reattempt request sent to the courier.',
                'rto' => 'RTO requested. RTO freight deducted from the wallet.',
                default => 'Details updated.',
            });
        } catch (\Throwable $e) {
            flash('error', $e->getMessage());
        }
        redirect('/ndr?tab=' . ($r->str('tab') ?: 'open'));
    }

    public function sla(Request $r, array $p): string
    {
        return $this->view('ndr/sla', [
            'title' => 'SLA Breaches', 'breaches' => SlaService::breaches(), 'cats' => SlaService::categories(),
            'tab' => $r->str('tab', 'pickup_overdue'),
            'labels' => array_column(DB::all('SELECT code, label FROM courier_accounts'), 'label', 'code'),
        ]);
    }
}
