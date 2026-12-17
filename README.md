# WaveConnect

WaveConnect is a booking and rental management system for a beach water-sports business (surfing, skimboarding, snorkeling, paddleboarding, and equipment rentals). It has three role-based workspaces: **customer**, **staff**, and **admin**.

| Part | Stack | Folder |
| --- | --- | --- |
| API | Laravel 13, PHP 8.3+, Laravel Sanctum, MySQL | `backend/` |
| Web app | React 19, TypeScript, Vite, Tailwind CSS, TanStack Query | `frontend/` |

The two parts run as **separate development servers**. The frontend proxies `/api` requests to the backend.

---

## Features

- **Customers:** browse activities and equipment, book sessions, rent equipment, submit payments (GCash, Maya, bank transfer) with a reference number and optional proof image, view bookings, receive notifications.
- **Staff:** manage reservations, verify or reject payments, check out and return equipment, register walk-in transactions, view sessions.
- **Admin:** everything staff can do, plus manage activities, instructors, equipment and schedules, and view revenue reports.
- **Notifications:** in-app bell, plus scheduled rental due-soon and overdue reminders.

---

## Prerequisites

Install these before starting:

- **PHP 8.3 or later** with the usual Laravel extensions (`pdo_mysql`, `mbstring`, `openssl`, `fileinfo`, `curl`, `xml`, `zip`)
- **Composer**
- **Node.js 20+** and **npm**
- **MySQL** (XAMPP, Laragon, or a standalone MySQL server all work)

---

## 1. Create the database

Start MySQL, then create an empty database named `waveconnect`:

```sql
CREATE DATABASE waveconnect CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
```

---

## 2. Set up and start the backend

From the project root:

```bash
cd backend
composer install
cp .env.example .env          # Windows PowerShell: Copy-Item .env.example .env
php artisan key:generate
```

Open `backend/.env` and confirm the database settings match your MySQL server:

```env
DB_CONNECTION=mysql
DB_HOST=127.0.0.1
DB_PORT=3306
DB_DATABASE=waveconnect
DB_USERNAME=root
DB_PASSWORD=your_mysql_password
```

Then run the migrations, seed demo data, and link public storage:

```bash
php artisan migrate
php artisan db:seed
php artisan storage:link
```

Start the API:

```bash
php artisan serve
```

The API is now available at **http://127.0.0.1:8000**.

> **Warning:** Never run `php artisan migrate:fresh` on a database that contains data. It wipes every table. Use `php artisan migrate` to apply new migrations safely.

---

## 3. Set up and start the frontend

Open a **second terminal**:

```bash
cd frontend
cp .env.example .env          # Windows PowerShell: Copy-Item .env.example .env
npm install
npm run dev
```

The web app is now available at **http://localhost:5173**.

Keep MySQL, the backend server, and the frontend server running while you use the app.

---

## 4. Log in with demo accounts

`php artisan db:seed` creates these accounts:

| Role | Email | Password |
| --- | --- | --- |
| Customer | `customer@waveconnect.test` | `Demo@1234!` |
| Staff | `staff@waveconnect.test` | `Demo@1234!` |
| Admin | `admin@waveconnect.test` | `Demo@1234!` |

Seeding resets these three accounts to the password above, so avoid re-seeding a database where you have changed them.

### Optional: richer demo data

For sample reservations, rentals, notifications and extra accounts, run:

```bash
php artisan db:seed --class=DemoDataSeeder
```

This is additive and safe to re-run. It adds accounts such as `demo.data.customer01@waveconnect.test`, `demo.data.staff01@waveconnect.test` and `demo.data.admin@waveconnect.test` (all using `Demo@1234!`).

To preview what removing that demo data would do, run `php artisan demo:reset --dry-run`. Running `php artisan demo:reset` removes only the rows the seeder created.

---

## Optional configuration

### Online payments

Set these in `backend/.env` to show payment methods to customers. Methods left blank are not offered.

```env
PAYMENT_GCASH_ACCOUNT_NAME=
PAYMENT_GCASH_ACCOUNT_NUMBER=
PAYMENT_GCASH_QR_IMAGE=
PAYMENT_MAYA_ACCOUNT_NAME=
PAYMENT_MAYA_ACCOUNT_NUMBER=
PAYMENT_MAYA_QR_IMAGE=
PAYMENT_BANK_NAME=
PAYMENT_BANK_ACCOUNT_NAME=
PAYMENT_BANK_ACCOUNT_NUMBER=
PAYMENT_BANK_QR_IMAGE=
RENTAL_ALLOW_COUNTER_PAYMENT=false   # true enables "Pay at the counter" for rentals
PAYMENT_DEMO_MODE=false              # true enables a fake demo method (only when APP_ENV=local)
```

Uploaded payment proofs and equipment images are stored under `backend/storage/app/public/`, which is why `php artisan storage:link` is needed.

### Rental reminders (scheduler)

To send due-soon and overdue rental reminders locally, run this in a **third terminal** from `backend/`:

```bash
php artisan schedule:work
```

The scheduler checks every 15 minutes. In production, use a cron entry that runs `php artisan schedule:run` every minute instead.

### Frontend environment

`frontend/.env` supports:

```env
VITE_API_BASE_URL=/api/v1
VITE_BACKEND_ORIGIN=http://127.0.0.1:8000
```

Change `VITE_BACKEND_ORIGIN` if your API runs on a different host or port. If you deploy the frontend separately from the API, set `VITE_API_BASE_URL` to the full API URL and make sure the API allows the frontend's origin.

---

## Running tests

Backend (from `backend/`):

```bash
php artisan test
```

Frontend (from `frontend/`):

```bash
npm test
```

---

## Production build

Build the frontend (from `frontend/`):

```bash
npm run build
```

The output is written to `frontend/dist/`, ready to be served by any static host.

For the backend in production, set `APP_ENV=production`, `APP_DEBUG=false`, and a real `APP_URL`, then run `php artisan migrate --force`.

---

## Troubleshooting

| Problem | Fix |
| --- | --- |
| `SQLSTATE[HY000] [1049] Unknown database` | Create the `waveconnect` database (step 1). |
| `SQLSTATE[HY000] [1045] Access denied` | Fix `DB_USERNAME` / `DB_PASSWORD` in `backend/.env`. |
| `No application encryption key has been specified` | Run `php artisan key:generate`. |
| Frontend shows network or 404 errors on API calls | Make sure `php artisan serve` is running and `VITE_BACKEND_ORIGIN` matches its address. |
| Uploaded images or payment proofs do not display | Run `php artisan storage:link`. |
| Changes to `.env` are ignored | Run `php artisan config:clear`. |

---

## Further documentation

- `backend/docs/rental-flow-api.md` covers checkout, payment, return and cancellation behavior.
- `backend/docs/revenue-analytics-api.md` covers admin-only revenue reporting.
- `backend/README.md` has detailed notes on payments, equipment stock, images and walk-ins.
- `frontend/README.md` covers frontend routes and workspaces.

## Security note

Do not commit `backend/.env` to version control. It holds your database password and app key. Share `.env.example` instead.
