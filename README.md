# Sanggar Kresno Medan

Toko online kue Lebaran rumahan dengan sistem preorder. Kue mulai dibuat setelah DP 50% dikonfirmasi admin. Pelunasan dilakukan sebelum pesanan dikirim.

## Menjalankan di XAMPP

1. Letakkan folder di `C:\xampp\htdocs\Sanggar_Kresno`.
2. Jalankan **Apache** dan **MySQL** dari XAMPP Control Panel.
3. Pastikan database `sanggar_kresno` tersedia di MySQL.
4. Siapkan tabel aplikasi sesuai schema database sebelum membuka aplikasi.
5. Buat akun admin pertama jika belum ada.
6. Buka `http://localhost/Sanggar_Kresno/` untuk katalog atau `http://localhost/Sanggar_Kresno/admin/` untuk dashboard.

Gunakan satu halaman login di `http://localhost/Sanggar_Kresno/login.php`. Setelah email dan kata sandi diverifikasi, sistem membaca role akun dan mengarahkan admin ke dashboard atau pelanggan ke toko. Registrasi publik hanya membuat akun pelanggan. Admin yang sudah masuk dapat membuat admin tambahan melalui menu **Akun admin**.

## Alur preorder

- Pembeli memilih kue dan tanggal pengiriman di Medan, minimal 3 hari setelah pemesanan. Admin dapat menyesuaikan jadwal setelah menyepakatinya dengan pelanggan melalui chat.
- Sistem mencatat total dan nominal DP tepat 50% dari harga kue. Ongkir dikonfirmasi terpisah lewat chat.
- Pelanggan membayar DP 50% lewat Midtrans Snap (QRIS, Virtual Account, atau e-Wallet).
- Setelah Midtrans mengirim notifikasi `settlement` yang signature-nya valid, pesanan masuk tahap produksi.
- Pelunasan juga lewat Midtrans. Pesanan baru dapat dikirim setelah pelunasan 100%.

Pembayaran memakai Midtrans. Kunci ada di `.env`: `PAYMENT_SERVER_KEY`, `PAYMENT_CLIENT_KEY`, `PAYMENT_IS_PRODUCTION`. Jangan menandai lunas dari tombol browser. Status hanya berubah lewat `midtrans_notify.php`. Di dashboard Sandbox, isi Payment Notification URL dengan URL HTTPS publik yang tepat, misalnya `https://domain.example/midtrans_notify.php` (localhost perlu tunnel seperti ngrok), lalu uji dengan pembayaran Sandbox. Jalankan `composer install --no-dev` saat deployment agar `vendor/autoload.php` tersedia. Produk contoh dan ilustrasi kue berada di folder `assets`.

## Struktur aplikasi

PHP native. Satu halaman satu file. Tidak ada router dan tidak ada folder framework.

```text
config.php         koneksi MySQL, session, helper
header.php         layout toko
footer.php         penutup layout toko
index.php          katalog
product.php        detail produk
cart.php           keranjang
checkout.php       pemesanan
orders.php         daftar pesanan
order_detail.php   status pesanan
payment.php        pembayaran Midtrans Snap
midtrans_notify.php webhook status pembayaran
pesan.php           chat
login.php          masuk
register.php       daftar
logout.php         keluar
pdf.php            ekspor laporan PDF
admin/             halaman admin
assets/            CSS dan gambar
```

Semua halaman memuat `config.php`. Database tetap MySQL `sanggar_kresno` yang sudah ada. Aplikasi tidak membuat database baru dan tidak mengubah tabel.

## Konfigurasi

File `.env` menyimpan `DB_HOST`, `DB_NAME`, `DB_USER`, `DB_PASS`, `DB_PORT`, dan `APP_KEY`. Jangan commit `.env`. `APP_KEY` dipakai untuk mengenkripsi isi chat.

