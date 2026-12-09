# Rental checkout, payments, and returns

These endpoints use the `/api/v1` prefix and require a Sanctum bearer token for a staff or admin account. Rental records remain visible to their customer and authorized staff/admin users.

Run the additive schema update once before using these endpoints:

```powershell
php artisan migrate --force
```

Confirm `DB_CONNECTION=mysql` and `DB_DATABASE=waveconnect` before applying pending additive migrations, and take a database backup first. Do not use `migrate:fresh`; migrations add rental payment tracking, return-charge/balance fields, quantity-based inventory, and walk-in reservation/payment-reference fields without replacing existing data. The hourly late-fee rate is configured by `RENTAL_LATE_FEE_PER_HOUR` (default: PHP 50 per hour per rental).

## Walk-in transactions

`POST /api/v1/walk-ins` is restricted to staff and admins. It registers a guest by name and Philippine mobile number; no account or email is required. Add an activity session, one or more equipment types, or both. The service uses a database transaction and row locks so a capacity or stock conflict prevents the entire transaction.

Cash example:

```json
{
  "name": "Ava Santos",
  "phone": "09171234567",
  "activity_schedule_id": 42,
  "participants": 2,
  "items": [
    { "equipment_id": 12, "quantity": 2 }
  ],
  "duration_hours": 4,
  "payment_method": "cash",
  "amount_received": "1500.00"
}
```

GCash example (activity or equipment may be omitted when it is not part of the transaction):

```json
{
  "name": "Noah Reyes",
  "phone": "09181234567",
  "activity_schedule_id": 42,
  "participants": 1,
  "payment_method": "gcash",
  "reference_no": "GC-REFERENCE-001"
}
```

Activity reservations are created as `confirmed` and `paid`; equipment rentals are immediately checked out and marked paid. GCash references are stored on each created transaction. A successful response includes the reservation and/or rental resources plus a receipt containing the customer, date/time, items, total, payment method, reference, cash received, and change due. Invalid capacity, insufficient inventory, or underpayment returns a validation/conflict response and rolls back all transaction records.

The former queue API endpoints, queue analytics, and queue UI have been retired. The existing `queue_entries` table and records are retained and are not changed by the seeder or reset command.

## Quantity-based equipment inventory

Equipment is identified by name and category and tracks `quantity_total`, `quantity_available`, `quantity_rented`, `quantity_damaged`, and `quantity_maintenance`. Names are matched case-insensitively after trimming and removing whitespace, within each category. Creating or renaming an item to an existing normalized name returns `409 Conflict` with the existing equipment ID; staff/admin can add stock to that row with `POST /api/v1/equipment/{id}/stock` and `{"quantity": 4}`. `quantity_available` is derived; it is never stored. The API also returns `low_stock_threshold` and `stock_status` (`available`, `low_stock`, `out_of_stock`, or `under_maintenance`). Availability is computed as total minus rented, damaged, and maintenance units.

Customer rental requests use `POST /api/v1/rentals` with one to twenty item entries:

```json
{
  "items": [
    { "equipment_id": 12, "quantity": 3 }
  ],
  "due_at": "2026-12-08T17:00:00+08:00"
}
```

The request validates the requested quantity against current availability and returns `409 Conflict` if it is too large. A request does not reserve stock; checkout rechecks availability while locking the equipment rows, then moves the units into `quantity_rented`. This prevents competing checkouts from overselling. The legacy `equipment_ids` array remains accepted as a quantity of one per equipment record.

Equipment create/update accepts `name`, `category`, `rental_price`, `quantity_total`, and `low_stock_threshold` (and optional image fields). Reducing the total below rented, damaged, and maintenance units returns `409 Conflict`. Deleting equipment with rented units returns `409`; existing rental history remains protected. Repair units with:

`PATCH /api/v1/equipment/{equipment}/repair`

```json
{ "source": "damaged", "quantity": 1 }
```

`source` is `damaged` or `under_maintenance`; staff/admin may repair only the quantity currently in that bucket. A successful repair returns those units to availability. Staff/admin inventory tables retrieve stock and all four inventory counts through the authenticated `GET /api/v1/staff/equipment` endpoint. The public `GET /api/v1/equipment` endpoint remains available for customer browsing and does not expose staff inventory counts.

### Equipment image uploads

Staff and admins may create equipment with `POST /api/v1/equipment` or update it with `PUT /api/v1/equipment/{id}`. Both endpoints accept multipart form data, including the regular equipment fields and an optional `image` file (JPG, PNG, or WebP; maximum 2 MB). The API validates the upload in the equipment Form Request. The response resource includes `image_url`, or `null` when no image is assigned.

For multipart updates in Postman, use `POST /api/v1/equipment/{id}` with `_method=PUT`, because Postman's form-data file upload does not reliably send a PUT body. Set `remove_image=1` to clear the existing image instead of uploading a replacement. Uploaded files are stored on Laravel's public disk under `equipment/`; run `php artisan storage:link` once so `image_url` is publicly reachable. Deleting equipment is admin-only and removes its uploaded image after the database deletion succeeds.

## Check out a requested rental

`PATCH /api/v1/rentals/{id}/checkout`

The checkout and optional payment are committed together. Each rental and equipment row is locked while availability is checked and inventory is updated. If the rental is no longer requested or any item is unavailable, the API returns `409 Conflict` and makes no partial changes.

Checkout without payment:

```json
{}
```

Checkout and collect payment:

```json
{
  "mark_as_paid": true,
  "payment_method": "cash",
  "amount_received": "500.00"
}
```

`payment_method` is `cash`, `gcash`, or `other`. Cash may exceed the rental total; change is calculated by the client, while `paid_amount` records the amount applied to the rental. GCash and other methods require the exact total. Payment details are stored with the rental and the equipment becomes `rented`.

## Record payment on a checked-out or returned rental

`PATCH /api/v1/rentals/{id}/payment`

```json
{
  "payment_method": "gcash",
  "amount_received": "300.00"
}
```

Only staff/admin may record payment. Payment can be collected at checkout, after checkout, or against a returned rental's outstanding balance. The received amount must cover the current balance; cash overpayment is treated as change, and GCash/other must match the exact balance. Successful payment updates the base paid amount and fee collection status as applicable. A payment with no remaining balance returns `409 Conflict`.

## Return a checked-out rental

`POST /api/v1/rentals/{id}/return`

Send exactly one condition for each item:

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
  "late_fee": "100.00",
  "payment_method": "cash",
  "amount_received": "575.00"
}
```

For each rental item, report quantities that add up exactly to the rented quantity:

```json
{
  "items": [
    {
      "equipment_id": 12,
      "returned_good_qty": 1,
      "returned_damaged_qty": 1,
      "returned_maintenance_qty": 1,
      "damage_fee": "175.00",
      "damage_notes": "Cracked fin"
    }
  ],
  "late_fee": "100.00"
}
```

The `good`, `fair`, `damaged`, and `under_maintenance` condition values remain supported for single-unit legacy return payloads. The return is recorded with `returned_at`; good/fair units become available, damaged units increase `quantity_damaged`, and maintenance units increase `quantity_maintenance`. Return processing locks the rental, its items, and equipment in one database transaction.

`damage_fee` is the fee per damaged unit; the API multiplies it by `returned_damaged_qty`. `damage_notes` are optional. A return after `due_at` calculates the late fee as `ceil(overdue seconds / 3600) * RENTAL_LATE_FEE_PER_HOUR`; staff may adjust the `late_fee` line before submitting. `additional_charges_total` is late fees plus item-level damage fees. The response includes item return quantities, updated equipment counts, `total_amount`, `paid_amount`, `additional_charges_total`, and `balance_due`. The return may complete without collecting the balance; the rental remains visible to staff as outstanding. To collect immediately, include both `payment_method` and `amount_received`; otherwise use the payment endpoint after return.

## Record a late or damage fee payment

`PATCH /api/v1/rentals/{id}/fee-payment`

```json
{
  "fee_type": "late_fee",
  "payment_method": "cash",
  "amount_received": "600.00"
}
```

The fee-specific endpoint remains available for compatibility. New returns should generally use `/payment` to collect the full outstanding balance; collected fee statuses are synchronized for revenue reporting.

## Cancel a rental

`POST /api/v1/rentals/{id}/cancel`

The existing cancellation confirmation remains in the customer UI and clearly states that paid bookings are non-refundable. Cancelling an unpaid or paid request releases its equipment/slot. Paid requests remain `paid`; no refund status or refund timestamp is created.

## Online payment verification

`GET /api/v1/payments/config` returns configured payment instructions. Set method-specific environment values for GCash (`PAYMENT_GCASH_ACCOUNT_NAME`, `PAYMENT_GCASH_ACCOUNT_NUMBER`, optional `PAYMENT_GCASH_QR_IMAGE`), Maya (`PAYMENT_MAYA_ACCOUNT_NAME`, `PAYMENT_MAYA_ACCOUNT_NUMBER`, optional `PAYMENT_MAYA_QR_IMAGE`), and bank transfers (`PAYMENT_BANK_NAME`, `PAYMENT_BANK_ACCOUNT_NAME`, `PAYMENT_BANK_ACCOUNT_NUMBER`, optional `PAYMENT_BANK_QR_IMAGE`). QR image values may be public storage paths or URLs. `PAYMENT_ACCOUNT_NAME` and `PAYMENT_ACCOUNT_NUMBER` are legacy fallbacks for GCash and Maya. A method is offered only when its required details are configured.

Activity and equipment payment submissions include `payment_method` (`gcash`, `maya`, or `bank_transfer`), a unique `reference_no` (6–100 letters, digits, or hyphens), and optional multipart `proof` (JPG, PNG, or WebP; maximum 2 MB). Proofs are stored under `storage/app/public/payments/`; run `php artisan storage:link` to make the public image URLs available. References are validated as unique by the application; add a unique index on `payments.reference_no` in MySQL for race-safe enforcement after checking existing records.

Demo payments are permitted only when `APP_ENV=local` and `PAYMENT_DEMO_MODE=true`; the flag defaults to false. A demo submission needs no reference or proof and is prominently labeled as sending no real money. Equipment rentals may also use `counter` when `RENTAL_ALLOW_COUNTER_PAYMENT=true`.

Customers may resubmit a rejected payment with multipart form data to `POST /api/v1/reservations/{id}/payments` or `POST /api/v1/rentals/{id}/payments`. The latest payment row drives the status chip: no row is Unpaid (staff also see “No payment record”), `pending` is Pending verification, `confirmed` is Paid, and `rejected` is Payment rejected with its reason.

Staff/admins use `GET /api/v1/payments?status=pending`, `POST /api/v1/payments/{payment}/confirm`, and `POST /api/v1/payments/{payment}/reject` with `{"reason":"..."}`. Confirmation marks the payment paid and confirms an activity reservation in one transaction. Rejection requires a reason, leaves the request pending, and notifies the customer. Staff may record a cash or already-verified online payment against a legacy reservation without a payment row; this creates a confirmed payment row. Directly confirming a reservation without a confirmed payment is rejected with HTTP 409.

## Rental response fields

Rental resources include `payment_status` (`unpaid`, `paid`, `rejected`, or `pending`), `payment_method`, `paid_amount`, `paid_at`, `late_fee`, `late_fee_estimate`, `additional_charges_total`, `balance_due`, item damage fees/notes, and `is_overdue`. `is_overdue` is true only for checked-out rentals whose `due_at` has passed.

Errors use the standard API envelope. Availability conflicts and repeat checkout/payment attempts return HTTP `409`.
