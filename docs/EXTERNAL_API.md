# Group 4 – Taxi Service Management System: External REST API (v1)

This API allows authorized university groups (e.g. **Group 1**, **Group 2**, **Group 3**) to integrate Group 4's direct customer-to-driver ride-hailing service into their own applications.

---

## 1. Base URL

- **Production (Vercel):** `https://<your-vercel-domain>/api/external/v1`
- **Local (XAMPP):** `http://localhost/taxi_management_system/api/external/v1`

---

## 2. Authentication & Security Rules

All requests **must be sent from your group's backend server** (never from browser JavaScript, so your `X-API-Secret` is never exposed).

Include these headers on every request:

| Header | Required | Description |
|---|---|---|
| `X-API-Key` | Yes | Your group's public API key (e.g. `tx_live_group_1_...`) |
| `X-API-Secret` | Yes | Your group's secret key |
| `X-External-Customer-Id` | On customer-scoped endpoints | Your application's unique user/tourist ID (1–120 chars) |
| `Idempotency-Key` | Recommended on `POST /bookings.php` | Unique request key (1–100 chars) to prevent duplicate bookings on retries |

---

## 3. Booking Lifecycle & Statuses

1. `PENDING` — Ride request sent directly to the selected driver (awaiting driver acceptance).
2. `CONFIRMED` — Driver accepted the ride and is reserved.
3. `IN_PROGRESS` — Driver arrived at pickup and verified the Pickup OTP (`123456` in dev).
4. `COMPLETED` — Driver arrived at destination, verified Completion OTP (`123456` in dev), and `final_fare` is calculated.
5. `CANCELLED` — Cancelled by the customer (allowed anytime before `COMPLETED`).
6. `REJECTED` — Rejected by the driver (or auto-rejected if the driver accepted another ride).

---

## 4. Endpoints

### `GET /services.php`
Lists active taxi services and their eligible vehicle types.
- **Query (optional):** `search`, `page`, `limit`

### `GET /taxis-nearby.php`
Returns online, verified, available drivers near the pickup coordinates.
- **Query (required):** `latitude`, `longitude`
- **Query (optional):** `dest_latitude`, `dest_longitude`, `radius_km` (default `5`, max `50`), `taxi_service_id`

### `POST /bookings.php`
Creates a direct ride request for a specific driver.
- **Headers:** `X-API-Key`, `X-API-Secret`, optional `Idempotency-Key`
- **Body (JSON):**
```json
{
  "external_customer_id": "tourist_42",
  "external_customer_name": "Alice Doe",
  "external_customer_phone": "+15551234567",
  "taxi_service_id": 1,
  "driver_id": 3,
  "pickup_location": "City Airport Terminal 1",
  "pickup_latitude": 40.6413,
  "pickup_longitude": -73.7781,
  "destination": "Grand Central Hotel",
  "destination_latitude": 40.7527,
  "destination_longitude": -73.9772,
  "pickup_datetime": "2027-01-02 22:00:00",
  "passenger_count": 2
}
```
- **Response (`201 Created`):** Returns `{ "success": true, "message": "...", "data": { "booking": { ... } } }`.
- Replaying the same `Idempotency-Key` returns `200 OK` with `"idempotent_replay": true` and the existing booking.

### `GET /bookings.php`
Lists bookings belonging to your group (optionally filtered by `external_customer_id` and `status`).

### `GET /booking-show.php?id={id}` (or `&booking_reference={ref}`)
Returns booking status, driver & vehicle details, `estimated_fare`, `final_fare`, `status_history`, `trip_events`, and `active_otps` (`PICKUP`/`COMPLETION`) scoped to `(api_consumer_id, external_customer_id)`.

### `GET /booking-track.php?id={id}` (or `&booking_reference={ref}`)
Returns live driver GPS coordinates (`LIVE`, `STALE`, `NOT_SHARING`, `ENDED`, `UNAVAILABLE`) scoped to `(api_consumer_id, external_customer_id)`.

### `PATCH /booking-cancel.php?id={id}` (also accepts `POST`)
Cancels a `PENDING`, `CONFIRMED`, or `IN_PROGRESS` booking for the owning `external_customer_id`, invalidates active OTPs, and releases the driver & vehicle.

---

## 5. Standard Error Responses

- `401 Unauthorized` — Missing or invalid `X-API-Key` / `X-API-Secret`
- `403 Forbidden` — Inactive API consumer account
- `404 Not Found` — Booking not found (or belongs to another group/customer)
- `409 Conflict` — Driver/vehicle unavailable or booking already in terminal status
- `422 Unprocessable Entity` — Validation error (coordinates, capacity, missing `external_customer_id`)
