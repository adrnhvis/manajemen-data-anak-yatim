# 02 — Technical Design

## 1. Status implementasi

Kode repository adalah sumber kebenaran. Kondisi source yang ditemukan:

| Area | Kondisi aktual | Rencana / pekerjaan tersisa |
|---|---|---|
| Panel | Filament panel `admin`; belum ada grup navigasi clustering | Tambah grup SAHABAT Intelligence |
| Analisis UI | Widget clustering berada di `ReportPage`; command `clustering:run` tersedia | Buat halaman analisis, dashboard, dan riwayat |
| Pemilihan sumber CLI | Command dapat menandai run simulasi melalui opsi atau `WorkflowSimulationSeeder::exists()`; metrik command belum memilih sumber eksplisit | Gunakan sumber `actual`/`simulation` eksplisit dan filter `is_simulation` |
| Metrik | `WorkflowMetricsService::villageMetrics(?int $year)` menghitung metrik dari histori; belum memfilter status terminal atau menjalankan preflight | Tambah filter, scope, jumlah excluded, dan preflight bersama test |
| Atribusi wilayah | Schema aplikasi belum memiliki snapshot `origin_village_id` atau flag `is_simulation` | Tambah migrasi, backfill, model snapshot, dan test |
| Simulasi | Seeder menolak production, tetapi belum mengisi flag sumber dan snapshot wilayah | Isi `is_simulation`/`origin_village_id`; verifikasi isolasi dan test |
| Config | `config/clustering.php` dan `CLUSTERING_*` belum tersedia | Tambah config dan uji pemakaiannya di jalur eksekusi |
| Eksekusi | Command langsung mengatur Process, file input/output, dan menyimpan run | Ekstrak runner/service, pakai ULID, config timeout, transaksi, cleanup `finally` menyeluruh |
| Python | Skrip menjalankan pipeline K-Means; belum ada hardening dan test Python yang direncanakan S2-T02 | Validasi finite input, metadata, scaler, jarak centroid, label K=5/6, dan unittest |
| Halaman Uji Manual | Belum ada | Halaman terpisah, role `admin_kabupaten` saja, input manual/contoh, tanpa persistence |

Jangan menyebut komponen berstatus rencana sebagai implementasi aktual hanya karena tercantum di dokumen atau file lokal belum terverifikasi.

## 2. Data dan metrik

Satu baris input analisis = satu desa/kelurahan yang memenuhi minimum jumlah pengajuan.

| Fitur | Definisi |
|---|---|
| `avg_returns` | Jumlah event `request_revision` dibagi jumlah pengajuan selesai valid |
| `reject_rate` | Jumlah pengajuan selesai berstatus `rejected` dibagi jumlah pengajuan selesai valid |
| `avg_resubmit_days` | Rata-rata hari dari `request_revision` ke `submit` berikutnya; `null` bila tidak ada revisi |
| `avg_first_submit_days` | Rata-rata hari dari `applications.created_at` ke event `submit` pertama |

Aturan:

- Hanya `ApplicationStatus::VERIFIED` dan `ApplicationStatus::REJECTED` yang digunakan.
- Wilayah: `COALESCE(applications.origin_village_id, addresses.village_id)`.
- Sumber aktual memakai `applications.is_simulation = false`; simulasi memakai `true`.
- Histori tanpa submit atau revisi yang belum memiliki submit berikutnya dikecualikan dan dihitung.
- Durasi berasal dari `workflow_histories.acted_at`, bukan `applications.submitted_at`.
- Python menerima agregat fitur dan identifier baris saja; tidak boleh menerima PII, catatan, dokumen, nama anak, nomor KK, atau NIK.

## 3. Analisis tersimpan: urutan proses

```mermaid
flowchart TD
    A["Admin membuka Analisis Clustering"] --> B["Mengisi konfigurasi form"]
    B --> C["Validasi form dan preflight dataset"]
    C --> D{"Dataset layak?"}
    D -->|Tidak| E["Tampilkan alasan dan langkah perbaikan"]
    D -->|Ya| F["Finalisasi metrik wilayah eligible"]
    F --> G["Imputasi, log1p, StandardScaler"]
    G --> H["Menentukan K optimal atau memakai K manual"]
    H --> I["Menjalankan K-Means"]
    I --> J["Evaluasi Silhouette Score"]
    J --> K["Simpan run dan hasil secara atomik"]
    K --> L["Dashboard hasil clustering"]
    L --> M["Visualisasi dan laporan"]
```

Preflight dapat menghitung agregat yang sama untuk memastikan jumlah wilayah dan aplikasi memadai. Tidak boleh menjalankan Python atau membuat run jika preflight gagal. Otorisasi, sumber dataset, dan parameter harus diperiksa kembali di server saat aksi dijalankan.

## 4. Pipeline Python

Pipeline yang ada pada `resources/python/cluster_workflow.py`:

1. Imputasi median untuk nilai kosong.
2. `log1p` pada `avg_resubmit_days` dan `avg_first_submit_days`.
3. `StandardScaler`.
4. `KMeans(n_init=20, random_state=42)`.
5. Mode otomatis mengevaluasi K=2..6 (dibatasi n−1) memakai Silhouette; seri memilih K terkecil. Kandidat cluster kecil dikeluarkan jika masih ada kandidat layak.
6. Minimal 10 wilayah dan minimal 3 pola fitur berbeda.
7. Label cluster diurutkan menurut rerata fitur terstandarisasi dari beban terendah ke tertinggi.

Output saat ini meliputi `k`, `silhouette`, `quality`, `inertia`, `n_clustered`, `feature_names`, `k_scores`, `centroids`, dan `assignments`. Label khusus tersedia untuk K=2..4; K=5/6 memakai label generik.

Hardening S2-T02 yang direncanakan:

- Tolak nilai `NaN`/`Infinity` dan input tidak valid dengan JSON error pada stderr serta exit code bukan nol.
- Tambah `schema_version`, versi Python/scikit-learn, dan parameter scaler (`mean`, `scale`).
- Tambah `distance_to_centroid` pada setiap assignment.
- Tambah label nama untuk K=5 dan K=6.
- Tambah test `unittest` untuk validasi, reproduksibilitas, pilihan K, dan output.

## 5. Target konfigurasi

`config/clustering.php` belum tersedia pada target branch. Task S1-T03 merencanakan konfigurasi berikut:

```php
return [
    'python_binary' => env('CLUSTERING_PYTHON_BINARY', PHP_OS_FAMILY === 'Windows' ? 'python' : 'python3'),
    'timeout_seconds' => 120,
    'min_applications_per_village' => 5,
    'min_eligible_villages' => 10,
    'k_min' => 2,
    'k_max' => 6,
];
```

`random_state` dan `n_init` tetap di Python agar hanya ada satu sumber konfigurasi. Jangan membaca `.env` atau menampilkan secret.

## 6. Model penyimpanan saat ini dan target

Model yang tersedia saat ini menyimpan `period_year`, `is_simulation`, `k`, `silhouette`, `quality`, `inertia`, `n_clustered`, jumlah pengecualian, minimum aplikasi, `feature_names`, `centroids`, dan `k_scores`. `ClusterResult` menyimpan assignment, wilayah, indikator agregat, dan status terklaster.

Perluasan skema harus berupa migrasi non-destruktif, menjaga run lama tetap terbaca. Kolom target yang belum ada dan disetujui di rencana sebelumnya:

| Kolom | Tujuan |
|---|---|
| `dataset_source` | Sumber `actual`/`simulation` yang eksplisit |
| `status` | Status run `completed`/`failed` |
| `k_mode` | Mode `auto`/`manual` |
| `n_applications`, `n_applications_excluded` | Ringkasan jumlah aplikasi |
| `python_version`, `sklearn_version` | Metadata reproduksibilitas |
| `error_message` | Pesan aman untuk run gagal, tanpa path server |
| `requested_by` | Pemohon, nullable dan `nullOnDelete` |
| `distance_to_centroid` | Jarak hasil untuk setiap cluster result |

Sebelum migrasi dibuat, cocokkan lagi daftar ini dengan schema aktif supaya tidak menduplikasi kolom yang telah ditambahkan.

## 7. Service dan file sementara

- `PythonProcessRunner`: menerima baris agregat dan opsi K; serialisasi JSON, proses Python, parsing output, serta cleanup.
- `ClusteringRunService`: validasi/preflight, menjalankan runner, dan menyimpan run serta hasil dalam transaksi. Kegagalan tersimpan dengan pesan yang aman.
- Command mendelegasikan alur ke service. Sumber simulasi tidak ditentukan dengan `WorkflowSimulationSeeder::exists()`.
- Simpan file sementara pada `storage/app/private/clustering` dengan nama unik ULID.
- Tulis input, jalankan proses, baca output, dan validasi hasil dalam satu `try`; hapus input/output dalam `finally`, termasuk pada kegagalan proses atau JSON.
- Gunakan binary dan timeout dari config. Tidak menulis JSON/PII ke log.

## 8. Uji Manual MVP

Uji Manual hanya menerima fitur agregat numerik dari form dan contoh sintetis. Tidak ada tab Data Asli atau query metrik pengajuan.

Alur:

1. Pastikan role `admin_kabupaten` dan permission `test clustering` di server.
2. Validasi minimal 10 baris, nilai finite, `reject_rate` 0..1, angka lain non-negatif, serta batas K.
3. Buat identifier baris di server; jangan menerima identifier pribadi atau teks bebas sebagai data fitur.
4. Panggil `PythonProcessRunner` yang sama dengan jalur analisis tanpa memanggil service persistence.
5. Tampilkan hasil sementara, lalu lupakan state setelah sesi/halaman berakhir.

Test wajib membuktikan role lain ditolak termasuk `super_admin`, input invalid tidak memanggil Python, dan jumlah `cluster_runs` tidak berubah.
