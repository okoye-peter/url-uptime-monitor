# Sevenz Healthcare — Uptime Monitor

A Laravel 13 API that periodically checks a set of URLs, records their availability history, and sends email alerts when sites go down or recover.

---

## Requirements

| Tool | Version |
|------|---------|
| PHP | 8.4+ |
| Composer | 2.x |
| SQLite | 3.x (bundled with PHP) |

> MySQL / PostgreSQL also work — update `DB_*` variables in `.env` accordingly.

---

## Setup

```bash
# 1. Clone and enter the project
git clone https://github.com/YOUR_USERNAME/sevenz-uptime-monitor.git
cd sevenz-uptime-monitor

# 2. Install PHP dependencies
composer install

# 3. Copy environment file and generate app key
cp .env.example .env
php artisan key:generate

# 4. Create the SQLite database file and run migrations
touch database/database.sqlite
php artisan migrate

# 5. Set your notification email in .env
#    NOTIFICATION_EMAIL=you@example.com

# 6. Start the queue worker (processes check jobs and sends email)
php artisan queue:work

# 7. Start the scheduler (dispatches checks every minute)
php artisan schedule:work

# 8. Start the development server
php artisan serve
```

The API will be available at `http://localhost:8000/api`.

---

## Environment Variables

| Variable | Default | Description |
|----------|---------|-------------|
| `DB_CONNECTION` | `sqlite` | Database driver |
| `QUEUE_CONNECTION` | `database` | Queue driver |
| `MAIL_MAILER` | `log` | Mail driver (`log` writes to `storage/logs`) |
| `MAIL_FROM_ADDRESS` | `hello@example.com` | Sender address |
| `NOTIFICATION_EMAIL` | _(empty)_ | Recipient of up/down alerts |

For production email delivery, set `MAIL_MAILER=smtp` and provide `MAIL_HOST`, `MAIL_PORT`, `MAIL_USERNAME`, `MAIL_PASSWORD`.

---

## Authentication

All monitor endpoints require a valid JWT bearer token. Tokens are obtained by registering or logging in.

### Why JWT?

Rather than session cookies (which require a stateless API to maintain server-side session state) or Laravel Sanctum's opaque tokens (which need a database lookup on every request), JWT encodes the user identity directly in the signed token. The server only needs the secret key to verify it — no database hit on every request.

The `api` guard in `config/auth.php` is set to the `jwt` driver. All monitor routes are wrapped in `middleware('auth:api')`, so Laravel automatically resolves the token from the `Authorization: Bearer <token>` header and populates `Auth::user()`.

---

### `POST /api/auth/register`

Create a new account. Returns a JWT token immediately — no separate login step needed.

**Request body:**
```json
{
  "name": "Jane Smith",
  "email": "jane@example.com",
  "password": "secret123",
  "password_confirmation": "secret123"
}
```

**201 Created:**
```json
{
  "access_token": "<jwt>",
  "token_type": "bearer",
  "expires_in": 3600
}
```

---

### `POST /api/auth/login`

Exchange credentials for a JWT token.

**Request body:**
```json
{
  "email": "jane@example.com",
  "password": "secret123"
}
```

**200 OK:**
```json
{
  "access_token": "<jwt>",
  "token_type": "bearer",
  "expires_in": 3600
}
```

**401 Unauthorized:**
```json
{ "message": "Invalid credentials." }
```

---

### `POST /api/auth/logout`

Invalidates the current token. Requires `Authorization: Bearer <token>`.

**200 OK:**
```json
{ "message": "Logged out successfully." }
```

---

### `GET /api/auth/me`

Returns the authenticated user's profile. Requires `Authorization: Bearer <token>`.

**200 OK:**
```json
{
  "data": {
    "id": 1,
    "name": "Jane Smith",
    "email": "jane@example.com",
    "created_at": "2026-05-17T10:00:00.000000Z"
  }
}
```

---

## API Reference

All monitor endpoints require `Authorization: Bearer <token>`. Every monitor is owned by the authenticated user — users can only see and interact with their own monitors.

### `POST /api/monitors`

Register a new URL to monitor.

**Request body:**
```json
{
  "url": "https://example.com",
  "check_interval": 5,
  "threshold": 3
}
```

| Field | Type | Required | Description |
|-------|------|----------|-------------|
| `url` | string | Yes | A valid, unique HTTP/HTTPS URL |
| `check_interval` | integer | No | Minutes between checks (default: 5, min: 1, max: 60) |
| `threshold` | integer | No | Consecutive failures before marking as down (default: 3, min: 1) |

**201 Created:**
```json
{
  "data": {
    "id": 1,
    "url": "https://example.com",
    "check_interval": 5,
    "threshold": 3,
    "status": "pending",
    "last_checked_at": null,
    "uptime_percentage": null,
    "created_at": "2026-05-17T10:00:00.000000Z"
  }
}
```

**422 Unprocessable Entity** (validation failure or duplicate URL):
```json
{
  "message": "The url field is required.",
  "errors": {
    "url": ["The url field is required."]
  }
}
```

---

### `GET /api/monitors`

List all registered monitors with their current status.

**200 OK:**
```json
{
  "data": [
    {
      "id": 1,
      "url": "https://example.com",
      "check_interval": 5,
      "threshold": 3,
      "status": "up",
      "last_checked_at": "2026-05-17T10:05:00.000000Z",
      "uptime_percentage": 99.5,
      "created_at": "2026-05-17T10:00:00.000000Z"
    }
  ]
}
```

`status` is one of: `pending`, `up`, `down`.
`uptime_percentage` is `null` until the first check completes.

---

### `GET /api/monitors/{id}/history`

Paginated check history for a monitor, ordered newest first.

**Query parameters:**

| Param | Default | Max |
|-------|---------|-----|
| `page` | 1 | — |
| `per_page` | 15 | 100 |

**200 OK:**
```json
{
  "data": [
    {
      "id": 1,
      "monitor_id": 1,
      "status_code": 200,
      "response_time_ms": 245,
      "is_up": true,
      "checked_at": "2026-05-17T10:05:00.000000Z"
    }
  ],
  "meta": {
    "current_page": 1,
    "per_page": 15,
    "total": 50
  }
}
```

`is_up` is `true` for 2xx and 3xx status codes.
`status_code` is `0` and `response_time_ms` is `null` when the request timed out or failed to connect.

**404 Not Found:**
```json
{ "message": "Monitor not found." }
```

---

## How the Monitoring Works

### Overview

```
schedule:work (every 1 min)
    └─ monitors:check command
            └─ for each due monitor → dispatch CheckMonitorJob (queued)
                    └─ MonitorCheckService::check()
                            ├─ ping URL
                            ├─ save MonitorCheck record
                            ├─ update monitor status
                            └─ send email notification (if status changed)
```

### Why monitors are user-scoped

Each monitor has a `user_id` foreign key. The `MonitorController` queries only `Auth::user()->monitors` rather than `Monitor::all()`, so there is no way for one user to see or interact with another user's monitors. The history endpoint does an explicit `$monitor->user_id !== Auth::id()` check and returns a 404 (not a 403) so that monitor IDs belonging to other users are not enumerable.

URL uniqueness is enforced per-user via a composite `(user_id, url)` unique index — two different users can each monitor the same URL independently.

### Step-by-step

**1. One cron entry, many intervals**

`routes/console.php` schedules `monitors:check` to run every minute via Laravel's scheduler. On a server you only need one crontab line: `* * * * * php artisan schedule:run`.

Each monitor stores its own `check_interval` (in minutes). The command's `isDue()` check — "is `last_checked_at + check_interval` in the past?" — is evaluated per-monitor at runtime. This means a single scheduler tick can correctly handle a mix of monitors with different frequencies (every 1 min, every 5 min, etc.) without needing a separate cron job per monitor.

**2. Jobs are dispatched, not executed inline**

The command dispatches a `CheckMonitorJob` for each due monitor rather than checking them synchronously. This keeps the command fast regardless of how many monitors exist — it just pushes work onto the queue and exits. The queue worker (`php artisan queue:work`) picks up and executes jobs concurrently, so 50 monitors don't wait for each other.

**3. HTTP ping**

`MonitorCheckService::ping()` makes an HTTP GET with a 10-second timeout and **without following redirects**. Not following redirects is intentional: a 301/302 response means the endpoint itself replied, so the service is reachable — treating it as down would be a false alert. Status codes 200–399 are "up"; anything else (4xx, 5xx, timeout, connection refused) is "down", stored as status code `0`.

Every result — status code, response time, up/down — is saved as a `MonitorCheck` record, which is what powers the uptime percentage and check history endpoints.

**4. Threshold before alerting**

A single failed ping doesn't immediately mark a monitor as `down` or fire a notification. Instead, `consecutive_failures` increments on each failed check, and the status only flips to `down` (and a notification is sent) once that count reaches the monitor's `threshold`. This prevents alert spam from transient network blips.

**5. Notifications fire once per status change**

`MonitorDownNotification` is sent only when the threshold is first crossed (not on every subsequent failure). `MonitorUpNotification` is sent only when the status recovers from `down` to `up`. This means you get exactly two emails per incident: one when it goes down, one when it comes back up.

---

## Running Checks Manually

```bash
# Trigger checks right now (bypasses scheduler timing)
php artisan monitors:check
```

---

## Running Tests

```bash
php artisan test
```
