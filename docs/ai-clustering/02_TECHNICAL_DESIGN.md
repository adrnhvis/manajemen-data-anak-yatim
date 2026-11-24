# 02 — Technical Design

## 1. Kondisi teknis source saat audit

Berdasarkan ZIP yang diperiksa:

| Area | Temuan |
|---|---|
| PHP | `^8.3` |
| Laravel | `^13.17` |
| Filament | `~5.0` |
| Permission | `spatie/laravel-permission` dan trait `HasRoles` pada `User` |
| Panel | Satu panel `admin`, path `/admin`, `AdminPanelProvider` |
| Aplikasi | MySQL ditargetkan; project ZIP mengandung `database.sqlite` juga |
| Workflow | `ApplicationWorkflowService` menulis `workflow_histories` ketika transisi dilakukan |
| Metrik/AI | Belum ditemukan implementasi clustering pada ZIP yang diaudit |

Jangan memasang ulang Filament atau membuat panel kedua. Gunakan panel yang sudah ada kecuali ada keputusan arsitektur baru.

## 2. Sumber data dan relasi

Relasi yang tersedia saat audit:

```text
applications
  ├── child_id ──> children
  │                 └── address_id ──> addresses
  │                                      └── village_id ──> villages
  │                                                           └── district_id ──> districts
  └── id <── workflow_histories.application_id
```

Kolom yang relevan:

| Tabel | Kolom | Pemakaian |
|---|---|---|
| `applications` | `id`, `child_id`, `period_year`, `status`, `created_by`, `created_at`, `submitted_at`, `validated_at`, `verified_at` | Identitas, periode, status akhir, waktu dibuat |
| `workflow_histories` | `application_id`, `from_status`, `to_status`, `action`, `acted_by`, `acted_at` | Urutan transisi dan waktu tindakan |
| `children` | `id`, `address_id` | Relasi ke alamat anak |
| `addresses` | `id`, `village_id` | Relasi ke desa/kelurahan saat ini |
| `villages` | `id`, `district_id`, `name`, `code` | Unit analisis wilayah |
| `districts` | `id`, `regency_id`, `name`, `code` | Scope kabupaten dan label kecamatan |
| `users` | `organization_unit_id` | Scope akses pengguna |
| `organization_units` | `type`, `regency_id`, `district_id`, `village_id` | Hierarki organisasi |

### 2.1 Isu atribusi wilayah historis

Saat ini aplikasi memperoleh wilayah melalui `applications -> child -> address -> village`. Jika alamat anak diubah setelah aplikasi dibuat, histori aplikasi lama dapat berpindah atribusi ke desa baru. Ini merusak analisis historis.

**Rekomendasi wajib sebelum clustering produksi:** tambahkan snapshot `applications.origin_village_id` (foreign key ke `villages`) yang diisi saat pengajuan dibuat dan tidak dapat diedit setelah submit. Untuk data lama, lakukan backfill dari `children.address.village_id` dengan laporan jumlah record yang tidak bisa dipetakan. Tambahkan index gabungan yang sesuai pola query, minimal pada `(period_year, origin_village_id, status)` dan/atau index `origin_village_id`.

Jika snapshot ini ditolak, dokumen UAT wajib menyatakan bahwa atribusi wilayah historis menggunakan alamat anak saat ini dan berpotensi tidak akurat.

## 3. Status dan pembagian dataset

Enum saat audit:

- `draft`
- `submitted`
- `revision_required`
- `validated`
- `verified`
- `rejected`

| Kelompok | Status | Perlakuan |
|---|---|---|
| Draft | `draft` | Tidak dianalisis |
| Berjalan | `submitted`, `revision_required`, `validated` | Monitoring terpisah |
| Selesai | `verified`, `rejected` | Kandidat clustering utama |

Jangan menganggap semua record berstatus akhir otomatis memiliki workflow history lengkap. Validasi chain histori sebelum menghitung fitur.

## 4. Definisi empat fitur K-Means

Satu baris input K-Means merepresentasikan satu desa/kelurahan. Nilai fitur adalah agregat dari aplikasi selesai yang lolos validasi histori di wilayah tersebut.

### 4.1 X1 — Rata-rata jumlah revisi per pengajuan (`avg_returns`)

Definisi satu revisi adalah satu transisi dengan `to_status = revision_required` (atau `action = request_revision` bila action tersebut dijamin konsisten oleh service).

\[
X_1 = \frac{\sum_{i=1}^{n} R_i}{n}
\]

- `R_i`: jumlah transisi permintaan revisi untuk aplikasi ke-i.
- `n`: jumlah aplikasi selesai eligible pada wilayah tersebut.
- Aplikasi tanpa revisi bernilai 0 untuk X1.

### 4.2 X2 — Tingkat penolakan (`reject_rate`)

\[
X_2 = \frac{N_{rejected}}{N_{verified} + N_{rejected}}
\]

Simpan sebagai rasio 0–1 ke Python. Format persen hanya pada UI. Pembilang dan penyebut menggunakan aplikasi selesai eligible, bukan seluruh aplikasi termasuk draft/berjalan.

### 4.3 X3 — Rata-rata waktu pengiriman ulang (`avg_resubmit_days`)

Untuk setiap event permintaan revisi, pasangkan dengan event `submit` pertama yang terjadi setelah revisi tersebut.

\[
X_3 = \frac{\sum_{j=1}^{m}(T_{submit\_ulang,j} - T_{revisi,j})}{m}
\]

- Durasi disimpan sebagai hari pecahan: detik selisih dibagi 86.400.
- `m`: jumlah siklus revisi yang memiliki pasangan submit ulang valid.
- Jika sebuah aplikasi tidak pernah direvisi, kontribusinya untuk rata-rata per siklus adalah tidak ada; pada agregat wilayah dengan total revisi nol, set X3 = 0 sebagai **structural zero** dan catat `revision_cycles_count = 0`.
- Jika ada revisi tetapi ada siklus yang tidak memiliki submit ulang pada aplikasi yang sudah terminal, tandai workflow tidak lengkap dan keluarkan aplikasi tersebut dari metrik utama; jangan mengubahnya diam-diam menjadi 0.

### 4.4 X4 — Rata-rata waktu submit pertama (`avg_first_submit_days`)

Ambil event submit pertama per aplikasi, yaitu event dengan `action = submit`, `from_status = draft`, dan `to_status = submitted` (validasi urutan histori tetap wajib).

\[
X_4 = \frac{\sum_{i=1}^{n}(T_{first\_submit,i} - T_{created,i})}{n}
\]

Durasi disimpan sebagai hari pecahan. Aplikasi terminal tanpa event submit pertama valid ditandai histori tidak lengkap.

## 5. Perhatian terhadap timestamp

`ApplicationWorkflowService::submit()` saat ini menetapkan `submitted_at = now()` untuk setiap aksi submit. Karena submit juga dapat dilakukan setelah revisi, kolom ini dapat tertimpa dan tidak dapat dijadikan sumber tunggal waktu submit pertama.

**Sumber kebenaran metrik harus `workflow_histories.acted_at`**, dengan pencarian event pertama/berikutnya berdasarkan urutan waktu. Jangan memakai `submitted_at` untuk menghitung X4 tanpa memperbaiki semantik kolom tersebut.

## 6. Validasi workflow dan kelengkapan data

Satu aplikasi selesai hanya masuk kumpulan metrik utama bila memenuhi aturan minimal:

1. Status aplikasi saat ini terminal (`verified` atau `rejected`).
2. Memiliki event submit pertama yang valid.
3. Rangkaian histori berurutan dan tidak memiliki timestamp mustahil (misalnya submit ulang sebelum revisi).
4. Status akhir histori konsisten dengan `applications.status`.
5. Setiap revisi memiliki submit ulang berikutnya sebelum aplikasi mencapai status terminal.
6. Memiliki `origin_village_id` yang valid.

Aplikasi yang gagal validasi dicatat sebagai `excluded_applications` dengan kode alasan, bukan dibuang tanpa jejak.

Kode alasan contoh:

- `missing_initial_submit`
- `missing_revision_resubmit`
- `history_final_status_mismatch`
- `invalid_event_order`
- `missing_origin_village`
- `soft_deleted_or_missing_relation`

Untuk mencegah bias, satu aplikasi yang tidak lengkap tidak boleh diperlakukan sebagai aplikasi tanpa revisi. Laporan run harus menyertakan jumlah aplikasi yang diecualikan dan alasan.

## 7. Aturan eligibility wilayah

Pisahkan dua parameter yang pada gambar referensi sempat tercampur:

| Parameter | Definisi | Nilai awal yang disarankan |
|---|---|---:|
| `min_applications_per_village` | Jumlah minimum aplikasi selesai eligible agar sebuah wilayah masuk dataset | 5 |
| `min_eligible_villages` | Jumlah minimum wilayah yang harus tersedia sebelum clustering dijalankan | 10 |

`min_eligible_villages` adalah kebijakan kualitas dataset, bukan syarat matematis universal K-Means. Tampilkan sebagai aturan sistem atau pengaturan lanjutan terbatas, bukan label “minimum pengajuan”.

Wilayah dengan aplikasi di bawah threshold disimpan sebagai wilayah tidak eligible dengan alasan `below_min_applications`. Wilayah tanpa aplikasi juga dicatat terpisah.

**Kondisi gagal:** jika jumlah wilayah eligible kurang dari `min_eligible_villages`, run tidak boleh membuat hasil cluster. Tampilkan pesan yang menyebut jumlah aktual dan minimum yang dibutuhkan.

## 8. Periode analisis

### 8.1 Tahun tunggal dan rentang tahun

Gunakan `applications.period_year`.

- Tahun tunggal: `period_year = selected_year`.
- Rentang tahun: `period_year BETWEEN start_year AND end_year`.

### 8.2 Rentang tanggal

Gunakan `applications.created_at` dengan batas awal dan akhir inklusif sesuai timezone aplikasi. Label UI harus tegas: **Rentang tanggal pembuatan pengajuan**.

Jangan menggabungkan `period_year` dan `created_at` secara diam-diam. `ClusterRun` harus menyimpan `period_mode`, `period_year_from`, `period_year_to`, `date_from`, `date_to`, dan `timezone`/basis periode yang dipakai.

## 9. Pipeline Machine Learning

```mermaid
flowchart TD
    A[Filament Run Analysis Page] --> B[Validasi form dan permission]
    B --> C[Preflight Dataset]
    C -->|Tidak memenuhi syarat| D[Tampilkan alasan dan hentikan]
    C -->|Memenuhi syarat| E[Buat ClusterRun: queued]
    E --> F[Queue Job]
    F --> G[WorkflowMetricsService]
    G --> H[Validasi histori, agregasi fitur]
    H --> I[StandardScaler]
    I --> J[KMeans untuk kandidat K]
    J --> K[Silhouette Score]
    K --> L[Validasi ukuran cluster dan kualitas]
    L --> M[Interpretasi centroid]
    M --> N[Simpan ClusterResult dan metadata]
    N --> O[ClusterRun: completed]
```

### 9.1 Standardisasi

Gunakan `StandardScaler` karena empat fitur memiliki unit dan skala berbeda. Fit scaler pada dataset satu run, lalu transform seluruh baris sebelum K-Means. Simpan `mean_` dan `scale_` (atau metadata scaler setara) untuk audit.

### 9.2 KMeans

- Algoritma: `KMeans` dari scikit-learn.
- `random_state` harus tetap dan tercatat.
- `n_init` harus ditetapkan eksplisit (disarankan 20 untuk hasil konsisten lintas default versi).
- Kandidat K otomatis: 2 sampai `min(max_k, n_samples - 1)`, default `max_k = 5`.
- Kandidat dengan cluster kosong atau ukuran anggota di bawah batas minimal proyek tidak dipilih.
- Hitung Silhouette Score pada fitur yang telah distandardisasi.
- Pilih skor tertinggi hanya dari kandidat yang lolos validasi.
- Jika tidak ada kandidat valid, tandai run gagal/quality insufficient dan jangan menyimpan assignment seolah valid.

Manual K hanya tersedia untuk pengguna dengan permission yang sesuai. K harus memenuhi `2 <= K < jumlah wilayah eligible` dan tidak boleh melebihi `max_k` konfigurasi.

### 9.3 Interpretasi cluster

Nomor cluster dari K-Means tidak memiliki makna urutan yang stabil antar-run. `Cluster 0` pada run berikutnya belum tentu kelompok yang sama.

Karena keempat indikator adalah indikator friksi proses (semakin rendah umumnya semakin baik), sistem dapat menghitung **relative friction profile** dari centroid yang telah dikembalikan ke satuan aslinya untuk mengurutkan cluster secara deterministik. Indeks ini hanya untuk memberi label deskriptif, bukan dimasukkan sebagai fitur K-Means atau menjadi penilaian resmi.

Label yang direkomendasikan:

- `Proses relatif lancar`
- `Proses menengah`
- `Perlu perhatian lebih lanjut`

Untuk K selain 3, label harus tetap generik atau diturunkan secara hati-hati. Jangan memaksakan label “baik/sedang/buruk” untuk lima cluster. Sertakan empat nilai centroid agar interpretasi dapat diverifikasi.

### 9.4 Silhouette Score

Silhouette Score adalah diagnostik separasi cluster, bukan akurasi prediksi dan bukan persentase kebenaran AI. Simpan angka presisi penuh, tampilkan 2–3 angka desimal.

Ambang `0.25` sebagai “tidak bermakna” hanya boleh dipakai sebagai **heuristik internal awal** yang dapat dikalibrasi dengan data UAT; jangan menyebutnya standar universal. Bila skor rendah, tampilkan peringatan dan hindari rekomendasi kategoris.

## 10. Integrasi Laravel dan Python

Laravel bertanggung jawab untuk:

- autentikasi, permission, validasi periode, scope wilayah;
- membentuk dataset JSON;
- menjalankan proses Python melalui `Illuminate\Support\Facades\Process`;
- membatasi timeout dan ukuran input/output;
- membaca output JSON terstruktur;
- menyimpan run dan hasil dalam transaksi;
- mencatat stdout/stderr yang aman tanpa menyimpan data pribadi.

Python bertanggung jawab untuk:

- memvalidasi struktur input dan tipe numerik;
- menolak nilai `NaN`, `Infinity`, kolom hilang, atau data kosong;
- standardisasi;
- memilih K atau menggunakan K manual;
- clustering dan silhouette evaluation;
- mengembalikan assignment, centroid, skor kandidat, scaler metadata, dan versi library.

Python tidak boleh mengakses database secara langsung. Semua input berasal dari Laravel.

Lokasi file awal yang disarankan:

```text
resources/python/
├── cluster_workflow.py
├── requirements.txt
└── tests/
    └── test_cluster_workflow.py
```

Konfigurasi binary Python melalui `.env`/config, misalnya `CLUSTERING_PYTHON_BINARY`; jangan hardcode lokasi Windows developer pada production.

## 11. Skema penyimpanan yang disarankan

### 11.1 `cluster_runs`

Satu record untuk satu eksekusi analisis.

| Kolom | Tipe saran | Keterangan |
|---|---|---|
| `id` | ULID | Primary key |
| `period_mode` | string | `year`, `year_range`, `date_range` |
| `period_year_from`, `period_year_to` | smallint nullable | Rentang periode bantuan |
| `date_from`, `date_to` | date nullable | Rentang tanggal pembuatan |
| `dataset_source` | string | `actual` atau `simulation` |
| `status` | string | `queued`, `processing`, `completed`, `failed` |
| `algorithm` | string | `kmeans` |
| `algorithm_version` | string | Versi kode algoritma |
| `python_version`, `sklearn_version` | string nullable | Reproduksibilitas |
| `k_selection_mode` | string | `auto` atau `manual` |
| `k` | unsigned tinyint nullable | K terpilih |
| `silhouette_score` | decimal nullable | Kualitas separasi |
| `quality` | string nullable | Kategori heuristik internal |
| `min_applications_per_village` | unsigned integer | Threshold aplikasi |
| `min_eligible_villages` | unsigned integer | Threshold jumlah wilayah |
| `n_villages_total` | unsigned integer | Wilayah dalam cakupan |
| `n_villages_clustered` | unsigned integer | Wilayah masuk clustering |
| `n_villages_excluded` | unsigned integer | Wilayah tidak eligible |
| `n_applications_completed` | unsigned integer | Aplikasi selesai yang dipakai |
| `n_applications_excluded` | unsigned integer | Aplikasi karena histori tidak valid |
| `feature_names` | JSON | Empat fitur |
| `parameters` | JSON | Semua parameter yang memengaruhi run |
| `centroids` | JSON | Centroid dalam skala standar dan/atau nilai asli |
| `k_scores` | JSON | Score per kandidat K |
| `scaler_metadata` | JSON | Mean/scale StandardScaler |
| `input_hash` | string nullable | Fingerprint dataset setelah normalisasi serialization |
| `requested_by` | foreign ULID nullable | User peminta |
| `started_at`, `completed_at` | timestamps nullable | Jejak eksekusi |
| `error_message` | text nullable | Pesan aman untuk operator |
| timestamps | | |

### 11.2 `cluster_results`

Satu record per wilayah per run.

| Kolom | Tipe saran | Keterangan |
|---|---|---|
| `id` | ULID | Primary key |
| `cluster_run_id` | foreign ULID | Run induk |
| `village_id` | foreign ULID non-null | Wilayah master; semua baris result mewakili satu wilayah yang valid, termasuk wilayah yang dikecualikan. Gunakan `restrictOnDelete` agar histori tidak kehilangan relasi. |
| `village_name_snapshot` | string | Nama wilayah pada saat run |
| `district_name_snapshot` | string | Nama kecamatan pada saat run |
| `is_clustered` | boolean | Apakah ikut K-Means |
| `cluster_index` | unsigned tinyint nullable | Nomor cluster internal |
| `cluster_label` | string nullable | Label interpretasi |
| `excluded_reason` | string nullable | Alasan tidak dikelompokkan |
| `applications_count` | unsigned integer | Jumlah aplikasi selesai eligible |
| `avg_returns` | decimal nullable | X1 |
| `reject_rate` | decimal nullable | X2 dalam rasio 0–1 |
| `avg_resubmit_days` | decimal nullable | X3 |
| `avg_first_submit_days` | decimal nullable | X4 |
| `distance_to_centroid` | decimal nullable | Opsional |
| timestamps | | |

Unique index: `(cluster_run_id, village_id)` untuk wilayah master. Tambahkan index untuk `(cluster_run_id, cluster_index)`.

### 11.3 Konsistensi run

- Buat `ClusterRun` dengan status `queued` sebelum dispatch job.
- Ubah ke `processing` saat worker mulai.
- Tulis hasil hanya setelah Python output tervalidasi.
- Simpan result dan final status dalam transaksi.
- Kegagalan harus menyimpan status `failed` dan error aman.
- Run lama tidak di-update oleh run baru.
- Simpan parameter, versi, input hash, dan scaler metadata agar run dapat diaudit.

## 12. Kinerja dan reliability

- Gunakan query agregasi yang meminimalkan N+1.
- Gunakan `chunkById`/cursor atau query agregasi yang sesuai volume.
- Jangan mengirim seluruh riwayat teks/note workflow ke Python; kirim hanya empat fitur numerik dan ID wilayah.
- Tetapkan timeout proses Python, batas memori jika memungkinkan, dan validasi exit code.
- Jangan menaruh file input/output JSON pada disk publik; gunakan storage private/temporary dan hapus di blok `finally`.
- Gunakan queue untuk proses yang lebih lama dari request web.
- Pastikan job idempotent atau memiliki unique lock berdasarkan run ID.
- Log `run_id`, durasi, jumlah baris, status, dan error; jangan log NIK/nama anak.
