# 06 — Perencanaan & Produksi

Grup **Perencanaan & Produksi** adalah jantung pabrik: dari SPK, laporan
shift, sampai laporan kinerja (OEE, rekap, downtime, press BS).

```
Sales Order ──► SPK (Terbitkan + Approve) ──► Laporan Produksi (operator) ──► Posting
                                                                      │
                          stok bahan berkurang, stok FG bertambah ◄───┘
```

| Halaman | Fungsi | Siapa biasanya |
|---|---|---|
| SPK / Work Order | Surat perintah kerja produksi | PPIC |
| Laporan Produksi | Catatan hasil shift + downtime | Operator / leader |
| OEE Produksi, Rekap Produksi, Analisa Downtime, Laporan Press BS | Laporan kinerja | Supervisor, manager |
| Form Press BS | Dokumen isian bobot tiap bal (manual) | Operator / leader |
| Lacak Batch | Telusuri batch → SPK → customer | QC / supervisor |
| Simulasi Kapasitas, Kalkulator Produksi | Perencanaan "kalau-kalauan" | PPIC, manager |

> **Akses laporan:** halaman OEE, Rekap, Downtime, Laporan Press BS,
> Simulasi Kapasitas, Lacak Batch, dan Kalkulator Produksi hanya untuk role
> `super_admin` dan `manager`. Role lain tidak melihat menunya.
> **Form Press BS** (isian manual operator) terbuka untuk semua role.
>
> Penjelasan mendalam tiap laporan ada di **`docs/PANDUAN_MODUL_MANAGER.md`**
> — bab ini menjelaskan cara memakainya secara ringkas.

---

## 6.1 SPK / Work Order

![SPK](../images/work-orders.png)

**Untuk apa:** surat perintah kerja — menerjemahkan Sales Order menjadi
pekerjaan di lini/mesin tertentu, lengkap dengan target dan jadwal.

**Langkah menerbitkan SPK:**

1. Klik **Terbitkan SPK**.
2. Isi **No. SPK** (otomatis `WO/HNC/MM/YYYY/0001`).
3. Pilih **Item Sales Order** — daftar hanya menampilkan baris item yang
   sudah tersimpan di Sales Order (hasil konversi Quotation / PO Customer).
   - Deskripsi pekerjaan **terisi otomatis** dari item SO (masih bisa diubah).
4. Isi **Target Produksi** dan **Satuan** (PCS/SET/m²/Meter/Layer/Pallet).
5. Pilih **Lini Produksi**, isi **Waste (%)** (default 10).
6. Isi jadwal: **Tanggal Produksi**, **Jam Mulai/Selesai**, **Shift**
   (default Shift 2), **Jumlah SDM (1 Leader + Operator)** (default 3).
7. **Status** biarkan `Draft`.
8. **Create**, lalu klik **Approve** pada baris SPK.

**Aksi baris:**

| Aksi | Syarat | Fungsi |
|---|---|---|
| **Approve** | status `Draft`/`Disetujui` | Menyetujui SPK **dan menghitung kebutuhan material** — notifikasi "SPK disetujui & kebutuhan material dihitung" |
| **Cetak SPK** | — | Membuka dokumen SPK (PDF) untuk dicetak ke operator |
| View / Edit / Delete | — | Lihat, ubah, hapus |

**Status SPK:**

| Status | Arti |
|---|---|
| `DRAFT` | Baru dibuat, belum disetujui |
| `APPROVED` (Disetujui) | Sah, menunggu eksekusi — kebutuhan material sudah dihitung |
| `IN_PROGRESS` (Berjalan) | Ada laporan produksi yang diposting |
| `PARTIAL` (Selesai Sebagian) | Hasil < target |
| `COMPLETED` (Selesai) | Hasil mencapai target |
| `CANCELLED` (Batal) | Dibatalkan |

> **Status terisi otomatis dari posting Laporan Produksi** — jangan mengubah
> status manual kecuali memang perlu (mis. membatalkan).
>
> **Batas hapus:** SPK yang sudah punya laporan produksi **tidak bisa
> dihapus** — hapus laporan produksinya lebih dulu (pesan errornya jelas).

**Kolom tabel:** No. SPK, Pekerjaan, Lini, Tanggal, Shift, Target, Hasil,
Progres (%), Status.

> **Kebutuhan material** (tabel `work_order_materials`) dihitung sistem saat
> **Approve** — bukan diketik manual. Rinciannya terlihat saat laporan
> produksi menghitung pemakaian bahan.

---

## 6.2 Laporan Produksi

![Laporan Produksi](../images/production-logs.png)

**Untuk apa:** mencatat hasil satu shift — bahan terpakai, hasil FG, waste,
down­time — dan **menggerakkan stok** setelah diposting.

**Langkah:**

1. Klik **Input Laporan Produksi**.
2. Pilih **SPK** (wajib) — **Shift, mesin/lini, dan tanggal terisi otomatis**
   dari SPK (masih bisa disesuaikan).
3. Isi **Tanggal**, **Shift** (Shift 1/2/3), dan **Waktu Jalan Mesin**.
4. Isi bagian **Spesifikasi Ukuran & Material** — isian mengikuti **Jenis
   Proses** mesin pada SPK (bagian ini tidak muncul untuk mesin Press).
   - Untuk mesin Slitting ada repeater **Rincian Hasil Potongan Slitting**
     (Lebar Potong, Jumlah Roll, …) dengan tombol **Tambah Ukuran Potong**.
5. Isi bagian **Hasil Produksi & Waste (kg)**: Hasil FG, waste, kertas core/
   skin terpakai, lem terpakai.
6. Bila **selisih neraca massa > 5%**, kolom **Alasan Selisih** menjadi
   **wajib** — sistem menolak simpan tanpa alasan.
7. Isi **Kejadian Downtime** bila ada (tombol **Tambah Kejadian Downtime**):
   Jam Mulai, Menit, Kategori, Part Mesin (dari master Part Mesin), Catatan.
8. **Create** (status `Draft`) → periksa → klik **Posting**.

**Aksi baris:**

| Aksi | Syarat | Fungsi |
|---|---|---|
| **Posting** | status `DRAFT` | Menyimpan permanen: stok bahan berkurang, stok FG bertambah, status SPK ikut menyesuaikan |
| **Label QR** | punya nomor batch | Membuka label QR batch untuk dicetak |
| **Cetak PDF** | — | Dokumen laporan shift |
| Lihat / Delete | — | Detail / hapus (laporan terposting biasanya tidak boleh dihapus) |

**Notifikasi sukses:** *"Laporan diposting, stok bahan & FG diperbarui"*.

> **Aturan emas:** stok barang jadi **hanya bertambah** dari posting Laporan
> Produksi, dan stok bahan **hanya berkurang** dari posting Laporan Produksi.
> Laporan yang masih `Draft` tidak dihitung di OEE maupun rekap.

**Kolom tabel:** Tanggal, Batch (klik untuk buka kartu batch + QR), SPK,
Shift, Leader, Hasil, Waste, Downtime, Status.

---

## 6.3 OEE Produksi

![OEE Produksi](../images/oee-report.png)

Melihat kinerja mesin: **OEE = Availability × Performance × Quality**.

**Langkah:** pilih **Rentang** (harian/mingguan/bulanan/tahunan) →
**Tanggal acuan** → filter **Mesin/Lini/Shift** → pilih **Kelompokkan**
(per mesin/lini/shift) → baca kartu departemen → gauge OEE → panel waste →
grafik → tabel rincian → **Excel**/**PDF** bila perlu dibawa rapat.

| Angka | Rumus |
|---|---|
| Availability | waktu jalan mesin ÷ 480 menit |
| Performance | hasil aktual ÷ (kecepatan standar × waktu jalan) |
| Quality | FG ÷ (FG + reject) |

**Catatan:** hanya laporan **Diposting** yang dihitung; *Performance* `n/a`
artinya kecepatan standar (`speed_avg`) mesin/lini belum diisi.

---

## 6.4 Rekap Produksi

![Rekap Produksi](../images/production-report.png)

Rekap output, waste, dan downtime dengan **Mode tabel** fleksibel: per
mesin, per lini, per shift, rekap harian/mingguan/bulanan/tahunan, atau
total periode. Bagian **Analisis Kesulitan per Ukuran** menjawab "ukuran
mana yang paling boros"; **Log Detail per Batch** menampilkan SPK, pesanan,
customer, leader, dan kendala — klik nomor batch untuk detail + label QR.

**Waste / BS** = waste setup + waste trim + BS produksi; **Rate waste** =
waste ÷ (FG + waste). Ekspor Excel/PDF mengikuti mode tabel aktif.

---

## 6.5 Analisa Downtime

![Analisa Downtime](../images/downtime-report.png)

Kartu statistik (jumlah kejadian, total menit, rata-rata, porsi terhadap
waktu tersedia) → grafik donat **Proporsi per Kategori** → **Paling Sering
Terjadi** vs **Paling Makan Waktu** → **Part Mesin Paling Sering Bermasalah**
(hanya terisi bila laporan memakai rincian kejadian) → **Pareto Kendala** →
**10 Kejadian Terlama**.

Kejadian dihitung **per baris rincian** — satu laporan dengan 3 rincian
downtime dihitung 3 kejadian.

---

## 6.6 Form Press BS (isian manual operator)

![Daftar Form Press BS](../images/form-press-bs.png)

![Isi Form Press BS](../images/form-press-bs-isi.png)

**Untuk apa:** mencatat **bobot tiap bal** hasil press — inilah dokumen
laporan press BS yang diisi tangan operator (bukan turunan Laporan
Produksi). Jumlah **TOTAL BAL** dan **TOTAL KG** dihitung otomatis dari
daftar yang Anda ketik, sehingga tidak mungkin berbeda dengan barisnya.

**Akses:** menu **Form Press BS** di grup Perencanaan & Produksi, terbuka
untuk semua role (operator produksi yang mengisi, supervisor/manager yang
memantau).

**Langkah mengisi:**

1. Klik **Tambah Form Press BS**.
2. Isi **No. Mesin** (ketik bebas — pilihan muncul dari master mesin),
   **Nama Operator**, **Shift**, dan **Tanggal**.
3. Di bagian **Daftar Bal**, ketik **Berat (kg)** tiap bal; klik **Tambah
   Bal** untuk baris berikutnya, ikon tempat sampah untuk menghapus baris.
   Kolom **Keterangan** boleh dikosongkan.
4. Simpan. Daftar form menampilkan **Total Bal**, **Total Berat (kg)**, dan
   **kg/ball** tiap form.

**Mencetak:** klik **Cetak Form PDF** pada baris form. Cetakannya mirip
form kertas: kop perusahaan + kotak **FORM PRESS BS**, data TGL / NO.
MESIN / NAMA / SHIFT, tabel NO–BERAT (KG)–KETERANGAN (baris kosong
disiapkan sampai 8 baris), **TOTAL BAL** lengkap dengan terbilang
(contoh: `7 (tujuh)`), **TOTAL KG**, serta kolom tanda tangan *Dibuat
Oleh* (Operator Mesin BS) dan *Diketahui / Disetujui Oleh* (Leader /
Supervisor Produksi).

> **Catatan:** form yang sudah dihapus ikut hilang dari Laporan Press BS,
> jadi hapus hanya bila form salah ketik. Form juga ikut terhapus saat
> menjalankan `php artisan transaksi:kosongkan`.

---

## 6.7 Laporan Press BS

![Laporan Press BS](../images/press-bs-report.png)

**Untuk apa:** menghitung **total sampah** pabrik dan berapa **ball**
(hasil press) yang sudah dihasilkan — angka yang dipakai saat ball/waste
terjual.

**Langkah:** pilih **Rentang** (harian/mingguan/bulanan/tahunan) →
**Tanggal acuan** → filter **Mesin/Lini/Shift** (berlaku untuk seluruh
tabel) → baca kartu ringkas → baca **Rekap harian** → **Excel**/**PDF**
bila perlu dibawa rapat.

| Kartu | Arti |
|---|---|
| **Total sampah** | seluruh waste periode = wajib press + curah |
| **Wajib press** | waste setup + trim + BS yang harus jadi ball |
| **Sudah dipress** | jumlah ball & berat dari **Form Press BS** (kg, jumlah form, kg/ball) |
| **Belum dipress** | antrean: wajib press − yang sudah dipress |
| **Waste curah / terjual** | waste Mesin Siku + paper core (dijual bulak-balik, bukan ball) |

**Progres press** menunjukkan berapa persen waste wajib press yang sudah
jadi ball; **sudah dijual** diambil dari stok keluar barang yang namanya
mengandung *waste/BS/scrap/ball*.

Tiga tabel di bawahnya:

1. **Rekap harian** — per tanggal: jumlah form press, hasil ball,
   berat dipress, waste wajib press, waste curah, dan **antrean kumulatif**
   (waste wajib press berjalan − yang sudah dipress). Baris **TOTAL
   periode** adalah angka yang Anda butuhkan untuk laporan total sampah.
   Tanggal yang hanya punya form (tanpa laporan shift) tetap muncul.
2. **Hasil press per Form Press BS** — rincian tiap form: tanggal, shift,
   nomor mesin, nama operator, jumlah ball, berat, kg/ball, catatan, dan
   tautan **Cetak PDF** untuk membuka dokumennya.
3. **Waste masuk per mesin** — sumber bahan press: per mesin berapa waste
   yang **wajib press**, yang **siku** (curah), dan **core** (curah).

> **Aturan hitung** (sama dengan panel Waste/BS di halaman OEE): semua
> waste produksi bisa dipress ball **kecuali** waste Mesin Siku dan paper
> core yang dijual curah. Sisi **waste** diambil dari laporan produksi
> berstatus **Diposting**; sisi **ball** diambil dari Form Press BS yang
> diisi manual operator — keduanya memakai filter periode/mesin/lini/shift
> yang sama.

**Contoh membaca** (gambar di atas): total sampah 204,71 kg = wajib press
175,00 kg + curah 29,71 kg (siku 12,00 kg, core 17,71 kg); sudah dipress
164,70 kg dari 2 form (7 ball, 23,53 kg/ball), sehingga antrean 10,30 kg
dan progres press 94,1%.

---

## 6.8 Lacak Batch (Traceability)

![Lacak Batch](../images/traceability.png)

Dipakai saat ada **komplain customer**: ketik kata kunci (nomor batch, SPK,
nomor pesanan, customer, produk, leader, mesin, atau tanggal `dd/mm/yyyy`)
→ hasil menampilkan rantai **batch → SPK → pesanan → customer → material**
beserta tautan label QR. Hasil dibatasi 150 baris — persempit kata kunci
bila terlalu banyak.

---

## 6.9 Simulasi Kapasitas

![Simulasi Kapasitas](../images/capacity-simulator.png)

Menjawab *"kalau speed dinaikkan atau SDM ditambah, PO selesai kapan?"*.
Ubah **speed simulasi, efisiensi, jam/hari, SDM** per lini (angka awal dari
master) → baca **Kapasitas per Lini** (kapasitas harian, SPK aktif, sisa
qty, estimasi hari, pembatas mesin/SDM, perkiraan selesai) → tabel **SPK
Aktif & Perkiraan Selesai**. Tombol **Kembalikan ke angka master** mereset.

> Simulasi **tidak mengubah** master lini. Perkiraan selesai melewati
> Sabtu–Minggu.

---

## 6.10 Kalkulator Produksi

![Kalkulator Produksi](../images/production-calculator.png)

Satu halaman berisi tiga kalkulator (hasil berubah otomatis, tidak menyimpan
data apa pun):

1. **Packing palet** — isi qty order + dimensi → status palet, isi maksimal
   per palet, tinggi tumpukan. Honeycomb ECK dibatasi tinggi 800 mm.
2. **Mesin Siku & Slitting** — lebar slit chip/linear, kebutuhan kertas & lem,
   jam produksi, jumlah potong per roll jumbo.
3. **Optimizer lebar roll (2D & 4D)** — membandingkan seluruh lebar roll
   standar; baris **TERBAIK** = efisiensi tertinggi. Optimizer **belum
   mengecek stok roll** — cek stok dulu di menu gudang.

---

## Masalah umum di grup Produksi

| Gejala | Penyebab | Solusi |
|---|---|---|
| Item Sales Order kosong di form SPK | Belum ada SO tersimpan | Buat SO dulu dari Quotation/PO Customer |
| "SPK sudah punya laporan produksi" saat hapus | Laporan sudah dibuat | Hapus laporan produksinya lebih dulu |
| Alasan Selisih muncul wajib | Selisih neraca massa > 5% | Isi alasan, atau periksa isian bahan/hasil |
| Posting gagal, stok tidak berubah | Laporan masih draft / ada isian kurang | Baca pesan merah, lengkapi isian |
| OEE kosong / `n/a` | Tidak ada laporan Diposting / `speed_avg` kosong | Posting laporan; isi kecepatan standar di Lini Produksi |
| Downtime tidak masuk rekap part | Rincian kejadian tidak diisi | Isi **Kejadian Downtime** + pilih **Part Mesin** |
| Status SPK tidak bergerak | Laporan belum diposting | Posting laporan produksinya |
| Laporan Press BS kosong / nol | Belum ada **Form Press BS** pada periode itu, atau filter mesin menunjuk mesin lain | Pilih **Semua mesin**; isi Form Press BS untuk tanggalnya |
| Ball tidak muncul di laporan | Form belum diisi atau tanggalnya di luar **Rentang** | Isi **Form Press BS**; cocokkan Rentang & Tanggal acuan |
| Antrean press terus bertambah | Waste masuk belum dipress | Jadwalkan press ball; angkanya ada di kolom **Antrean kumulatif** |

---

## Lanjut ke bab berikutnya

- [05 — Gudang & Logistik](05-gudang-logistik.md) — surat jalan & stok
- [07 — Keuangan](07-keuangan.md) — piutang, hutang, pembayaran
- [09 — Pertanyaan Umum](09-pertanyaan-umum.md)
