Berikut adalah draf lengkap `README.md` dalam format Markdown yang siap langsung Anda salin ke repositori GitHub Anda:

```markdown
# Visitor Web Counter (GeoIP & Visual Analytics) for SLiMS

Plugin pencatat kunjungan OPAC dan dasbor analitik visual untuk **SLiMS (Senayan Library Management System)** versi 9.4.0 ke atas (Bulian). Plugin ini merekam aktivitas pemustaka di OPAC beserta informasi geografis (negara asal pengunjung), peramban (*browser*), sistem operasi, dan jenis perangkat secara otomatis—**100% menggunakan aset lokal tanpa CDN atau ketergantungan skrip eksternal**.

---

## ✨ Fitur Utama

* **Pencatatan Kunjungan & Aktivitas Otomatis:** Merekam setiap kunjungan beranda OPAC, pencarian sederhana (`search`), pencarian spesifik (`advance`), hingga akses halaman informasi dan detail koleksi (`show_detail`).
* **Deteksi Negara Pengunjung (Offline GeoIP):** Mengenali kode dan nama negara asal alamat IP pengunjung secara lokal melalui pustaka `geoip-bin` & `geoip-database`, header *reverse proxy* (Cloudflare / Nginx GeoIP), maupun tabel CIDR lokal dengan dukungan *caching* bawaan SLiMS (`SLiMS\Cache`).
* **Deteksi Perangkat, OS & Browser:** Menggunakan pustaka lokal `WhichBrowser\Parser` untuk membedakan pengunjung manusia (Desktop/Mobile/Tablet) dengan *crawler*/bot mesin pencari.
* **Dasbor Grafik Interaktif (100% Native SVG):**
  * Grafik garis tren kunjungan harian (*Total Hits* vs *Sesi Pengunjung Unik*).
  * Grafik batang horizontal **Top 10 Negara Pengunjung**.
  * Grafik donat proporsi aktivitas OPAC.
  * Grafik peramban (*browser*) pengunjung & tabel 10 kata kunci pencarian terpopuler.
* **Halaman Statistik Publik di OPAC:** Pemustaka maupun asesor akreditasi dapat memantau statistik kunjungan harian, bulanan, tahunan, sebaran negara, serta koleksi paling banyak diakses langsung melalui URL `.../index.php?p=visitorwebcounter`.
* **Filter Bot & Ekspor Laporan (CSV/Excel):** Dilengkapi filter rentang tanggal, opsi menyembunyikan trafik bot, serta tombol **Ekspor Ringkasan (CSV)** dan **Ekspor Log Detail (CSV)** dengan format UTF-8 BOM yang langsung rapi saat dibuka di Microsoft Excel.
* **Migrasi Database Otomatis:** Pembuatan tabel `vistor_log` dan penambahan kolom geografis/perangkat dilakukan otomatis saat plugin diaktifkan.

---

## 📋 Persyaratan Sistem

* **SLiMS:** Versi `9.4.0` (Bulian) atau lebih baru.
* **PHP:** Versi `7.4` atau `8.x` (disarankan ekstensi `php-intl` aktif untuk lokalisasi nama negara).
* **Database:** MySQL / MariaDB.
* **Sistem Operasi Server:** Linux (Ubuntu/Debian direkomendasikan) untuk dukungan resolusi GeoIP lokal.

---

## 🛠️ Instalasi Paket GeoIP di Server (Wajib agar Negara Terdeteksi)

Karena SLiMS tidak mengizinkan pemanggilan CDN/layanan eksternal di sisi klien dan proses lookup negara berjalan secara lokal di server, pasang paket database GeoIP offline pada server Ubuntu/Debian Anda terlebih dahulu melalui SSH:

```bash
sudo apt update && sudo apt install -y geoip-bin geoip-database

```

Uji apakah deteksi negara sudah berfungsi di terminal server:

```bash
geoiplookup 103.157.48.74

```

Jika muncul keluaran seperti `GeoIP Country Edition: ID, Indonesia`, maka server sudah siap mendeteksi negara pengunjung secara instan dan offline.

> **Catatan:** Jika server Anda berada di balik **Cloudflare** atau **Nginx GeoIP2**, plugin juga secara otomatis membaca header `HTTP_CF_IPCOUNTRY` / `GEOIP_COUNTRY_CODE`.

---

## 🚀 Cara Instalasi Plugin di SLiMS

1. **Unduh / Clone Repositori:**
Unduh repositori ini dalam format `.zip` (lalu ekstrak) atau *clone* langsung ke dalam direktori `plugins/` pada instalasi SLiMS Anda:
```bash
cd /var/www/html/slims/plugins
git clone [https://github.com/username-anda/visitorwebcounter.git](https://github.com/username-anda/visitorwebcounter.git)

```


Pastikan struktur folder akhirnya adalah:
```text
plugins/
└── visitorwebcounter/
    ├── migration/
    │   ├── 1_createVisitorLog.php
    │   └── 2_addGeoAndDeviceColumns.php
    ├── vendor/
    ├── helper.php
    ├── index.php
    ├── opac_statistik.php
    ├── visitorcounterrest.php
    ├── VisitorCouterWebReport.php
    ├── visitorwebcounter.plugin.php
    └── visitorwebstatistik.php

```


2. **Aktifkan Plugin:**
* Login ke area admin SLiMS sebagai **Super Admin / Pustakawan**.
* Masuk ke menu **Sistem (System) > Plugin (Plugins)**.
* Temukan **VisitorWebCounter**, lalu klik tombol **Aktifkan (Enable)**. Sistem akan otomatis menjalankan migrasi tabel database.
* *(Jika melakukan pembaruan dari versi lama, klik **Nonaktifkan** terlebih dahulu lalu **Aktifkan** kembali agar migrasi kolom negara & perangkat dijalankan).*



---

## 📖 Cara Penggunaan

* **Menu Laporan Admin:**
Masuk ke modul **Pelaporan (Reporting)** pada sidebar kiri admin SLiMS:
* **Visitor Web Counter:** Melihat log aktivitas mentah pengunjung OPAC.
* **Visitor Web Counter Statistik:** Melihat dasbor grafik tren harian, grafik negara pengunjung, aktivitas OPAC, filter bot, dan mengunduh laporan CSV/Excel.


* **Halaman Statistik Publik OPAC:**
Akses langsung melalui peramban pada alamat:
```text
[https://domain-slims-anda.ac.id/index.php?p=visitorwebcounter](https://domain-slims-anda.ac.id/index.php?p=visitorwebcounter)

```


Anda juga dapat menautkan URL tersebut pada menu navigasi atau footer template OPAC SLiMS Anda.

---

## 📄 Kredit & Lisensi

* **Original Author:** Drajat Hasan (`visitorWebCounter`)
* **Enhanced & GeoIP Visual Analytics:** Erwan Setyo Budi
* Dirilis untuk komunitas pengguna dan pengembang **SLiMS (Senayan Library Management System)**.

## Tampilan
<img width="1920" height="3092" alt="image" src="https://github.com/user-attachments/assets/af8075ab-7e6b-4e67-8aeb-c5db975a5095" />
<img width="1353" height="1375" alt="image" src="https://github.com/user-attachments/assets/42f44502-84c2-4812-846a-7e83fbdab8fe" />



```

```
