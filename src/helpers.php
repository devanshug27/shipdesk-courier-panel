<?php
declare(strict_types=1);

use App\Core\Config;

function e($v): string
{
    return htmlspecialchars((string) ($v ?? ''), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function now(): string
{
    return date('Y-m-d H:i:s');
}

function today(): string
{
    return date('Y-m-d');
}

function money($n): string
{
    $n = (float) $n;
    $neg = $n < 0;
    $s = number_format(abs($n), 2, '.', '');
    [$int, $dec] = explode('.', $s);
    // Indian digit grouping: 12,34,567
    if (strlen($int) > 3) {
        $last3 = substr($int, -3);
        $rest = substr($int, 0, -3);
        $rest = preg_replace('/\B(?=(\d{2})+(?!\d))/', ',', $rest);
        $int = $rest . ',' . $last3;
    }
    return ($neg ? '-' : '') . '₹' . $int . '.' . $dec;
}

function fmt_dt(?string $s): string
{
    if (!$s) {
        return '—';
    }
    $t = strtotime($s);
    return $t ? date('d M Y, h:i A', $t) : $s;
}

function fmt_d(?string $s): string
{
    if (!$s) {
        return '—';
    }
    $t = strtotime($s);
    return $t ? date('d M Y', $t) : $s;
}

function base_path(): string
{
    static $base = null;
    if ($base !== null) {
        return $base;
    }
    $appUrl = Config::get('APP_URL', '');
    if ($appUrl) {
        $path = parse_url($appUrl, PHP_URL_PATH);
        return $base = rtrim((string) $path, '/');
    }
    $dir = rtrim(str_replace('\\', '/', dirname($_SERVER['SCRIPT_NAME'] ?? '')), '/');
    if (str_ends_with($dir, '/public')) {
        $dir = substr($dir, 0, -7);
    }
    return $base = $dir;
}

function url(string $path = ''): string
{
    return base_path() . '/' . ltrim($path, '/');
}

function asset(string $path): string
{
    $v = @filemtime(ROOT . '/public/assets/' . $path) ?: 1;
    return url('assets/' . $path) . '?v=' . $v;
}

function redirect(string $path): never
{
    header('Location: ' . (str_starts_with($path, 'http') ? $path : url($path)));
    exit;
}

function session_boot(): void
{
    if (PHP_SAPI === 'cli') {
        $_SESSION = $_SESSION ?? [];   // scripts and tests: no real session
        return;
    }
    if (session_status() === PHP_SESSION_NONE) {
        $secure = !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off';
        session_set_cookie_params(['httponly' => true, 'samesite' => 'Lax', 'secure' => $secure, 'path' => '/']);
        session_name('shipdesk');
        session_start();
    }
}

function csrf_token(): string
{
    session_boot();
    if (empty($_SESSION['csrf'])) {
        $_SESSION['csrf'] = bin2hex(random_bytes(24));
    }
    return $_SESSION['csrf'];
}

function csrf_field(): string
{
    return '<input type="hidden" name="_csrf" value="' . e(csrf_token()) . '">';
}

function flash(string $type, string $msg): void
{
    session_boot();
    $_SESSION['flash'][] = ['type' => $type, 'msg' => $msg];
}

function flashes(): array
{
    session_boot();
    $f = $_SESSION['flash'] ?? [];
    unset($_SESSION['flash']);
    return $f;
}

function old(string $key, $default = '')
{
    return $_SESSION['old'][$key] ?? $default;
}

function status_label(string $s): string
{
    static $map = [
        'booked' => 'Booked',
        'pickup_scheduled' => 'Pickup Scheduled',
        'picked_up' => 'Picked Up',
        'in_transit' => 'In Transit',
        'out_for_delivery' => 'Out for Delivery',
        'delivered' => 'Delivered',
        'undelivered' => 'Undelivered (NDR)',
        'rto_initiated' => 'RTO Initiated',
        'rto_in_transit' => 'RTO In Transit',
        'rto_delivered' => 'RTO Delivered',
        'cancelled' => 'Cancelled',
        'lost' => 'Lost',
        'new' => 'New',
    ];
    return $map[$s] ?? ucfirst(str_replace('_', ' ', $s));
}

function badge(string $s): string
{
    $cls = match ($s) {
        'delivered', 'received', 'settled', 'resolved', 'accepted' => 'ok',
        'undelivered', 'rto_initiated', 'rto_in_transit', 'rto_delivered', 'lost', 'rejected', 'open', 'disputed' => 'bad',
        'cancelled' => 'muted',
        'out_for_delivery', 'in_transit', 'picked_up', 'reattempt' => 'info',
        default => 'warn',
    };
    return '<span class="badge ' . $cls . '">' . e(status_label($s)) . '</span>';
}

function is_active_shipment_status(string $s): bool
{
    return !in_array($s, ['delivered', 'rto_delivered', 'cancelled', 'lost'], true);
}

function indian_states(): array
{
    return [
        'Andaman and Nicobar Islands', 'Andhra Pradesh', 'Arunachal Pradesh', 'Assam', 'Bihar', 'Chandigarh',
        'Chhattisgarh', 'Dadra and Nagar Haveli and Daman and Diu', 'Delhi', 'Goa', 'Gujarat', 'Haryana',
        'Himachal Pradesh', 'Jammu and Kashmir', 'Jharkhand', 'Karnataka', 'Kerala', 'Ladakh', 'Lakshadweep',
        'Madhya Pradesh', 'Maharashtra', 'Manipur', 'Meghalaya', 'Mizoram', 'Nagaland', 'Odisha', 'Puducherry',
        'Punjab', 'Rajasthan', 'Sikkim', 'Tamil Nadu', 'Telangana', 'Tripura', 'Uttar Pradesh', 'Uttarakhand',
        'West Bengal',
    ];
}

function audit(string $action, string $detail = ''): void
{
    try {
        App\Core\DB::insert('audit_log', [
            'user_id' => App\Core\Auth::id(),
            'action' => $action,
            'detail' => mb_substr($detail, 0, 500),
            'created_at' => now(),
        ]);
    } catch (\Throwable) {
        // auditing must never break a request
    }
}
