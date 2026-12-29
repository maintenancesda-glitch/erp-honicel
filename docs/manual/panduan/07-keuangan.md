# 07 — Keuangan

Grup **Keuangan** berisi tiga halaman:

| Halaman | Fungsi |
|---|---|
| **Laporan Piutang** | Tagihan customer yang belum lunas + umurnya (AR Aging) |
| **Laporan Hutang** | Tagihan supplier yang belum dibayar + umurnya (AP Aging) |
| **Pembayaran** | Daftar seluruh pembayaran yang pernah dicatat (hanya baca) |

> **Konsep penting:** status tagihan (`UNPAID` → `PARTIALLY_PAID` → `PAID`)
> **dihitung otomatis** dari pembayaran yang dicatat — tidak diketik manual.
> Pembayaran **tidak dibuat** di halaman Pembayaran, melainkan lewat aksi
> **Catat Pembayaran** pada dokumen Invoice / Tagihan Supplier.

---

## 7.1 Cara mencatat pembayaran (piutang)

1. Buka **Penjualan → Invoice**.
2. Pada baris invoice yang mau dibayar, klik **Catat Pembayaran** (ikon
   uang, warna hijau — hanya muncul bila status belum `PAID`).
3. Isi:
   - **Jumlah Bayar (Rp)** — boleh kurang dari sisa (pembayaran sebagian);
     helper text menampilkan *Sisa tagihan* saat ini.
   - **Tanggal Bayar** (default hari ini).
   - **Metode**: Transfer, Tunai, Giro, QRIS (default Transfer).
   - **No. Bukti / Referensi** — nomor transfer/giro (opsional).
   - **Catatan** (opsional).
4. Simpan. Notifikasi hijau menampilkan **No. Bayar** dan sisa tagihan
   setelah pembayaran.

**Cara yang sama** untuk hutang: buka **Pengadaan → Invoice Supplier** →
aksi **Catat Pembayaran** pada tagihan supplier.

**Melihat riwayat** satu tagihan: klik **Riwayat Bayar** — menampilkan
daftar pembayaran, total dibayar, dan sisa.

| Status tagihan | Arti |
|---|---|
| `UNPAID` | Belum ada pembayaran |
| `PARTIALLY_PAID` | Dibayar sebagian — masih ada sisa |
| `PAID` | Lunas (sisa 0) |
| `OVERDUE` | Lewat jatuh tempo dan belum lunas |

> Pembayaran **melebihi sisa tagihan ditolak** sistem — perbaiki jumlahnya.

---

## 7.2 Laporan Piutang (AR Aging)

![Laporan Piutang](../images/receivable-aging-report.png)

**Untuk apa:** melihat tagihan customer yang belum lunas **beserta umurnya**
— siapa yang paling lalai bayar.

**Langkah:**

1. Buka **Keuangan → Laporan Piutang**.
2. Atur **Rentang** (harian/mingguan/bulanan/tahunan) dan **Tanggal acuan**
   (tanggal perhitungan umur tagihan).
3. Pilih **Customer** bila hanya ingin satu customer.
4. Baca **kartu ringkas** di atas: Total Piutang · Belum Jatuh Tempo ·
   Jatuh Tempo · Lewat Tempo (>30 / >60 / >90 hari).
5. Tabel **dikelompokkan per customer**, berisi baris per invoice: nomor,
   tanggal terbit, jatuh tempo, **umur (hari)**, total, dibayar, **sisa**,
   status — plus kolom aging `0-30` | `31-60` | `61-90` | `>90`.
6. Klik **Excel** atau **PDF** di kanan atas untuk mengunduh/mencetak.

**Akses:** semua role bisa melihat invoice; yang paling sering memakai
`marketing`, `finance`, `manager`, `super_admin`.

---

## 7.3 Laporan Hutang (AP Aging)

![Laporan Hutang](../images/payable-aging-report.png)

Struktur **identik** dengan Laporan Piutang, sumbernya tagihan **Invoice
Supplier**, dikelompokkan per **supplier** (menampilkan TOP supplier).
Filter: rentang, tanggal acuan, supplier; ekspor Excel/PDF.

**Akses:** role dengan izin invoice supplier — `purchasing`, `manager`,
`finance`, `super_admin`.

---

## 7.4 Pembayaran (daftar)

![Pembayaran](../images/payments.png)

**Untuk apa:** audit seluruh penerimaan/piutang yang pernah dicatat — **hanya
bisa dilihat**, tidak ada tombol tambah/ubah/hapus, karena setiap baris
dihasilkan dari aksi **Catat Pembayaran** di dokumen (lihat bagian 7.1).

**Kolom tabel:**

| Kolom | Arti |
|---|---|
| No. Bayar | Nomor bukti pembayaran (otomatis) |
| Tanggal | Tanggal bayar |
| Dokumen | Nomor Invoice / Tagihan Supplier terkait |
| Pihak | Nama customer / supplier |
| Jenis | `Piutang (AR)` / `Hutang (AP)` (badge) |
| Jumlah | Nilai pembayaran (Rp) |
| Metode | Transfer / Tunai / Giro / QRIS |
| No. Bukti | Nomor transfer/giro |
| Petugas | Pengguna yang mencatat |

**Filter** (ikon corong): **Jenis** (Piutang/Hutang), **Periode Tanggal**
(Dari–Sampai), **Metode**. Aksi baris: **View** (detail).

**Akses:** role dengan izin pembayaran — `marketing`, `purchasing`,
`manager`, `finance`, `super_admin`.

> **Catatan role `finance`:** role ini dibuat khusus untuk urusan tagihan —
> membuat/mengubah Invoice & Tagihan Supplier, membuka Laporan Piutang dan
> Hutang, serta melihat dokumen sumbernya (Sales Order, Surat Jalan, PO).
> Rinciannya di [Bab 08](08-pengaturan-dan-hak-akses.md).

---

## Masalah umum di grup Keuangan

| Gejala | Penyebab | Solusi |
|---|---|---|
| Tombol **Catat Pembayaran** tidak ada | Tagihan sudah `PAID`, atau Anda belum punya izin | Cek status; minta admin menambah izin |
| "Pembayaran melebihi sisa tagihan" | Jumlah bayar > sisa | Kecilkan jumlah sesuai sisa |
| Status tidak berubah jadi lunas | Sisa masih > 0 | Cek **Riwayat Bayar** — mungkin ada pembayaran sebelumnya |
| Laporan piutang kosong | Belum ada tagihan belum lunas / filter tanggal | Ubah tanggal acuan |
| Invoice tidak muncul di laporan | Belum dibuat / tanggal terbit di luar periode | Buat invoice dulu, periksa tanggal |
| Laporan hutang tidak terbuka | Role Anda tidak punya izin invoice supplier | Minta admin (`purchasing`/`manager`/`finance`/`super_admin`) |

---

## Lanjut ke bab berikutnya

- [08 — Pengaturan & Hak Akses](08-pengaturan-dan-hak-akses.md) — pengguna & role
- [09 — Pertanyaan Umum](09-pertanyaan-umum.md)
