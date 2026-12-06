<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\DB;

/** SLA Breaches (Metaport jaisa): pickup overdue, stuck in transit, EDD breached, NDR unactioned, RTO stuck. */
final class SlaService
{
    public static function categories(): array
    {
        return [
            'pickup_overdue' => 'Pickup Overdue',
            'stuck_transit' => 'Stuck in Transit',
            'edd_breached' => 'EDD Breached',
            'ndr_unactioned' => 'NDR Unactioned',
            'rto_stuck' => 'RTO Stuck',
        ];
    }

    private const SHIP_SQL = 'SELECT s.*, o.order_no, o.consignee_name, o.pincode FROM shipments s JOIN orders o ON o.id = s.order_id ';

    public static function breaches(): array
    {
        $ph = (int) Settings::get('sla_pickup_hours');
        $th = (int) Settings::get('sla_transit_hours');
        $nh = (int) Settings::get('sla_ndr_hours');
        $rd = (int) Settings::get('sla_rto_days');

        return [
            'pickup_overdue' => DB::all(
                self::SHIP_SQL . "WHERE s.status IN ('booked','pickup_scheduled') AND s.created_at < ? ORDER BY s.created_at",
                [date('Y-m-d H:i:s', strtotime("-$ph hours"))]
            ),
            'stuck_transit' => DB::all(
                self::SHIP_SQL . "WHERE s.status IN ('picked_up','in_transit') AND COALESCE(s.last_event_at, s.created_at) < ? ORDER BY s.last_event_at",
                [date('Y-m-d H:i:s', strtotime("-$th hours"))]
            ),
            'edd_breached' => DB::all(
                self::SHIP_SQL . "WHERE s.status NOT IN ('delivered','rto_delivered','cancelled','lost','rto_initiated','rto_in_transit') AND s.expected_delivery IS NOT NULL AND s.expected_delivery < ? ORDER BY s.expected_delivery",
                [today()]
            ),
            'ndr_unactioned' => DB::all(
                self::SHIP_SQL . "JOIN ndr_cases n ON n.shipment_id = s.id WHERE n.status = 'open' AND n.created_at < ? ORDER BY n.created_at",
                [date('Y-m-d H:i:s', strtotime("-$nh hours"))]
            ),
            'rto_stuck' => DB::all(
                self::SHIP_SQL . "WHERE s.status IN ('rto_initiated','rto_in_transit') AND COALESCE(s.last_event_at, s.created_at) < ? ORDER BY s.last_event_at",
                [date('Y-m-d H:i:s', strtotime("-$rd days"))]
            ),
        ];
    }

    public static function counts(): array
    {
        return array_map('count', self::breaches());
    }
}
