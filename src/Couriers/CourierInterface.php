<?php
declare(strict_types=1);

namespace App\Couriers;

/**
 * Every courier (Delhivery, Xpressbees, Gati ...) is an adapter class implementing this interface.
 * The rest of the panel only talks to this interface, never to a courier's API directly.
 *
 * Normalised tracking status codes (adapters map the courier's statuses to these):
 *   booked, pickup_scheduled, picked_up, in_transit, out_for_delivery, delivered,
 *   undelivered, rto_initiated, rto_in_transit, rto_delivered, cancelled, lost
 */
interface CourierInterface
{
    public function code(): string;

    public function label(): string;

    /** 'b2c' (parcel) or 'b2b' (LTL / freight) */
    public function kind(): string;

    /** Fields shown in Setup > Couriers for API credentials: [key => [label, secret(bool), hint]] */
    public static function credentialFields(): array;

    /** @return array{freight:float,cod:float,fuel:float,other:float,subtotal:float,gst:float,total:float,tat_days:int,chargeable_weight:float}|null  null = courier is not quotable (e.g. no rate card) */
    public function quote(array $ctx): ?array;

    /**
     * Create the shipment at the courier.
     * @return array{awb:string,lr_no:?string,expected_delivery:?string,raw:array}
     */
    public function book(array $order, array $boxes, array $items, array $warehouse, array $quote): array;

    public function cancel(array $shipment): bool;

    /** @return list<array{status:string,location:string,remark:string,time:string}> oldest first */
    public function track(array $shipment): array;

    /** $action: reattempt | rto | update. $payload: new_phone, new_address, date, note */
    public function ndrAction(array $shipment, array $case, string $action, array $payload): bool;

    /** Label / LR copy as printable HTML (or null to use the built-in label template). */
    public function labelHtml(array $shipment, array $order): ?string;
}
