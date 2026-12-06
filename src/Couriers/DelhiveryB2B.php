<?php
declare(strict_types=1);

namespace App\Couriers;

/**
 * Delhivery B2B freight / LTL
 *
 * STATUS: mock mode is ready; the LIVE API is not wired up yet.
 * Fill in the live* methods below once you have the API docs (checklist in docs/COURIERS.md):
 *   liveBook(), liveCancel(), liveTrack(), liveNdrAction()
 * Map the courier's statuses to the normalised codes (listed at the top of CourierInterface.php).
 */
final class DelhiveryB2B extends BaseCourier
{
    public function code(): string
    {
        return 'delhivery_b2b';
    }

    public function label(): string
    {
        return 'Delhivery B2B (LTL)';
    }

    public function kind(): string
    {
        return 'b2b';
    }

    public function supportsToPay(): bool
    {
        return true;
    }

    public static function credentialFields(): array
    {
        return [
            'username' => ['label' => 'Username', 'secret' => false, 'hint' => 'Delhivery B2B / Delhivery One login'],
            'password' => ['label' => 'Password', 'secret' => true, 'hint' => ''],
            'api_token' => ['label' => 'API Token (if available)', 'secret' => true, 'hint' => ''],
            'environment' => ['label' => 'Environment', 'secret' => false, 'hint' => 'staging or production'],
        ];
    }

    public static function defaultSettings(): array
    {
        return array_merge(parent::defaultSettings(), ['tat_days' => 5, 'vol_divisor' => 4000]);
    }

    public static function defaultMaxWeight(): float
    {
        return 0.0;
    }
}
