<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\Crypto;

/**
 * Zoho Inventory (NOT Zoho Books) lookup: invoice / sales order / delivery challan / credit note number
 * -> consignee + product details to pre-fill an order.
 *
 * Docs: https://www.zoho.com/inventory/api/v1/  (OAuth2, refresh-token flow).
 * UNVERIFIED against a real account: list/detail response shapes are parsed defensively from the docs.
 * Credentials are stored encrypted (APP_KEY) in the settings table under "zoho_inventory_enc".
 */
final class ZohoInventory
{
    public const SETTING = 'zoho_inventory_enc';

    /** callable(method, url, headers, body): array{0:int,1:string} - tests replace the network with this. */
    public static $transport = null;

    /** data centre => [accounts host, API host] */
    public const DC = [
        'in' => ['https://accounts.zoho.in', 'https://www.zohoapis.in'],
        'com' => ['https://accounts.zoho.com', 'https://www.zohoapis.com'],
        'eu' => ['https://accounts.zoho.eu', 'https://www.zohoapis.eu'],
        'au' => ['https://accounts.zoho.com.au', 'https://www.zohoapis.com.au'],
        'jp' => ['https://accounts.zoho.jp', 'https://www.zohoapis.jp'],
    ];

    /** type => [list path, list filter param, number keys in a list row, detail root key, label] */
    private const TYPES = [
        'invoice' => ['invoices', 'invoice_number', ['invoice_number'], 'invoice', 'Invoice'],
        'salesorder' => ['salesorders', 'salesorder_number', ['salesorder_number'], 'salesorder', 'Sales Order'],
        'deliverychallan' => ['deliverychallans', 'search_text', ['deliverychallan_number', 'challan_number', 'delivery_challan_number'], 'deliverychallan', 'Delivery Challan'],
        'creditnote' => ['creditnotes', 'creditnote_number', ['creditnote_number'], 'creditnote', 'Credit Note'],
    ];

    // ------------------------------------------------------------ config

    public static function config(): array
    {
        return Crypto::decrypt(Settings::get(self::SETTING) ?: null);
    }

    public static function saveConfig(array $cfg): void
    {
        Settings::set(self::SETTING, Crypto::encrypt($cfg));
    }

    public static function isConfigured(): bool
    {
        $c = self::config();
        return !empty($c['client_id']) && !empty($c['client_secret']) && !empty($c['refresh_token']) && !empty($c['organization_id']);
    }

    private static function hosts(array $c): array
    {
        return self::DC[$c['dc'] ?? 'in'] ?? self::DC['in'];
    }

    // -------------------------------------------------------------- http

    /** @return array{status:int,json:?array,body:string} */
    private static function http(string $method, string $url, array $headers = [], ?string $body = null): array
    {
        if (self::$transport) {
            [$code, $raw] = (self::$transport)($method, $url, $headers, $body);
        } else {
            $ch = curl_init($url);
            curl_setopt_array($ch, [
                CURLOPT_CUSTOMREQUEST => $method, CURLOPT_RETURNTRANSFER => true, CURLOPT_HTTPHEADER => $headers,
                CURLOPT_TIMEOUT => 20, CURLOPT_CONNECTTIMEOUT => 8, CURLOPT_SSL_VERIFYPEER => true, CURLOPT_SSL_VERIFYHOST => 2,
            ]);
            if ($body !== null) {
                curl_setopt($ch, CURLOPT_POSTFIELDS, $body);
            }
            $raw = curl_exec($ch);
            $code = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
            $err = curl_error($ch);
            curl_close($ch);
            if ($raw === false) {
                throw new \RuntimeException('Could not reach Zoho: ' . $err);
            }
        }
        $j = json_decode((string) $raw, true);
        return ['status' => (int) $code, 'json' => is_array($j) ? $j : null, 'body' => (string) $raw];
    }

    private static function tokenRequest(array $c, array $params): array
    {
        $r = self::http('POST', self::hosts($c)[0] . '/oauth/v2/token', ['Content-Type: application/x-www-form-urlencoded'], http_build_query($params));
        if (empty($r['json']['access_token']) && empty($r['json']['refresh_token'])) {
            $why = (string) ($r['json']['error'] ?? ('HTTP ' . $r['status']));
            throw new \RuntimeException('Zoho authorization failed: ' . $why . '. Check the data centre, client ID/secret and grant code.');
        }
        return $r['json'];
    }

    /** One-time: exchange a Self Client grant code for a refresh token. Returns the updated config. */
    public static function exchangeGrantCode(array $c, string $code): array
    {
        $j = self::tokenRequest($c, [
            'grant_type' => 'authorization_code', 'code' => trim($code),
            'client_id' => $c['client_id'] ?? '', 'client_secret' => $c['client_secret'] ?? '',
        ]);
        if (empty($j['refresh_token'])) {
            throw new \RuntimeException('Zoho did not return a refresh token. The grant code may have expired (valid for ~10 minutes) or was already used. Generate a new one.');
        }
        $c['refresh_token'] = $j['refresh_token'];
        self::cacheToken($c, (string) $j['access_token'], (int) ($j['expires_in'] ?? 3600));
        return $c;
    }

    private static function tokenFile(array $c): string
    {
        return ROOT . '/storage/cache/zoho_' . md5(($c['client_id'] ?? '') . ($c['refresh_token'] ?? '')) . '.json';
    }

    private static function cacheToken(array $c, string $token, int $ttl): void
    {
        $f = self::tokenFile($c);
        if (!is_dir(dirname($f))) {
            @mkdir(dirname($f), 0775, true);
        }
        @file_put_contents($f, json_encode(['t' => $token, 'exp' => time() + max(60, $ttl - 120)]));
    }

    private static function accessToken(array $c, bool $fresh = false): string
    {
        $f = self::tokenFile($c);
        if (!$fresh && is_file($f)) {
            $d = json_decode((string) file_get_contents($f), true);
            if (is_array($d) && ($d['exp'] ?? 0) > time() && !empty($d['t'])) {
                return (string) $d['t'];
            }
        }
        $j = self::tokenRequest($c, [
            'grant_type' => 'refresh_token', 'refresh_token' => $c['refresh_token'] ?? '',
            'client_id' => $c['client_id'] ?? '', 'client_secret' => $c['client_secret'] ?? '',
        ]);
        if (empty($j['access_token'])) {
            throw new \RuntimeException('Zoho did not return an access token.');
        }
        self::cacheToken($c, (string) $j['access_token'], (int) ($j['expires_in'] ?? 3600));
        return (string) $j['access_token'];
    }

    /** GET an Inventory API path. Retries once with a fresh token on 401. */
    private static function api(array $c, string $path, array $query = []): array
    {
        $query['organization_id'] = $c['organization_id'] ?? '';
        $url = self::hosts($c)[1] . '/inventory/v1/' . ltrim($path, '/') . '?' . http_build_query($query);
        for ($try = 0; $try < 2; $try++) {
            $r = self::http('GET', $url, ['Authorization: Zoho-oauthtoken ' . self::accessToken($c, $try > 0), 'Accept: application/json']);
            if ($r['status'] !== 401) {
                break;
            }
        }
        if ($r['status'] === 401) {
            throw new \RuntimeException('Zoho rejected the token (HTTP 401). Re-run the authorization in Setup > Integrations.');
        }
        if ($r['status'] >= 400 || $r['json'] === null) {
            $msg = $r['json']['message'] ?? ('HTTP ' . $r['status']);
            throw new \RuntimeException('Zoho request failed: ' . $msg);
        }
        return $r['json'];
    }

    // ------------------------------------------------------- org + lookup

    /** Organizations visible to this token (to auto-fill organization_id). */
    public static function organizations(array $c): array
    {
        $url = self::hosts($c)[1] . '/inventory/v1/organizations';
        $r = self::http('GET', $url, ['Authorization: Zoho-oauthtoken ' . self::accessToken($c), 'Accept: application/json']);
        return is_array($r['json']['organizations'] ?? null) ? $r['json']['organizations'] : [];
    }

    /**
     * Find a document by its number across invoice, sales order, delivery challan and credit note.
     * @return ?array normalized order data (see normalize()) or null when nothing matches
     */
    public static function lookup(string $number): ?array
    {
        $number = trim($number);
        $c = self::config();
        if ($number === '' || !self::isConfigured()) {
            return null;
        }
        $order = array_keys(self::TYPES);
        // cheap heuristic: try the type that the prefix suggests first
        $u = strtoupper($number);
        foreach (['INV' => 'invoice', 'SO' => 'salesorder', 'DC' => 'deliverychallan', 'CN' => 'creditnote'] as $pre => $t) {
            if (str_starts_with($u, $pre)) {
                $order = array_merge([$t], array_diff($order, [$t]));
                break;
            }
        }
        foreach ($order as $type) {
            [$path, $param, $numKeys, $root, $label] = self::TYPES[$type];
            $list = self::api($c, $path, [$param => $number]);
            $rows = $list[$path] ?? [];
            $hit = null;
            foreach ((array) $rows as $row) {
                foreach ($numKeys as $k) {
                    if (isset($row[$k]) && strcasecmp(trim((string) $row[$k]), $number) === 0) {
                        $hit = $row;
                        break 2;
                    }
                }
            }
            if (!$hit) {
                continue;
            }
            $idKey = $type . '_id';
            $id = $hit[$idKey] ?? null;
            if ($id === null) {
                foreach ($hit as $k => $v) {
                    if (str_ends_with((string) $k, '_id') && $k !== 'customer_id' && $k !== 'location_id') {
                        $id = $v;
                        break;
                    }
                }
            }
            if ($id === null) {
                continue;
            }
            $detail = self::api($c, $path . '/' . rawurlencode((string) $id));
            $doc = $detail[$root] ?? null;
            if (!is_array($doc)) {
                $doc = array_is_list($detail) ? [] : $detail;   // some docs return the object at top level
            }
            $out = self::normalize($doc, $label, $number);
            if ($out['phone'] === '' && !empty($doc['customer_id'])) {
                try {
                    $ct = self::api($c, 'contacts/' . rawurlencode((string) $doc['customer_id']))['contact'] ?? [];
                    $out['phone'] = self::cleanPhone((string) ($ct['mobile'] ?? '') ?: (string) ($ct['phone'] ?? ''));
                    if ($out['phone'] === '') {
                        foreach ((array) ($ct['contact_persons'] ?? []) as $cp) {
                            $p = self::cleanPhone((string) (($cp['mobile'] ?? '') ?: ($cp['phone'] ?? '')));
                            if ($p !== '') {
                                $out['phone'] = $p;
                                break;
                            }
                        }
                    }
                    $out['email'] = $out['email'] ?: (string) ($ct['email'] ?? '');
                } catch (\Throwable) {
                }
            }
            return $out;
        }
        return null;
    }

    private static function cleanPhone(string $p): string
    {
        $d = preg_replace('/\D/', '', $p) ?? '';
        if (strlen($d) === 12 && str_starts_with($d, '91')) {
            $d = substr($d, 2);
        }
        return strlen($d) >= 10 ? substr($d, -10) : '';
    }

    /** Zoho document -> order form fields. */
    public static function normalize(array $doc, string $label, string $number): array
    {
        $ship = is_array($doc['shipping_address'] ?? null) ? $doc['shipping_address'] : [];
        $bill = is_array($doc['billing_address'] ?? null) ? $doc['billing_address'] : [];
        $addr = array_filter((array) $ship, static fn($v) => is_string($v) && trim($v) !== '') ? $ship : $bill;   // fall back to billing
        $cp = (array) ($doc['contact_persons_associated'] ?? []);
        $phone = self::cleanPhone((string) ($addr['phone'] ?? ''));
        $email = '';
        foreach ($cp as $p) {
            if ($phone === '') {
                $phone = self::cleanPhone((string) (($p['mobile'] ?? '') ?: ($p['phone'] ?? '')));
            }
            $email = $email ?: (string) ($p['email'] ?? '');
        }
        $items = [];
        foreach ((array) ($doc['line_items'] ?? []) as $li) {
            $items[] = [
                'name' => (string) ($li['name'] ?? ''),
                'sku' => (string) ($li['sku'] ?? ''),
                'hsn' => (string) ($li['hsn_or_sac'] ?? ''),
                'qty' => max(1, (int) round((float) ($li['quantity'] ?? 1))),
                'price' => round((float) ($li['rate'] ?? 0), 2),
            ];
        }
        $name = trim((string) ($addr['attention'] ?? '')) ?: trim((string) ($doc['customer_name'] ?? ''));
        return [
            'source' => $label,
            'number' => $number,
            'consignee_name' => $name,
            'company' => trim((string) ($doc['customer_name'] ?? '')) !== $name ? trim((string) ($doc['customer_name'] ?? '')) : '',
            'phone' => $phone,
            'email' => $email,
            'address' => trim(implode(', ', array_filter([trim((string) ($addr['address'] ?? '')), trim((string) ($addr['street2'] ?? ''))]))),
            'city' => trim((string) ($addr['city'] ?? '')),
            'state' => trim((string) ($addr['state'] ?? '')),
            'pincode' => preg_replace('/\D/', '', (string) ($addr['zip'] ?? '')) ?: '',
            'invoice_value' => round((float) ($doc['total'] ?? 0), 2),
            'items' => $items,
        ];
    }
}
