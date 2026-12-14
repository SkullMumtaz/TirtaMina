# Tirta Mina
IoT aquaculture monitoring and control web application (Indonesian UI) for tracking pond water quality and controlling heater, filter, and feeder actuators remotely.
TEAM BEHIND THIS PROJECT:
[Amanullah Mumtaz,
Fiijannatin Aliyah,
Evta Fernanda]

## Stack

- **Backend (`laravel/`)**: Laravel (PHP), SQLite for local development (MySQL/MariaDB supported for deployment), Laravel Sanctum (SPA token auth), database queue + scheduler
- **Frontend (`vue/`)**: Vue 3, Vite, Tailwind CSS, Pinia, Vue Router, Chart.js (`vue-chartjs`)
- **Infra (`infra/`)**: Mosquitto (MQTT broker), Node-RED (MQTT ↔ Laravel HTTP bridge), Nginx, systemd/Supervisor
- **Firmware (`firmware/`)**: ESP32 (PlatformIO + Arduino framework) with pH, DS18B20, DHT22, JSN-SR04T sensors, heater/filter relays, and feeder servo

## Repository Layout

- `laravel/` — Laravel REST API & ingest service
- `vue/` — Vue 3 SPA
- `infra/` — Mosquitto, Node-RED flows (`infra/node-red/flows.json`), Nginx & deployment configs
- `firmware/` — PlatformIO ESP32 firmware
- `docs/` — Product requirements ([PRD](docs/PRD.md)), architecture ([ARCHITECTURE](docs/ARCHITECTURE.md)), and decision log ([DECISIONS](docs/DECISIONS.md))
- `design/stitch/` — UI design reference (`tirta_mina/DESIGN.md` and HTML mockups)

## Running Each Part

### Backend (`laravel/`)

SQLite is used for local development, so MySQL does not need to be installed. The database file is created by the commands below.

```bash
cd laravel
cp .env.example .env
composer install
php artisan key:generate
touch database/database.sqlite
php artisan migrate --seed
php artisan serve
```

In separate terminals for background jobs and scheduled checks:

```bash
php artisan queue:work
php artisan schedule:work
```

Run tests:

```bash
php artisan test
```

### Frontend (`vue/`)

```bash
cd vue
cp .env.example .env
npm install
npm run dev
```

Production build:

```bash
npm run build
```

### Infra (`infra/`)

- **Mosquitto**: configure auth + TLS (`8883`) and run `mosquitto` service.
- **Node-RED**: set `LARAVEL_URL`, `BRIDGE_TOKEN`, and `NR_SECRET` environment variables, import `infra/node-red/flows.json`, and run Node-RED bound to `localhost`.
- **Nginx**: serve `vue/dist/` at `/` and proxy `/api` to Laravel PHP-FPM.

### Firmware (`firmware/`)

```bash
cd firmware
pio run
pio run --target upload
pio device monitor
```
