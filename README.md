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
3. Run the driver verification migration if not yet applied:
   ```powershell
   php backend/database/migrate_driver_verification.php
   ```
4. (Optional) Seed demo accounts for local development/testing via CLI:
   ```powershell
   php backend/database/seed_demo_accounts.php
   ```
   Or create a custom initial Admin account via CLI:
   ```powershell
   php backend/database/create_admin.php
   ```
