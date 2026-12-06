<?php
declare(strict_types=1);

namespace App\Couriers;

/**
 * Xpressbees B2C, max 30 kg per shipment
 *
 * STATUS: mock mode is ready; the LIVE API is not wired up yet.
 * Fill in the live* methods below once you have the API docs (checklist in docs/COURIERS.md):
 *   liveBook(), liveCancel(), liveTrack(), liveNdrAction()
 * Map the courier's statuses to the normalised codes (listed at the top of CourierInterface.php).
 */
final class Xpressbees extends BaseCourier
{
    public function code(): string
    {
        return 'xpressbees';
    }

    public function label(): string
    {
        return 'Xpressbees (upto 30kg)';
    }

    public function kind(): string
    {
        return 'b2c';
    }

    public static function credentialFields(): array
    {
        return [
            'email' => ['label' => 'Login Email', 'secret' => false, 'hint' => 'Xpressbees API login email'],
            'password' => ['label' => 'Password', 'secret' => true, 'hint' => 'Xpressbees API password'],
            'environment' => ['label' => 'Environment', 'secret' => false, 'hint' => 'staging or production'],
        ];
    }

    public static function defaultSettings(): array
    {
        return array_merge(parent::defaultSettings(), ['tat_days' => 4, 'vol_divisor' => 5000]);
    }

    public static function defaultMaxWeight(): float
    {
        return 30.0;
    }
}
