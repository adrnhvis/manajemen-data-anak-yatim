# 01 — Product Specification

## 1. Ringkasan

**Nama fitur:** SAHABAT Intelligence — analisis pola proses administrasi pengajuan berdasarkan wilayah asal dengan K-Means dan Silhouette Score.

Fitur mengelompokkan desa/kelurahan berdasarkan ringkasan workflow pengajuan. Hasilnya adalah alat bantu evaluasi proses, bukan penilaian kelayakan anak, kinerja individu, atau pengganti keputusan verifikasi.

Kode saat ini menampilkan widget clustering di `ReportPage` dan menyediakan command `clustering:run`. Halaman clustering khusus dan Uji Manual terpisah masih merupakan target engineering plan, bukan fitur yang boleh dianggap sudah tersedia.

## 2. Tujuan dan non-tujuan

### Tujuan

1. Mengelompokkan wilayah menggunakan `avg_returns`, `reject_rate`, `avg_resubmit_days`, dan `avg_first_submit_days`.
2. Menyediakan alur analisis tersimpan dengan preflight, dashboard, dan riwayat.
3. Menyediakan halaman Uji Manual tersendiri agar `admin_kabupaten` dapat mencoba algoritma menggunakan angka agregat sintetis/manual.
4. Memisahkan sumber aktual dan simulasi secara eksplisit untuk analisis tersimpan.
5. Memastikan hasil bisa ditafsirkan dengan Silhouette Score dan batasan yang jelas.

### Non-tujuan

- Menentukan penerima bantuan atau menilai anak/keluarga.
- Mengukur kinerja personal petugas atau menyimpulkan suatu wilayah "buruk".
- Memasukkan nama anak, NIK, nomor KK, alamat rinci, dokumen, catatan, atau atribut pribadi lain ke clustering.
- Membaca dataset aktual dari halaman Uji Manual MVP.
- Menyimpan atau mengekspor hasil Uji Manual.
- Peta geografis, Monitoring Pengajuan Berjalan, dan Perbandingan Wilayah pada MVP.

## 3. Unit analisis dan dataset analisis tersimpan

| Elemen | Ketentuan |
|---|---|
| Unit analisis | Satu desa/kelurahan (`villages.id`) |
| Wilayah pengajuan | `applications.origin_village_id`; fallback ke `addresses.village_id` untuk data lama |
| Status masuk metrik | `verified` dan `rejected` |
| Status dikecualikan | `draft`, `submitted`, `revision_required`, `validated` |
| Periode | `applications.period_year` |
| Sumber | `actual` atau `simulation`, dipilih eksplisit |

Wilayah yang belum mencapai minimum pengajuan tidak masuk K-Means dan harus terlihat sebagai data yang dikecualikan. Histori yang tidak lengkap juga dikecualikan dan dihitung.

## 4. Pengguna dan hak akses

| Role | Analisis tersimpan, dashboard, riwayat | Uji Manual |
|---|---|---|
| `super_admin` | Diizinkan sesuai permission | **Ditolak** |
| `admin_kabupaten` | Diizinkan dan data dibatasi pada kabupaten unit organisasinya | Diizinkan |
| `admin_kecamatan` | Ditolak | Ditolak |
| `admin_kelurahan` | Ditolak | Ditolak |

Role manual harus dipastikan di server dengan role tepat `admin_kabupaten` dan permission `test clustering`. Jangan mengandalkan item navigasi yang disembunyikan sebagai kontrol akses. `test clustering` tidak diberikan kepada `super_admin`.

Permission untuk halaman lain menggunakan format repo `verb resource`:

- `view clustering` — dashboard dan riwayat.
- `run clustering` — menjalankan dan menyimpan analisis.
- `test clustering` — Uji Manual, hanya `admin_kabupaten`.
- `use simulation data` — memilih sumber simulasi pada analisis tersimpan.

Scope analisis kabupaten mengikuti `users.organization_unit_id` → `OrganizationUnit`; jangan mengasumsikan kolom `users.regency_id`.

## 5. Alur analisis tersimpan

Gunakan alur berikut untuk Jalankan Analisis:

1. Admin membuka Analisis Clustering dan mengisi tahun, sumber, mode K, serta minimum pengajuan.
2. Server melakukan validasi form dan preflight dataset.
3. Jika tidak layak, tampilkan jumlah yang tersedia, alasan spesifik, dan tindakan perbaikan; jangan menjalankan Python atau menyimpan run.
4. Jika layak, hitung metrik wilayah, normalisasi fitur, pilih K bila mode otomatis, jalankan K-Means, dan evaluasi Silhouette.
5. Simpan run dan hasil secara atomik.
6. Arahkan ke dashboard run baru untuk visualisasi dan laporan.

Simulasi hanya tersedia di environment yang diizinkan dan ditolak di server tanpa permission yang tepat.

## 6. Halaman Uji Manual MVP

Uji Manual adalah halaman tersendiri, bukan tab di halaman analisis. Menu berada di grup **SAHABAT Intelligence** dan hanya muncul bagi `admin_kabupaten` yang berhak.

- Form menerima minimal 10 baris angka agregat: `avg_returns`, `reject_rate`, `avg_resubmit_days`, `avg_first_submit_days`.
- `reject_rate` berada pada rentang 0–1; nilai lain tidak negatif; nilai durasi boleh kosong jika memang tidak tersedia.
- ID baris dibuat oleh aplikasi (misalnya `Wilayah 1`); tidak menerima identitas orang atau kolom bebas untuk data pribadi.
- Sediakan **Isi Data Contoh** dengan nilai sintetis yang tidak berasal dari database.
- Dukung mode K otomatis dan K manual 2–6 agar hasil dapat dibandingkan dengan pipeline yang ada.
- Tampilkan K, Silhouette + label kualitas, skor kandidat K, centroid, dan assignment.
- Hasil hanya berada pada state halaman selama sesi; tidak membuat `cluster_runs`/`cluster_results`, tidak membaca data aktual, dan tidak mengekspor.
- Validasi input di server sebelum proses Python. Input tidak valid harus menampilkan kesalahan yang dapat ditindaklanjuti dan tidak menjalankan Python.

## 7. Analisis, dashboard, dan riwayat

### Jalankan Analisis

- Pilih tahun, sumber data, mode K, dan minimum pengajuan.
- Preflight menampilkan total wilayah, eligible, dikecualikan, tanpa pengajuan, pengajuan valid, dan pengajuan dikecualikan.
- Tombol mulai hanya aktif ketika preflight lolos; server mengulang validasi saat aksi dijalankan.

### Dashboard K-Means Silhouette

- Pilih run selesai terbaru sebagai default.
- Tampilkan peringatan yang jelas untuk data simulasi.
- Tampilkan K, Silhouette, kualitas, wilayah terklaster/dikecualikan, dan jumlah pengajuan.
- Tampilkan distribusi, scatter plot, centroid satuan asli, anggota cluster, dan peringatan bila Silhouette < 0,25.
- `ReportPage` dan widget clustering yang sudah ada tetap berfungsi.

### Riwayat Analisis

Daftar bersifat read-only; tampilkan waktu, tahun, sumber, mode K, K, Silhouette, kualitas, jumlah wilayah, status, dan pemohon. Tidak ada aksi create/edit/delete pada resource riwayat.

## 8. Kriteria keberhasilan

1. Alur analisis tersimpan memeriksa kelayakan sebelum Python dan penyimpanan.
2. Hanya pengajuan terminal dan sumber data yang dipilih yang masuk metrik.
3. Tidak ada PII anak/keluarga dalam input Python, log, atau UI analitik.
4. Uji Manual berada pada halaman terpisah; hanya `admin_kabupaten` dapat mengaksesnya.
5. Uji Manual menggunakan input manual/sintetis saja dan tidak menambah run.
6. Silhouette < 0,25 diberi peringatan; hasil tidak dipakai sebagai keputusan kelayakan bantuan.
