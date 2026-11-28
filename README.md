# Sanggar Kresno Medan

Toko online kue Lebaran rumahan dengan sistem preorder. Kue mulai dibuat setelah DP 50% dikonfirmasi admin. Pelunasan dilakukan sebelum pesanan dikirim.

## Menjalankan di XAMPP

1. Letakkan folder di `C:\xampp\htdocs\Sanggar_Tresno`.
2. Jalankan **Apache** dan **MySQL** dari XAMPP Control Panel.
3. Pastikan database `sanggar_tresno` tersedia di MySQL.
4. Siapkan tabel aplikasi sesuai schema database sebelum membuka aplikasi.
5. Buat akun admin pertama jika belum ada.
6. Buka `http://localhost/Sanggar_Tresno/` untuk katalog atau `http://localhost/Sanggar_Tresno/admin/` untuk dashboard.

Gunakan satu halaman login di `http://localhost/Sanggar_Tresno/login.php`. Setelah email dan kata sandi diverifikasi, sistem membaca role akun dan mengarahkan admin ke dashboard atau pelanggan ke toko. Registrasi publik hanya membuat akun pelanggan. Admin yang sudah masuk dapat membuat admin tambahan melalui menu **Akun admin**.

## Alur preorder

- Pembeli memilih kue dan tanggal pengiriman di Medan, minimal 3 hari setelah pemesanan. Admin dapat menyesuaikan jadwal setelah menyepakatinya dengan pelanggan melalui chat.
- Sistem mencatat total dan nominal DP tepat 50% dari harga kue. Ongkir dikonfirmasi terpisah lewat chat.
- Admin mengirim detail pembayaran melalui chat dan memverifikasi transfer DP secara manual.
- Setelah DP terverifikasi, pesanan masuk tahap produksi.
- Admin menandai pembayaran lunas setelah sisa pembayaran diterima. Pesanan baru dapat dikirim setelah pelunasan 100%.

Belum ada payment gateway yang diintegrasikan. Jangan menandai pembayaran terverifikasi sebelum dana benar-benar diterima. Produk contoh dan ilustrasi kue berada di folder `assets`.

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
payment.php        pembayaran
chat.php           chat
login.php          masuk
register.php       daftar
logout.php         keluar
pdf.php            ekspor laporan PDF
admin/             halaman admin
assets/            CSS dan gambar
```

Semua halaman memuat `config.php`. Database tetap MySQL `sanggar_tresno` yang sudah ada. Aplikasi tidak membuat database baru dan tidak mengubah tabel.

## Konfigurasi

File `.env` menyimpan `DB_HOST`, `DB_NAME`, `DB_USER`, `DB_PASS`, `DB_PORT`, dan `APP_KEY`. Jangan commit `.env`. `APP_KEY` dipakai untuk mengenkripsi isi chat.
