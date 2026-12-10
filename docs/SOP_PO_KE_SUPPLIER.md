# SOP Penerbitan Purchase Order ke Supplier

Prosedur ini mengatur **urutan kerja** saat pembelian material: dari kebutuhan
diketahui, PO dibuat di sistem, sampai PO dikirim ke supplier dan dipantau
kedatangannya. Penjelasan teknis tiap menu (field, validasi, efek posting)
ada di [`ALUR_PEMBELIAN.md`](ALUR_PEMBELIAN.md); dokumen ini fokus pada siapa
melakukan apa dan dalam urutan apa.

## Ruang lingkup

Berlaku untuk semua pembelian material yang dipesan lewat menu
**Pengadaan → Purchase Order**. Pembelian jasa/non-stok belum didukung.

## Peran

| Peran | Tanggung jawab |
| --- | --- |
| PPIC / Produksi / Gudang | Mengajukan kebutuhan material (stok minimum atau kebutuhan SPK) |
| Purchasing | Membuat PO, mencetak, mengirim ke supplier, memantau konfirmasi |
| Manager | Menyetujui PO bernilai besar sebelum dikirim (di luar sistem, lihat catatan) |
| Gudang | Mencatat Penerimaan Barang saat material datang |

## Alur singkat

```
1. Kebutuhan            → cek stok & daftar material di bawah min_stock
2. Pilih supplier       → konfirmasi harga, termin, lead time
3. Buat PO (DRAFT)      → isi header + item, cek total
4. Setujui (bila perlu) → manager menyetujui nilai PO
5. Ubah status ORDERED  → PO resmi dipesan
6. Cetak PDF & kirim    → email / WhatsApp ke supplier
7. Catat konfirmasi     → perbarui Perkiraan Datang
8. Pantau kedatangan    → Memo Pengiriman (paper roll) → Penerimaan Barang
9. Tutup sisa PO        → bila supplier tidak mengirim sisanya
```

---

## Langkah 1 — Pastikan kebutuhan dan ketersediaan

1. Buka dashboard; periksa widget **Peringatan Stok Minimum** dan
   **Material Stock Level**.
2. Catat material yang `min_stock > 0` dan saldo `stockWeightKg()` di bawah
   minimum.
3. Tambahkan kebutuhan dari SPK yang belum tercukupi stok.
4. Tentukan qty pesanan. Acuan: kebutuhan sampai pengiriman supplier
   berikutnya, bukan hanya menutup defisit hari ini.

Output: daftar material + qty yang akan dipesan.

> Belum ada dokumen Permintaan Pembelian (PR) di sistem, jadi pengajuan
> kebutuhan masih berupa komunikasi internal. Simpan bukti pengajuan
> (chat/email) sebagai lampiran bila diperlukan audit.

## Langkah 2 — Pilih supplier dan pastikan harga

1. Buka **Pengadaan → Supplier**, pastikan data supplier aktif dan lengkap:
   alamat, telepon, email, dan **termin pembayaran** (hari). Alamat dan telepon
   tercetak di PDF PO, termin menentukan jatuh tempo.
2. Konfirmasi ke supplier: harga satuan, kesediaan stok, dan tanggal kirim.
3. Bila ada beberapa penawaran, pilih berdasarkan harga, lead time, dan
   kualitas historis. Perbandingan ini belum tersimpan di sistem — catat di
   email/berkas pembelian.
4. Bila harga berubah, perbarui harga satuan di item PO (jangan mengubah master
   material; `last_purchase_price` dan `avg_price` material akan menyesuaikan
   sendiri saat penerimaan diposting).

## Langkah 3 — Buat PO di sistem

Menu **Pengadaan → Purchase Order → Buat Purchase Order**.

Isi header:

| Field | Isi |
| --- | --- |
| No. PO | Biarkan default `PO/HNC/MM/YYYY/0001` (otomatis, unik) |
| Supplier | Supplier hasil langkah 2 |
| Tanggal PO | Tanggal PO diterbitkan |
| Perkiraan Datang | Tanggal kirim yang disepakati; jadi default tanggal minta pada memo |
| Status | **DRAFT** selama PO belum disetujui/dikirim |
| Catatan | Instruksi khusus (alamat kirim, syarat bongkar, nomor kontak) |
| Total (Rp) | Terisi otomatis, jangan diketik |

Isi item:

1. Pilih **Material**.
2. Isi **Qty**.
3. Isi **Harga Satuan (Rp)**.
4. Subtotal muncul otomatis (`qty × harga`), total PO dihitung ulang otomatis.

Simpan. Periksa kembali total PO terhadap penawaran supplier sebelum lanjut.

## Langkah 4 — Persetujuan (di luar sistem)

Sistem belum punya alur approval PO. Untuk PO di atas plafon yang ditetapkan
manajemen (misalnya > Rp 10 juta — sesuaikan kebijakan perusahaan):

1. Kirim PDF PO ke manager untuk persetujuan.
2. Simpan bukti persetujuan (email/paraf pada cetakan).
3. Baru lanjut ke langkah 5.

Bila PO ditolak, ubah qty/harga atau hapus PO yang masih `DRAFT`.

## Langkah 5 — Ubah status menjadi ORDERED

Buka PO → **Edit** → ubah **Status** menjadi **Dipesan (ORDERED)** → simpan.

Status `ORDERED` menandakan PO sudah mengikat dan boleh ditagihkan. Status ini
juga syarat agar PO bisa dibuatkan **Memo Pengiriman**. Untuk PO yang langsung
disepakati tanpa tahap draft, boleh langsung disimpan dengan status `ORDERED`.

## Langkah 6 — Cetak dan kirim ke supplier

1. Di tabel PO, klik aksi **PDF**. Dokumen terbuka di tab baru
   (`/purchase-orders/{id}/pdf`, perlu login).
2. Simpan PDF dengan nama `PO-<nomor>-<nama supplier>.pdf`.
3. Kirim ke supplier lewat email resmi purchasing, atau WhatsApp bila supplier
   biasa memakai jalur itu — tetap lampirkan PDF, jangan hanya mengetik ulang
   isinya di chat.
4. Catat pengiriman: tanggal, penerima, dan kanal (email/WA).

### Contoh isi email ke supplier

```
Kepada: [nama supplier]
Perihal: Purchase Order <No. PO> — <Nama Perusahaan>

Dengan hormat,

Terlampir Purchase Order kami dengan rincian:
  No. PO        : PO/HNC/12/2026/0001
  Tanggal       : 08/12/2026
  Total         : Rp ...
  Perkiraan tiba: 15/12/2026
  Termin        : 30 hari

Mohon konfirmasi penerimaan PO ini beserta tanggal pengiriman yang pasti.
Barang dikirim ke alamat pabrik dengan surat jalan mencantumkan nomor PO.

Terima kasih.
[nama purchasing] — [telepon]
```

## Langkah 7 — Catat konfirmasi supplier

Setelah supplier menjawab:

- **Tanggal kirim sesuai** → tidak ada perubahan.
- **Tanggal kirim bergeser** → perbarui **Perkiraan Datang** pada PO, agar memo
  dan penerimaan memakai tanggal yang benar.
- **Harga/qty berubah** → bila belum ada penerimaan, edit item PO. Bila sudah
  sebagian diterima, buat PO baru untuk tambahan dan tutup sisa PO lama.
- **Supplier menolak** → ubah status ke **Batal (CANCELLED)** dengan alasan di
  catatan, lalu pesan ke supplier lain.

PO yang sudah punya Penerimaan Barang atau Memo Pengiriman tidak bisa dihapus;
batalkan saja, jangan hapus, agar jejak dokumen tetap ada.

## Langkah 8 — Pantau kedatangan barang

| Kondisi | Tindakan |
| --- | --- |
| Material paper roll, pengiriman bertahap | Buat **Memo Pengiriman** (`MDP/...`) agar supplier mengirim sesuai jadwal |
| Barang datang (sebagian/seluruhnya) | Gudang mencatat **Penerimaan Barang** (`GR/...`) lalu **Posting Stok** |
| Qty kurang / lebih / rusak / beda material | Pilih **Jenis Selisih** dan isi **Alasan Selisih** pada baris penerimaan |
| Barang tidak jadi dikirim | **Tutup Sisa PO** dengan alasan |

PO berubah otomatis menjadi **Diterima Sebagian** atau **Diterima** saat
penerimaan diposting — jangan mengubah status ini manual kecuali untuk koreksi.

Detail tiap langkah: [`ALUR_PEMBELIAN.md`](ALUR_PEMBELIAN.md) Langkah 3–6.

## Langkah 9 — Tutup sisa PO

Bila supplier menyatakan sisa order tidak dikirim:

1. Buka PO → aksi **Tutup Sisa PO**.
2. Isi alasan (contoh: "supplier konfirmasi sisa order tidak dikirim").
3. Setelah `CLOSED`, penerimaan baru untuk PO tersebut ditolak.

## Target waktu

| Tahap | Target |
| --- | --- |
| PO dibuat setelah harga disepakati | 1 hari kerja |
| PO dikirim ke supplier | hari yang sama dengan status ORDERED |
| Konfirmasi supplier dicatat | maksimal 2 hari kerja setelah pengiriman |
| Penerimaan dicatat saat barang tiba | hari kedatangan |
| Posting stok | maksimal 1 hari kerja setelah bongkar |

## Kesalahan umum

| Gejala | Penyebab | Perbaikan |
| --- | --- | --- |
| PDF PO tanpa alamat/telepon supplier | Master supplier belum lengkap | Lengkapi **Supplier**, cetak ulang |
| Total PO Rp 0 | Harga satuan item belum diisi | Isi harga satuan, simpan |
| Memo Pengiriman tidak bisa dibuat | PO masih DRAFT atau tanpa item paper roll | Ubah status ke ORDERED |
| Supplier mengirim tanpa nomor PO | PO tidak dilampirkan saat memesan | Kirim ulang PDF, minta surat jalan mencantumkan nomor PO |
| PO tidak bisa dihapus | Sudah ada memo atau penerimaan | Batalkan PO, jangan hapus |
| Stok tidak bertambah setelah barang datang | Penerimaan masih DRAFT | Gudang menjalankan **Posting Stok** |

## Izin akses

| Role | Purchase Order |
| --- | --- |
| `purchasing` | lihat, buat, ubah, hapus |
| `manager` | lihat, buat, ubah |
| `gudang` | lihat |
| `super_admin` | penuh |

Role lain tidak melihat menu Purchase Order.

## Referensi

- Alur teknis lengkap: [`ALUR_PEMBELIAN.md`](ALUR_PEMBELIAN.md)
- Form & aksi PO: `app/Filament/Resources/PurchaseOrderResource.php`
- Template PDF PO: `resources/views/pdf/purchase-order.blade.php`
- Penomoran dokumen: `app/Services/DocumentNumberService.php`
