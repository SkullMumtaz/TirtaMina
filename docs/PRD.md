# PRD — Tirta Mina (Monitoring & Kontrol Kolam Ikan Berbasis IoT)

Versi 0.1 · 14 Nov 2026 · Proyek semester (kelompok 3 orang) · Status: draft untuk dieksekusi dengan antigravity

## 1. Ringkasan
Tirta Mina adalah aplikasi web responsif (desktop + browser Android) untuk memantau kualitas air kolam ikan dan mengendalikan perangkat (heater, filter, pakan otomatis) dari jarak jauh. Data dikirim ESP32 lewat MQTT, diproses Node-RED di VPS, disimpan dan disajikan oleh backend Laravel, ditampilkan oleh frontend Vue.

Demo awal memakai 2 wadah simulasi: **Nila** dan **Gurami**. Sistem dirancang agar spesies lain bisa ditambah lewat pengaturan (bukan hardcode).

## 2. Tujuan
1. Petambak melihat kondisi kolam (pH, suhu air, suhu/kelembapan udara, tinggi air) hampir real-time.
2. Peringatan in-app saat parameter keluar rentang aman spesies.
3. Kontrol heater, filter, dan pemberian pakan (manual + terjadwal) dengan pengaman.
4. Riwayat data dan ekspor CSV untuk analisis (dipakai juga untuk bagian ML).
5. Memenuhi mata kuliah: Web Lanjutan, IoT, Komputasi Awan untuk IoT (VPS + Node-RED), ML (lihat §11).

Di luar tujuan: otomasi skala komersial, pembayaran, multi-tenant publik.

## 3. Pengguna
- **Petambak/Operator**: melihat, mengontrol, mengatur jadwal.
- **Admin**: semua hak operator + kelola pengguna, perangkat (token), profil spesies.
Tidak ada form registrasi publik terbuka; akun dibuat admin/CLI (`user:create`) atau lewat Google Sign-In (`AUTH_GOOGLE_ALLOW_SIGNUP`, peran `operator` tanpa akses kolam sampai ditugaskan admin).

## 4. Hardware (terkonfirmasi)
| Komponen | Fungsi |
|---|---|
| ESP32 | Mikrokontroler, WiFi, MQTT |
| Sensor pH air | pH |
| DS18B20 | Suhu air |
| DHT22 | Suhu + kelembapan udara |
| JSN-SR04T | Tinggi/level air |
| Relay + heater air | Pemanas |
| Relay + pompa/filter air | Penyaring |
| Servo motor (1) | Hanya membuka-menutup gerbang pakan |
| RTC, buzzer (dari sheet komponen) | Waktu offline, bunyi lokal (opsional) |

Tidak ada: sensor DO, aerator, katup kuras, sensor level pakan, RS485/Modbus. Notifikasi hanya in-app (tanpa WhatsApp/SMS/sirine).

**Catatan keselamatan**: heater dan pompa memakai tegangan listrik rumah di dekat air. Gunakan relay dengan rating cukup, sekring, isolasi/box tertutup, dan RCD/GFCI. Interlock firmware (§7) adalah lapisan tambahan, bukan pengganti.

## 5. Ruang lingkup
**MVP**: login, dashboard live, kolam (multi-kolam), kontrol heater/filter/pakan, jadwal pakan, notifikasi in-app, riwayat + grafik + CSV, pengaturan ambang per spesies, status perangkat online/offline, manajemen pengguna admin (API + CLI; UI Pengaturan di P10), deploy VPS.
**Pasca-MVP**: PWA (installable), kalibrasi pH 2-titik dari UI, antrean event saat offline, ringkasan harian PDF, modul ML (§11), realtime SSE/WebSocket.
**Di luar**: DO/aerator, WhatsApp/SMS, katup kuras, hopper level, aplikasi native.

## 6. Kebutuhan fungsional
**Auth**
- FR-1 Login email+password atau Google Sign-In (OAuth 2.0 via Laravel Socialite + pertukaran kode sekali pakai 60 detik); token Sanctum; logout; sesi kedaluwarsa menangani 401. Akun dengan `password=null` (khusus Google) tidak dapat masuk memakai form password.
- FR-2 Peran admin/operator; endpoint admin dilindungi.

**Dashboard & Kolam**
- FR-3 Pilih kolam (Nila/Gurami); tampil pH, suhu air, suhu udara, kelembapan, tinggi air dengan chip status Normal/Waspada/Bahaya + rentang ideal.
- FR-4 Data diperbarui otomatis (polling ±10 dtk); tampil "terakhir update" dan status perangkat online/offline.
- FR-5 Grafik tren pH + suhu air (1 jam / 24 jam / 7 hari) dengan pita rentang ideal dan interval rata-rata yang dapat dipilih (1/5/15/30/60 menit; default 15 menit).
- FR-6 Halaman Kolam: profil spesies aktif, ambang, grafik per sensor, status aktuator.

**Kontrol**
- FR-7 Heater: mode Otomatis/Manual; Otomatis = hysteresis (nyala di bawah batas-bawah, mati di atas batas-atas, nilai dari pengaturan kolam).
- FR-8 Filter: mode Manual atau Siklus (menit nyala tiap N jam).
- FR-9 Pakan manual: input durasi bukaan (detik), konfirmasi, batas harian dan jeda minimum antar pemberian.
- FR-10 Setiap perintah dicatat (pending → terkirim → dikonfirmasi/gagal/timeout) dan statusnya terlihat di UI.
- FR-11 Log aktivitas aktuator (sumber: manual / otomatis / interlock).

**Jadwal pakan**
- FR-12 CRUD jadwal (jam, durasi bukaan, hari, aktif/nonaktif). Jadwal disinkronkan ke ESP32 dan dieksekusi lokal (RTC/NTP).
- FR-13 Kalibrasi pakan: buka N detik → timbang → simpan g/detik per kolam. UI menampilkan "estimasi ± X g (setelah kalibrasi)"; sebelum dikalibrasi tampil durasi saja.
- FR-14 Log pemberian pakan (sumber, durasi, estimasi gram, hasil).

**Notifikasi**
- FR-15 Alert otomatis saat parameter melewati batas (Waspada/Bahaya), perangkat offline, sensor error, perintah gagal, interlock aktif.
- FR-16 Daftar notifikasi, filter tingkat, tandai dibaca/semua dibaca, badge belum dibaca. Alert tidak digandakan selama kondisi sama (dedupe + cooldown).

**Riwayat**
- FR-17 Filter rentang tanggal + sensor; grafik + tabel paginasi; ekspor CSV.

**Pengaturan**
- FR-18 Ambang per spesies (pH, suhu air, tinggi air): ideal min/max dan kritis min/max.
- FR-19 Daftar perangkat + status koneksi; admin membuat perangkat dan melihat token sekali; rotasi token.
- FR-20 Pengaturan kolam: spesies, batas heater, siklus filter, batas pakan harian.
- FR-21 Manajemen pengguna (admin): daftar pengguna, tambah akun (admin/operator), penugasan akses kolam (`user_pond`), atur ulang kata sandi, dan hapus pengguna (admin tidak dapat menghapus atau menurunkan peran dirinya sendiri); penyediaan akun CLI via `user:create` tanpa registrasi publik. UI manajemen pengguna masuk cakupan P10 (Halaman Pengaturan).
- FR-22 Google Sign-In (OAuth 2.0): wajib email Google terverifikasi (`email_verified`), verifikasi `state` OAuth via sesi, penautan otomatis ke akun yang sudah ada berdasarkan email, atau pembuatan akun `operator` tanpa akses kolam bila `AUTH_GOOGLE_ALLOW_SIGNUP=true` (jika `false`, tolak dengan `error=not_invited`); tidak pernah membuat atau mempromosikan akun `admin` lewat Google; callback mengalihkan ke `/auth/callback?code=...` (kode sekali pakai di cache TTL 60 dtk, token Sanctum tidak pernah ditaruh di URL).

## 7. Aturan bisnis
**Evaluasi status** per metrik (pH, suhu air, tinggi air): Normal = dalam [ideal_min, ideal_max]; Waspada = di luar ideal tapi dalam [critical_min, critical_max]; Bahaya = di luar kritis. Suhu/kelembapan udara hanya informasi.
**Interlock** (di firmware DAN server menolak perintah yang melanggar):
- Heater dipaksa OFF jika tinggi air < batas kritis, sensor suhu air error, atau suhu air ≥ batas kritis atas.
- Filter dipaksa OFF jika tinggi air < batas kritis (cegah pompa kering) — keputusan usulan, konfirmasi tim.
- Pakan ditolak jika melewati batas harian atau jeda minimum.
**Offline**: perangkat dianggap offline jika tidak ada telemetri 3× interval (atau LWT MQTT "offline"). Saat offline, ESP32 tetap menjalankan mode otomatis, jadwal pakan, dan interlock secara lokal.
**Sensor tidak valid** (NaN/di luar rentang fisik) tidak disimpan sebagai data normal; memicu alert sensor error.

## 8. Peta layar (HTML → route → komponen)
Desktop dan mobile digabung menjadi satu komponen responsif.
| HTML desktop | HTML mobile | Route Vue | View |
|---|---|---|---|
| login_autentikasi | — (buat responsif) | /login | LoginView |
| dashboard | dashboard_mobile | / | DashboardView |
| kolam | — | /kolam | PondView |
| kontrol_jadwal | kontrol_aktuator_mobile + jadwal_pakan_mobile | /kontrol, /pakan | ControlView, FeedView |
| notifikasi | notifikasi_mobile | /notifikasi | NotificationsView |
| riwayat_ekspor_data | riwayat_mobile | /riwayat | HistoryView |
| pengaturan | lainnya_pengaturan_mobile | /pengaturan | SettingsView |
Navigasi: sidebar (desktop) → bottom nav 5 item (Dashboard, Kontrol, Pakan, Riwayat, Lainnya) di mobile. Catatan: halaman Kontrol & Jadwal desktop menggabungkan /kontrol dan /pakan; di mobile dipisah.
Sisa dummy di HTML (nama "Pak Slamet", angka, "SNI 7550:2009", nilai gram) wajib diganti data API.

## 9. Non-fungsional
- Ringan: bundle awal < ±250 KB gzip (target), tanpa CDN runtime, font/ikon self-host.
- Respons API baca < 300 ms pada data uji; indeks (pond_id, recorded_at).
- Keamanan: HTTPS, token perangkat di-hash, rate limit login/ingest, Node-RED & Mosquitto berautentikasi, Node-RED hanya di localhost/di balik Nginx.
- Retensi: data mentah 30 hari, agregat per jam disimpan lebih lama (usulan).
- Zona waktu tampilan: WIB; simpan UTC.
- Aksesibilitas dasar: kontras teks (jangan pakai #66A3BF untuk teks), target sentuh ≥ 44 px di mobile.

## 10. Kriteria penerimaan MVP
1. Telemetri ESP32 muncul di dashboard < 15 dtk.
2. pH di luar rentang → alert muncul, tanpa duplikat berulang.
3. Perintah heater/filter/pakan dari UI sampai ke ESP32 dan status terkonfirmasi di UI.
4. Matikan WiFi ESP32: jadwal pakan & interlock tetap jalan; UI tampil offline; data sinkron lagi saat tersambung.
5. Riwayat + CSV benar terhadap data uji.
6. Seluruh layar tidak memuat fitur di luar hardware (§4).

## 11. Modul ML (mata kuliah PCT10) — belum diputuskan
Opsi, setelah ≥ 1–2 minggu data terkumpul: (a) klasifikasi kualitas air (Normal/Waspada/Bahaya) dengan decision tree/Naive Bayes dibanding aturan ambang, (b) prediksi suhu air 1 jam ke depan (regresi), (c) deteksi anomali sensor. Wajib sesuai tugas dosen; konfirmasi dulu. Backend menyediakan ekspor data berlabel (CSV) agar ML dikerjakan terpisah (Python) lalu hasilnya dipanggil lewat endpoint `/ml/predict` (opsional).

## 12. Pertanyaan terbuka (butuh keputusan tim)
1. Satu ESP32 per kolam atau satu ESP32 untuk dua wadah? (Model data mendukung 1 device per kolam; jika satu ESP32 untuk dua wadah, perlu dua set sensor/relay.)
2. Modul pH yang dipakai (analog biasa?) dan prosedur kalibrasi.
3. Model RTC (DS3231?) dan pemasangan JSN-SR04T (blind zone ± 20–25 cm — verifikasi datasheet).
4. Interval telemetri default (usulan 30 dtk).
5. Registrasi pengguna (diputuskan): tidak ada form registrasi password publik; penyediaan akun melalui admin/CLI (`user:create`) dan Google Sign-In (`AUTH_GOOGLE_ALLOW_SIGNUP`, default `false`; akun baru berstatus `operator` dengan 0 kolam hingga ditugaskan admin).
6. Ambang per spesies: sumber resmi apa yang dipakai? Nilai seed hanya placeholder.
7. Spesifikasi & domain VPS; syarat tugas Komputasi Awan untuk Node-RED.
8. Tugas ML dari dosen (lihat §11).
9. PWA dimasukkan MVP atau pasca-MVP?

## 13. Risiko
| Risiko | Mitigasi |
|---|---|
| Pembacaan pH tidak akurat/drift | Kalibrasi 2-titik, smoothing, tandai "belum dikalibrasi" |
| Heater menyala saat air surut | Interlock firmware + server, uji bench |
| WiFi putus | Logika otomatis & jadwal lokal di ESP32 |
| Ambang salah | Seed `is_verified=false`, banner "belum diverifikasi" di UI pengaturan |
| Gram pakan tidak akurat | Tampilkan hanya estimasi setelah kalibrasi |
| Scope melebar (Stitch menambah fitur) | Aturan di CLAUDE.md §Hardware |
