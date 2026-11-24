# 01 — Product Specification

## 1. Ringkasan produk

**Nama fitur:** SAHABAT Intelligence — Analisis Kinerja Administrasi Wilayah  
**Tujuan:** menemukan kelompok kelurahan/desa yang memiliki pola proses administrasi pengajuan bantuan serupa berdasarkan data workflow yang tercatat di SAHABAT.

Modul ini adalah alat bantu analisis dan evaluasi proses administrasi. Modul **tidak** menentukan apakah seorang anak yatim/piatu/yatim-piatu berhak menerima bantuan, tidak memberi skor kelayakan anak, dan tidak melakukan keputusan verifikasi atau penyaluran bantuan.

## 2. Masalah yang ingin diselesaikan

Pemerintah Kabupaten perlu melihat pola end-to-end pengelolaan pengajuan berdasarkan wilayah asal. Data status akhir saja tidak cukup untuk menjelaskan proses; sistem membutuhkan histori perpindahan status dan waktu tindakan.

Modul akan membantu menjawab pertanyaan berikut:

- Wilayah mana yang memiliki pola pengajuan dengan frekuensi revisi relatif tinggi?
- Bagaimana perbandingan tingkat penolakan antarwilayah?
- Berapa lama rata-rata wilayah mengirim ulang pengajuan setelah permintaan revisi?
- Berapa lama rata-rata pengajuan dibuat sampai submit pertama?
- Wilayah mana yang memiliki pola proses relatif lancar, menengah, atau perlu ditinjau lebih lanjut?
- Apakah data workflow cukup lengkap untuk menghasilkan pengelompokan yang dapat ditafsirkan?

## 3. Tujuan dan non-tujuan

### 3.1 Tujuan

1. Mengelompokkan desa/kelurahan berdasarkan kemiripan empat indikator proses administrasi.
2. Menampilkan jumlah wilayah dan distribusi setiap cluster.
3. Menyajikan nilai centroid agar dasar pengelompokan dapat diperiksa.
4. Menyediakan daftar wilayah per cluster beserta nilai metriknya.
5. Menyimpan histori analisis, periode, parameter, versi algoritma, dan kualitas hasil.
6. Memisahkan analisis pengajuan selesai dari monitoring pengajuan yang masih berjalan.
7. Menandai data simulasi sehingga tidak pernah ditampilkan sebagai hasil aktual.

### 3.2 Non-tujuan

- Menentukan kelayakan penerima bantuan berdasarkan profil anak/keluarga.
- Memprediksi penerimaan bantuan atau hasil verifikasi individual.
- Mengukur kinerja personal petugas.
- Menyimpulkan kelurahan bersalah atas keterlambatan tanpa memeriksa konteks kecamatan/kabupaten.
- Menggantikan keputusan pejabat atau proses verifikasi resmi.
- Menghasilkan peta geografis akurat sebelum data geometri wilayah tersedia.

## 4. Unit analisis dan cakupan

| Elemen | Keputusan |
|---|---|
| Unit analisis | Satu desa/kelurahan (`villages.id`) |
| Kunci atribusi | Wilayah asal pengajuan yang disimpan sebagai snapshot pada `applications` |
| Cakupan workflow | Seluruh transisi dari submit pertama hingga status akhir, termasuk tindakan kelurahan, kecamatan, dan kabupaten |
| Dataset clustering utama | Pengajuan selesai: `verified` dan `rejected` |
| Dataset monitoring | Pengajuan belum selesai: `submitted`, `revision_required`, `validated` |
| Pengajuan draft | Tidak masuk clustering dan tidak masuk monitoring proses yang telah dimulai |
| Periode utama | `applications.period_year` untuk pilihan tahun/rentang tahun |
| Periode tanggal | `applications.created_at` untuk mode rentang tanggal |

Hasil harus diberi nama **“Pola proses administrasi berdasarkan wilayah asal”**. Hindari judul “kinerja kelurahan buruk” karena indikator meliputi seluruh tingkatan pemerintahan.

## 5. Pengguna dan hak akses

Peran yang ditemukan di seeder proyek:

- `super_admin`
- `admin_kabupaten`
- `admin_kecamatan`
- `admin_kelurahan`

Rekomendasi akses modul:

| Role | Akses yang direkomendasikan |
|---|---|
| `admin_kabupaten` | Menjalankan clustering, melihat ringkasan, perbandingan, detail, monitoring, dan histori sesuai wilayah kabupaten yang ditugaskan |
| `super_admin` | Akses teknis untuk pemeriksaan sistem; akses bisnis hanya melalui permission eksplisit, bukan otomatis karena role super admin |
| `admin_kecamatan` | Tidak menjalankan clustering tingkat kabupaten; dapat diberi akses laporan terbatas jika keputusan bisnis menghendaki |
| `admin_kelurahan` | Tidak dapat melihat agregat kabupaten atau menjalankan analisis; akses tetap sesuai wilayah kerjanya |

Permission yang disarankan untuk dibuat:

- `view clustering`
- `run clustering`
- `view clustering history`
- `view cluster details`
- `view workflow monitoring`
- `manage clustering settings`

Jangan hanya menyembunyikan menu. Otorisasi harus dijalankan juga pada Page, Action, query, dan service yang mengeksekusi analisis.

## 6. Fitur produk

### 6.1 Form Jalankan Analisis

Fitur:

1. Memilih mode periode: tahun, rentang tahun, atau rentang tanggal.
2. Memilih sumber data: aktual atau simulasi (simulasi hanya untuk environment/role yang diizinkan).
3. Menjalankan clustering hanya atas pengajuan selesai.
4. Menentukan pemilihan K otomatis atau manual.
5. Menentukan minimum jumlah pengajuan selesai per wilayah.
6. Memperlihatkan pratinjau kelayakan dataset sebelum proses dijalankan.
7. Memperlihatkan ringkasan parameter sebelum konfirmasi.
8. Menyimpan hasil run secara otomatis untuk audit dan reproduksibilitas.

**Perubahan dibanding gambar referensi:** pilihan “Pengajuan Berjalan” tidak boleh menjalankan K-Means dengan empat metrik yang sama. Pilihan tersebut diarahkan ke halaman Monitoring Pengajuan Berjalan. Pengajuan berjalan belum memiliki outcome dan waktu penyelesaian final.

### 6.2 Ringkasan dashboard

- Total wilayah master pada cakupan periode.
- Wilayah eligible yang berhasil dikelompokkan.
- Wilayah dikecualikan dan alasan pengecualian.
- Jumlah pengajuan selesai yang menjadi dasar metrik.
- Jumlah pengajuan berjalan (ditampilkan sebagai konteks, bukan input clustering).
- Nilai K terpilih.
- Silhouette Score dan label kualitas internal.
- Waktu analisis, sumber data, dan versi algoritma.

### 6.3 Distribusi cluster

- Grafik distribusi jumlah wilayah per cluster.
- Persentase wilayah per cluster.
- Label interpretatif yang diturunkan dari centroid.
- Jumlah anggota cluster.
- Klik cluster untuk membuka daftar wilayahnya.

### 6.4 Perbandingan indikator

Empat indikator dibandingkan antar-cluster. Hindari menaruh angka mentah dengan unit berbeda pada satu sumbu tanpa normalisasi: jumlah revisi, persentase, dan hari tidak sebanding secara visual.

Rekomendasi UI:

- Empat mini bar chart yang masing-masing mempertahankan satuan asli; atau
- Satu chart z-score yang secara eksplisit diberi label “skor terstandardisasi”, bukan nilai asli.

### 6.5 Detail cluster dan wilayah

- Tabel nilai metrik per wilayah.
- Jumlah pengajuan yang dianalisis.
- Nilai centroid cluster.
- Jarak wilayah ke centroid (opsional, untuk informasi kedekatan, bukan skor kelayakan).
- Alasan wilayah dikecualikan jika tidak eligible.
- Detail agregat workflow tanpa memaparkan data pribadi anak.

### 6.6 Insight dan rekomendasi

Insight awal sebaiknya dihasilkan melalui aturan deterministik berdasarkan centroid dan metrik, misalnya:

- “Cluster ini memiliki rata-rata revisi lebih tinggi dibanding cluster lain.”
- “Rata-rata pengiriman ulang pada cluster ini lebih lama.”
- “Tingkat penolakan cluster ini lebih tinggi pada periode terpilih.”

Insight wajib menyebut indikator dan periode. Jangan menyebut sebab-akibat yang tidak dapat dibuktikan oleh data. AI generatif tidak diperlukan untuk MVP.

### 6.7 Monitoring pengajuan berjalan

Halaman terpisah yang memperlihatkan:

- Jumlah pengajuan dengan status `submitted`, `revision_required`, `validated`.
- Umur pengajuan sejak dibuat.
- Waktu sejak tindakan workflow terakhir.
- Jumlah permintaan revisi yang sudah terjadi.
- Pengajuan yang melewati ambang waktu monitoring.

Durasi pengajuan berjalan adalah durasi observasi sementara, bukan durasi penyelesaian final. Metrik tersebut tidak dimasukkan ke clustering utama.

### 6.8 Histori analisis

- Daftar run berdasarkan periode dan waktu.
- Status `queued`, `processing`, `completed`, `failed`.
- Sumber data `actual` atau `simulation`.
- K, Silhouette Score, versi algoritma, jumlah wilayah.
- Pengguna yang menjalankan analisis.
- Aksi lihat detail; hasil lama tidak ditimpa oleh run baru.

## 7. Batasan dan indikator keberhasilan

Keberhasilan produk ditentukan oleh:

1. Metrik dihitung dari workflow history yang valid.
2. Data simulasi dan aktual terisolasi.
3. Pengguna tidak dapat menjalankan/meninjau data di luar permission dan scope yang diizinkan.
4. Hasil K-Means dapat direproduksi dari parameter dan versi data yang sama.
5. Kualitas cluster ditampilkan secara jujur, termasuk ketika hasil tidak cukup terpisah.
6. Pengajuan berjalan tidak dicampur ke clustering selesai.
7. UI dapat menjelaskan jumlah data yang dikecualikan dan penyebabnya.

## 8. Keputusan bisnis yang masih perlu disahkan

- Apakah `admin_kabupaten` yang dapat menjalankan analisis hanya unit Kesra atau semua admin kabupaten?
- Apakah penolakan di tingkat kecamatan dan kabupaten memiliki dampak bisnis yang sama untuk indikator `reject_rate`? Versi awal menghitung seluruh status akhir `rejected` tanpa membedakan level penolaknya.
- Apakah periode utama memang periode bantuan (`period_year`) dan bukan tahun pertama submit? Rekomendasi teknis saat ini menggunakan `period_year`.
- Apakah label cluster boleh memakai istilah “baik/sedang/perlu evaluasi”, atau harus menggunakan label netral seperti “Pola 1/2/3” dengan penjelasan centroid?
