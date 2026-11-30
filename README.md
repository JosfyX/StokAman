# StokAman — Sistem Inventori Gudang UMKM (Studi Kasus K11)

Aplikasi manajemen inventori gudang berbasis web dan REST API untuk pelaku UMKM yang dilengkapi otomatisasi **CI/CD Pipeline (Jenkins)**, kontainerisasi **Docker & Docker Compose**, pengujian aturan bisnis otomatis (**PHPUnit**), serta pemindaian kerentanan kontainer (**Aqua Security Trivy**).

---

## Anggota Kelompok (K11)
- **Satrya Hidayat** (NIM: `102062400052`) — Tech Lead & Backend Developer
- **Muhammad Yaumil Aditya Warman** (NIM: `102062430012`) — Container & Infrastructure Engineer
- **Muhammad Josfi Mandira Krisna** (NIM: `102062400003`) — DevOps & CI/CD Engineer
- **Aulia Rahman** (NIM: `102062400017`) — QA Engineer & Tech Writer

---

## Tech Stack
- **Backend & Web UI:** PHP 8.3, Laravel 13, Blade Template, Tailwind CSS 4.0, Vite 8.0
- **Database:** MySQL 8.0 (Production/Container), SQLite *in-memory* (Automated Testing)
- **Containerization:** Docker (`php:8.3-cli-alpine` multi-stage build) & Docker Compose
- **CI/CD & Registry:** GitHub Webhook (via Ngrok), Jenkins Declarative Pipeline, Docker Hub (`zaychxx/stokaman`)
- **Testing & Security:** PHPUnit 12.5 (`php artisan test`) & Aqua Security Trivy (`HIGH,CRITICAL` scan)

---

## Daftar Fitur Utama
- **Manajemen Master Data (CRUD):** Pengelolaan data Produk (dengan validasi SKU unik), Kategori, dan Pemasok.
- **Perhitungan Stok Dinamis:** Jumlah stok saat ini dihitung otomatis dari akumulasi sisa seluruh batch (`remaining_qty`), tanpa input stok manual.
- **Transaksi Barang Masuk (Batch Tracking):** Setiap penerimaan barang otomatis membentuk kode batch baru lengkap dengan tanggal masuk dan data pemasok.
- **Transaksi Barang Keluar (FIFO):** Pemotongan stok otomatis mendahulukan batch dengan tanggal masuk paling awal (`received_at ASC`) serta menolak transaksi jika stok total tidak mencukupi.
- **Kartu Stok & Saldo Berjalan:** Riwayat mutasi masuk dan keluar per produk yang menampilkan kode batch dan saldo berjalan (*running balance*).
- **Peringatan Stok Minimum:** Deteksi otomatis produk dengan stok di bawah batas minimum (`current_stock < min_stock`).
- **Health Check & Automated Test:** Endpoint `GET /health` untuk pemantauan koneksi database container serta pengujian otomatis sebagai *quality gate* pipeline CI/CD.

---

## Arsitektur Sistem & Alur CI/CD Pipeline

### 1. Alur Otomatisasi CI/CD (Jenkins)
Setiap *Pull Request* yang di-*merge* ke branch `main` akan memicu GitHub Webhook menuju Jenkins untuk menjalankan 7 tahapan otomatis:
1. **Checkout:** Menarik kode sumber terbaru dari repositori GitHub.
2. **Test (*Quality Gate*):** Membangun stage `test` pada `Dockerfile` dan menjalankan seluruh pengujian PHPUnit. Pipeline otomatis berhenti jika ada test yang gagal.
3. **Build Image:** Membangun *image* produksi ringan berbasis Alpine dengan tag `${BUILD_NUMBER}` dan `latest`.
4. **Security Scan (Trivy):** Memindai *image* dari kerentanan `HIGH` dan `CRITICAL` menggunakan `aquasec/trivy:latest`.
5. **Push Image:** Mengunggah *image* lolos uji ke Docker Hub (`zaychxx/stokaman`).
6. **Deploy:** Menarik *image* terbaru di server, menyuntikkan `.env` dari Jenkins Credentials, menjalankan `docker compose up -d`, dan mengeksekusi `php artisan migrate --force`.
7. **Smoke Test:** Memverifikasi endpoint `GET /health` mengembalikan status HTTP `200`.

### 2. Arsitektur Container (`compose.yaml`)
- **`stokaman-app`:** Menjalankan aplikasi Laravel pada port `8000`, terhubung ke jaringan publik (`frontend_net`) dan jaringan internal (`backend_net`).
- **`stokaman-db`:** Menjalankan MySQL 8.0 yang terisolasi sepenuhnya di dalam jaringan internal (`backend_net` dengan `internal: true`) dan menyimpan data pada volume persisten `mysql_data`.

---

## Cara Menjalankan Aplikasi (Docker Compose)

1. **Clone repositori:**
   ```bash
   git clone [https://github.com/JosfyX/StokAman.git](https://github.com/JosfyX/StokAman.git)
   cd StokAman
