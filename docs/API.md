# Tirta Mina API Reference (`/api/v1`)

Generated from registered Laravel routes (`php artisan route:list --path=api`).

## Conventions

- **Base URL**: `/api/v1`
- **Content-Type**: `application/json` (except `GET /ponds/{pond}/readings/export` -> `text/csv; charset=UTF-8`)
- **Timestamps**: Stored and serialized in UTC ISO 8601 (`2026-11-14T01:00:00+00:00`). CSV export adds `recorded_at_wib` (`Asia/Jakarta`).
- **Authentication**:
  - User endpoints: `Authorization: Bearer <sanctum-token>`
  - Ingest endpoints: `Authorization: Bearer <INGEST_BRIDGE_TOKEN>`
- **Error Responses**: Consistent JSON `{"message": "...", "errors"?: {...}}` for `401`, `403`, `404`, `405`, `422`, `429`.

---

## Auth

| Method | Path | Auth | Middleware | Description |
|---|---|---|---|---|
| `POST` | `/api/v1/auth/login` | Public | `throttle:login` (10/min per email+IP) | Exchange `{email, password, device_name?}` for `{token, user}` (rejects accounts with `password = null`) |
| `GET` | `/api/v1/auth/google/redirect` | Public | Session + `throttle:oauth` (15/min per IP) | Initiate Google OAuth 2.0 flow with session `state` verification |
| `GET` | `/api/v1/auth/google/callback` | Public | Session + `throttle:oauth` (15/min per IP) | Verify OAuth `state` & `email_verified`, match/link/create `operator` user, store 60 s single-use code in cache, and redirect to `${FRONTEND_URL}/auth/callback?code=...` (or `/login?error=not_invited\|google_failed`) |
| `POST` | `/api/v1/auth/google/exchange` | Public | `throttle:oauth` (15/min per IP) | Exchange single-use `{code, device_name?}` for `{token, user}` |
| `POST` | `/api/v1/auth/logout` | Sanctum | `auth:sanctum` | Revoke current access token |
| `GET` | `/api/v1/auth/me` | Sanctum | `auth:sanctum` | Return `{user}` profile |

---

## Ponds & Telemetry Reads

Operators only access ponds assigned in `user_pond`; admins access all ponds.

| Method | Path | Auth | Description |
|---|---|---|---|
| `GET` | `/api/v1/ponds` | Sanctum | List accessible ponds with `species`, `device`, `actuator_states` |
| `GET` | `/api/v1/ponds/{pond}` | Sanctum | Show single pond details |
| `PATCH` | `/api/v1/ponds/{pond}` | Sanctum | Update pond settings (`name`, `species_id`, heater hysteresis, filter cycle, feed limits); bumps config version and publishes to Node-RED |
| `GET` | `/api/v1/ponds/{pond}/latest` | Sanctum | Latest reading, per-metric `statuses`, `thresholds`, `actuators`, `device`, and `unread_alerts_count` |
| `GET` | `/api/v1/ponds/{pond}/readings` | Sanctum | Query historical data (`from`, `to`, `interval=raw\|hour\|day`, `metrics`, `limit<=1000`, or `per_page<=100` for raw table) |
| `GET` | `/api/v1/ponds/{pond}/readings/export` | Sanctum | Streamed CSV download (`recorded_at_utc`, `recorded_at_wib`, selected metrics; spreadsheet-formula sanitized) |
| `GET` | `/api/v1/ponds/{pond}/activity` | Sanctum | Paginated `actuator_events` (`actuator?`, `source?`, `per_page?`) |
| `GET` | `/api/v1/ponds/{pond}/feed-logs` | Sanctum | Paginated `feed_logs` (`source?`, `result?`, `per_page?`) |

---

## Actuators, Feeding & Commands

| Method | Path | Auth | Description |
|---|---|---|---|
| `GET` | `/api/v1/ponds/{pond}/actuators` | Sanctum | List current `actuator_states` for pond |
| `PATCH` | `/api/v1/ponds/{pond}/actuators/{type}` | Sanctum | Update mode/settings for `heater` (`auto\|manual`, `heater_on_below_c`, `heater_off_above_c`) or `filter` (`manual\|cycle`, `filter_on_min`, `filter_every_h`); publishes config |
| `POST` | `/api/v1/ponds/{pond}/actuators/{type}/command` | Sanctum | Dispatch `{action: on\|off\|auto}` (`202 Accepted`); rejects unsafe `on` commands with `422` when interlocks apply |
| `POST` | `/api/v1/ponds/{pond}/feed` | Sanctum | Dispatch manual feed `{duration_s}` (`202 Accepted`); enforces `feed_max_duration_s`, daily max (WIB), and `feed_min_gap_min` |
| `POST` | `/api/v1/ponds/{pond}/feeder/calibration` | Sanctum | Compute `grams_per_second = weighed_grams / test_duration_s` and set `calibrated_at` |
| `GET` | `/api/v1/ponds/{pond}/feed-schedules` | Sanctum | List feeding schedules |
| `POST` | `/api/v1/ponds/{pond}/feed-schedules` | Sanctum | Create schedule `{time: HH:MM, duration_s, days_mask?, is_active?}`; publishes config |
| `PATCH` | `/api/v1/ponds/{pond}/feed-schedules/{schedule}` | Sanctum | Update schedule; publishes config |
| `DELETE` | `/api/v1/ponds/{pond}/feed-schedules/{schedule}` | Sanctum | Delete schedule; publishes config |
| `GET` | `/api/v1/commands/{command}` | Sanctum | Poll command status (`pending\|sent\|acked\|failed\|timeout`) by UUID |

---

## Alerts

| Method | Path | Auth | Description |
|---|---|---|---|
| `GET` | `/api/v1/alerts` | Sanctum | Paginated alerts (`pond_id?`, `severity?`, `type?`, `unread?`, `open?`, `per_page?`) + `meta.unread_count` |
| `PATCH` | `/api/v1/alerts/{alert}/read` | Sanctum | Mark alert as read |
| `POST` | `/api/v1/alerts/read-all` | Sanctum | Mark all accessible unread alerts (or `pond_id`) as read |

---

## Species, Devices & Users

| Method | Path | Auth | Middleware | Description |
|---|---|---|---|---|
| `GET` | `/api/v1/species` | Sanctum | `auth:sanctum` | List species with thresholds |
| `GET` | `/api/v1/species/{species}/thresholds` | Sanctum | `auth:sanctum` | List thresholds for species |
| `PUT` | `/api/v1/species/{species}/thresholds` | Sanctum | `auth:sanctum`, `role:admin` | Update species thresholds (`crit_min <= ideal_min <= ideal_max <= crit_max`), `is_verified`, `source_note`; publishes config to linked ponds |
| `GET` | `/api/v1/devices` | Sanctum | `auth:sanctum`, `role:admin` | List devices (token hashes never returned) |
| `POST` | `/api/v1/devices` | Sanctum | `auth:sanctum`, `role:admin` | Create device `{uid, name}`; returns plaintext `token` once |
| `POST` | `/api/v1/devices/{device}/rotate-token` | Sanctum | `auth:sanctum`, `role:admin` | Rotate device token; returns new plaintext `token` once |
| `GET` | `/api/v1/users` | Sanctum | `auth:sanctum`, `role:admin` | List users with assigned `pond_ids` and `ponds` |
| `POST` | `/api/v1/users` | Sanctum | `auth:sanctum`, `role:admin` | Create user `{name, email, password, role, pond_ids?}` |
| `PATCH` | `/api/v1/users/{user}` | Sanctum | `auth:sanctum`, `role:admin` | Update user profile, `role`, `pond_ids`, or reset `password` (blocks self-demotion) |
| `DELETE` | `/api/v1/users/{user}` | Sanctum | `auth:sanctum`, `role:admin` | Delete user and revoke tokens (blocks self-deletion) |

---

## Ingest (Node-RED Bridge)

Authenticated via `Authorization: Bearer <INGEST_BRIDGE_TOKEN>` (`hash_equals`) and rate-limited (`throttle:ingest`, `120/min` per `device_uid`).

| Method | Path | Description |
|---|---|---|
| `POST` | `/api/v1/ingest/telemetry` | Store valid sensor metrics (nullifies invalid/out-of-range metrics + raises `sensor_fault`), update device `last_seen_at`/`rssi`/`firmware`, evaluate thresholds, manage alerts |
| `POST` | `/api/v1/ingest/events` | Record `feed` (`feed_logs`), `actuator` (`actuator_events` + `actuator_states` + `interlock` alert), or `sensor_fault` alert |
| `POST` | `/api/v1/ingest/acks` | Update command `{id, ok, reason?}` to `acked` or `failed` (+ `command_failed` alert on failure) |
| `POST` | `/api/v1/ingest/status` | Update device `is_online` (`online\|offline`) and resolve/open `offline` alert |
