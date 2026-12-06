<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\Config;
use App\Core\DB;
use App\Core\Request;
use App\Services\TrackingService;

/** Public endpoints protected by secret keys from .env: courier webhooks and web-cron. */
final class SystemController extends Controller
{
    private function keyOk(string $envName, Request $r): bool
    {
        $expected = (string) Config::get($envName, '');
        return strlen($expected) >= 8 && hash_equals($expected, (string) $r->get('key', ''));
    }

    /** POST /webhook/{courier}?key=WEBHOOK_KEY - payload is stored; adapters can parse it once docs are available. */
    public function webhook(Request $r, array $p): string
    {
        if (!$this->keyOk('WEBHOOK_KEY', $r)) {
            return $this->json(['ok' => false, 'error' => 'forbidden'], 403);
        }
        $body = file_get_contents('php://input') ?: '';
        DB::insert('webhook_log', [
            'courier_code' => mb_substr((string) $p['courier'], 0, 40),
            'payload' => mb_substr($body, 0, 60000),
            'ip' => $_SERVER['REMOTE_ADDR'] ?? null,
            'received_at' => now(),
        ]);
        return $this->json(['ok' => true]);
    }

    /** GET /cron/run?key=CRON_KEY - same job as `php bin/cron.php`, for hosts without cron access. */
    public function cron(Request $r, array $p): string
    {
        if (!$this->keyOk('CRON_KEY', $r)) {
            return $this->json(['ok' => false, 'error' => 'forbidden'], 403);
        }
        return $this->json(['ok' => true] + TrackingService::syncAll());
    }
}
