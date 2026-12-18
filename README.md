# Logbook Operasional

### Impor Excel aset

Super Admin dapat memilih Impor Excel di Data Laptop, Data Aset Enterprise IT, EIT Pakai, atau Rusak. Unduh template dari halaman tujuan. Gunakan .xlsx berisi nilai tanpa rumus, maksimal 5 MB dan 2.000 aset. Jika terdapat beberapa sheet, hanya sheet dengan nama halaman tujuan yang diimpor. Kode yang sudah ada dilewati, begitu juga nomor seri ganda di Enterprise IT. Baris tidak valid membatalkan seluruh impor. Riwayat dicatat otomatis.

Pembaca lokal membutuhkan Python 3 dengan openpyxl (pasang dengan `python -m pip install openpyxl`). Atur `LOGBOOK_PYTHON` atau buat `storage/excel-config.php` yang mengembalikan lokasi python.exe. PHP perlu mengaktifkan proc_open.

Pada instalasi lama, impor `storage/summary-migration.sql` sebagai administrator database. Di menu Summary, pilih bulan, klik Tampilkan, lalu isi Ringkasan Bulanan. Periksa terjemahan otomatis dan simpan sebelum memilih Unduh Word. Setiap akun memiliki ringkasan sendiri per bulan untuk semua kategori. Simpan aset sampul di `storage/monthly-cover.png`.

Untuk instalasi lama yang belum memiliki tabel aset, pilih database Logbook di phpMyAdmin sebagai administrator database dan impor hanya `storage/assets-migration.sql`. Skrip ini menambahkan tabel yang belum ada tanpa menghapus data. Akun aplikasi tidak memerlukan hak CREATE. Saat halaman aset pertama dibuka, data lokal dari `storage/assets-source.php` diimpor jika tabel inventaris kosong dan berkas tersedia.

Aplikasi PHP dan MariaDB untuk mencatat kegiatan, melihat laporan satu unit, dan mengekspor rekap bulanan ke Word. Terjemahan Indonesia–Inggris diproses di server dengan Node.js dan model ONNX lokal.

## Menjalankan di Windows dengan XAMPP

1. Pasang XAMPP dan Node.js 24. Letakkan salinan repositori di `C:\xampp\htdocs\website-logbook`, lalu nyalakan Apache dan MariaDB.
2. Untuk instalasi baru, buat database `website_logbook` dengan character set `utf8mb4` di phpMyAdmin. Pilih database itu lalu impor `storage/schema.sql`. Untuk memindahkan instalasi yang sudah berisi data, ekspor database dari server asal dan impor hasil ekspornya sebagai gantinya.
3. Buat akun database khusus aplikasi melalui phpMyAdmin. Berikan hak `SELECT`, `INSERT`, `UPDATE`, dan `DELETE` pada database Logbook. Salin `storage/database-config.example.php` ke `storage/database-config.php`, lalu isi nama akun, kata sandi, dan alamat server. Nama host pada contoh menggunakan koneksi TCP lokal.
4. Jalankan perintah berikut dari direktori proyek.

   ```powershell
   npm.cmd ci --prefix storage/translation
   node storage/translation/setup-model.mjs
   ```

   Unduhan model awal sekitar 108 MB. Jika Apache tidak menemukan Node.js, atur `LOGBOOK_NODE` di lingkungan proses Apache ke lokasi executable Node. Dengan XAMPP, atur `max_allowed_packet=16M` di bagian `[mysqld]` dan pastikan batas unggahan PHP mendukung foto hingga 4 MB serta permintaan hingga 7 MB, termasuk overhead formulir.
5. Dari komputer server, buka [Logbook lokal](http://localhost/website-logbook/) dan buat akun Super Admin jika database masih kosong. Tambahkan anggota tim lewat **Kelola Pengguna**.

## Berbagi akses dengan tim

Gunakan satu server PHP yang dapat diakses perangkat tim melalui HTTPS. Server tersebut menjalankan aplikasi, MariaDB, dan Node.js, sehingga seluruh pengguna melihat data yang sama. Instalasi terpisah di setiap perangkat memiliki database masing-masing. GitHub menyimpan kode, sementara GitHub Pages hanya melayani situs statis.

Aktifkan aturan Apache di `storage/.htaccess` atau blokir seluruh direktori `storage` melalui konfigurasi server yang setara. Jika memakai reverse proxy, lakukan pembuatan Super Admin dari localhost sebelum URL dibagikan. Jaga akses MariaDB dan phpMyAdmin tetap terbatas pada administrasi server.

## Model terjemahan

Bobot [Xenova/opus-mt-id-en](https://huggingface.co/Xenova/opus-mt-id-en) diunduh dari Hugging Face saat penyiapan dan diperiksa dengan SHA-256. Teks kegiatan diproses secara lokal oleh model tersebut.
