<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\DB;

/**
 * Zone logic (same naming as Shiprocket/Metaport):
 *  A = within city, B = within state, C = metro to metro, D = rest of India, E = special destination (J&K, North-East, islands).
 *
 * Accurate city/state data comes from the `pincodes` table (import the India Post pincode directory CSV
 * from Setup > Serviceability). Until then a built-in first-digits approximation is used.
 */
final class Zones
{
    private const PREFIX_STATE = [
        '11' => 'Delhi', '12' => 'Haryana', '13' => 'Haryana', '14' => 'Punjab', '15' => 'Punjab', '16' => 'Punjab',
        '17' => 'Himachal Pradesh', '18' => 'Jammu and Kashmir', '19' => 'Jammu and Kashmir',
        '20' => 'Uttar Pradesh', '21' => 'Uttar Pradesh', '22' => 'Uttar Pradesh', '23' => 'Uttar Pradesh',
        '24' => 'Uttar Pradesh', '25' => 'Uttar Pradesh', '26' => 'Uttar Pradesh', '27' => 'Uttar Pradesh', '28' => 'Uttar Pradesh',
        '30' => 'Rajasthan', '31' => 'Rajasthan', '32' => 'Rajasthan', '33' => 'Rajasthan', '34' => 'Rajasthan',
        '36' => 'Gujarat', '37' => 'Gujarat', '38' => 'Gujarat', '39' => 'Gujarat',
        '40' => 'Maharashtra', '41' => 'Maharashtra', '42' => 'Maharashtra', '43' => 'Maharashtra', '44' => 'Maharashtra',
        '45' => 'Madhya Pradesh', '46' => 'Madhya Pradesh', '47' => 'Madhya Pradesh', '48' => 'Madhya Pradesh',
        '49' => 'Chhattisgarh', '50' => 'Telangana', '51' => 'Andhra Pradesh', '52' => 'Andhra Pradesh', '53' => 'Andhra Pradesh',
        '56' => 'Karnataka', '57' => 'Karnataka', '58' => 'Karnataka', '59' => 'Karnataka',
        '60' => 'Tamil Nadu', '61' => 'Tamil Nadu', '62' => 'Tamil Nadu', '63' => 'Tamil Nadu', '64' => 'Tamil Nadu',
        '67' => 'Kerala', '68' => 'Kerala', '69' => 'Kerala',
        '70' => 'West Bengal', '71' => 'West Bengal', '72' => 'West Bengal', '73' => 'West Bengal', '74' => 'West Bengal',
        '75' => 'Odisha', '76' => 'Odisha', '77' => 'Odisha', '78' => 'Assam', '79' => 'North East',
        '80' => 'Bihar', '81' => 'Jharkhand', '82' => 'Jharkhand', '83' => 'Jharkhand', '84' => 'Bihar', '85' => 'Bihar',
    ];

    private const METRO_PREFIX = ['110', '400', '700', '600', '560', '500', '380', '411'];
    private const SPECIAL_STATES = ['Jammu and Kashmir', 'North East', 'Ladakh', 'Assam', 'Arunachal Pradesh', 'Manipur', 'Meghalaya',
        'Mizoram', 'Nagaland', 'Tripura', 'Sikkim', 'Andaman and Nicobar Islands', 'Lakshadweep'];

    public static function info(string $pin): array
    {
        $row = DB::one('SELECT city, state, is_metro, is_special FROM pincodes WHERE pincode = ?', [$pin]);
        if ($row) {
            return [
                'city' => (string) $row['city'], 'state' => (string) $row['state'],
                'metro' => (bool) $row['is_metro'], 'special' => (bool) $row['is_special'], 'exact' => true,
            ];
        }
        $state = self::PREFIX_STATE[substr($pin, 0, 2)] ?? '';
        if (str_starts_with($pin, '160')) {
            $state = 'Chandigarh';
        }
        return [
            'city' => '', 'state' => $state,
            'metro' => in_array(substr($pin, 0, 3), self::METRO_PREFIX, true),
            'special' => in_array($state, self::SPECIAL_STATES, true) || str_starts_with($pin, '744') || str_starts_with($pin, '682'),
            'exact' => false,
        ];
    }

    public static function zone(string $from, string $to): string
    {
        $a = self::info($from);
        $b = self::info($to);
        if ($b['special'] || $a['special']) {
            return 'E';
        }
        $sameCity = $a['exact'] && $b['exact']
            ? ($a['city'] !== '' && strcasecmp($a['city'], $b['city']) === 0)
            : substr($from, 0, 3) === substr($to, 0, 3);
        if ($sameCity) {
            return 'A';
        }
        if ($a['state'] !== '' && strcasecmp($a['state'], $b['state']) === 0) {
            return 'B';
        }
        if ($a['metro'] && $b['metro']) {
            return 'C';
        }
        return 'D';
    }

    public static function names(): array
    {
        return ['A' => 'Within City', 'B' => 'Within State', 'C' => 'Metro to Metro', 'D' => 'Rest of India', 'E' => 'Special Destination'];
    }
}
