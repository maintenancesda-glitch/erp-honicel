# 01 — Cara Masuk & Membaca Tampilan

Bab ini menjelaskan cara masuk ke aplikasi dan **cara membaca seluruh elemen
layar**. Setelah bab ini, Anda akan mengenal istilah tombol, tabel, filter, dan
form yang dipakai di seluruh menu — jadi bab-bab berikutnya jadi lebih mudah.

---

## 1.1 Cara masuk

1. Buka alamat aplikasi di browser (Chrome/Edge):
   `https://honicel-erp.my.id/admin/login`
2. Isi **Email** dan **Password** akun Anda.
3. Centang **Remember me** bila ingin tetap masuk di komputer itu.
4. Klik **Sign in**.

![Halaman login](../images/login.png)

| Masalah | Penyebab | Solusi |
|---|---|---|
| *"These credentials do not match our records"* | Email atau password salah | Periksa kembali; password peka huruf besar/kecil |
| Tidak bisa mengetik di kolom | Halaman belum selesai dimuat | Muat ulang halaman (F5) |
| Keluar sendiri setelah lama tidak dipakai | Sesi berakhir | Masuk kembali |

**Keluar dari aplikasi:** klik foto profil di pojok kanan atas → **Sign out**.
Di dashboard juga tersedia tombol **Sign out** di kartu sambutan.

> Simpan password di pengelola password browser. Jangan membagikan password
> ke pihak lain — setiap orang memakai akunnya sendiri agar jejak pekerjaan
> (siapa membuat/mengubah dokumen) tercatat benar.

---

## 1.2 Dashboard

Dashboard adalah halaman pertama setelah masuk. Isinya ringkasan untuk
melihat keadaan pabrik dalam sekali pandai.

![Dashboard](../images/dashboard-full.png)

| Bagian | Arti |
|---|---|
| **Kartu sambutan** | Nama dan role Anda + tombol **Sign out** |
| **Stok Kertas** | Total sisa berat seluruh roll kertas (kg), beserta status AMAN / WARNING sesuai stok minimum |
| **Stok Lem** | Sisa stok lem (kg). Merah berarti di bawah stok minimum |
| **PO Terlewat** | Jumlah PO supplier yang melewati perkiraan datang |
| **OEE Produksi** | Gauge OEE, Availability, Performance, Quality untuk periode yang dipilih, plus tabel dan grafik OEE per mesin |
| **Widget lain di bawah** | Ringkasan status PO Customer, PO supplier terbuka, dan progres pengiriman PO |

**Mengubah periode OEE:** pilih **Periode** (mis. `December 2026`) dan
**Mesin / Lini** di pojok kanan atas widget OEE. Angka akan langsung berubah.

Kartu **Stok Kertas/Stok Lem** dihitung dari mutasi stok, bukan angka ketikan —
jadi selalu mengikuti transaksi terakhir.

---

## 1.3 Bagian-bagian layar

![Peta Menu](../images/peta-menu.png)

| Elemen | Kegunaan |
|---|---|
| **Sidebar kiri** | Daftar menu, dikelompokkan per grup. Klik panah `^` di sebelah nama grup untuk melipat/membuka. Klik logo di atas untuk kembali ke dashboard |
| **Foto profil (kanan atas)** | Menu pengguna: ganti tema terang/gelap, dan **Sign out** |
| **Judul halaman** | Nama menu yang sedang dibuka |
| **Tombol aksi utama** | Tombol biru di kanan atas judul, mis. `Tambah Customer`, `Terbitkan SPK` — untuk membuat data baru |
| **Breadcrumb** | Jalur halaman (mis. `Pengguna › List`) di atas judul, pada halaman tertentu |

Bila **menu tidak muncul** di sidebar, akun Anda belum punya izin untuk grup
itu. Lihat [Bab 08 — Pengaturan & Hak Akses](08-pengaturan-dan-hak-akses.md).

---

## 1.4 Halaman daftar (tabel)

Hampir semua menu berupa halaman daftar seperti ini. Contoh halaman **Customer**:

![Halaman daftar](../images/customers.png)

| No. | Elemen | Cara pakai |
|---|---|---|
| 1 | **Tombol tambah** (`Tambah Customer`) | Membuka form untuk data baru |
| 2 | **Kotak Search** | Menyaring baris berdasarkan kata kunci (nomor, nama, dst.) |
| 3 | **Tombol filter** (ikon corong) | Membuka panel filter; angka di sebelahnya = jumlah filter aktif |
| 4 | **Nama kolom** | Klik untuk mengurutkan (naik/turun) |
| 5 | **Aksi baris** (`View`, `Edit`, `Delete`, dst.) | Aksi untuk satu baris data |
| 6 | **Checkbox baris** | Untuk aksi massal (bisa memilih banyak sekaligus) |
| 7 | **Showing 1 to 10 of 79 results** | Jumlah baris yang tampil dari total data |
| 8 | **Per page** | Mengubah jumlah baris per halaman (5/10/25/50/All) |
| 9 | **Nomor halaman** | Berpindah halaman data |

### Menggunakan filter

1. Klik **ikon corong** di sebelah kotak Search.
2. Pilih nilai filter (mis. `Status Aktif: Yes`, `Kategori: All`).
3. Hasil tabel langsung menyaring. Filter yang aktif muncul sebagai **chip**
   di atas tabel — klik `×` pada chip untuk melepas satu filter, atau klik
   **Reset** di panel filter untuk melepas semua.

![Contoh panel filter](../images/filter-contoh.png)

### Aksi baris yang sering muncul

| Tombol | Arti |
|---|---|
| **View** (ikon mata) | Membuka detail data tanpa bisa mengubah |
| **Edit** (ikon pensil) | Mengubah data |
| **Delete** (ikon tempat sampah) | Menghapus data (selalu ada konfirmasi) |
| **PDF** / **Cetak SPK** / **Cetak SJ** / **Cetak** | Membuka dokumen cetak di tab baru |
| **Label QR** | Membuka label QR untuk dicetak |
| **Posting** / **Kirim & Potong Stok** / **Approve** | Tombol proses — mengubah status dokumen sekaligus menggerakkan stok. Selalu baca konfirmasi yang muncul |
| **Opname Stok** (halaman Material) | Mengoreksi saldo stok akibat opname fisik |

> **Tombol yang tidak muncul** berarti Anda tidak punya izin untuk aksi itu,
> atau status dokumen sedang tidak memungkinkan (mis. tombol **Posting**
> hanya ada pada laporan berstatus *Draft*).

---

## 1.5 Form (jendela isian)

Data baru/ubah diisi lewat jendela (*modal*) yang menutupi layar. Contoh saat
klik **Tambah Customer**:

![Contoh form](../images/form-contoh.png)

| Elemen | Arti |
|---|---|
| **Tanda `*`** di sebelah nama kolom | **Wajib diisi** — jika dibiarkan kosong, simpan ditolak |
| **Isi default** (mis. `30` pada Termin) | Sudah terisi sistem, boleh diubah |
| **Toggle (sakelar)** | Nyala/mati, mis. status **Aktif** |
| **Create** | Simpan lalu tutup jendela |
| **Create & create another** | Simpan lalu form dikosongkan kembali — praktis untuk input banyak data berurutan |
| **Cancel** | Batal, tidak ada yang disimpan |
| **Tanda silang (×)** | Menutup jendela tanpa menyimpan |

**Perintah simpan dapat berbeda per halaman**, mis. `Save`, `Create`, atau
`Simpan`. Pada dokumen transaksi, tombolnya bisa berupa aksi proses seperti
**Posting** atau **Approve** — bukan tombol simpan biasa.

Beberapa form punya **tab** atau **bagian** (mis. *Data SPK* lalu *Kebutuhan
Material*) — semua bagian harus sudah benar sebelum disimpan.

---

## 1.6 Pemberitahuan (notifikasi)

Setelah menekan tombol proses, muncul notifikasi di pojok:

| Warna | Arti |
|---|---|
| **Hijau** | Berhasil — mis. *"Laporan diposting, stok bahan & FG diperbarui"* |
| **Merah** | Gagal — pesannya menjelaskan penyebab (mis. *"Stok FG tidak cukup untuk PO …"*) |
| **Kuning** | Peringatan — data tidak error, tapi perlu perhatian |

Notifikasi hilang sendiri setelah beberapa detik. Bila proses gagal dan
Anda tidak sempat membaca pesannya, coba ulangi langkahnya — pesan yang sama
akan muncul kembali.

---

## 1.7 Halaman laporan

Halaman laporan (OEE, Rekap Produksi, Analisa Downtime, Laporan Piutang/Hutang,
Stok Barang Jadi) berbeda dari halaman daftar: **tidak ada tombol tambah**,
karena isinya hasil hitungan.

Ciri khasnya:

- **Filter periode** di atas: *Rentang* (harian/mingguan/bulanan/tahunan),
  *Tanggal acuan*, serta filter mesin/lini/shift/customer.
- **Tombol Excel dan PDF** di kanan atas untuk mengunduh/mencetak.
- **Kartu ringkasan** dan **grafik** di atas tabel rincian.

![Contoh halaman laporan](../images/oee-report.png)

Cara pakai detail tiap halaman laporan ada di
[Bab 06 — Perencanaan & Produksi](06-perencanaan-produksi.md) dan
[Bab 07 — Keuangan](07-keuangan.md).

---

## 1.8 Tema & tampilan

- Klik **foto profil** di pojok kanan atas → pilih **Enable light theme**
  (terang) atau **Enable dark theme** (gelap). Pilihan diingat oleh browser.
- Lebar tabel bisa digulir ke samping bila kolomnya banyak (ada scrollbar
  horizontal di dalam tabel).
- Beberapa tombol aksi hanya berupa **ikon** — arahkan kursor untuk melihat
  keterangannya (*tooltip*).

---

## 1.9 Bahasa tampilan

Sebagian besar label sudah Bahasa Indonesia (judul, kolom, tombol proses).
Beberapa tombol bawaan framework masih Inggris, mis. `View`, `Edit`,
`Delete`, `Search`, `Create`, `Cancel`, `New Pengguna`, `Sign out`. Artinya
sama dengan:

| Inggris | Indonesia |
|---|---|
| View / Edit / Delete | Lihat / Ubah / Hapus |
| Search | Cari |
| Create / Save | Simpan |
| Cancel | Batal |
| New / Tambah | Membuat data baru |
| Sign out | Keluar |

---

## Lanjut ke bab berikutnya

- [02 — Master Data](02-master-data.md) — mengelola customer, material, mesin
- [03 — Penjualan](03-penjualan.md) — quotation, sales order, invoice
- [09 — Pertanyaan Umum](09-pertanyaan-umum.md) — bila ada yang tidak berjalan
