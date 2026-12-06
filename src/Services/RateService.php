<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\DB;
use App\Couriers\BaseCourier;
use App\Couriers\Registry;

final class RateService
{
    /** Dead / volumetric / chargeable weight for a list of boxes [{qty,length,width,height,weight}] */
    public static function weights(array $boxes, float $divisor, string $type = 'b2c'): array
    {
        $dead = 0.0;
        $vol = 0.0;
        foreach ($boxes as $b) {
            $q = max(1, (int) $b['qty']);
            $dead += $q * (float) $b['weight'];
            $vol += $q * ((float) $b['length'] * (float) $b['width'] * (float) $b['height']) / max(1.0, $divisor);
        }
        $chargeable = max($dead, $vol);
        if ($type === 'b2c') {
            $chargeable = max($chargeable, 0.5);
        }
        return ['dead' => round($dead, 3), 'volumetric' => round($vol, 3), 'chargeable' => round($chargeable, 3)];
    }

    /** Expand [{qty,...}] rows into one entry per physical box. */
    public static function physicalBoxes(array $boxes): array
    {
        $out = [];
        foreach ($boxes as $b) {
            for ($i = 0, $n = max(1, (int) $b['qty']); $i < $n; $i++) {
                $out[] = [
                    'length' => (float) $b['length'], 'width' => (float) $b['width'],
                    'height' => (float) $b['height'], 'weight' => (float) $b['weight'],
                ];
            }
        }
        return $out;
    }

    /** Chargeable weight (kg) of ONE box for a parcel courier: max(dead, volumetric), min 0.5 kg. */
    public static function boxChargeable(array $box, float $divisor): float
    {
        $vol = $box['length'] * $box['width'] * $box['height'] / max(1.0, $divisor);
        return round(max($box['weight'], $vol, 0.5), 3);
    }

    /**
     * Per-box billing (Delhivery B2C only: each box = its own waybill): quote every box on its own weight/dimensions and add them up.
     * COD fee is applied once (on the first box). Returns null if any box has no quote.
     */
    private static function perBoxQuote(BaseCourier $courier, array $ctx, array $phys, float $divisor): ?array
    {
        $sum = null;
        foreach ($phys as $i => $box) {
            $c = $ctx;
            $c['boxes'] = [['qty' => 1] + $box];
            $c['chargeable_weight'] = self::boxChargeable($box, $divisor);
            if ($i > 0 && $ctx['payment_mode'] === 'cod') {
                $c['payment_mode'] = 'prepaid';
                $c['cod_amount'] = 0.0;
            }
            $q = $courier->quote($c);
            if (!$q) {
                return null;
            }
            if ($sum === null) {
                $sum = $q;
                continue;
            }
            foreach (['freight', 'cod', 'fuel', 'other', 'subtotal', 'gst', 'total', 'chargeable_weight'] as $k) {
                $sum[$k] = round($sum[$k] + $q[$k], 3);
            }
            $sum['tat_days'] = max((int) $sum['tat_days'], (int) $q['tat_days']);
        }
        return $sum;
    }

    /**
     * All couriers that can carry this shipment, with price, plus the ones rejected and why.
     * No B2C/B2B split: 1 box -> every courier; 2+ boxes -> couriers with supportsMultiBox() (Delhivery B2C is quoted per box and summed,
     * the others on the total weight). To-Pay is only a flag ($in['to_pay']): it never hides a courier; couriers with supportsToPay() will add a To-Pay charge (not configured yet).
     * $in: payment_mode, cod_amount, invoice_value, from_pin, to_pin, to_state, boxes[]
     */
    public static function options(array $in): array
    {
        $zone = Zones::zone($in['from_pin'], $in['to_pin']);
        $toState = $in['to_state'] ?? Zones::info($in['to_pin'])['state'];
        $options = [];
        $rejected = [];
        $phys = self::physicalBoxes($in['boxes']);
        $multi = count($phys) > 1;
        $in['type'] = $multi ? 'b2b' : 'b2c';   // only used by rate rules ("single box" / "multi box")

        foreach (Registry::enabled() as $courier) {
            /** @var BaseCourier $courier */
            $acc = $courier->account();
            $perBox = $courier->billsPerBox();
            if ($perBox) {
                // Delhivery B2C: every box has its own waybill and is billed on its own weight/dimensions
                $w = ['dead' => 0.0, 'volumetric' => 0.0, 'chargeable' => 0.0];
                $maxBox = 0.0;
                foreach ($phys as $box) {
                    $w['dead'] += $box['weight'];
                    $w['volumetric'] += $box['length'] * $box['width'] * $box['height'] / $courier->volDivisor();
                    $cw = self::boxChargeable($box, $courier->volDivisor());
                    $w['chargeable'] += $cw;
                    $maxBox = max($maxBox, $cw);
                }
                $w = array_map(static fn($x) => round($x, 3), $w);
            } else {
                $w = self::weights($in['boxes'], $courier->volDivisor(), $courier->kind());
                $maxBox = $w['chargeable'];
            }
            $reason = null;

            if ($multi && !$courier->supportsMultiBox()) {
                $reason = 'Single-box orders only (no multi-box)';
            } elseif ((float) $acc['max_weight'] > 0 && $maxBox > (float) $acc['max_weight']) {
                $reason = 'Weight limit ' . rtrim(rtrim(number_format((float) $acc['max_weight'], 2), '0'), '.') . ' kg' . ($perBox && $multi ? ' per box' : '') . ' exceeded (' . $maxBox . ' kg)';
            }

            $oda = 0;
            if (!$reason) {
                if (DB::val('SELECT COUNT(1) FROM pincode_blocks WHERE pincode = ? AND (courier_code IS NULL OR courier_code = ?)', [$in['to_pin'], $acc['code']]) > 0) {
                    $reason = 'Pincode is on the block list';
                } elseif ((int) DB::val('SELECT COUNT(1) FROM serviceability WHERE courier_code = ?', [$acc['code']]) > 0) {
                    $sv = DB::one('SELECT * FROM serviceability WHERE courier_code = ? AND pincode = ?', [$acc['code'], $in['to_pin']]);
                    if (!$sv) {
                        $reason = 'Delivery pincode is not serviceable';
                    } elseif ($in['payment_mode'] === 'cod' && !(int) $sv['cod']) {
                        $reason = 'COD is not available at this pincode';
                    } elseif ($in['payment_mode'] !== 'cod' && !(int) $sv['prepaid']) {
                        $reason = 'Prepaid is not available at this pincode';
                    } else {
                        $oda = (int) $sv['oda'];
                    }
                }
            }

            $quote = null;
            if (!$reason) {
                $ctx = [
                    'zone' => $zone,
                    'chargeable_weight' => $w['chargeable'],
                    'invoice_value' => $in['invoice_value'],
                    'cod_amount' => $in['cod_amount'],
                    'payment_mode' => $in['payment_mode'],
                    'type' => $courier->kind(),
                    'oda' => $oda,
                    'from_pin' => $in['from_pin'],
                    'to_pin' => $in['to_pin'],
                    'boxes' => $in['boxes'],
                ];
                $quote = $perBox ? self::perBoxQuote($courier, $ctx, $phys, $courier->volDivisor()) : $courier->quote($ctx);
                if (!$quote) {
                    $reason = $courier->quoteUnavailableReason($zone);
                }
            }

            if ($reason) {
                $rejected[] = ['code' => $acc['code'], 'label' => $acc['label'], 'reason' => $reason];
                continue;
            }
            $options[] = [
                'code' => $acc['code'],
                'label' => $acc['label'],
                'kind' => $courier->kind(),
                'mock' => $courier->isMock(),
                'priority' => (int) $acc['priority'],
                'weights' => $w,
                'boxes' => count($phys),
                'per_box' => $perBox,
                'topay_pending' => !empty($in['to_pay']) && $courier->supportsToPay(),   // To-Pay surcharge applies here but its rate is not configured yet
                'bookable' => !$multi || $courier->canBookMultiBox(),
                'quote' => $quote,
                'preferred' => false,
                'recommended' => false,
            ];
        }

        $options = Rules::apply($options, $in, $zone, (string) $toState);
        $mode = Settings::get('auto_assign_mode');
        usort($options, static function ($a, $b) use ($mode) {
            if ($a['bookable'] !== $b['bookable']) {
                return $a['bookable'] ? -1 : 1;
            }
            if ($a['preferred'] !== $b['preferred']) {
                return $a['preferred'] ? -1 : 1;
            }
            return $mode === 'priority'
                ? [$a['priority'], $a['quote']['total']] <=> [$b['priority'], $b['quote']['total']]
                : [$a['quote']['total'], $a['priority']] <=> [$b['quote']['total'], $b['priority']];
        });
        if ($options && $options[0]['bookable']) {
            $options[0]['recommended'] = true;
        }
        return ['zone' => $zone, 'options' => $options, 'rejected' => $rejected];
    }

    /** Convenience: options for a stored order row. */
    public static function optionsForOrder(array $order, array $boxes): array
    {
        $wh = DB::one('SELECT pincode FROM warehouses WHERE id = ?', [$order['warehouse_id']]);
        return self::options([
            'payment_mode' => $order['payment_mode'],
            'to_pay' => !empty($order['to_pay']),
            'cod_amount' => (float) $order['cod_amount'],
            'invoice_value' => (float) $order['invoice_value'],
            'from_pin' => $wh['pincode'] ?? '000000',
            'to_pin' => $order['pincode'],
            'to_state' => $order['state'],
            'boxes' => $boxes,
        ]);
    }
}
