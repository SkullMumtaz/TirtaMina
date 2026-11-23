# GEMINI.md — Tirta Mina

IoT aquaculture monitoring & control web app (Indonesian UI). Read `docs/PRD.md` and `docs/ARCHITECTURE.md` before any task. Design source of truth: `design/stitch/` (HTML + `tirta_mina/DESIGN.md`).

## Stack (decided)
- Backend: Laravel (latest stable; verify version at setup), MySQL/MariaDB, Sanctum (SPA token auth), scheduler + database queue.
- Frontend: Vue 3 + Vite + Tailwind CSS (build via Vite, NO CDN) + Pinia + Vue Router + Chart.js (vue-chartjs). Plain `fetch` wrapper, no UI kit.
- IoT: ESP32 -> MQTT (Mosquitto) -> Node-RED -> Laravel HTTP API. Laravel -> Node-RED HTTP-in -> MQTT for commands.
- Hosting: single VPS, Nginx serves built frontend at `/`, proxies `/api` to Laravel (same origin, no CORS).

## Hardware (ONLY these exist)
Sensors: water pH, water temperature (DS18B20), DHT22 (air temp + humidity), JSN-SR04T (water level).
Actuators: heater (relay), water filter (relay), ONE servo that only opens/closes the feeder gate.
There is NO dissolved-oxygen sensor, aerator, drain valve, feed-hopper level sensor, RS485/Modbus, WhatsApp/SMS/siren. Never add UI or code for them.

## Rules
- UI text in Indonesian; code, comments, commit messages in English.
- Feed portion = gate-open duration (seconds). Grams are ESTIMATES from calibration (g/s). Never claim measured grams.
- Safety logic (heater/filter interlocks, feed schedule) must run on the ESP32 firmware too; the server is not the only safety layer.
- Thresholds come from DB per species. Never hardcode ranges. Seeded values are placeholders (`is_verified=false`) until the team verifies sources.
- Colors via Tailwind tokens from DESIGN.md (palette: #3368A0, #66A3BF, #C8DFDB, #F2EFE7). No new colors except semantic warning/danger.
- Responsive: one component per feature, `md:` breakpoints (desktop sidebar -> mobile bottom nav). Do not duplicate desktop/mobile pages.
- Keep it light: no dependency outside the stack list without asking. Self-host fonts/icons.
- Small commits per task. Write tests for status evaluation, ingestion, commands. Never commit `.env` or tokens.
- When unsure about hardware behavior or a threshold, ask; do not invent values.
