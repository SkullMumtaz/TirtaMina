# ARCHITECTURE — Tirta Mina

## 1. System
```
ESP32 --MQTT--> Mosquitto --> Node-RED --HTTP (bridge token)--> Laravel API --> MySQL
                                  ^                                  |
                                  |<--HTTP-in (localhost, secret)----+  (commands/config)
Browser (Vue SPA) <--HTTPS /api (Sanctum token)--> Nginx --> Laravel
```
- One VPS. Nginx: `/` = built Vue `dist/`, `/api` = Laravel (PHP-FPM). Mosquitto: auth + TLS for ESP32. Node-RED: `adminAuth` on, bound to localhost (or behind Nginx basic auth), HTTP-in routes only reachable from localhost.
- Realtime in MVP = frontend polling (`/ponds/{id}/latest` every ~10 s). SSE/WebSocket later.
- Firmware owns safety + schedules; server owns config, history, alerts, UI.

## 2. MQTT contract (`{uid}` = device uid, e.g. `tm-nila-01`)
| Topic | Dir | QoS | Retain | Payload |
|---|---|---|---|---|
| `tirtamina/{uid}/telemetry` | ESP32→ | 0 | no | see below |
| `tirtamina/{uid}/event` | ESP32→ | 1 | no | `{"type":"feed","source":"schedule\|manual","duration_s":6,"result":"ok\|failed\|skipped","reason":null,"at":"ISO8601"}` also `{"type":"actuator","actuator":"heater","state":true,"source":"auto\|manual\|interlock"}` and `{"type":"sensor_fault","sensor":"water_temp"}` |
| `tirtamina/{uid}/ack` | ESP32→ | 1 | no | `{"id":"<command uuid>","ok":true,"reason":null}` |
| `tirtamina/{uid}/status` | ESP32→ (LWT) | 1 | yes | `online` / `offline` |
| `tirtamina/{uid}/cmd` | →ESP32 | 1 | no | `{"id":"uuid","type":"heater\|filter\|feed\|mode","action":"on\|off\|auto","duration_s":6}` |
| `tirtamina/{uid}/config` | →ESP32 | 1 | yes | full config (below), `version` int incremented on change |

Telemetry (every `telemetry_interval_s`, default 30):
```json
{"ph":7.2,"water_temp_c":28.4,"air_temp_c":31.2,"humidity_pct":68,"water_level_cm":24.5,
 "sensors_ok":{"ph":true,"water_temp":true,"dht":true,"level":true},
 "actuators":{"heater":false,"filter":true,"feeder_busy":false},
 "rssi":-58,"fw":"0.1.0","uptime_s":12345}
```
Config (retained, ESP32 stores it in NVS and applies after boot even if offline):
```json
{"version":7,"telemetry_interval_s":30,
 "thresholds":{"ph":{"crit_min":0,"ideal_min":0,"ideal_max":0,"crit_max":0},
               "water_temp_c":{...},"water_level_cm":{"crit_min":0}},
 "heater":{"mode":"auto","on_below_c":0,"off_above_c":0},
 "filter":{"mode":"cycle","on_min":0,"every_h":0},
 "feeder":{"max_per_day":0,"min_gap_min":0,"max_duration_s":0,
           "schedules":[{"id":1,"time":"07:30","duration_s":6,"days":127,"active":true}]},
 "tz_offset_min":420}
```
(Zeros above are placeholders; real values come from DB.) `days` = bitmask Mon..Sun. Water level is stored as distance-to-surface or depth? **Decide once**: store `water_level_cm` = water depth computed on the ESP32 from sensor height; document in firmware.

## 3. Node-RED flows
1. **Ingest**: MQTT-in `tirtamina/+/telemetry|event|ack|status` → function (extract uid, wrap `{device_uid, ...}`) → HTTP-request POST to Laravel `/api/v1/ingest/{telemetry|events|acks|status}` with header `Authorization: Bearer ${BRIDGE_TOKEN}`; on HTTP error: log + retry (delay) for events/acks.
2. **Command**: HTTP-in `POST /nr/cmd` (secret header from Laravel) → MQTT-out `tirtamina/{uid}/cmd`; returns 202.
3. **Config**: HTTP-in `POST /nr/config` → MQTT-out retained `tirtamina/{uid}/config`.
4. Env vars: `LARAVEL_URL`, `BRIDGE_TOKEN`, `NR_SECRET`. Export flows to `infra/node-red/flows.json` (no secrets inside).

## 4. Laravel
**Auth**: users via Sanctum personal access tokens (SPA sends `Authorization: Bearer`). Supports email+password login (`POST /api/v1/auth/login`) and Google OAuth 2.0 via `laravel/socialite` (`GET /api/v1/auth/google/redirect`, `GET /api/v1/auth/google/callback` with session state verification → 60 s single-use cache code → `POST /api/v1/auth/google/exchange`; Sanctum tokens are never placed in URLs, and Google OAuth never creates or promotes `admin` accounts). Users may also be provisioned via `php artisan user:create` or admin CRUD (`/api/v1/users`). Ingest routes use a bridge token (`INGEST_BRIDGE_TOKEN` in `.env`, compared with `hash_equals`) + `device_uid` in body → resolves `devices.uid`. Roles: `admin`, `operator`.
**Layers**: FormRequests, API Resources, Services (`ReadingIngestService`, `StatusEvaluator`, `AlertService`, `CommandService`, `ConfigPublisher`), Policies, scheduled commands (`readings:aggregate-hourly`, `readings:prune`, `devices:check-offline`), tests (PHPUnit/Pest).
**Config publishing**: any change to thresholds, pond settings, schedules, calibration → bump `config_version`, POST full config to Node-RED `/nr/config` (queued job, retried).
**Command lifecycle**: UI → `POST /ponds/{id}/actuators/{type}/command` → validate (interlock, limits) → insert `commands(status=pending)` → queued job POST Node-RED `/nr/cmd` → `sent` → ESP32 ack → `acked`/`failed`; scheduler marks `timeout` after 30 s. UI polls `GET /commands/{id}`.

### Tables
- `users` (id, name, email, password nullable, role, google_id unique nullable, avatar_url nullable)
- `species` (id, name, slug, is_verified bool, source_note)
- `species_thresholds` (species_id, metric enum[ph,water_temp_c,water_level_cm], crit_min, ideal_min, ideal_max, crit_max) unique(species_id, metric)
- `devices` (id, uid unique, name, token_hash nullable, last_seen_at, firmware, rssi, is_online, config_version)
- `ponds` (id, name, species_id, device_id unique nullable, heater_on_below_c, heater_off_above_c, filter_mode, filter_on_min, filter_every_h, feed_max_per_day, feed_min_gap_min, feed_max_duration_s, grams_per_second nullable, calibrated_at nullable)
- `user_pond` (user_id, pond_id)
- `readings` (id, pond_id, ph, water_temp_c, air_temp_c, humidity_pct, water_level_cm, recorded_at) index(pond_id, recorded_at); all metrics nullable
- `readings_hourly` (pond_id, hour_at, avg/min/max per metric, sample_count) unique(pond_id, hour_at)
- `actuator_states` (pond_id, actuator enum[heater,filter,feeder], mode, is_on, updated_at) unique(pond_id, actuator)
- `actuator_events` (id, pond_id, actuator, state, source enum[auto,manual,interlock,schedule], at)
- `commands` (uuid id, pond_id, user_id, type, payload json, status enum[pending,sent,acked,failed,timeout], reason, created_at, sent_at, acked_at)
- `feed_schedules` (id, pond_id, time, duration_s, days_mask, is_active)
- `feed_logs` (id, pond_id, source, duration_s, est_grams nullable, result, reason, fed_at, command_id nullable)
- `alerts` (id, pond_id, type enum[threshold,offline,sensor_fault,command_failed,interlock], metric nullable, severity enum[info,warning,danger], value nullable, message, is_read, opened_at, resolved_at nullable)
Alert dedupe: one open alert per (pond_id, type, metric, severity); new row only after the previous one resolved or cooldown (10 min) passed; escalation (warning→danger) opens a new one.
Seeders: users (1 admin, 1 operator), species Nila + Gurami (+ optional Lele disabled) with PLACEHOLDER thresholds `is_verified=false`, 2 ponds, 2 devices.

### REST (`/api/v1`, JSON, Sanctum unless noted)
```
POST /auth/login | POST /auth/logout | GET /auth/me
GET  /auth/google/redirect | GET /auth/google/callback | POST /auth/google/exchange
GET  /ponds | GET /ponds/{id} | PATCH /ponds/{id}
GET  /ponds/{id}/latest          # reading + per-metric status + actuators + device online + unread alert count
GET  /ponds/{id}/readings?from&to&interval=raw|hour|day|1m|5m|15m|30m|60m&metrics=ph,water_temp_c
GET  /ponds/{id}/readings/export # CSV stream
GET  /ponds/{id}/actuators | PATCH /ponds/{id}/actuators/{heater|filter}   # mode/settings
POST /ponds/{id}/actuators/{heater|filter}/command   {action:on|off|auto}
POST /ponds/{id}/feed {duration_s}                    # manual feed -> command
GET|POST|PATCH|DELETE /ponds/{id}/feed-schedules[/{sid}]
GET  /ponds/{id}/feed-logs | GET /ponds/{id}/activity
POST /ponds/{id}/feeder/calibration {test_duration_s, weighed_grams}
GET  /commands/{uuid}
GET  /alerts?pond_id&severity&unread | PATCH /alerts/{id}/read | POST /alerts/read-all
GET  /species | GET|PUT /species/{id}/thresholds        (PUT admin)
GET|POST /devices | POST /devices/{id}/rotate-token       (admin; token shown once)
GET|POST /users | PATCH|DELETE /users/{id}                (admin)
# Ingest (bridge token, no Sanctum)
POST /ingest/telemetry | /ingest/events | /ingest/acks | /ingest/status
```
Errors: JSON `{message, errors?}`; 401/403/422/429 handled by the frontend.

Minute intervals return averages aligned to UTC interval boundaries. The dashboard defaults to 15-minute averages and retains 1-hour, 24-hour, and 7-day chart ranges.

### Status evaluation
`StatusEvaluator(metric, value, thresholds)` → `normal|warning|danger|unknown`. `unknown` for null/invalid. Ingest: validate ranges (pH 0–14, water_temp −5–60, humidity 0–100, level ≥ 0) → store → evaluate → alerts → update `devices.last_seen_at`.

## 5. Frontend (Vue 3)
```
src/ api/(http.js,ponds.js,...) stores/(auth,pond,alerts).js composables/(usePolling,useFormat).js
components/(layout/AppShell,Sidebar,BottomNav,TopBar · ui/Card,Chip,Toggle,Button,Modal,BottomSheet · sensors/SensorCard · charts/TrendChart)
views/(Login,Dashboard,Pond,Control,Feed,Notifications,History,Settings) router/ main.js
```
- Tailwind tokens copied from `design/stitch/tirta_mina/DESIGN.md` (Material-style names kept so HTML classes port 1:1). Fonts: Plus Jakarta Sans via self-hosted package; icons: Material Symbols self-hosted subset (keep names used in HTML). Verify package names at install.
- Router guards: auth required except `/login`; admin-only blocks hidden for operators.
- Every view needs loading, empty, error states. Pond selection persisted in Pinia + localStorage (`pondId` only).
- Polling pauses when tab hidden; backoff on errors.

## 6. Firmware (reference for the firmware prompt)
PlatformIO + Arduino framework. Libs: PubSubClient (or AsyncMqttClient), ArduinoJson, OneWire + DallasTemperature, DHT sensor library, ESP32Servo, RTClib (if DS3231). Loop: read sensors (median of N samples, validity checks) → evaluate interlocks → apply heater/filter logic → feed scheduler (RTC/NTP) → publish telemetry → handle cmd/config → watchdog + WiFi/MQTT reconnect with backoff. Relay logic active level configurable. pH: 2-point calibration stored in NVS. Interlocks override any command.

## 7. Deployment (VPS, Ubuntu LTS)
Nginx + PHP-FPM (version required by chosen Laravel), MySQL/MariaDB, Mosquitto (password file, TLS), Node-RED (systemd, adminAuth), Supervisor/systemd for `queue:work`, cron for `schedule:run`, Certbot, UFW (open 80/443/8883 only), nightly `mysqldump` + retention. Frontend deploy: `npm ci && npm run build` → copy `dist/`. `.env` never in git.
