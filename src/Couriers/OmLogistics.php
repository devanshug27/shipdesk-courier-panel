<?php
declare(strict_types=1);

namespace App\Couriers;

/**
 * Om Logistics (LTL)
 *
 * STATUS: mock mode is ready; the LIVE API is not wired up yet.
 * Fill in the live* methods below once you have the API docs (checklist in docs/COURIERS.md):
 *   liveBook(), liveCancel(), liveTrack(), liveNdrAction()
 * Map the courier's statuses to the normalised codes (listed at the top of CourierInterface.php).
 */
final class OmLogistics extends BaseCourier
{
    public function code(): string
    {
        return 'om_logistics';
    }

    public function label(): string
    {
        return 'Om Logistics';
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
            'username' => ['label' => 'Username', 'secret' => false, 'hint' => ''],
            'password' => ['label' => 'Password', 'secret' => true, 'hint' => ''],
            'api_key' => ['label' => 'API Key', 'secret' => true, 'hint' => ''],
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
