# StokAman

## Anggota Kelompok (K11)
* **Satrya Hidayat** (NIM: 102062400052) — Tech Lead & Backend Developer
* **Muhammad Yaumil ...** (NIM: ...) — Container & Infrastructure Engineer
* **Muhammad Josfi Mandira Krisna** (NIM: ...) — DevOps & CI/CD Engineer
* **Aulia Rahman** (NIM: ...) —


## Tech Stack
* **Backend & Web UI:** PHP, Laravel, Blade, Tailwind CSS
* **Database:** MySQL
* **Containerization:** Docker & Docker Compose
* **CI/CD & Testing:** GitHub, Jenkins, PHPUnit (`php artisan test`)

## Daftar Fitur Utama
* **Manajemen Master Data (CRUD):** Pengelolaan data Produk (dengan validasi SKU unik), Kategori, dan Pemasok.
* **Perhitungan Stok Dinamis:** Jumlah stok saat ini dihitung otomatis dari akumulasi sisa seluruh batch (`remaining_qty`), tanpa input stok manual.
* **Transaksi Barang Masuk (Batch Tracking):** Setiap penerimaan barang otomatis membentuk kode batch baru lengkap dengan tanggal masuk dan data pemasok.
* **Transaksi Barang Keluar (FIFO):** Pemotongan stok otomatis mendahulukan batch dengan tanggal masuk paling awal (`received_at ASC`) serta menolak transaksi jika stok total tidak mencukupi.
* **Kartu Stok & Saldo Berjalan:** Riwayat mutasi masuk dan keluar per produk yang menampilkan kode batch dan saldo berjalan (*running balance*).
* **Peringatan Stok Minimum:** Deteksi otomatis produk dengan stok di bawah batas minimum (`current_stock < min_stock`).
* **Health Check & Automated Test:** Endpoint `GET /health` untuk pemantauan koneksi database container serta pengujian otomatis sebagai *quality gate* pipeline CI/CD.
