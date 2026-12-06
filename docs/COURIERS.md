# Making a courier LIVE

Each courier lives in `src/Couriers/<Name>.php`. In mock mode everything is simulated. To go LIVE, fill in four methods
(they currently throw `notWired()`, so a real booking can never happen by accident):

| Method | Purpose | Returns |
|---|---|---|
| `liveBook($order,$boxes,$items,$warehouse,$quote)` | Booking / pickup request | `['awb','lr_no','expected_delivery','raw']` |
| `liveCancel($shipment)` | Cancel | `true` |
| `liveTrack($shipment)` | Status + events | normalised events (see the format of `BaseCourier::mockTrack`) |
| `liveNdrAction($shipment,$case,$action,$payload)` | Re-attempt / RTO / details update | `true` |

Map courier statuses to the normalised codes: booked, pickup_scheduled, picked_up, in_transit, out_for_delivery, delivered, undelivered, rto_initiated, rto_in_transit, rto_delivered, cancelled, lost.

## What you need per courier
- API docs (booking, cancel, tracking, label, NDR, pincode serviceability) and one **sample response** for every call
- Credentials are entered in the panel under Setup > Couriers > <courier> (stored encrypted), never in code
- Rate card (zone or slab based), COD / fuel / FOV / handling charges, volumetric divisor, TAT
- Serviceability pincode list (CSV: pincode, cod, prepaid, oda)

| Courier | Code | Type | Note |
|---|---|---|---|
| Delhivery B2C | delhivery_b2c | b2c | token + client name |
| Xpressbees | xpressbees | b2c | max 30 kg |
| Delhivery B2B | delhivery_b2b | b2b | LR / freight |
| Gati KWE (All Cargo) | gati_kwe | b2b | |
| Om Logistics | om_logistics | b2b | |
| Safexpress | safexpress | b2b | |

Order of going live: one courier at a time with staging / test credentials, verify tracking sync, then set mode = LIVE.

## Zoho Inventory auto-fill (not a courier)
Setup > Zoho Inventory: Self Client credentials + one-time grant code (panel stores a refresh token, encrypted). On New Order, typing an invoice / sales order / delivery challan / credit note number in "Order no" fills consignee and products from Zoho Inventory (`ZohoInventory::lookup`). Response parsing is UNVERIFIED against a real account; delivery-challan and credit-note list filters follow the docs (challan uses `search_text` + exact match locally).

## Orders: no B2C/B2B split (multi-box)
- An order has no "type" any more. 1 box -> every courier; 2+ boxes -> couriers with `supportsMultiBox()` (freight couriers + Delhivery B2C). Xpressbees = single box only.
- **Per-box billing is Delhivery B2C only** (`billsPerBox()`): each physical box is quoted on its own weight + L/B/H (min 0.5 kg per box) and the quotes are summed; COD fee once (first box); max-weight applies per box. Every other courier is quoted on the total chargeable weight.
- Delhivery B2C multi-box (MPS) is **quote-only** in live mode (`canBookMultiBox()` false): docs have no MPS payload sample (master/child waybills, how the master is chosen, duplicate order-id check, COD split unknown). Shown as "Quote only", cannot be booked. Mock mode can book.
- **To-Pay is a checkbox** (`orders.to_pay`), independent of Prepaid/COD. It never hides a courier. Couriers with `supportsToPay()` (Delhivery B2B, Om Logistics) will add a To-Pay charge (rate/doc pending from the user; options are tagged `topay_pending` until then).
- `orders.type` is kept and derived (b2c = single box, b2b = multi box) for rate rules ("Single box / Multi box"). Rule condition Payment=To-Pay matches the flag.
- DB: `DB::autoUpgrade()` (called from public/index.php) runs `migrate()` once per schema version; `DB::upgrade()` adds `orders.to_pay` and converts old payment_mode='topay' orders.
