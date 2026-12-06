<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\DB;
use App\Core\Request;
use App\Services\RateService;
use App\Services\Zones;

final class ToolsController extends Controller
{
    /** Rate calculator: compare all eligible couriers for a lane + parcel. */
    public function rates(Request $r, array $p): string
    {
        $wh = DB::one('SELECT * FROM warehouses WHERE active = 1 ORDER BY is_default DESC LIMIT 1');
        $res = null;
        $in = [
            'from' => $r->str('from', $wh['pincode'] ?? ''),
            'to' => $r->str('to'),
            'payment' => in_array($r->str('payment'), ['prepaid', 'cod'], true) ? $r->str('payment') : 'prepaid',
            'to_pay' => $r->get('to_pay') !== null,
            'value' => $r->num('value'),
        ];
        $boxes = [];
        foreach ((array) $r->get('boxes', []) as $b) {
            $row = [
                'qty' => max(1, (int) ($b['qty'] ?? 1)), 'length' => (float) ($b['length'] ?? 0), 'width' => (float) ($b['width'] ?? 0),
                'height' => (float) ($b['height'] ?? 0), 'weight' => (float) ($b['weight'] ?? 0),
            ];
            if ($row['weight'] > 0 || $row['length'] > 0 || $row['width'] > 0 || $row['height'] > 0) {
                $boxes[] = $row;
            }
        }
        $in['boxes'] = $boxes ?: [['qty' => 1, 'length' => 0, 'width' => 0, 'height' => 0, 'weight' => 0]];
        $error = null;
        if ($r->get('go') !== null) {
            if (!preg_match('/^[1-9]\d{5}$/', $in['from']) || !preg_match('/^[1-9]\d{5}$/', $in['to'])) {
                $error = 'Enter both pickup and delivery pincodes (6 digits).';
            } elseif (array_filter($boxes, static fn($b) => $b['weight'] <= 0) || !$boxes) {
                $error = 'Enter the actual weight (kg) of every box.';
            } else {
                $res = RateService::options([
                    'payment_mode' => $in['payment'],
                    'to_pay' => $in['to_pay'],
                    'cod_amount' => $in['payment'] === 'cod' ? $in['value'] : 0,
                    'invoice_value' => $in['value'],
                    'from_pin' => $in['from'],
                    'to_pin' => $in['to'],
                    'boxes' => $boxes,
                ]);
                $res['route'] = [Zones::info($in['from']), Zones::info($in['to'])];
            }
        }
        return $this->view('tools/rates', ['title' => 'Rate Calculator', 'in' => $in, 'res' => $res, 'error' => $error, 'zones' => Zones::names()]);
    }
}
