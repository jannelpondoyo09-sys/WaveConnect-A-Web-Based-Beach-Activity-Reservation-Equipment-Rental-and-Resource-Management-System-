# Admin revenue analytics

These endpoints require a Sanctum bearer token. Revenue reporting is restricted to administrators by both the `role:admin` route middleware and the `viewRevenueReport` authorization policy.

Apply additive database updates with:

```powershell
php artisan migrate --force
```

Never use `migrate:fresh`; this update preserves existing records. Existing reservation totals are backfilled from their current activity price and participant count, but historical reservations are left unpaid because the system did not previously record reservation payments.

## Role permissions

| Endpoint | Admin | Staff | Customer |
| --- | --- | --- | --- |
| `GET /api/v1/analytics/revenue` | Allow | 403 | 403 |
| `GET /api/v1/analytics/revenue/export` | Allow | 403 | 403 |
| `PATCH /api/v1/reservations/{id}/payment` | Allow | Allow | 403 |
| `PATCH /api/v1/rentals/{id}/fee-payment` | Allow | Allow | 403 |

## Revenue report

`GET /api/v1/analytics/revenue?from=2026-12-01&to=2026-12-31&group_by=day`

`from` and `to` are optional dates; the default range is the current month through today. `group_by` is `day`, `week`, or `month`. An invalid or reversed range returns standard Laravel validation errors in the API envelope.

The response contains `totals`, a `time_series`, and revenue KPI values for today, this week, and this month with percentage comparisons to the previous equivalent period. `total_revenue` and `net_revenue` are the sum of collected rentals, activity reservations, late fees, and damage fees.

Only records with a paid status and recorded payment time count. Unpaid rentals, reservations, and fees are excluded. Cancelling a paid reservation or rental is non-refundable: the payment remains confirmed and continues to count as revenue. Fees are counted only after staff/admin records their collection.

`GET /api/v1/analytics/revenue/export` accepts the same query parameters and downloads a CSV with the time-series breakdown.

The time-series uses the Strategy pattern: `RevenueAnalyticsService` selects a day, week, or month grouping strategy based on the validated `group_by` value. Each strategy encapsulates how periods are started, advanced, keyed, and labeled, so a new grouping can be added without expanding conditional logic throughout the report calculation.

The project also uses the Observer pattern for model events. `AppServiceProvider` registers observers such as `ReservationObserver`, which sends notifications when reservation records are created or their statuses change.

## Activity reservation payments

Reservations now store a total amount snapshot when created. The amount is participant count multiplied by the activity price at booking time. Staff/admin may record collection for confirmed or completed reservations:

`PATCH /api/v1/reservations/{id}/payment`

```json
{
  "payment_method": "cash",
  "amount_received": "1500.00"
}
```

Staff/admin may record `cash`, GCash, Maya, bank transfer, or an existing legacy `other` payment. Cash may exceed the amount due and the excess is treated as change; online methods must match the exact due amount and include a unique reference number. A payment is recorded as a confirmed payment row. A reservation cannot be directly confirmed without a confirmed payment; recording cash confirms it in the same transaction. Cancelling a paid reservation releases capacity but leaves its confirmed payment and revenue unchanged.

## Late and damage fee collection

Return requests accept per-item assessed damage fees and notes when the item's condition is `damaged` or `under_maintenance`:

```json
{
  "items": [
    {
      "equipment_id": 12,
      "return_condition": "damaged",
      "damage_fee": "175.00",
      "damage_notes": "Cracked fin"
    }
  ],
  "late_fee": "100.00"
}
```

Late fees are calculated as overdue hours (rounded up) multiplied by the configurable `RENTAL_LATE_FEE_PER_HOUR` rate (default PHP 50 per hour per rental); staff can adjust the calculated line item. `additional_charges_total` and `balance_due` are updated on return. Staff can collect the balance during the return request or afterward through `PATCH /api/v1/rentals/{id}/payment`. Fee revenue is included only after payment collection is recorded. The fee-specific endpoint remains available for compatibility:

`PATCH /api/v1/rentals/{id}/fee-payment`

```json
{
  "fee_type": "damage_fee",
  "payment_method": "cash",
  "amount_received": "175.00"
}
```

`fee_type` is `late_fee` or `damage_fee`; payment methods are `cash`, `gcash`, or `other`. Each fee can be collected once. Cash overpayment is accepted as change, while GCash/other must equal the fee amount. Revenue reporting counts the fee only after collection is recorded.
