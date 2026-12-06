<?php
declare(strict_types=1);

namespace App\Couriers;

use App\Services\Settings;

/**
 * Delhivery B2C (surface / express parcels) - docs: one.delhivery.com/developer-portal/document/b2c
 *
 * STATUS: live code is written from the DOCS, but the portal has no response samples, so response parsing
 * (waybill / tracking fields) still has to be verified on STAGING.
 * Keep the courier in MOCK mode until then; enter a staging token, set "Environment = staging" + LIVE and make a test booking.
 * Switch "Environment" to production only after booking, tracking and cancelling all work on staging.
 */
final class DelhiveryB2C extends BaseCourier
{
    public function code(): string
    {
        return 'delhivery_b2c';
    }

    public function label(): string
    {
        return 'Delhivery B2C';
    }

    public function kind(): string
    {
        return 'b2c';
    }

    public static function credentialFields(): array
    {
        return [
            'api_token' => ['label' => 'API Token', 'secret' => true, 'hint' => 'One Panel > Settings > API Setup > Existing API Token'],
            'client_name' => ['label' => 'Client Name', 'secret' => false, 'hint' => 'Account / client name registered with Delhivery'],
            'environment' => ['label' => 'Environment', 'secret' => false, 'hint' => 'staging or production (blank = staging)'],
        ];
    }

    /** Delhivery's cost API already adds COD / fuel / ODA / FOV / handling and returns the total. */
    public static function apiManagedSettings(): array
    {
        return ['cod_fixed', 'cod_pct', 'fuel_pct', 'fov_pct', 'handling', 'oda_fee'];
    }

    public static function defaultSettings(): array
    {
        return array_merge(parent::defaultSettings(), ['tat_days' => 4, 'vol_divisor' => 5000, 'pickup_request' => 0]);
    }

    public static function defaultMaxWeight(): float
    {
        return 0.0;
    }

    // ------------------------------------------------------------ helpers

    private function baseUrl(): string
    {
        return strtolower(trim($this->cred('environment'))) === 'production'
            ? 'https://track.delhivery.com'
            : 'https://staging-express.delhivery.com';
    }

    private function headers(string $contentType = 'application/json'): array
    {
        $token = trim($this->cred('api_token'));
        if ($token === '') {
            throw new CourierException('Delhivery API token is not set (Setup > Couriers > Delhivery B2C).');
        }
        return ['Authorization: Token ' . $token, 'Accept: application/json', 'Content-Type: ' . $contentType];
    }

    /** Delhivery's JSON body does not accept & # % ; \ characters. */
    private function clean(?string $v): string
    {
        $v = str_replace(['&', '#', '%', ';', '\\'], [' and ', ' ', ' pct', ',', '/'], (string) $v);
        return trim(preg_replace('/\s+/', ' ', $v) ?? '');
    }

    private function fail(array $res, string $what): never
    {
        $j = $res['json'] ?? [];
        $msg = $j['rmk'] ?? $j['error'] ?? $j['message'] ?? ($j['packages'][0]['remarks'][0] ?? null);
        if (is_array($msg)) {
            $msg = implode('; ', array_map('strval', $msg));
        }
        if (in_array($res['status'], [401, 403], true)) {
            throw new CourierException(sprintf(
                'Delhivery %s: token rejected (HTTP %d). The token and Environment must match: production token => Environment = production, staging token => staging. Also make sure the token has no extra spaces or quotes.',
                $what,
                $res['status']
            ));
        }
        throw new CourierException(sprintf(
            'Delhivery %s failed (HTTP %d)%s',
            $what,
            $res['status'],
            $msg ? ': ' . mb_substr((string) $msg, 0, 300) : ($res['json'] === null ? ': ' . mb_substr(strip_tags($res['body']), 0, 200) : '')
        ));
    }

    // ------------------------------------------------------- rates (API)

    /**
     * Delhivery rates come from their "kinko" cost API (account-specific contract rate), not a manual rate card.
     * Uses the API when a token is set; falls back to the rate card (if filled) when the API fails or there is no token.
     * UNVERIFIED: response field names are not in the docs - parsing is defensive and must be confirmed on staging.
     */
    public function quote(array $ctx): ?array
    {
        if (trim($this->cred('api_token')) !== '' && !empty($ctx['from_pin']) && !empty($ctx['to_pin'])) {
            try {
                $q = $this->apiQuote($ctx);
                if ($q) {
                    return $q;
                }
            } catch (\Throwable $e) {
                $this->lastQuoteError = $e->getMessage();
            }
        }
        return parent::quote($ctx);
    }

    private ?string $lastQuoteError = null;

    public function billsPerBox(): bool
    {
        return true;
    }

    public function supportsMultiBox(): bool
    {
        return true;
    }

    /** MPS booking payload is not in the Delhivery docs yet -> multi-box is quote-only for live Delhivery (mock mode can book). */
    public function canBookMultiBox(): bool
    {
        return $this->isMock();
    }

    public function quoteUnavailableReason(string $zone): string
    {
        if (trim($this->cred('api_token')) === '') {
            return 'A Delhivery API token is required for rates (Setup > Couriers > Delhivery B2C). No rate card needed.';
        }
        return 'Could not get a rate from the Delhivery rate API' . ($this->lastQuoteError ? ': ' . mb_substr($this->lastQuoteError, 0, 200) : '');
    }

    private function apiQuote(array $ctx): ?array
    {
        $boxes = $ctx['boxes'] ?? [];
        $b = $boxes[0] ?? ['length' => 10, 'width' => 10, 'height' => 10];
        $grams = max(1, (int) ceil((float) $ctx['chargeable_weight'] * 1000));
        $cod = $ctx['payment_mode'] === 'cod';
        $params = [
            'md' => 'S', 'ss' => 'Delivered', 'd_pin' => $ctx['to_pin'], 'o_pin' => $ctx['from_pin'],
            'cgm' => $grams, 'pt' => $cod ? 'COD' : 'Pre-paid',
            'l' => (float) $b['length'], 'b' => (float) $b['width'], 'h' => (float) $b['height'],
        ];
        if ($cod) {
            $params['cod'] = round((float) $ctx['cod_amount'], 2);
        }
        $url = $this->baseUrl() . '/api/kinko/v1/invoice/charges/.json?' . http_build_query($params);

        $cacheFile = ROOT . '/storage/cache/dlv_' . md5($url . $this->cred('environment')) . '.json';
        $res = null;
        if (is_file($cacheFile) && filemtime($cacheFile) > time() - 6 * 3600) {
            $res = json_decode((string) file_get_contents($cacheFile), true);
        }
        if (!is_array($res)) {
            $r = $this->http('GET', $url, $this->headers(), null, 15);
            if ($r['status'] >= 300 || $r['json'] === null) {
                $this->fail($r, 'rate');
            }
            $res = $r['json'];
            if (self::parseCharges($res, $ctx) !== null) {
                if (!is_dir(dirname($cacheFile))) {
                    @mkdir(dirname($cacheFile), 0775, true);
                }
                @file_put_contents($cacheFile, json_encode($res));
            }
        }
        $q = self::parseCharges($res, $ctx);
        if ($q === null) {
            throw new CourierException('could not understand the rate response (unverified format)');
        }
        $q['tat_days'] = $this->apiTat((string) $ctx['from_pin'], (string) $ctx['to_pin']) ?? (int) $this->setting('tat_days');
        $q['rto_pct'] = (float) ($ctx['rto_pct'] ?? 100);
        return $q;
    }

    /** Expected TAT (days) from the Delhivery API; null on failure (the manual setting is used instead). UNVERIFIED response format. */
    private function apiTat(string $from, string $to): ?int
    {
        $url = $this->baseUrl() . '/api/dc/expected_tat?' . http_build_query([
            'origin_pin' => $from, 'destination_pin' => $to, 'mot' => 'S', 'pdt' => 'B2C',
            'expected_pickup_date' => date('Y-m-d H:i', strtotime('+1 day 10:00')),
        ]);
        $cacheFile = ROOT . '/storage/cache/dlvtat_' . md5($url . $this->cred('environment') . date('Y-m-d')) . '.json';
        $res = null;
        if (is_file($cacheFile) && filemtime($cacheFile) > time() - 6 * 3600) {
            $res = json_decode((string) file_get_contents($cacheFile), true);
        }
        try {
            if (!is_array($res)) {
                $r = $this->http('GET', $url, $this->headers(), null, 10);
                if ($r['status'] >= 300 || $r['json'] === null) {
                    return null;
                }
                $res = $r['json'];
            }
            $d = self::parseTat($res);
            if ($d !== null && !is_file($cacheFile)) {
                if (!is_dir(dirname($cacheFile))) {
                    @mkdir(dirname($cacheFile), 0775, true);
                }
                @file_put_contents($cacheFile, json_encode($res));
            }
            return $d;
        } catch (\Throwable) {
            return null;
        }
    }

    /** Looks for a numeric "tat" / "expected_tat" / "tat_days" key anywhere in the response. */
    public static function parseTat(mixed $res): ?int
    {
        $found = null;
        if (is_array($res)) {
            array_walk_recursive($res, static function ($v, $k) use (&$found) {
                if ($found === null && is_numeric($v) && in_array(strtolower((string) $k), ['tat', 'expected_tat', 'tat_days', 'tat_in_days'], true)) {
                    $found = (int) ceil((float) $v);
                }
            });
        }
        return $found !== null && $found >= 1 && $found <= 30 ? $found : null;
    }

    /**
     * Delhivery charges response -> panel quote. The response may be a list or a single object.
     * Keys (unverified, Delhivery ke invoice-charges response ke hisaab se): total_amount, gross_amount,
     * charge_DL (freight), charge_COD / charge_CCOD (COD), charge_FS (fuel), baki charge_* = other, tax_data = GST.
     */
    public static function parseCharges(mixed $res, array $ctx = []): ?array
    {
        if (!is_array($res)) {
            return null;
        }
        $row = array_is_list($res) ? ($res[0] ?? null) : $res;
        if (is_array($row) && isset($row['data']) && is_array($row['data'])) {
            $row = array_is_list($row['data']) ? ($row['data'][0] ?? null) : $row['data'];
        }
        if (!is_array($row)) {
            return null;
        }
        $num = static fn($k) => isset($row[$k]) && is_numeric($row[$k]) ? (float) $row[$k] : 0.0;
        $freight = $num('charge_DL');
        $cod = $num('charge_COD') + $num('charge_CCOD');
        $fuel = $num('charge_FS') + $num('charge_FUEL');
        $other = 0.0;
        foreach ($row as $k => $v) {
            if (str_starts_with((string) $k, 'charge_') && is_numeric($v) && !in_array($k, ['charge_DL', 'charge_COD', 'charge_CCOD', 'charge_FS', 'charge_FUEL'], true)) {
                $other += (float) $v;
            }
        }
        $gross = $num('gross_amount');
        $total = $num('total_amount');
        $tax = 0.0;
        if (isset($row['tax_data']) && is_array($row['tax_data'])) {
            foreach ($row['tax_data'] as $t) {
                $tax += is_numeric($t) ? (float) $t : 0.0;
            }
        }
        if ($freight <= 0 && $gross <= 0 && $total <= 0) {
            return null;
        }
        $subtotal = $gross > 0 ? $gross : $freight + $cod + $fuel + $other;
        if ($freight <= 0) {
            $freight = max(0.0, $subtotal - $cod - $fuel - $other);
        }
        if ($total <= 0) {
            $total = $subtotal + $tax;
        }
        $gst = $tax > 0 ? $tax : max(0.0, $total - $subtotal);
        return [
            'freight' => round($freight, 2),
            'cod' => round($cod, 2),
            'fuel' => round($fuel, 2),
            'other' => round($other, 2),
            'subtotal' => round($subtotal, 2),
            'gst' => round($gst, 2),
            'total' => round($total, 2),
            'tat_days' => 4,
            'chargeable_weight' => round((float) ($ctx['chargeable_weight'] ?? 0), 3),
            'rto_pct' => 100.0,
        ];
    }

    // --------------------------------------------------------------- LIVE

    protected function liveBook(array $order, array $boxes, array $items, array $warehouse, array $quote): array
    {
        if (array_sum(array_map(static fn($b) => (int) $b['qty'], $boxes)) > 1) {
            throw new CourierException('Multi-box (MPS) booking is not wired up for Delhivery B2C yet (the docs have no MPS payload sample). Freight is quoted per box, but booking needs the Delhivery MPS format first.');
        }
        $box = $boxes[0] ?? ['length' => 0, 'width' => 0, 'height' => 0, 'weight' => 0];
        $cod = $order['payment_mode'] === 'cod';
        $desc = $this->clean(implode(', ', array_map(static fn($i) => $i['name'] . ' x' . $i['qty'], $items)));
        $hsn = '';
        foreach ($items as $i) {
            if (!empty($i['hsn'])) {
                $hsn = (string) $i['hsn'];
                break;
            }
        }
        $ship = [
            'name' => $this->clean($order['consignee_name']),
            'add' => $this->clean($order['address'] . ($order['landmark'] ? ', ' . $order['landmark'] : '')),
            'pin' => (string) $order['pincode'],
            'city' => $this->clean($order['city']),
            'state' => $this->clean($order['state']),
            'country' => 'India',
            'phone' => (string) $order['phone'],
            'order' => (string) $order['order_no'],
            'payment_mode' => $cod ? 'COD' : 'Prepaid',
            'cod_amount' => $cod ? (string) round((float) $order['cod_amount'], 2) : '0',
            'total_amount' => (string) round((float) $order['invoice_value'], 2),
            'products_desc' => $desc,
            'hsn_code' => $hsn,
            'quantity' => (string) array_sum(array_map(static fn($i) => (int) $i['qty'], $items)),
            'weight' => (string) max(1, (int) round((float) $box['weight'] * 1000)),
            'shipment_length' => (string) (float) $box['length'],
            'shipment_width' => (string) (float) $box['width'],
            'shipment_height' => (string) (float) $box['height'],
            'shipping_mode' => 'Surface',
            'seller_name' => $this->clean(Settings::get('company_name')),
            'seller_add' => $this->clean($warehouse['address'] ?? ''),
            'seller_inv' => $this->clean((string) ($order['invoice_no'] ?? '')),
            'ewbn' => (string) ($order['ewaybill_no'] ?? ''),
        ];
        $payload = ['shipments' => [$ship], 'pickup_location' => ['name' => (string) ($warehouse['courier_alias'] ?: $warehouse['name'])]];
        $body = 'format=json&data=' . rawurlencode(json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));

        $res = $this->http('POST', $this->baseUrl() . '/api/cmu/create.json', $this->headers('application/x-www-form-urlencoded'), $body);
        $j = $res['json'];
        $pkg = $j['packages'][0] ?? null;
        $awb = is_array($pkg) ? (string) ($pkg['waybill'] ?? '') : '';
        if ($res['status'] >= 300 || !$j || $awb === '' || (isset($pkg['status']) && strcasecmp((string) $pkg['status'], 'Success') !== 0)) {
            $this->fail($res, 'booking');
        }

        $raw = ['create' => $j];
        if ((int) $this->setting('pickup_request') === 1) {
            $raw['pickup_request'] = $this->requestPickup((string) ($warehouse['courier_alias'] ?: $warehouse['name']));
        }
        return [
            'awb' => $awb,
            'lr_no' => null,
            'expected_delivery' => date('Y-m-d', strtotime('+' . max(1, (int) ($quote['tat_days'] ?? $this->setting('tat_days'))) . ' days')),
            'raw' => $raw,
        ];
    }

    /** Warehouse-level pickup request (optional, setting "pickup_request" = 1). A failure does not fail the booking. */
    private function requestPickup(string $location): array
    {
        try {
            $late = (int) date('G') >= 15;
            $res = $this->http('POST', $this->baseUrl() . '/fm/request/new/', $this->headers(), json_encode([
                'pickup_time' => '16:00:00',
                'pickup_date' => date('Y-m-d', strtotime($late ? '+1 day' : 'today')),
                'pickup_location' => $location,
                'expected_package_count' => 1,
            ]));
            return ['status' => $res['status'], 'response' => $res['json'] ?? mb_substr($res['body'], 0, 300)];
        } catch (\Throwable $e) {
            return ['error' => $e->getMessage()];
        }
    }

    protected function liveCancel(array $shipment): bool
    {
        $res = $this->http('POST', $this->baseUrl() . '/api/p/edit', $this->headers(), json_encode([
            'waybill' => $shipment['awb'], 'cancellation' => 'true',
        ]));
        $j = $res['json'];
        if ($res['status'] >= 300 || ($j !== null && (($j['status'] ?? true) === false || isset($j['error'])))) {
            $this->fail($res, 'cancel');
        }
        return true;
    }

    protected function liveTrack(array $shipment): array
    {
        $res = $this->http('GET', $this->baseUrl() . '/api/v1/packages/json/?waybill=' . rawurlencode($shipment['awb']) . '&ref_ids=', $this->headers());
        $j = $res['json'];
        if ($res['status'] >= 300 || $j === null) {
            $this->fail($res, 'tracking');
        }
        $sh = $j['ShipmentData'][0]['Shipment'] ?? null;
        if (!is_array($sh)) {
            return [];
        }
        $scans = [];
        foreach ((array) ($sh['Scans'] ?? []) as $s) {
            $d = $s['ScanDetail'] ?? $s;
            if (is_array($d) && !empty($d['ScanDateTime'])) {
                $scans[] = $d;
            }
        }
        // current status too (some scans may be missing from the list)
        if (!empty($sh['Status']['Status']) && !empty($sh['Status']['StatusDateTime'])) {
            $scans[] = [
                'Scan' => $sh['Status']['Status'], 'ScanType' => $sh['Status']['StatusType'] ?? '',
                'ScanDateTime' => $sh['Status']['StatusDateTime'], 'ScannedLocation' => $sh['Status']['StatusLocation'] ?? '',
                'Instructions' => $sh['Status']['Instructions'] ?? '', 'StatusCode' => $sh['Status']['StatusCode'] ?? '',
            ];
        }
        usort($scans, static fn($a, $b) => strtotime((string) $a['ScanDateTime']) <=> strtotime((string) $b['ScanDateTime']));

        $events = [];
        $seen = [];
        $rtoStarted = false;
        $pickedUp = false;
        foreach ($scans as $d) {
            $st = self::mapStatus((string) ($d['ScanType'] ?? ''), (string) ($d['Scan'] ?? ''), (string) ($d['StatusCode'] ?? ''), (string) ($d['Instructions'] ?? ''), $rtoStarted, $pickedUp);
            if ($st === null) {
                continue;
            }
            $time = date('Y-m-d H:i:s', (int) strtotime((string) $d['ScanDateTime']));
            $key = $time . '|' . $st;
            if (isset($seen[$key])) {
                continue;
            }
            $seen[$key] = true;
            $events[] = [
                'status' => $st,
                'location' => mb_substr((string) ($d['ScannedLocation'] ?? ''), 0, 190),
                'remark' => mb_substr(trim((string) ($d['Instructions'] ?? '')) ?: (string) ($d['Scan'] ?? ''), 0, 255),
                'time' => $time,
            ];
        }
        return $events;
    }

    /**
     * Delhivery (ScanType, Scan) -> normalised status. Webhook doc table ke hisaab se.
     * UD=undelivered/forward, RT=return, DL=delivered, CN=cancel, PP/PU=reverse pickup.
     */
    public static function mapStatus(string $type, string $scan, string $code, string $note, bool &$rtoStarted, bool &$pickedUp): ?string
    {
        $type = strtoupper(trim($type));
        $s = strtolower(trim($scan));
        if ($type === 'DL') {
            return match (true) {
                $s === 'rto' => 'rto_delivered',
                $s === 'delivered' || $s === 'dto' => 'delivered',
                default => null,
            };
        }
        if ($type === 'RT') {
            if (!$rtoStarted) {
                $rtoStarted = true;
                return 'rto_initiated';
            }
            return 'rto_in_transit';
        }
        if ($type === 'CN') {
            return 'cancelled';
        }
        if ($type === 'UD' || $type === '') {
            switch (true) {
                case $s === 'manifested':
                    return 'booked';
                case $s === 'not picked':
                    return 'pickup_scheduled';
                case $s === 'dispatched':
                    return 'out_for_delivery';
                case $s === 'lost':
                    return 'lost';
                case $s === 'pending' && str_starts_with(strtoupper($code), 'EOD') && trim($note) !== '':
                    return 'undelivered';
                case $s === 'in transit' || $s === 'pending':
                    if (!$pickedUp) {
                        $pickedUp = true;
                        return 'picked_up';
                    }
                    return 'in_transit';
            }
        }
        return null;
    }

    protected function liveNdrAction(array $shipment, array $case, string $action, array $payload): bool
    {
        if ($action !== 'reattempt') {
            throw new CourierException($action === 'rto'
                ? 'RTO cannot be requested through the Delhivery API (the NDR API only supports RE-ATTEMPT and PICKUP_RESCHEDULE). Delhivery initiates RTO itself after NDR, or send the instruction via One Panel / your POC.'
                : 'Updating the consignee phone/address is not wired up in the panel for Delhivery yet. Update it in One Panel.');
        }
        $res = $this->http('POST', $this->baseUrl() . '/api/p/update', $this->headers(), json_encode([
            'data' => [['waybill' => $shipment['awb'], 'act' => 'RE-ATTEMPT']],
        ]));
        $j = $res['json'];
        if ($res['status'] >= 300 || ($j !== null && (($j['status'] ?? true) === false || isset($j['error'])))) {
            $this->fail($res, 'reattempt');
        }
        return true;
    }

    public function labelHtml(array $shipment, array $order): ?string
    {
        if ($this->isMock()) {
            return null;
        }
        try {
            $res = $this->http('GET', $this->baseUrl() . '/api/p/packing_slip?wbns=' . rawurlencode($shipment['awb']) . '&pdf=true&pdf_size=4R', $this->headers());
        } catch (\Throwable) {
            return null;
        }
        $link = null;
        array_walk_recursive($res['json'] ?? [], static function ($v, $k) use (&$link) {
            if ($link === null && is_string($v) && preg_match('#^https?://\S+#i', $v) && stripos((string) $k, 'pdf') !== false) {
                $link = $v;
            }
        });
        if (!$link) {
            return null; // the built-in label will be used
        }
        return '<!doctype html><meta charset="utf-8"><meta http-equiv="refresh" content="0;url=' . htmlspecialchars($link, ENT_QUOTES) . '"><a href="' . htmlspecialchars($link, ENT_QUOTES) . '">Label PDF kholein</a>';
    }
}
