<?php
declare(strict_types=1);

namespace App\Couriers;

use App\Core\Crypto;
use App\Services\Settings;

/**
 * Shared behaviour:
 *  - rate calculation from the rate card entered in Setup (works for every courier, mock or live)
 *  - MOCK mode: booking / tracking / NDR are simulated so the whole panel can be used and tested before API keys arrive
 *  - LIVE mode: calls liveBook / liveCancel / liveTrack / liveNdrAction, which each courier class overrides once its API docs are available.
 */
abstract class BaseCourier implements CourierInterface
{
    protected array $creds = [];
    protected array $cfg = [];

    public function __construct(protected array $account)
    {
        $this->creds = Crypto::decrypt($account['credentials_enc'] ?? null);
        $this->cfg = json_decode((string) ($account['settings_json'] ?? ''), true) ?: [];
    }

    /** Settings the courier's API decides by itself (not shown in the panel). */
    public static function apiManagedSettings(): array
    {
        return [];
    }

    public static function defaultSettings(): array
    {
        return [
            'vol_divisor' => 5000,   // cm3 per kg (B2C: 5000, B2B often 4000-5000 or CFT based)
            'cod_fixed' => 0,
            'cod_pct' => 0,
            'fuel_pct' => 0,
            'fov_pct' => 0,          // B2B owner/carrier risk %, on invoice value
            'handling' => 0,         // B2B handling / LR fee, per shipment
            'oda_fee' => 0,          // out-of-delivery-area surcharge
            'tat_days' => 4,
        ];
    }

    public function account(): array
    {
        return $this->account;
    }

    public function isMock(): bool
    {
        return ($this->account['mode'] ?? 'mock') !== 'live';
    }

    protected function setting(string $k)
    {
        return $this->cfg[$k] ?? static::defaultSettings()[$k] ?? 0;
    }

    protected function cred(string $k): string
    {
        return (string) ($this->creds[$k] ?? '');
    }

    /** Parcel courier that bills every box separately (own waybill per box): quote = sum of per-box quotes. */
    public function billsPerBox(): bool
    {
        return false;
    }

    /** Can this courier take an order with 2+ boxes? (freight couriers yes; parcel couriers only if they declare it) */
    public function supportsMultiBox(): bool
    {
        return $this->kind() === 'b2b';
    }

    /** To-Pay (consignee pays the freight) - only couriers that really offer it. */
    public function supportsToPay(): bool
    {
        return false;
    }

    /** Can this courier actually BOOK a multi-box order from the panel? (quote-only if false) */
    public function canBookMultiBox(): bool
    {
        return true;
    }

    public function volDivisor(): float
    {
        return max(1.0, (float) $this->setting('vol_divisor'));
    }

    // ---------------------------------------------------------------- quote

    public function quote(array $ctx): ?array
    {
        $rate = \App\Core\DB::one('SELECT * FROM rate_cards WHERE courier_code = ? AND zone = ?', [$this->code(), $ctx['zone']]);
        if (!$rate) {
            return null;
        }
        $w = (float) $ctx['chargeable_weight'];
        if ($this->kind() === 'b2c') {
            $wg = (int) ceil($w * 1000);
            $freight = (float) $rate['first_price'];
            if ($wg > (int) $rate['first_slab_g'] && (int) $rate['add_slab_g'] > 0) {
                $freight += ceil(($wg - (int) $rate['first_slab_g']) / (int) $rate['add_slab_g']) * (float) $rate['add_price'];
            }
            $other = 0.0;
        } else {
            $freight = max((float) $rate['min_charge'], $w * (float) $rate['per_kg']);
            $other = (float) $this->setting('handling')
                + ((float) $ctx['invoice_value'] * (float) $this->setting('fov_pct') / 100);
        }
        if (!empty($ctx['oda'])) {
            $other += (float) $this->setting('oda_fee');
        }
        $fuel = $freight * (float) $this->setting('fuel_pct') / 100;
        $cod = 0.0;
        if ($ctx['payment_mode'] === 'cod') {
            $cod = max((float) $this->setting('cod_fixed'), (float) $ctx['cod_amount'] * (float) $this->setting('cod_pct') / 100);
        }
        $subtotal = $freight + $fuel + $cod + $other;
        $gst = Settings::get('rates_include_gst') === '1' ? 0.0 : $subtotal * Settings::num('gst_pct') / 100;
        return [
            'freight' => round($freight, 2),
            'cod' => round($cod, 2),
            'fuel' => round($fuel, 2),
            'other' => round($other, 2),
            'subtotal' => round($subtotal, 2),
            'gst' => round($gst, 2),
            'total' => round($subtotal + $gst, 2),
            'tat_days' => (int) $this->setting('tat_days'),
            'chargeable_weight' => round($w, 3),
            'rto_pct' => (float) $rate['rto_pct'],
        ];
    }

    /** Reason shown to the user when no quote could be made (a courier may override it). */
    public function quoteUnavailableReason(string $zone): string
    {
        return 'No rate card set (Setup > Rate Cards, zone ' . $zone . ')';
    }

    // ----------------------------------------------------------------- book

    public function book(array $order, array $boxes, array $items, array $warehouse, array $quote): array
    {
        return $this->isMock()
            ? $this->mockBook($order)
            : $this->liveBook($order, $boxes, $items, $warehouse, $quote);
    }

    public function cancel(array $shipment): bool
    {
        return $this->isMock() ? true : $this->liveCancel($shipment);
    }

    public function track(array $shipment): array
    {
        return $this->isMock() ? $this->mockTrack($shipment) : $this->liveTrack($shipment);
    }

    public function ndrAction(array $shipment, array $case, string $action, array $payload): bool
    {
        return $this->isMock() ? true : $this->liveNdrAction($shipment, $case, $action, $payload);
    }

    public function labelHtml(array $shipment, array $order): ?string
    {
        return null;
    }


    // -------------------------------------------------------- HTTP helper

    /** Tests can set this to a callable(method, url, headers, body): array{0:int,1:string} to avoid real network calls. */
    public static $transport = null;

    /**
     * @return array{status:int,body:string,json:?array}
     * @throws CourierException on network failure (message never contains credentials)
     */
    protected function http(string $method, string $url, array $headers = [], ?string $body = null, int $timeout = 25): array
    {
        if (self::$transport) {
            [$code, $raw] = (self::$transport)($method, $url, $headers, $body);
        } else {
            $ch = curl_init($url);
            curl_setopt_array($ch, [
                CURLOPT_CUSTOMREQUEST => $method,
                CURLOPT_RETURNTRANSFER => true,
                CURLOPT_HTTPHEADER => $headers,
                CURLOPT_TIMEOUT => $timeout,
                CURLOPT_CONNECTTIMEOUT => 10,
                CURLOPT_SSL_VERIFYPEER => true,
                CURLOPT_SSL_VERIFYHOST => 2,
                CURLOPT_FOLLOWLOCATION => false,
            ]);
            if ($body !== null) {
                curl_setopt($ch, CURLOPT_POSTFIELDS, $body);
            }
            $raw = curl_exec($ch);
            $code = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
            $err = curl_error($ch);
            curl_close($ch);
            if ($raw === false) {
                throw new CourierException($this->label() . ' could not be reached: ' . $err);
            }
        }
        $json = json_decode((string) $raw, true);
        return ['status' => (int) $code, 'body' => (string) $raw, 'json' => is_array($json) ? $json : null];
    }

    // ------------------------------------------------- LIVE hooks (override)

    protected function notWired(string $what): never
    {
        throw new CourierException(sprintf(
            'The LIVE API for %s (%s) is not connected yet. Keep the courier in "Mock" mode, or implement the %s::live* methods once the API docs are available (see docs/COURIERS.md).',
            $this->label(),
            $what,
            static::class
        ));
    }

    protected function liveBook(array $order, array $boxes, array $items, array $warehouse, array $quote): array
    {
        $this->notWired('booking');
    }

    protected function liveCancel(array $shipment): bool
    {
        $this->notWired('cancel');
    }

    protected function liveTrack(array $shipment): array
    {
        $this->notWired('tracking');
    }

    protected function liveNdrAction(array $shipment, array $case, string $action, array $payload): bool
    {
        $this->notWired('NDR action');
    }

    // ------------------------------------------------------------ MOCK mode

    protected function awbPrefix(): string
    {
        return strtoupper(substr(preg_replace('/[^a-z]/i', '', $this->code()), 0, 3));
    }

    protected function mockBook(array $order): array
    {
        $awb = $this->awbPrefix() . date('ymd') . str_pad((string) random_int(0, 999999), 6, '0', STR_PAD_LEFT);
        return [
            'awb' => $awb,
            'lr_no' => $this->kind() === 'b2b' ? 'LR' . substr($awb, 3) : null,
            'expected_delivery' => date('Y-m-d', strtotime('+' . max(1, (int) $this->setting('tat_days')) . ' days')),
            'raw' => ['mock' => true, 'note' => 'Simulated booking - nothing was sent to the courier.'],
        ];
    }

    /**
     * Simulated lifecycle from booking time: picked up ~6h, in transit ~24h, OFD ~72h, delivered ~96h.
     * About 1 in 7 AWBs gets one failed delivery attempt (NDR) first, so NDR screens can be tested.
     */
    protected function mockTrack(array $s): array
    {
        $t0 = strtotime($s['created_at']);
        $hours = (time() - $t0) / 3600;
        $ndr = (crc32($s['awb']) % 7) === 0;
        $ev = [];
        $add = function (float $at, string $status, string $loc, string $remark) use (&$ev, $t0, $hours) {
            if ($hours >= $at) {
                $ev[] = ['status' => $status, 'location' => $loc, 'remark' => $remark, 'time' => date('Y-m-d H:i:s', (int) ($t0 + $at * 3600))];
            }
        };
        $add(0.1, 'booked', 'Origin', 'Shipment manifested');
        $add(4, 'pickup_scheduled', 'Origin', 'Pickup scheduled');
        $add(6, 'picked_up', 'Origin hub', 'Shipment picked up');
        $add(24, 'in_transit', 'Transit hub', 'Shipment in transit');
        $add(72, 'out_for_delivery', 'Destination hub', 'Out for delivery');
        if ($ndr) {
            $add(78, 'undelivered', 'Destination', 'Consignee not available');
            if (!empty($s['is_rto'])) {
                $r0 = strtotime($s['updated_at']) - $t0;
                $rh = $r0 / 3600;
                foreach ([[0, 'rto_initiated', 'RTO initiated'], [24, 'rto_in_transit', 'RTO in transit'], [96, 'rto_delivered', 'RTO delivered to origin']] as [$off, $st, $rm]) {
                    if ($hours >= $rh + $off) {
                        $ev[] = ['status' => $st, 'location' => 'Origin', 'remark' => $rm, 'time' => date('Y-m-d H:i:s', (int) ($t0 + ($rh + $off) * 3600))];
                    }
                }
            } else {
                $add(120, 'out_for_delivery', 'Destination hub', 'Reattempt - out for delivery');
                $add(126, 'delivered', 'Destination', 'Delivered to consignee');
            }
        } else {
            $add(78, 'delivered', 'Destination', 'Delivered to consignee');
        }
        return $ev;
    }
}
