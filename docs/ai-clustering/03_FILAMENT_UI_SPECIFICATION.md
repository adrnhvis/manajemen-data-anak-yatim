# 03 — Filament UI Specification

## 1. Prinsip implementasi UI

Modul harus dibuat di **Filament 5 yang sudah terpasang**. Source yang diaudit sudah memiliki `AdminPanelProvider` dengan panel ID `admin` dan URL `/admin`. Gunakan panel tersebut; jangan membuat panel baru hanya untuk AI.

Filament menyediakan custom pages untuk halaman khusus, form schema untuk input, widgets untuk kartu/grafik, dan table untuk data berhalaman. Gunakan komponen native terlebih dahulu. Blade custom widget hanya dipakai untuk bagian yang tidak dapat dibuat secara wajar dengan komponen bawaan.

Referensi resmi:

- [Overview](https://filamentphp.com/docs/5.x/introduction/overview)
- [Forms](https://filamentphp.com/docs/5.x/forms/overview)
- [Widgets](https://filamentphp.com/docs/5.x/widgets/overview)
- [Stats overview](https://filamentphp.com/docs/5.x/widgets/stats-overview)
- [Custom widgets](https://filamentphp.com/docs/5.x/widgets/custom-widgets)
- [Actions](https://filamentphp.com/docs/5.x/actions/overview)
- [Table filters](https://filamentphp.com/docs/5.x/tables/filters/overview)

## 2. Navigasi

Tambahkan navigation group: **SAHABAT Intelligence**.

| Menu | Jenis Filament | Fungsi |
|---|---|---|
| Ringkasan Analisis | Custom Page / Dashboard | Ringkasan run terakhir yang berhasil |
| Jalankan Analisis | Custom Page | Form konfigurasi dan preflight |
| Distribusi Cluster | Custom Page atau section dashboard | Distribusi cluster |
| Perbandingan Wilayah | Custom Page | Bandingkan metrik dan centroid |
| Detail Kinerja Wilayah | Read-only table page/resource | Daftar wilayah per cluster dan detail metrik |
| Monitoring Pengajuan | Custom Page | Pengajuan yang masih berjalan; bukan K-Means |
| Riwayat Analisis | Read-only Resource / custom table page | Daftar semua `cluster_runs` |

Hanya tampilkan menu yang diizinkan berdasarkan permission. Menu visibility bukan pengganti authorization.

## 3. Halaman Jalankan Analisis — berdasarkan screenshot referensi

File referensi: `references/input-analysis-form-reference.png`.

### 3.1 Header

- Breadcrumb/kembali ke Ringkasan Analisis.
- Judul: **Jalankan Analisis AI**.
- Deskripsi: “Kelompokkan pola proses administrasi pengajuan berdasarkan wilayah asal menggunakan K-Means Clustering.”
- Tampilkan periode atau sumber data aktif bila filter global tersedia.

### 3.2 Form Pengaturan Analisis

| Field | Komponen Filament yang disarankan | Aturan |
|---|---|---|
| Mode periode | `ToggleButtons` atau `Radio` | `year`, `year_range`, `date_range` |
| Tahun | `Select` | Muncul untuk mode `year`; opsi dari `applications.period_year` yang tersedia |
| Tahun awal/akhir | `Select` | Muncul untuk `year_range`; awal tidak boleh lebih besar dari akhir |
| Tanggal awal/akhir | `DatePicker` | Muncul untuk `date_range`; label menyebut tanggal pembuatan pengajuan |
| Sumber data | `ToggleButtons`/`Radio` | `actual` atau `simulation`; simulation hanya local/testing atau role dengan permission khusus |
| Mode K | `Radio` | `auto` atau `manual` |
| Nilai K manual | `Select` | Hanya tampil saat manual; nilai 2 sampai max K yang diizinkan dan lebih kecil dari jumlah wilayah eligible |
| Minimum pengajuan selesai per wilayah | `TextInput` numeric | Default awal 5; berbeda dari minimum jumlah wilayah |
| Minimum wilayah eligible | `Placeholder`/`TextInput` read-only | Default kebijakan 10; tidak diedit pada form biasa |
| Normalisasi | `Placeholder` | Selalu `StandardScaler` pada versi awal |
| Evaluasi | `Placeholder` | Selalu `Silhouette Score` pada versi awal |
| Penyimpanan histori | Informasi read-only | Selalu disimpan; tidak perlu checkbox yang dapat mematikan audit trail |

### 3.3 Perbaikan dari mockup

Mockup saat ini memperlihatkan dua kartu pilihan: “Pengajuan Selesai” dan “Pengajuan Berjalan”. Ubah perilakunya:

- Kartu **Pengajuan Selesai** dipilih sebagai dataset default untuk tombol **Jalankan Clustering**.
- Kartu **Pengajuan Berjalan** menjadi link/kartu navigasi **Buka Monitoring**, bukan opsi dataset untuk K-Means.
- Jangan mengaktifkan action clustering ketika konteks yang dipilih adalah pengajuan berjalan.

Mockup juga memiliki satu input “Minimum Wilayah Analisis = 10”. Ini harus dijelaskan sebagai **minimum jumlah wilayah eligible**; tambahkan field terpisah “Minimum pengajuan selesai per wilayah = 5”. Kedua angka itu memiliki arti berbeda.

Checkbox “Simpan hasil analisis untuk riwayat” sebaiknya dihapus. Setiap run harus dicatat agar bisa diaudit dan direproduksi.

### 3.4 Preflight sebelum menjalankan

Tombol utama awal: **Periksa Kelayakan Data**.

Hasil preflight menampilkan:

- periode dan basis periode;
- sumber data aktual/simulasi;
- total aplikasi selesai ditemukan;
- aplikasi dengan histori valid;
- aplikasi yang dikecualikan karena histori tidak lengkap;
- jumlah wilayah yang memenuhi minimum aplikasi;
- wilayah di bawah minimum aplikasi;
- wilayah tanpa aplikasi;
- apakah jumlah wilayah eligible mencapai minimum 10;
- rentang K yang valid.

Tombol **Jalankan Analisis** baru aktif setelah preflight berhasil dan semua syarat minimum terpenuhi. Untuk keamanan, server mengulang validasi saat action dijalankan; jangan percaya hasil preflight yang dikirim dari browser.

### 3.5 Ringkasan parameter

Panel kanan menampilkan nilai konfigurasi server:

- Periode: tahun/rentang tahun/rentang tanggal.
- Dataset: pengajuan selesai.
- Sumber: aktual/simulasi.
- Algoritma: K-Means.
- K: otomatis (2–5) atau nilai manual.
- Normalisasi: StandardScaler.
- Evaluasi: Silhouette Score.
- Minimum aplikasi per wilayah: 5 atau nilai yang dipilih.
- Minimum wilayah eligible: 10.
- Histori: selalu disimpan.

### 3.6 Aksi dan state

1. `idle`: form dapat diisi.
2. `preflight`: tombol disable + indikator loading.
3. `preflight_failed`: tampilkan daftar alasan gagal.
4. `ready`: tampilkan ringkasan dan tombol Jalankan Analisis.
5. `queued`: run sudah dicatat dan menunggu worker.
6. `processing`: tampilkan status proses dan waktu mulai.
7. `completed`: arahkan ke halaman hasil.
8. `failed`: tampilkan pesan aman, run ID, dan opsi lihat detail error operator.

Gunakan Filament Notification untuk pemberitahuan singkat, tetapi status proses tetap disimpan di `cluster_runs`.

## 4. Halaman Ringkasan Analisis

### 4.1 Kartu statistik

| Kartu | Nilai |
|---|---|
| Wilayah dalam cakupan | Total desa/kelurahan master pada filter |
| Wilayah dikelompokkan | Jumlah wilayah `is_clustered = true` |
| Pengajuan selesai dianalisis | Jumlah aplikasi eligible yang dipakai |
| Data dikecualikan | Jumlah aplikasi dan wilayah beserta penyebab utama |
| Jumlah cluster | K terpilih |
| Silhouette Score | Skor run terpilih dan status interpretasinya |

Gunakan `StatsOverviewWidget` untuk ringkasan sederhana; nilai kosong harus ditampilkan sebagai `—` atau state kosong, bukan `NaN`.

### 4.2 Grafik

1. **Distribusi Cluster:** donut/pie chart jumlah wilayah per cluster.
2. **Perbandingan indikator:** empat panel chart terpisah atau satu chart z-score dengan label jelas.
3. **Centroid Profile:** tabel empat nilai centroid asli untuk setiap cluster.
4. **Peta:** ditunda sampai master wilayah memiliki polygon GeoJSON/koordinat yang valid. Jangan menggambar batas wilayah palsu hanya untuk mengisi kartu dashboard.

### 4.3 Insight utama

Gunakan aturan yang transparan. Contoh:

- “Cluster A mencakup 12 wilayah dan memiliki rata-rata revisi tertinggi pada periode ini.”
- “Cluster B memiliki rata-rata waktu pengiriman ulang paling rendah.”
- “Silhouette Score 0,21: pemisahan cluster belum cukup jelas; interpretasi perlu kehati-hatian.”

Setiap insight harus dapat ditelusuri ke centroid atau agregat yang mendukungnya.

### 4.4 Detail cluster

Tabel berisi:

- cluster dan label interpretatif;
- jumlah wilayah dan persentasenya;
- centroid rata-rata revisi;
- centroid tingkat penolakan;
- centroid waktu pengiriman ulang;
- centroid waktu submit pertama;
- rekomendasi tindak lanjut berbasis aturan.

## 5. Halaman Detail Kinerja Wilayah

Tabel read-only dengan filter:

- periode/run;
- cluster;
- kecamatan;
- status eligibility;
- jumlah pengajuan;
- cari nama wilayah.

Klik baris membuka detail agregat wilayah. Jangan tampilkan nama anak, NIK, nomor KK, rekening, dokumen, atau alamat detail pada modul analitik.

## 6. Halaman Perbandingan Wilayah

Fitur:

- pilih dua atau lebih wilayah;
- bandingkan empat metrik dengan satuan asli;
- tampilkan jumlah aplikasi yang digunakan;
- tampilkan cluster dan centroid wilayah;
- filter berdasarkan run yang sama.

Jangan membandingkan dua wilayah dari run berbeda tanpa peringatan, karena scaler dan centroid dapat berbeda.

## 7. Halaman Monitoring Pengajuan Berjalan

Tampilkan hanya agregat dan informasi proses minimum:

- total per status;
- waktu sejak dibuat;
- waktu sejak tindakan workflow terakhir;
- jumlah revisi sementara;
- daftar pengajuan dengan filter kecamatan/desa sesuai permission.

Jika tabel perlu mengarah ke pengajuan, gunakan policy yang sudah ada dan sembunyikan detail sensitif dari pengguna yang tidak berwenang.

## 8. Halaman Riwayat Analisis

Gunakan tabel read-only. Kolom:

- Run ID;
- tanggal/waktu;
- periode;
- sumber data;
- pemohon;
- status;
- jumlah wilayah;
- K;
- Silhouette Score;
- versi algoritma.

Aksi: Lihat Hasil dan Lihat Detail Run. Jangan sediakan edit hasil clustering atau delete normal dari UI. Penghapusan retensi hanya melalui prosedur administratif dan audit.

## 9. Pemetaan kelas Filament yang disarankan

Nama adalah rekomendasi; periksa konvensi aktual repository saat implementasi.

```text
app/Filament/
├── Pages/Clustering/
│   ├── RunClustering.php
│   ├── ClusterDashboard.php
│   ├── ClusterComparison.php
│   └── WorkflowMonitoring.php
├── Resources/ClusterRuns/
│   ├── ClusterRunResource.php
│   ├── Pages/ListClusterRuns.php
│   └── Pages/ViewClusterRun.php
└── Widgets/Clustering/
    ├── ClusteringStatsOverview.php
    ├── ClusterDistributionChart.php
    ├── ClusterFeatureComparison.php
    ├── ClusterCentroidTable.php
    └── ClusterInsights.php
```

`ClusterRunResource` hanya untuk daftar dan melihat run; create/update/delete tidak disediakan kepada pengguna normal. Halaman `RunClustering` bertanggung jawab untuk membuat run baru melalui Action yang tervalidasi.

## 10. Visual design

- Gunakan warna utama biru sesuai referensi mockup; source saat audit memakai `Color::Amber`, sehingga perlu perubahan theme yang disengaja.
- Pertahankan kontras yang memadai, label teks tidak hanya dibedakan oleh warna.
- Gunakan komponen Filament native dan theme custom, bukan menyuntikkan seluruh layout dari HTML statis.
- Robot ilustrasi pada mockup bersifat dekoratif dan opsional; jangan jadikan bagian penting dari interaksi.
- Mobile/tablet: form satu kolom, ringkasan pindah ke bawah, tabel dapat di-scroll horizontal dalam container.
