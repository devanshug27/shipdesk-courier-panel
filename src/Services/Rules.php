<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\DB;

/**
 * Courier rules (Setup > Rules). Each rule has optional conditions and an action:
 *   prefer  - put the courier at the top of the list
 *   exclude - remove the courier
 *   force   - use only this courier (if eligible)
 * Rules are applied in priority order (lowest number first).
 */
final class Rules
{
    public static function matches(array $rule, array $in, string $zone, string $toState, float $chargeable): bool
    {
        if ($rule['cond_payment'] === 'topay' ? empty($in['to_pay']) : ($rule['cond_payment'] && $rule['cond_payment'] !== $in['payment_mode'])) {
            return false;
        }
        if ($rule['cond_type'] && $rule['cond_type'] !== $in['type']) {
            return false;
        }
        if ($rule['cond_zone'] && $rule['cond_zone'] !== $zone) {
            return false;
        }
        if ($rule['cond_state'] && strcasecmp(trim($rule['cond_state']), $toState) !== 0) {
            return false;
        }
        if ($rule['cond_weight_min'] !== null && $rule['cond_weight_min'] !== '' && $chargeable < (float) $rule['cond_weight_min']) {
            return false;
        }
        if ($rule['cond_weight_max'] !== null && $rule['cond_weight_max'] !== '' && $chargeable > (float) $rule['cond_weight_max']) {
            return false;
        }
        if ($rule['cond_value_min'] !== null && $rule['cond_value_min'] !== '' && (float) $in['invoice_value'] < (float) $rule['cond_value_min']) {
            return false;
        }
        if ($rule['cond_value_max'] !== null && $rule['cond_value_max'] !== '' && (float) $in['invoice_value'] > (float) $rule['cond_value_max']) {
            return false;
        }
        return true;
    }

    public static function apply(array $options, array $in, string $zone, string $toState): array
    {
        if (!$options) {
            return $options;
        }
        $chargeable = max(array_map(static fn($o) => $o['weights']['chargeable'], $options));
        $rules = DB::all('SELECT * FROM courier_rules WHERE enabled = 1 ORDER BY priority ASC, id ASC');
        foreach ($rules as $rule) {
            if (!self::matches($rule, $in, $zone, $toState, $chargeable)) {
                continue;
            }
            $code = $rule['courier_code'];
            switch ($rule['action']) {
                case 'exclude':
                    $options = array_values(array_filter($options, static fn($o) => $o['code'] !== $code));
                    break;
                case 'force':
                    $forced = array_values(array_filter($options, static fn($o) => $o['code'] === $code));
                    if ($forced) {
                        return array_map(static function ($o) {
                            $o['preferred'] = true;
                            return $o;
                        }, $forced);
                    }
                    break;
                case 'prefer':
                    foreach ($options as &$o) {
                        if ($o['code'] === $code) {
                            $o['preferred'] = true;
                        }
                    }
                    unset($o);
                    break;
            }
        }
        return $options;
    }
}
