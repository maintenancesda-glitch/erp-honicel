# 08 — Pengaturan & Hak Akses

Bab ini untuk **administrator**. Dua halaman:

| Halaman | Lokasi | Fungsi |
|---|---|---|
| **Pengguna** | Pengaturan → Pengguna | Daftar akun + role tiap akun |
| **Roles** | Filament Shield → Roles | Daftar role + izin (permission) yang dimiliki role |

> Hanya akun **`super_admin`** yang bisa membuka kedua halaman ini. Role
> `manager` boleh melihat data, tapi **tidak** bisa mengelola user/role.

---

## 8.1 Hak akses: bagaimana bekerjanya

Setiap pengguna diberi **satu role** (peran). Role menentukan:

1. **Menu mana** yang muncul di sidebar,
2. **Tombol mana** yang bisa diklik (buat/ubah/hapus),
3. **Halaman laporan mana** yang bisa dibuka.

Karena itu bila ada menu yang tidak muncul atau tombol yang hilang untuk
satu orang, **penyebabnya hampir selalu role**, bukan error aplikasi.

### Daftar role bawaan

| Role | Pekerjaan sehari-hari | Menu utama |
|---|---|---|
| `super_admin` | Administrator ERP | Semua menu + Pengguna + Roles |
| `marketing` | Penawaran & pesanan customer | Quotation, PO Customer, Sales Order, Invoice, Pembayaran |
| `ppic` | Perencanaan produksi | Sales Order, SPK, Laporan Produksi (lihat), Lini Produksi |
| `produksi` | Operator/leader shift | SPK, Laporan Produksi (buat & ubah) |
| `gudang` | Stok & pengiriman | Material, Kartu Stok, PO (lihat), Penerimaan, Surat Jalan, Memo |
| `purchasing` | Pembelian | Material, Purchase Order, Penerimaan, Memo, Invoice Supplier, Pembayaran |
| `manager` | Supervisor/pimpinan | Hampir semua menu operasional + seluruh laporan (OEE, Rekap, Downtime, Piutang, Hutang) |
| `finance` | Keuangan / tagihan | Invoice, Tagihan Supplier, Pembayaran, Laporan Piutang & Hutang; Sales Order, Surat Jalan, PO (lihat saja) |

Halaman **laporan kinerja** (OEE Produksi, Rekap Produksi, Analisa Downtime,
Simulasi Kapasitas, Lacak Batch, Kalkulator Produksi) hanya terbuka untuk
role `super_admin` dan `manager`.

---

## 8.2 Pengguna

![Pengguna](../images/users.png)

**Kolom tabel:** Nama, Email, **Role** (badge), Dibuat.
**Filter:** ikon corong → **Role** — untuk melihat semua akun satu role.

### Menambah pengguna

1. Klik **New Pengguna** di kanan atas.
2. Isi **Nama**, **Email** (unik — dipakai untuk masuk), **Password**.
   Klik ikon **mata** di ujung kolom password untuk melihat isinya saat
   mengetik (klik lagi untuk menyembunyikan).
3. Pilih **Role** — mis. `marketing` untuk staf penjualan.
4. **Create**.

### Mengubah data / reset password

1. Klik **Edit** pada baris pengguna.
2. Ubah nama/role kapan saja.
3. **Kosongkan kolom Password** bila tidak ingin menggantinya (password lama
   tetap dipakai). Isi password baru hanya saat mau **reset password** —
   ikon **mata** tetap bisa dipakai untuk memastikan tidak salah ketik.
4. **Save**.

### Menonaktifkan / menghapus

- **Delete** → konfirmasi → akun terhapus. Pengguna yang sudah membuat
  dokumen sebaiknya **dinonaktifkan lewat role**, bukan dihapus, agar jejak
  *siapa membuat dokumen* tetap utuh.
- **Ganti role** cukup lewat Edit → pilih role baru → Save — efeknya langsung
  pada menu yang terlihat setelah login ulang.

> **Aturan keamanan:**
> - Satu orang satu akun — jangan berbagi akun.
> - Setiap akun diberi role **paling sedikit** yang dibutuhkan pekerjaannya.
> - Password minimal 8 karakter, campur huruf & angka, jangan memakai nama.
> - Password **tidak pernah ditulis** di dokumen/catat di repo — hanya
>   direset lewat halaman ini.

---

## 8.3 Roles (Filament Shield)

![Roles](../images/shield-roles.png)

**Kolom tabel:** Name, Guard Name (`web`), **Permissions** (jumlah izin,
badge), Updated At. Tombol **New Role** di kanan atas.

**Tujuan halaman ini:** mengubah **cakupan** sebuah role — mis. role
`gudang` perlu juga bisa melihat Purchase Order, atau role `marketing`
perlu bisa menghapus quotation.

### Langkah mengubah izin role

1. Klik **Edit** pada role (mis. `Marketing`).
2. Centang / lepas izin pada daftar permission (mis. `view_any_invoice`,
   `create_invoice`, `delete_quotation`).
3. **Save**.

Perubahan berlaku untuk **seluruh pengguna** dengan role tersebut (setelah
login ulang / muat ulang halaman).

> **Hati-hati:**
> - Permission `view_*` = melihat; `create_*` = membuat; `update_*` =
>   mengubah; `delete_*` = menghapus; `view_any_*` = membuka halaman daftar.
> - Jangan menambah izin `manage-users` / `manage-roles` ke role selain
>   `super_admin` — bisa membuat akun lain mengambil alih pengaturan.
> - Membuat role baru **tanpa** menyesuaikan izin akan membuat menu kosong
>   bagi penggunanya. Setelah membuat role, uji login dengan akun ber-role
>   itu.

### Menghubungkan role ke pengguna

Buka **Pengaturan → Pengguna → Edit** → pilih role di kolom **Role**.

---

## Masalah umum di grup Pengaturan

| Gejala | Penyebab | Solusi |
|---|---|---|
| Menu tidak muncul untuk satu pengguna | Role tidak punya izin grup itu | Edit role → centang izin terkait, atau pindahkan pengguna ke role lain |
| Tombol Tambah/Hapus tidak ada | Role hanya punya izin `view` | Tambah izin `create_*`/`delete_*` di Roles |
| "403 Forbidden" saat membuka URL langsung | Izin halaman memang ditolak | Kembali ke menu; periksa izin role |
| Pengguna lupa password | — | Edit pengguna → isi password baru → serahkan ke pengguna |
| Halaman Roles tidak terbuka | Bukan `super_admin` | Minta admin membuka |
| Perubahan izin belum terasa | Browser masih memakai sesi lama | Login ulang (Sign out → Sign in) |

---

## Lanjut ke bab berikutnya

- [09 — Pertanyaan Umum](09-pertanyaan-umum.md) — pesan error & daftar istilah
- [README](README.md) — kembali ke daftar isi
