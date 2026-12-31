# Taxi Service Management System (Group 4)

A web-based Taxi Service Management System built with **Plain PHP 8.2 (PDO + REST + JSON)** on the backend, **HTML5 / CSS3 / Vanilla JavaScript** on the frontend, and **MySQL 8.0** on XAMPP Apache.

---

## Project Structure

```text
taxi_management_system/
├── .htaccess                     # Same-origin Apache routing (frontend/ + /api/* -> backend/public/)
├── .gitignore
├── README.md
│
├── frontend/                     # Pure HTML5, CSS3, Vanilla JS (no PHP, no DB secrets)
│   ├── index.html
│   ├── login.html
│   ├── register.html
│   ├── admin/                    # Admin & Manager pages
│   │   ├── dashboard.html
│   │   ├── users.html
│   │   ├── driver-applications.html
│   │   ├── driver-application.html
│   │   ├── drivers.html
│   │   ├── vehicles.html
│   │   ├── services.html
│   │   ├── bookings.html
│   │   └── statistics.html
│   ├── driver/                   # Driver portal pages
│   │   ├── register.html
│   │   ├── status.html
│   │   ├── dashboard.html
│   │   ├── profile.html
│   │   └── bookings.html
│   ├── tourist/                  # Customer & Tourist portal pages
│   │   ├── index.html
│   │   ├── services.html
│   │   ├── booking.html
│   │   └── bookings.html
│   └── assets/
│       ├── css/styles.css
│       ├── images/
│       └── js/
│           ├── config.js         # Shared API & base path config
│           ├── api.js            # Reusable fetch() wrapper + CSRF handling
│           ├── auth.js           # Session check, role guards, logout
│           └── navigation.js     # Responsive navbar / sidebar + visitor tracking
│
└── backend/                      # Plain PHP 8.2 REST API & Database Layer
    ├── .htaccess                 # Denies direct HTTP access to internal backend folders
    ├── public/
    │   ├── .htaccess             # Allows public API front controller
    │   └── index.php             # REST API front controller (/api/* -> backend/api/*)
    ├── api/
    │   ├── health.php
    │   ├── auth/                 # register, login, logout, me, csrf
    │   ├── admin/                # users/*, drivers/* (verification), statistics
    │   ├── driver/               # register, me, profile, availability, bookings, booking-status
    │   ├── drivers/              # index, show, create, update, status, assign/unassign-vehicle
    │   ├── services/             # index, show, create, update, status
    │   ├── vehicle-types/        # index, show, create, update, delete
    │   ├── vehicles/             # index, show, create, update, status
    │   ├── bookings/             # index, show, create, assign, status, cancel
    │   └── visitor/              # track.php
    ├── classes/                  # Database, ApiResponse, Session, Auth, Csrf, VisitorTracker
    ├── config/                   # database.php (gitignored), database.example.php
    └── database/                 # create_admin.php, migrate_driver_verification.php, migrations/
```

---

## Architecture & Security

- **Frontend (`frontend/`)**: Static HTML5, CSS3, and Vanilla JS. Communicates exclusively with the backend via `fetch()` using `credentials: 'same-origin'` and `X-CSRF-Token`. Never accesses the database or stores credentials.
- **Backend (`backend/`)**:
  - `backend/.htaccess` blocks all direct HTTP access to `backend/config/`, `backend/classes/`, `backend/database/`, and `backend/api/` (`403 Forbidden`).
  - Only `backend/public/index.php` is exposed to Apache as the API front controller.
  - Authentication uses PHP Sessions (`HttpOnly`, `SameSite=Lax`, `use_strict_mode=1`, session ID regeneration on login) and `password_hash()` / `password_verify()`.
  - State-changing endpoints (`POST`, `PUT`, `PATCH`, `DELETE`) enforce session-based CSRF tokens (`X-CSRF-Token`).

---

## Required Software

- Windows + XAMPP (Apache 2.4 + PHP 8.2+)
- MySQL Server 8.0 (`127.0.0.1:3306`)

---

## Local URLs

- **Frontend Home**: `http://localhost/taxi_management_system/`
- **Login / Sign Up**: `http://localhost/taxi_management_system/login.html` / `http://localhost/taxi_management_system/register.html`
- **Driver Application**: `http://localhost/taxi_management_system/driver/register.html`
- **Tourist Portal**: `http://localhost/taxi_management_system/tourist/index.html`
- **Backend API Health**: `http://localhost/taxi_management_system/api/health.php`
- **Direct Backend Front Controller**: `http://localhost/taxi_management_system/backend/public/api/health.php`

---

## Database Setup

1. Ensure MySQL 8.0 is running on `127.0.0.1:3306` with database `taxi_management_system`.
2. Copy `backend/config/database.example.php` to `backend/config/database.php` and configure credentials (already configured locally).
3. Run database migrations (if not yet applied):
   ```powershell
   php backend/database/migrate_driver_verification.php
   php backend/database/migrate_advanced_features.php
   php backend/database/migrate_tracking.php
   ```
4. (Optional) Seed demo accounts for local development/testing via CLI:
   ```powershell
   php backend/database/seed_demo_accounts.php
   ```
   Or create a custom initial Admin account via CLI:
   ```powershell
   php backend/database/create_admin.php
   ```

---

## Core Business Workflows

- **Service-to-Vehicle-Type Eligibility (`service_vehicle_types`)**: Every taxi service must configure at least one eligible vehicle type. Assigning an ineligible, unavailable, or maintenance vehicle to a booking is rejected on the backend (`422` / `409`).
- **GPS Coordinates & Fare Estimation**: Customers pin pickup and destination locations on an interactive Leaflet + OpenStreetMap map (`frontend/assets/js/config.js` configures tile URLs; no private API keys required). Coordinates (`-90..90`, `-180..180`) are validated on the backend, straight-line Haversine distance is computed, and `estimated_fare = base_fare + (distance_km * price_per_km)` is calculated and snapshotted on the server.
- **Booking Status & Role Permissions**:
  - `PENDING -> CONFIRMED -> IN_PROGRESS -> COMPLETED` (plus `CANCELLED` / `REJECTED`).
  - Managers/Admins can confirm, reject, or cancel bookings, and assign eligible vehicles + approved drivers. Managers cannot directly mark bookings `IN_PROGRESS` or `COMPLETED`.
  - Drivers must follow OTP verification:
    1. `CONFIRMED`: Click **Arrived at Pickup** (`POST /api/driver/arrive-pickup.php?id=...`) → generates a 6-digit `PICKUP` OTP (hashed in `booking_verifications`, expires in 10 min, max 5 attempts, rate-limited).
    2. Customer views their active OTP in `tourist/bookings.html` (`GET /api/bookings/show.php?id=...`, development in-app delivery) and shares it with the driver.
    3. Driver submits OTP (`POST /api/driver/verify-pickup.php?id=...`) → transitions booking to `IN_PROGRESS` and logs `TRIP_STARTED`.
    4. `IN_PROGRESS`: Driver clicks **Arrived at Destination** (`POST /api/driver/arrive-destination.php?id=...`) → issues a separate `COMPLETION` OTP.
    5. Driver submits completion OTP (`POST /api/driver/verify-completion.php?id=...`) → transitions booking to `COMPLETED`, releases vehicle & driver, and logs `TRIP_COMPLETED`.
- **Controlled Manager Override**: When OTP verification cannot be completed (e.g., connectivity loss), Managers submit an override request (`POST /api/bookings/override-request.php`) with a mandatory reason and explanation. Only another Admin can approve or reject it (`PATCH /api/admin/overrides/review.php?id=...`), recorded in `booking_status_history` with `action_type = 'OVERRIDE'`.
