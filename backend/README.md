<p align="center"><a href="https://laravel.com" target="_blank"><img src="https://raw.githubusercontent.com/laravel/art/master/logo-lockup/5%20SVG/2%20CMYK/1%20Full%20Color/laravel-logolockup-cmyk-red.svg" width="400" alt="Laravel Logo"></a></p>

<p align="center">
<a href="https://github.com/laravel/framework/actions"><img src="https://github.com/laravel/framework/workflows/tests/badge.svg" alt="Build Status"></a>
<a href="https://packagist.org/packages/laravel/framework"><img src="https://img.shields.io/packagist/dt/laravel/framework" alt="Total Downloads"></a>
<a href="https://packagist.org/packages/laravel/framework"><img src="https://img.shields.io/packagist/v/laravel/framework" alt="Latest Stable Version"></a>
<a href="https://packagist.org/packages/laravel/framework"><img src="https://img.shields.io/packagist/l/laravel/framework" alt="License"></a>
</p>

## Install and run locally

### Prerequisites

- PHP 8.3 or later and Composer
- Node.js and npm
- MySQL

Start the MySQL server and create a database named `waveconnect`. XAMPP can provide MySQL locally, but it is optional. The Laravel API and Vite frontend run as separate development servers.

### Configure and start the backend

From the `backend/` directory, install PHP dependencies and create the local environment file:

```powershell
composer install
Copy-Item .env.example .env
php artisan key:generate
```

Check `backend/.env` and set `DB_CONNECTION=mysql`, `DB_DATABASE=waveconnect`, `DB_HOST`, `DB_PORT`, `DB_USERNAME`, and `DB_PASSWORD` for your MySQL server. Then run the database migrations:

```powershell
php artisan migrate
```

Do not use `php artisan migrate:fresh` on a database containing data. If equipment images or payment proof uploads need to be served, create Laravel's public storage link:

```powershell
php artisan storage:link
```

Start the API server from `backend/`:

```powershell
php artisan serve
```

By default, the API is available at `http://127.0.0.1:8000`.

### Configure and start the frontend

In a second terminal, from the `frontend/` directory, run:

```powershell
Copy-Item .env.example .env
npm install
npm run dev
```

By default, the frontend is available at `http://localhost:5173` and proxies API requests to the backend at `http://127.0.0.1:8000`. Keep both development servers and the MySQL server running while using the application.

## About Laravel

Laravel is a web application framework with expressive, elegant syntax. We believe development must be an enjoyable and creative experience to be truly fulfilling. Laravel takes the pain out of development by easing common tasks used in many web projects, such as:

- [Simple, fast routing engine](https://laravel.com/docs/routing).
- [Powerful dependency injection container](https://laravel.com/docs/container).
- Multiple back-ends for [session](https://laravel.com/docs/session) and [cache](https://laravel.com/docs/cache) storage.
- Expressive, intuitive [database ORM](https://laravel.com/docs/eloquent).
- Database agnostic [schema migrations](https://laravel.com/docs/migrations).
- [Robust background job processing](https://laravel.com/docs/queues).
- [Real-time event broadcasting](https://laravel.com/docs/broadcasting).

Laravel is accessible, powerful, and provides tools required for large, robust applications.

## WaveConnect rental API

### Online payment and cancellation policy

Customers submit GCash, Maya, or bank-transfer payments with a unique reference number and an optional proof image (JPG, PNG, or WebP, maximum 2 MB). Configure account names, numbers, optional QR image paths, and (for bank transfers) the bank name with the `PAYMENT_GCASH_*`, `PAYMENT_MAYA_*`, and `PAYMENT_BANK_*` environment values. The legacy `PAYMENT_ACCOUNT_NAME` and `PAYMENT_ACCOUNT_NUMBER` values remain fallbacks for GCash and Maya. Unconfigured methods are not offered. Uploaded proofs are stored under `storage/app/public/payments/`; run `php artisan storage:link` to make them accessible to staff. Set `RENTAL_ALLOW_COUNTER_PAYMENT=true` to offer Pay at the counter for equipment rentals.

Staff and admins verify submitted payments in the Payments workspace. A pending payment is never shown as unpaid; confirmation marks it paid and confirms an activity reservation in one transaction. Rejection requires a reason, leaves the request pending, and lets the customer resubmit. The optional demo method is available only with `APP_ENV=local` and `PAYMENT_DEMO_MODE=true`; it is disabled by default and is clearly labeled as sending no real money.

Paid bookings and rentals are non-refundable. Cancelling a paid request releases its reservation slot or rental stock while leaving its payment confirmed and in revenue. Revenue totals count confirmed payments and collected late/damage fees only.

See [rental-flow-api.md](docs/rental-flow-api.md) for checkout, payment, return, and cancellation behavior and [revenue-analytics-api.md](docs/revenue-analytics-api.md) for admin-only reporting and payment collection rules. Import [WaveConnect-Rentals.postman_collection.json](docs/WaveConnect-Rentals.postman_collection.json) into Postman to try the endpoints.

### Quantity-based equipment stock

Equipment availability is calculated from the total, rented, damaged, and maintenance quantities. For the existing MySQL `waveconnect` database, verify `DB_CONNECTION=mysql` and `DB_DATABASE=waveconnect` in `backend/.env`, then apply pending additive migrations with `php artisan migrate --force` from `backend/`. Do not run `php artisan migrate:fresh`; the quantity migration backfills existing equipment and rental items in place.

The API returns derived `quantity_available` and `stock_status` alongside the four inventory counts. Customer rental requests specify quantity per equipment item; checkout locks and rechecks stock, returns account for every rented unit, and staff/admin can restore repaired quantities using the repair endpoint. Seed equipment includes multiple stock counts (for example 8 life jackets, 10 masks, 10 snorkel sets, and 10 fins). See the rental API guide for request examples and conflict behavior.

### Equipment images

Equipment create and update endpoints accept an optional `image` upload (JPG, PNG, or WebP; maximum 2 MB). Staff and admins can create or update equipment; only admins can delete it. For updates, Postman should send `POST /api/v1/equipment/{id}` as multipart form data with `_method=PUT`. Send `remove_image=1` to remove an existing upload. The equipment resource returns `image_url`, which is `null` when no image is set.

After applying the additive migration, create Laravel's public storage link from `backend/`:

```powershell
php artisan migrate --path=database/migrations/2026_12_08_153000_add_image_and_active_fields_to_equipment_table.php --force
php artisan storage:link
```

Uploaded images are stored under `storage/app/public/equipment/`. Seeded catalog images are original WaveConnect SVG placeholders in `public/images/equipment/`. No third-party photos have been added, so there are no photo credits to list yet. Replace the placeholders by uploading a separate, properly licensed photo for each item in the staff/admin Equipment editor:

- `longboard.jpg` - Longboard
- `shortboard.jpg` - Shortboard
- `skimboard.jpg` - Skimboard
- `snorkeling-mask.jpg` - Snorkeling Mask
- `snorkel.jpg` - Snorkel
- `swim-fins.jpg` - Swim Fins
- `life-jacket-adult.jpg` - Adult Life Jacket
- `life-jacket-kids.jpg` - Kids Life Jacket
- `rash-guard.jpg` - Rash Guard

### Equipment card images

The customer equipment cards currently use the original WaveConnect SVG placeholders in `public/images/equipment/`, not real photos. Supply a distinct matching photo for each item above and upload it from **Staff/Admin > Equipment > Edit > Equipment image**. The image field accepts JPG, PNG, or WebP up to 2 MB; uploads are stored under `storage/app/public/equipment/`. Do not reuse a photo across equipment types. Add a photo credit here if you choose a freely licensed third-party photo.

Customer cards derive the badge from `quantity_available` and `low_stock_threshold`, so only Available, Low stock, or Out of stock is shown. Damaged and maintenance quantities are returned to staff/admin equipment views, not customer cards. Real photos should be uploaded separately for each item and must not reuse a photo across equipment types.

### Demo data

Confirm `DB_CONNECTION=mysql` and `DB_DATABASE=waveconnect` in `backend/.env`, then run these commands from `backend/`:

```powershell
php artisan migrate --force
php artisan db:seed --class=DemoDataSeeder
```

`DemoDataSeeder` is additive and idempotent. It leaves existing users and untracked catalog records alone; it refreshes its tracked activity names/images and equipment labels, categories, and placeholder image paths. It seeds the core activity offerings and optional extras, plus nine equipment types: Longboard, Shortboard, Skimboard, Snorkeling Mask, Snorkel, Swim Fins, Adult Life Jacket, Kids Life Jacket, and Rash Guard. It creates linked reservations, rentals, and notifications, and prints totals by table. It no longer creates queue entries or queue notifications. The existing `queue_entries` table and its data are preserved; neither `demo:reset` nor the seeder deletes its rows. The expenses table is populated only if it exists. Do not run `migrate:fresh`.

### Walk-in transactions

Staff and admins can register a customer without creating an account at `POST /api/v1/walk-ins`. One request can include an activity session, equipment items, or both. The API checks session capacity and equipment availability under row locks and creates the confirmed, fully paid records atomically. Cash requires the amount received; GCash requires a reference number. A printable receipt is returned in the response. See `docs/rental-flow-api.md` for the request and response shape.

The walk-in form is available from the **Walk-in** item in both staff and admin workspaces. Guest activity reservations store the customer's name and phone in nullable walk-in fields; guest rentals use the existing guest fields. Neither flow creates a user account.

### Queue retirement

The queue board, customer queue-status page, dashboard widgets, queue API routes, and new queue notifications have been removed. Historical queue notifications are hidden from notification lists and unread counts but are not deleted. The `queue_entries` table and existing rows remain intact. The demo reset refuses to delete demo users or activities that are still referenced by preserved queue entries, preventing foreign-key actions from modifying those entries.

Equipment is identified by its name and category. Equipment names are normalized for duplicate checks within a category. Staff/admin can use **Add stock** to increase the existing row's quantity instead of creating duplicates.

The new demo accounts all use `Demo@1234!`:

| Role | Email |
| --- | --- |
| Customer | `demo.data.customer01@waveconnect.test` |
| Customer | `demo.data.customer02@waveconnect.test` |
| Customer | `demo.data.customer03@waveconnect.test` |
| Customer | `demo.data.customer04@waveconnect.test` |
| Customer | `demo.data.customer05@waveconnect.test` |
| Customer | `demo.data.customer06@waveconnect.test` |
| Staff | `demo.data.staff01@waveconnect.test` |
| Staff | `demo.data.staff02@waveconnect.test` |
| Staff | `demo.data.staff03@waveconnect.test` |
| Admin | `demo.data.admin@waveconnect.test` |

Existing `customer@waveconnect.test`, `staff@waveconnect.test`, and `admin@waveconnect.test` accounts are left unchanged. To review what the reset would remove, run `php artisan demo:reset --dry-run`. The interactive `php artisan demo:reset` command removes only rows recorded as created by `DemoDataSeeder`; it refuses to reset while untracked records depend on those demo rows.

## Learning Laravel

Laravel has the most extensive and thorough [documentation](https://laravel.com/docs) and video tutorial library of all modern web application frameworks, making it a breeze to get started with the framework.

In addition, [Laracasts](https://laracasts.com) contains thousands of video tutorials on a range of topics including Laravel, modern PHP, unit testing, and JavaScript. Boost your skills by digging into our comprehensive video library.

You can also watch bite-sized lessons with real-world projects on [Laravel Learn](https://laravel.com/learn), where you will be guided through building a Laravel application from scratch while learning PHP fundamentals.

## Contributing

Thank you for considering contributing to the Laravel framework! The contribution guide can be found in the [Laravel documentation](https://laravel.com/docs/contributions).

## Code of Conduct

In order to ensure that the Laravel community is welcoming to all, please review and abide by the [Code of Conduct](https://laravel.com/docs/contributions#code-of-conduct).

## Security Vulnerabilities

If you discover a security vulnerability within Laravel, please send an e-mail to Taylor Otwell via [taylor@laravel.com](mailto:taylor@laravel.com). All security vulnerabilities will be promptly addressed.

## License

The Laravel framework is open-sourced software licensed under the [MIT license](https://opensource.org/licenses/MIT).
