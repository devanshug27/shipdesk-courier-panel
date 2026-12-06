<?php
declare(strict_types=1);

/**
 * Tracking sync for all active shipments (creates NDR cases, COD due dates, RTO charges).
 * Add a cron job that runs every 30 minutes (hosting panel > Cron Jobs):
 *   php /home/uXXXX/domains/yourdomain.com/shipdesk/bin/cron.php
 */
require dirname(__DIR__) . '/bootstrap.php';

use App\Services\TrackingService;

if (PHP_SAPI !== 'cli') {
    exit('CLI only');
}
$res = TrackingService::syncAll();
echo date('c') . " checked={$res['checked']} new_events={$res['events']} errors=" . count($res['errors']) . "\n";
foreach ($res['errors'] as $e) {
    echo "  ! $e\n";
}
