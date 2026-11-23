# Perubahan dari export Stitch
Hardware: pH, suhu air, DHT22, JSN-SR04T; aktuator: heater (relay), filter (relay), 1 servo pakan (buka-tutup).
- Dihapus: sensor DO, aerator/kincir, WhatsApp/SMS/sirine, EEPROM, katup/pintu kuras, Pompa Bioflok (relay 3), kolam lele, hopper level, RS485/Modbus, populasi.
- Porsi pakan: "putaran servo" diganti durasi bukaan ("buka N detik (est.)"). Konversi 1 putaran = 2 detik ADALAH PLACEHOLDER, perlu kalibrasi.
- Nama: "Kolam Nila", "Kolam Gurami"/"Wadah Simulasi 2".
- Dibuang: dashboard_mobile_1 (duplikat lama; pakai dashboard_mobile_tirta_mina), semua screen.png (sudah usang).
- Palet: background/surface -> #F2EFE7, secondary-container -> #C8DFDB, secondary-fixed-dim -> #66A3BF. Tint biru Material lain belum diubah.
- Semua komentar HTML dihapus. Angka/ambang/nama (Pak Slamet dll) tetap dummy.
