# WaveConnect frontend

React, TypeScript, and Vite frontend for the WaveConnect Laravel API.

## Run locally

```powershell
Copy-Item .env.example .env
npm install
npm run dev
```

By default, Vite serves the app at `http://localhost:5173` and proxies `/api` requests to `http://127.0.0.1:8000`. Set `VITE_BACKEND_ORIGIN` to change the Laravel server origin. Set `VITE_API_BASE_URL` to an absolute API URL when deploying the frontend separately; the API host must allow the frontend origin.

## Public and account routes

- `/login` signs in through `POST /api/v1/auth/login`.
- `/customer`, `/staff`, and `/admin` are role-protected workspaces.
- Signed-in customers, staff, and admins can open the notification bell or `/notifications`.

## Staff workspace

The staff dashboard is available at `/staff`. Staff and admin workspaces provide reservation management, payment review, equipment checkout and returns, walk-in transactions, and session listings. Customers are redirected to their bookings if they try to access staff routes.

Staff operations use the existing API, including staff-only session listings and customer search, `POST /api/v1/staff/rentals` for immediate guest or registered-customer checkout, and payment review endpoints. Staff and admins can also create walk-in transactions through `POST /api/v1/walk-ins`. Guest rentals retain the guest name and phone number without creating a customer account.

## Admin workspace

The admin workspace is available at `/admin` and includes the operational overview plus management pages for activities, instructors, equipment, and schedules. It uses the existing admin API operations and a protected activity listing so inactive catalog entries can be restored.

The public footer contact address is a development placeholder and should be replaced with approved WaveConnect contact details before deployment.

## Activity photos

Activity cards use locally bundled photos in `public/images/activities`. The photos are sourced from Pexels under its free-use license; attribution is not required. See [the Pexels license](https://www.pexels.com/license/).

## Demo accounts

From the backend directory, run `php artisan db:seed` to create or update the demo accounts, then use these credentials to explore the role dashboards:

| Role | Email | Password |
| --- | --- | --- |
| Customer | `customer@waveconnect.test` | `Demo@1234!` |
| Staff | `staff@waveconnect.test` | `Demo@1234!` |
| Admin | `admin@waveconnect.test` | `Demo@1234!` |

Seeding updates these three demo accounts to the listed password. Do not re-seed a database if you do not want its demo account records changed. Existing users are not changed by the name migration except for the additive name-part backfill.

## Notifications and schema updates

Run `php artisan migrate` from the backend directory to apply the additive name and notifications migrations. This preserves existing records; do not use `migrate:fresh`. To deliver scheduled rental due-soon and overdue reminders locally, run `php artisan schedule:work` in a separate backend terminal.

Reminder behavior: due-soon alerts are sent when a checked-out rental is within 24 hours of its due time, and overdue alerts are sent once per rental. The scheduler checks every 15 minutes. Admin low-availability alerts trigger when a category has two or fewer rentable items.

## Build

```powershell
npm run build
```
