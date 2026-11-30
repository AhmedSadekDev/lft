# USD + Follow-ups + Reefer module — implementation notes

**Date:** 2026-11-22  
**SQL (reviewable, not migrate):** [`docs/sql/2026-11-22-usd-followup-reefer-module.sql`](../sql/2026-11-22-usd-followup-reefer-module.sql)

## Apply before use

1. Run the SQL file on the operational DB (owner-approved).
2. `php artisan permission:cache-reset`
3. Confirm Admin role received: `usd_vault.*`, `follow_ups.*`, `reefer_trips.*`

## Phase 1 — USD

| Piece | Path |
|-------|------|
| Service | `app/Services/UsdVaultService.php` |
| Admin UI | `/dashboard/usd-vault` |
| Agent column | `agents.wallet_usd` |
| Bank column | `banks.amount_usd` |
| Policy edit | Admin delivery-policy update debits/credits `wallet_usd` when `custody_usd` changes |

EGP vault / EGP agent wallet paths are unchanged.

## Phase 2 — Follow-ups

| Piece | Path |
|-------|------|
| Table | `container_follow_ups` |
| UI | `/dashboard/follow-ups` |
| Booking show | Follow-up button per delivery policy |
| Public track | `ContainerResource` + `Api\BookingController` return `follow_ups` + `documents` |

Office staff record status text + optional occurred_at (defaults to now). Apps untouched.

## Phase 3 — Reefer module (merged into bookings, 2026-11-30)

Reefers are **no longer a separate record**. A reefer shipment is a normal booking
(`type_of_action = 4`, "صادر برادات") and each reefer truck is one of its booking containers, so it
shows in the bookings list, the booking page and the mobile apps like any other order.

**SQL (reviewable, not migrate):** [`docs/sql/2026-11-30-reefer-details-on-booking-containers.sql`](../sql/2026-11-30-reefer-details-on-booking-containers.sql)

| Data | Where it lives |
|------|----------------|
| Order, company, factory, stage | `bookings`, `booking_containers` |
| Driver, car, custody EGP / USD | `delivery_policies` (+ `money_transfers`) — edited on the policy screen |
| 11-stage timeline | `reefer_trip_legs` (same rows the agent app writes) |
| Status log | `container_follow_ups.booking_container_id` |
| Hi-Freight sheet fields (permit, foreign trailer, data loggers, certificate, BOL, destination, departure port...) | new `booking_container_reefer_details` (one row per booking container) |

| Piece | Path |
|-------|------|
| Dashboard | `/dashboard/reefer-trips` (list + detail over reefer booking containers) |
| Service | `app/Services/ReeferOrderService.php` |
| App payload | `reefer_details` key on the agent and superagent booking-container resources (`null` for non-reefer orders; no custody values) |

Before the SQL is applied the pages and apps keep working; only the sheet fields are inactive.
Tables `reefer_trips` / `reefer_shipments` from the 2026-11-22 SQL are no longer used by the application
and are not dropped by any file.
