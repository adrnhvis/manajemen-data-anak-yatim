# ENGINEERING_PLAN — SAHABAT Intelligence: Administrative Performance Clustering

**Versi:** 1.0.0  
**Tanggal:** 24 November 2026  
**Stack target:** Laravel 13 · Filament 5 · MySQL · Python · scikit-learn  
**Model eksekusi:** task atomik, satu task per sesi AI coding agent  
**Sumber rujukan:** file `01` sampai `05` dalam folder dokumentasi ini

> Dokumen ini mengambil pola eksekusi dari `ENGINEERING_PLAN.md` Volvo SOH: task atomik, dependency gate, daftar file, kriteria selesai, papan status, dan satu prompt universal. Spesifikasi produk dan teknis SAHABAT disesuaikan dari source SAHABAT yang diaudit; tidak menyalin stack Vue/Inertia dari contoh SOH.

## 0. Status dan aturan perubahan

Status task:

- `⬜ Belum Dikerjakan`
- `🔄 Sedang Dikerjakan`
- `🟡 Perlu Review`
- `✅ Selesai`
- `⛔ Terblokir`

Satu task berstatus `✅ Selesai` hanya setelah perubahan sudah di-review manusia dan di-merge ke branch utama. Status yang diubah AI lokal tanpa test/review tidak boleh dianggap selesai.

## 1. Audit dan keputusan sumber kebenaran

### 1.1 Temuan baseline yang harus diingat

- `composer.json`: Laravel `^13.17`, Filament `~5.0`, PHP `^8.3`.
- `AdminPanelProvider`: satu panel `admin`, path `/admin`, primary color saat audit `Amber`.
- `applications` berisi `period_year`, status, timestamp; belum memiliki snapshot wilayah asal dan belum ada penanda simulasi pada schema yang diaudit.
- `workflow_histories` menyimpan `application_id`, `from_status`, `to_status`, `action`, `acted_by`, `acted_at`.
- `ApplicationWorkflowService::submit()` menulis ulang `submitted_at` saat submit ulang; X4 harus dihitung dari histori submit pertama.
- `RegionSeeder` hanya menyiapkan 5 contoh wilayah Pelalawan dan 2 Kampar; tidak cukup untuk clustering Pelalawan dengan minimum 10 wilayah.
- `DummyDataSeeder` hanya membuat satu event submit awal bagi aplikasi non-draft dan tidak menghasilkan histori lengkap.
- Belum ditemukan service/command Python/clustering/table hasil clustering pada source ZIP yang diaudit.

### 1.2 Batasan

Dokumen ini tidak menyatakan source ZIP adalah branch terbaru. Task pertama wajib mengaudit ulang working tree aktual dan menyesuaikan nama/path jika sudah berubah. Jangan menghapus atau menimpa file proyek lain.

## 2. Pola branch dan PR

Gunakan satu branch per task, misalnya `feat/ai-s1-t01-origin-snapshot`. Branch dibuat dari branch utama terbaru setelah working tree bersih. Merge PR satu per satu setelah review.

Task boleh dikerjakan paralel hanya bila daftar file tidak tumpang tindih dan kontrak dependensinya sudah di-merge. File shared seperti `AdminPanelProvider.php`, `composer.json`, migration chain, dan `ENGINEERING_PLAN.md` harus dikoordinasikan.

Tidak ada jaminan merge conflict 0%; daftar file yang berbeda hanya mengurangi risikonya.

## 3. Dependency map

```text
S0 Baseline Audit
  └── S0-T02 Project AI tooling (Laravel Boost sesuai AGENTS.md)
        └── S1 Data contract & metrics
        ├── S1-T01 origin_village_id + is_simulation migration
        ├── S1-T02 snapshot assignment on application creation
        ├── S1-T03 DTO/config/query contract
        ├── S1-T04 WorkflowMetricsService
        └── S1-T05 metrics tests
              └── S2 Simulation & ML engine
                    ├── S2-T01 WorkflowSimulationSeeder
                    ├── S2-T02 simulation and data-quality tests
                    ├── S2-T03 Python runtime/process contract
                    ├── S2-T04 K-Means implementation
                    └── S2-T05 Python tests
                          └── S3 Persistence & orchestration
                                ├── S3-T01 cluster migrations/models
                                ├── S3-T02 Python process adapter
                                ├── S3-T03 queue job + Artisan command
                                └── S3-T04 end-to-end tests
                                      └── S4 Filament UI
                                            ├── S4-T01 run analysis page
                                            ├── S4-T02 result dashboard/widgets
                                            ├── S4-T03 cluster detail/comparison
                                            ├── S4-T04 run history
                                            └── S4-T05 workflow monitoring
                                                  └── S5 Security, UAT, release
                                                        ├── S5-T01 RBAC/scope hardening
                                                        ├── S5-T02 performance/reproducibility
                                                        └── S5-T03 UAT and release gate
```

## 4. TODO tasks

### S0-T01 — Baseline audit repository aktif

**Branch:** `chore/ai-s0-t01-baseline`  
**Dependensi:** —  
**Rujukan:** `README.md`, `02_TECHNICAL_DESIGN.md`, `05_IMPLEMENTATION_RULES.md`

**Yang harus dikerjakan:**
1. Baca source repository aktif; jangan mengandalkan ZIP atau ingatan sesi.
2. Verifikasi Laravel, PHP, Filament, database driver, Spatie Permission, queue driver, struktur panel, serta struktur test.
3. Pastikan `applications`, `workflow_histories`, relasi wilayah, dan `ApplicationWorkflowService` masih sama seperti baseline dokumen.
4. Periksa apakah sudah ada `origin_village_id`, `is_simulation`, atau clustering code yang dibuat setelah ZIP audit.
5. Periksa `.gitignore`; pastikan `.env`, file JSON sementara, `.venv`, dan hasil simulation tidak di-commit.
6. Buat laporan audit ringkas pada task result; ubah dokumen bila source aktual berbeda dan catat keputusan.

**File yang terlibat:** tidak ada perubahan aplikasi; bila perlu hanya `docs/ai-clustering/06_ENGINEERING_PLAN.md` dan `README.md` setelah konfirmasi.

**Kriteria selesai:**
- [ ] Versi stack tercatat dari source aktif.
- [ ] Seluruh temuan utama baseline dikonfirmasi atau dikoreksi.
- [ ] Tidak ada migration/code yang dibuat pada task audit.
- [ ] Tidak ada file rahasia dibaca ke output laporan.

**Status:** ⬜ Belum Dikerjakan

---

### S0-T02 — Setup Laravel Boost sesuai AGENTS.md

**Branch:** `chore/ai-s0-t02-laravel-boost`  
**Dependensi:** S0-T01  
**Rujukan:** `AGENTS.md` di root repository, `05_IMPLEMENTATION_RULES.md` §9

**Yang harus dikerjakan:**
1. Ikuti instruksi setup root `AGENTS.md` yang ditemukan pada source audit: pasang Laravel Boost sebagai dev dependency (`composer require laravel/boost --dev`) bila belum tersedia.
2. Jalankan `php artisan boost:install` sesuai instruksi repository.
3. Baca ulang `AGENTS.md` yang dihasilkan/diubah setelah instalasi dan ikuti panduan yang baru.
4. Jangan memasang paket lain atau mengubah dependency yang tidak diminta.
5. Jika instalasi tidak dapat dilakukan karena batas jaringan, izin, versi kompatibilitas, atau dependency conflict, STOP dan laporkan output; jangan mencari jalan pintas.

**File yang terlibat:** `composer.json`, `composer.lock`, `AGENTS.md`, file hasil generate resmi dari `boost:install` yang disebut output command.

**Kriteria selesai:**
- [ ] Laravel Boost terpasang sebagai dev dependency atau blocker instalasi dilaporkan jelas.
- [ ] `php artisan boost:install` selesai tanpa error.
- [ ] AGENTS.md hasil setup dibaca ulang.
- [ ] Test dasar dan Pint tetap lulus.

**Status:** ⬜ Belum Dikerjakan

---

### S1-T01 — Migration snapshot wilayah dan sumber data simulasi

**Branch:** `feat/ai-s1-t01-origin-snapshot`  
**Dependensi:** S0-T02  
**Rujukan:** `02_TECHNICAL_DESIGN.md` §2.1, §11; `05_IMPLEMENTATION_RULES.md` §2–3

**Yang harus dikerjakan:**
1. Tambahkan `applications.origin_village_id` foreign key ke `villages`.
2. Tambahkan `applications.is_simulation` boolean default `false` dan index yang mendukung query aktual/simulasi.
3. Buat backfill dari `children.address.village_id` untuk aplikasi existing; hitung dan laporkan yang tidak dapat dipetakan.
4. Tambahkan index komposit berdasarkan pola query yang diuji, minimal `period_year`, `origin_village_id`, `status`.
5. Gunakan migration aman untuk tabel berisi data; jangan `migrate:fresh` pada database yang tidak disposable.

**File yang terlibat:** migration baru di `database/migrations/`, kemungkinan `app/Models/Application.php` hanya jika perlu penyesuaian terkoordinasi pada task berikutnya.

**Kriteria selesai:**
- [ ] Migration up/down lulus di database test.
- [ ] Data lama ter-backfill dan jumlah gagal pemetaan dilaporkan.
- [ ] Foreign key/index tervalidasi dengan `db:table` atau schema assertions.
- [ ] Aplikasi lama memiliki `is_simulation=false`.

**Status:** ⬜ Belum Dikerjakan

---

### S1-T02 — Simpan snapshot wilayah saat aplikasi dibuat

**Branch:** `feat/ai-s1-t02-application-origin`  
**Dependensi:** S1-T01  
**Rujukan:** `02_TECHNICAL_DESIGN.md` §2.1; model `Application`, `Child`, `Address`; service/resource pembuatan aplikasi aktif

**Yang harus dikerjakan:**
1. Temukan seluruh jalur pembuatan aplikasi (`Application::create`, Filament Resource, action, factory, seeder).
2. Saat aplikasi dibuat, isi `origin_village_id` dari wilayah anak saat itu.
3. Setelah aplikasi disubmit, cegah perubahan snapshot wilayah melalui UI dan service.
4. Jangan membuat snapshot dari input browser tanpa validasi hubungan child-address-village.
5. Pastikan seluruh jalur aplikasi baru menggunakan aturan yang sama.

**File yang terlibat:** `app/Models/Application.php`, service/action/resource pembuatan aplikasi yang benar-benar ditemukan, tests terkait. Jangan menebak nama resource.

**Kriteria selesai:**
- [ ] Aplikasi baru menyimpan village ID yang sesuai.
- [ ] Perubahan alamat anak setelah submit tidak mengubah origin aplikasi lama.
- [ ] User tidak dapat memalsukan `origin_village_id` lewat request.
- [ ] Test creation dan snapshot historis lulus.

**Status:** ⬜ Belum Dikerjakan

---

### S1-T03 — Metrik DTO, konfigurasi, dan kontrak data

**Branch:** `feat/ai-s1-t03-metrics-contract`  
**Dependensi:** S1-T02  
**Rujukan:** `02_TECHNICAL_DESIGN.md` §3–8; `04_SIMULATION_AND_TESTING.md` §7

**Yang harus dikerjakan:**
1. Definisikan DTO/struktur untuk `VillageMetricRow`, `WorkflowEvent`, `MetricDataset`, `MetricExclusion`.
2. Definisikan daftar fitur persis: `avg_returns`, `reject_rate`, `avg_resubmit_days`, `avg_first_submit_days`.
3. Tambahkan konfigurasi `config/clustering.php`: min apps per village, min eligible villages, max K, random state, n_init, timeout, binary Python.
4. Pastikan rasio penolakan disimpan sebagai 0–1 dan durasi sebagai hari pecahan.
5. Definisikan kode alasan pengecualian; tidak boleh ada nilai hilang yang diam-diam diganti nol.

**File yang terlibat:** `app/Data/Clustering/` (baru), `config/clustering.php` (baru), unit tests DTO/config bila diperlukan.

**Kriteria selesai:**
- [ ] DTO memiliki tipe eksplisit dan validasi nilai.
- [ ] Empat nama fitur konsisten di PHP, JSON, dan Python.
- [ ] Konfigurasi memiliki default tervalidasi.
- [ ] Test DTO/config lulus.

**Status:** ⬜ Belum Dikerjakan

---

### S1-T04 — Implementasi WorkflowMetricsService

**Branch:** `feat/ai-s1-t04-workflow-metrics`  
**Dependensi:** S1-T03  
**Rujukan:** `02_TECHNICAL_DESIGN.md` §4–8, §12

**Yang harus dikerjakan:**
1. Ambil aplikasi periode terpilih, sumber data eksplisit, dan status terminal `verified/rejected`.
2. Kelompokkan berdasar `origin_village_id`.
3. Ambil workflow histories chronological per aplikasi.
4. Validasi initial submit, urutan transisi, pasangan revision-submit ulang, dan histori terakhir terhadap status aplikasi.
5. Hitung X1–X4 persis sesuai `02_TECHNICAL_DESIGN.md`.
6. Pisahkan aplikasi dan wilayah yang dikecualikan beserta reason code.
7. Hitung daftar wilayah eligible berdasarkan `min_applications_per_village`.
8. Kembalikan total wilayah, wilayah eligible, wilayah dikecualikan, aplikasi selesai, aplikasi invalid, dan rows fitur numerik.
9. Jangan memasukkan NIK/nama/rekening/note workflow ke payload hasil.

**File yang terlibat:** `app/Services/Clustering/WorkflowMetricsService.php` (baru), `app/Data/Clustering/` DTO, unit tests terkait.

**Kriteria selesai:**
- [ ] Rumus X1–X4 dibuktikan dengan fixture kecil yang diketahui hasilnya.
- [ ] Revisi dipasangkan dengan submit ulang berikutnya.
- [ ] Histori tidak valid dikecualikan dengan alasan eksplisit.
- [ ] Query menghindari N+1 dan memakai origin snapshot.
- [ ] Test service lulus.

**Status:** ⬜ Belum Dikerjakan

---

### S1-T05 — Unit/feature test metrik dan eligibility

**Branch:** `test/ai-s1-t05-metrics-tests`  
**Dependensi:** S1-T04  
**Rujukan:** `04_SIMULATION_AND_TESTING.md` §7–8

**Yang harus dikerjakan:**
1. Buat test untuk satu dan beberapa siklus revisi.
2. Test X2 untuk verified/rejected dengan denominator yang benar.
3. Test X4 mengambil submit pertama, bukan submit terakhir.
4. Test no revision structural zero.
5. Test revision tidak punya submit ulang pada aplikasi terminal.
6. Test missing initial submit, history final mismatch, timestamp tidak valid, missing origin village.
7. Test batas min apps per village dan min eligible villages.
8. Test sumber aktual tidak membaca `is_simulation=true` dan sumber simulasi tidak membaca `false`.

**File yang terlibat:** `tests/Unit/` dan `tests/Feature/` sesuai struktur aktif; factory hanya bila dibutuhkan.

**Kriteria selesai:**
- [ ] Semua kasus SIM-02 sampai SIM-09 dan SIM-11 tertutup.
- [ ] Seluruh test Laravel lulus.
- [ ] Pint lulus.

**Status:** ⬜ Belum Dikerjakan

---

### S2-T01 — WorkflowSimulationSeeder terkontrol

**Branch:** `feat/ai-s2-t01-simulation-seeder`  
**Dependensi:** S1-T05  
**Rujukan:** `04_SIMULATION_AND_TESTING.md` §2–6

**Yang harus dikerjakan:**
1. Buat seeder terpisah dari `DummyDataSeeder`.
2. Batasi environment `local/testing` dan database simulasi.
3. Buat 30 wilayah sintetis pada database test/simulasi dengan nama eksplisit `SIMULASI ...`; jangan menambah wilayah fiktif ke production.
4. Buat aplikasi selesai dengan tiga pola generator A/B/C, noise terukur, dan random seed tetap.
5. Buat workflow histories lengkap dan chronological sesuai transition rules.
6. Buat sejumlah aplikasi berjalan untuk monitoring, tetapi jangan masukkan ke clustering selesai.
7. Set `is_simulation=true` pada seluruh aplikasi simulasi.
8. Simpan mapping ground truth hanya untuk assertion test; jangan menjadi fitur Python.

**File yang terlibat:** `database/seeders/WorkflowSimulationSeeder.php` (baru), factory pendukung bila perlu, `DatabaseSeeder.php` hanya jika strategi pemanggilan disetujui. Jangan panggil otomatis pada production.

**Kriteria selesai:**
- [ ] Seeder menolak production.
- [ ] Seeder idempotent atau menyediakan reset yang aman untuk database disposable.
- [ ] 30 wilayah sintetis dapat menghasilkan minimal 10 wilayah eligible.
- [ ] Histori lengkap dan cocok dengan status aplikasi.
- [ ] Seluruh aplikasi simulasi bertanda true.

**Status:** ⬜ Belum Dikerjakan

---

### S2-T02 — Test simulasi dan isolasi dataset

**Branch:** `test/ai-s2-t02-simulation-tests`  
**Dependensi:** S2-T01  
**Rujukan:** `04_SIMULATION_AND_TESTING.md` §7–10

**Yang harus dikerjakan:**
1. Test distribusi pola simulasi dan variasi metrik.
2. Test actual/simulation isolation.
3. Test seeder menolak production.
4. Test seed tetap menghasilkan nilai fitur yang sama.
5. Test data uji tidak memakai identitas pribadi atau data dari database production.

**File yang terlibat:** `tests/Feature/SimulationIsolationTest.php`, `tests/Feature/WorkflowSimulationSeederTest.php` atau nama sesuai konvensi aktif.

**Kriteria selesai:**
- [ ] Test isolasi lulus.
- [ ] Test deterministik lulus.
- [ ] Seluruh test Laravel lulus.

**Status:** ⬜ Belum Dikerjakan

---

### S2-T03 — Konfigurasi runtime Python dan process contract

**Branch:** `chore/ai-s2-t03-python-runtime`  
**Dependensi:** S1-T05  
**Rujukan:** `02_TECHNICAL_DESIGN.md` §9–10, §12; `05_IMPLEMENTATION_RULES.md` §6

**Yang harus dikerjakan:**
1. Tentukan dan dokumentasikan versi Python dan scikit-learn yang akan dipin.
2. Buat `resources/python/requirements.txt`.
3. Buat konfigurasi Laravel untuk binary Python dan timeout.
4. Definisikan JSON input/output contract dengan `schema_version`.
5. Definisikan respons error terstruktur dan exit code.
6. Pastikan `.venv`, bytecode, temporary input/output di-ignore.

**File yang terlibat:** `resources/python/requirements.txt` (baru), `config/clustering.php` (bila belum tersedia), `.env.example`, `.gitignore`, dokumen technical design bila perlu.

**Kriteria selesai:**
- [ ] Lingkungan virtual lokal dapat memasang dependency dari requirements.
- [ ] PHP dapat mendeteksi binary yang tidak tersedia dan memberikan pesan jelas.
- [ ] Tidak ada secret/path developer yang di-hardcode.

**Status:** ⬜ Belum Dikerjakan

---

### S2-T04 — Implementasi Python K-Means

**Branch:** `feat/ai-s2-t04-kmeans-engine`  
**Dependensi:** S2-T03  
**Rujukan:** `02_TECHNICAL_DESIGN.md` §9–10

**Yang harus dikerjakan:**
1. Buat script yang menerima input/output path dari CLI.
2. Validasi schema, feature names, jumlah rows, finite values, ID unik.
3. Jalankan StandardScaler.
4. Jalankan KMeans dengan random state dan n_init eksplisit.
5. Auto K mencoba 2 sampai max K valid; manual K hanya menjalankan nilai yang lolos batas.
6. Hitung Silhouette Score untuk kandidat valid.
7. Tolak kandidat dengan cluster kosong/anggota di bawah minimum cluster size proyek.
8. Kembalikan assignments, centroids inverse-transformed, k_scores, scaler metadata, version metadata, inertia, dan schema version.
9. Pastikan output selalu JSON valid; error juga terstruktur.

**File yang terlibat:** `resources/python/cluster_workflow.py` (baru).

**Kriteria selesai:**
- [ ] Script berjalan dari CLI pada environment lokal.
- [ ] Invalid input ditolak dengan non-zero exit code dan JSON error.
- [ ] Auto dan manual K bekerja sesuai aturan.
- [ ] Nilai centroid tersedia dalam satuan asli.
- [ ] Hasil reproducible dengan input/versi/seed yang sama.

**Status:** ⬜ Belum Dikerjakan

---

### S2-T05 — Python unit tests

**Branch:** `test/ai-s2-t05-python-tests`  
**Dependensi:** S2-T04  
**Rujukan:** `04_SIMULATION_AND_TESTING.md` §7–8

**Yang harus dikerjakan:**
1. Test schema dan numeric validation.
2. Test scaling dan inverse transform centroid.
3. Test auto K dan manual K.
4. Test kandidat singleton/cluster invalid.
5. Test Silhouette Score tidak dihitung untuk K invalid.
6. Test reproducibility.

**File yang terlibat:** `resources/python/tests/test_cluster_workflow.py` (baru) dan konfigurasi test bila perlu.

**Kriteria selesai:**
- [ ] Semua test Python lulus.
- [ ] Tidak ada akses database dari Python.
- [ ] Coverage meliputi jalur gagal utama.

**Status:** ⬜ Belum Dikerjakan

---

### S3-T01 — Migration dan model ClusterRun/ClusterResult

**Branch:** `feat/ai-s3-t01-cluster-schema`  
**Dependensi:** S1-T05, S2-T03  
**Rujukan:** `02_TECHNICAL_DESIGN.md` §11

**Yang harus dikerjakan:**
1. Buat migration `cluster_runs` dan `cluster_results`.
2. Tambahkan ULID primary key dan foreign key sesuai skema.
3. Tambahkan json metadata, index, status fields, audit user, timestamps.
4. Buat model `ClusterRun` dan `ClusterResult` beserta casts/relasi.
5. Jangan menyimpan assignment yang tidak terkait run.

**File yang terlibat:** `database/migrations/*cluster*`, `app/Models/ClusterRun.php`, `app/Models/ClusterResult.php`.

**Kriteria selesai:**
- [ ] Migration up/down lulus di testing DB.
- [ ] Relasi model lulus smoke tests.
- [ ] JSON dan decimal casts sesuai.
- [ ] Unique/index constraints tervalidasi.

**Status:** ⬜ Belum Dikerjakan

---

### S3-T02 — PythonProcessRunner dan output validator

**Branch:** `feat/ai-s3-t02-python-runner`  
**Dependensi:** S2-T05, S3-T01  
**Rujukan:** `02_TECHNICAL_DESIGN.md` §10–12; `05_IMPLEMENTATION_RULES.md` §6

**Yang harus dikerjakan:**
1. Buat runner yang membangun file input JSON per run ULID pada storage private.
2. Eksekusi binary Python dari config dengan timeout.
3. Tangani exit code, stdout, stderr, output file hilang, dan JSON invalid.
4. Validasi schema output, assignment count, ID duplikat, cluster index, finite metrics, dan K.
5. Hapus input/output pada finally.
6. Jangan log data pribadi.

**File yang terlibat:** `app/Services/Clustering/PythonProcessRunner.php` (baru), DTO process, tests runner.

**Kriteria selesai:**
- [ ] Test happy path memakai fake process atau script fixture.
- [ ] Test timeout/non-zero/missing output/invalid JSON lulus.
- [ ] Temporary files terhapus pada jalur sukses dan gagal.
- [ ] Output mismatch tidak pernah disimpan.

**Status:** ⬜ Belum Dikerjakan

---

### S3-T03 — Orkestrasi run, queue job, dan Artisan command

**Branch:** `feat/ai-s3-t03-run-orchestration`  
**Dependensi:** S3-T02  
**Rujukan:** `02_TECHNICAL_DESIGN.md` §9–12; `05_IMPLEMENTATION_RULES.md` §7

**Yang harus dikerjakan:**
1. Buat action/service yang melakukan preflight dan membuat `ClusterRun` queued.
2. Buat queue job yang mengubah status queued -> processing -> completed/failed.
3. Jalankan WorkflowMetricsService dan PythonProcessRunner.
4. Simpan ClusterResult dalam transaksi setelah semua output tervalidasi.
5. Simpan parameter, input hash, scaler, centroids, scores, dan versi library.
6. Buat command Artisan untuk run lokal/ops (nama signature konsisten `clustering:run`).
7. Pastikan run paralel memakai file unik dan lock per run.

**File yang terlibat:** `app/Services/Clustering/ClusteringRunService.php`, `app/Jobs/RunClusteringJob.php`, `app/Console/Commands/RunWorkflowClustering.php`, tests.

**Kriteria selesai:**
- [ ] Queue lifecycle diuji.
- [ ] Gagal proses menandai run failed.
- [ ] Tidak ada assignment parsial.
- [ ] Run lama tidak tertimpa.
- [ ] Artisan command berhasil pada simulation database.

**Status:** ⬜ Belum Dikerjakan

---

### S3-T04 — Integration tests Laravel/Python pipeline

**Branch:** `test/ai-s3-t04-pipeline-tests`  
**Dependensi:** S3-T03  
**Rujukan:** `04_SIMULATION_AND_TESTING.md` §7–9

**Yang harus dikerjakan:**
1. Test seeder -> metrics -> process adapter -> persistence.
2. Test min regions insufficient menghasilkan no cluster.
3. Test data aktual tidak tercampur dengan simulasi.
4. Test output Python invalid tidak tersimpan.
5. Test run completed menyimpan assignments dan metadata.
6. Test repeat run tidak menimpa run sebelumnya.

**File yang terlibat:** `tests/Feature/ClusteringPipelineTest.php`, test helpers, dan fixtures.

**Kriteria selesai:**
- [ ] Pipeline simulation end-to-end lulus.
- [ ] Failure handling lulus.
- [ ] Seluruh test Laravel lulus.

**Status:** ⬜ Belum Dikerjakan

---

### S4-T01 — Filament RunClustering page dan preflight form

**Branch:** `feat/ai-s4-t01-run-page`  
**Dependensi:** S3-T04  
**Rujukan:** `03_FILAMENT_UI_SPECIFICATION.md` §2–3; `01_PRODUCT_SPECIFICATION.md` §6.1

**Yang harus dikerjakan:**
1. Buat Custom Filament Page di navigation group SAHABAT Intelligence.
2. Buat form period mode (year/year range/date range) dengan validasi kondisional.
3. Tambahkan sumber actual/simulation; batasi simulation pada environment/permission.
4. Tambahkan K auto/manual.
5. Tambahkan `min_applications_per_village` default 5.
6. Tampilkan `min_eligible_villages` default 10 sebagai syarat sistem, tidak disamakan dengan min apps.
7. Tambahkan action Preflight yang menampilkan jumlah aplikasi valid, invalid, wilayah eligible, excluded, dan rentang K.
8. Jalankan validasi ulang di server pada action Jalankan Analisis.
9. Simpan run otomatis; jangan sediakan opsi untuk melewati audit history.
10. Pengajuan berjalan diarahkan ke Monitoring, bukan K-Means.

**File yang terlibat:** `app/Filament/Pages/Clustering/RunClustering.php`, view Blade custom hanya bila dibutuhkan, tests Filament.

**Kriteria selesai:**
- [ ] Semua kombinasi periode tervalidasi.
- [ ] Preflight menampilkan angka dari service, bukan input browser.
- [ ] Run button disabled bila data tidak cukup.
- [ ] Pilihan simulation ditolak di production.
- [ ] Filament feature tests lulus.

**Status:** ⬜ Belum Dikerjakan

---

### S4-T02 — Status run dan notifikasi proses

**Branch:** `feat/ai-s4-t02-run-status`  
**Dependensi:** S4-T01  
**Rujukan:** `03_FILAMENT_UI_SPECIFICATION.md` §3.6

**Yang harus dikerjakan:**
1. Tampilkan queued/processing/completed/failed.
2. Tampilkan waktu dibuat, mulai, dan selesai.
3. Sediakan polling status yang wajar dan dapat dihentikan setelah terminal state.
4. Tampilkan pesan gagal yang aman dan tautan ke detail run untuk pengguna berwenang.
5. Gunakan Filament Notifications untuk event selesai/gagal tanpa menjadikan notification satu-satunya sumber status.

**File yang terlibat:** Page/Widget run status dan tests terkait.

**Kriteria selesai:**
- [ ] Status mengikuti database/queue.
- [ ] UI berhenti polling ketika completed/failed.
- [ ] Error internal tidak membocorkan absolute path atau environment secret.

**Status:** ⬜ Belum Dikerjakan

---

### S4-T03 — Dashboard hasil dan widgets

**Branch:** `feat/ai-s4-t03-cluster-dashboard`  
**Dependensi:** S4-T02  
**Rujukan:** `03_FILAMENT_UI_SPECIFICATION.md` §4

**Yang harus dikerjakan:**
1. Buat ringkasan statistik run.
2. Buat distribution chart.
3. Buat empat perbandingan indikator dengan unit yang benar.
4. Buat tabel centroid asli.
5. Buat insights deterministik dan jelaskan indikator pemicunya.
6. Tampilkan warning jika score rendah/tidak bermakna.
7. Tambahkan empty state bila belum ada run completed.

**File yang terlibat:** `app/Filament/Pages/Clustering/ClusterDashboard.php`, widgets di `app/Filament/Widgets/Clustering/`, tests.

**Kriteria selesai:**
- [ ] Hasil berasal dari ClusterRun yang dipilih.
- [ ] Nilai kosong tidak berubah menjadi 0/NaN tanpa aturan.
- [ ] Centroid ditampilkan dengan satuan asli.
- [ ] Insight dapat ditelusuri ke metrik.
- [ ] Tidak ada peta palsu.

**Status:** ⬜ Belum Dikerjakan

---

### S4-T04 — Detail cluster dan perbandingan wilayah

**Branch:** `feat/ai-s4-t04-cluster-details`  
**Dependensi:** S4-T03  
**Rujukan:** `03_FILAMENT_UI_SPECIFICATION.md` §5–6

**Yang harus dikerjakan:**
1. Buat table wilayah dengan filter run, cluster, kecamatan, eligibility, dan search.
2. Buat detail agregat wilayah.
3. Buat perbandingan dua atau lebih wilayah dari run yang sama.
4. Tampilkan jumlah aplikasi dan empat indikator.
5. Sembunyikan identitas anak dan data pribadi.

**File yang terlibat:** `app/Filament/Pages/Clustering/ClusterComparison.php`, widgets/tables, tests.

**Kriteria selesai:**
- [ ] Semua filter bekerja.
- [ ] Data dibatasi oleh scope dan permission.
- [ ] Perbandingan antar-run menampilkan warning atau dibatasi.
- [ ] Tidak ada PII dalam output.

**Status:** ⬜ Belum Dikerjakan

---

### S4-T05 — Histori run read-only

**Branch:** `feat/ai-s4-t05-run-history`  
**Dependensi:** S3-T03, S4-T02  
**Rujukan:** `03_FILAMENT_UI_SPECIFICATION.md` §8–9

**Yang harus dikerjakan:**
1. Buat resource/table read-only untuk ClusterRun.
2. Tambahkan filter periode, sumber data, status, pemohon, dan quality.
3. Tampilkan parameter, versi, K, silhouette, jumlah wilayah, dan waktu proses.
4. Detail run memperlihatkan centroid, K scores, dan ringkasan pengecualian.
5. Tidak ada edit/delete hasil untuk user normal.

**File yang terlibat:** `app/Filament/Resources/ClusterRuns/` (atau struktur resource aktual), tests.

**Kriteria selesai:**
- [ ] Daftar dan detail run lulus.
- [ ] Role tidak berwenang tidak dapat melihat.
- [ ] Histori tidak dapat diedit melalui UI.

**Status:** ⬜ Belum Dikerjakan

---

### S4-T06 — Monitoring pengajuan berjalan

**Branch:** `feat/ai-s4-t06-workflow-monitoring`  
**Dependensi:** S1-T04, S3-T03, S5-T01  
**Rujukan:** `01_PRODUCT_SPECIFICATION.md` §6.7; `03_FILAMENT_UI_SPECIFICATION.md` §7

**Yang harus dikerjakan:**
1. Buat ringkasan submitted/revision_required/validated.
2. Hitung umur pengajuan dan waktu sejak tindakan relevan terakhir.
3. Pisahkan nilai monitoring dari metrik clustering selesai.
4. Tambahkan filter periode dan scope wilayah.
5. Tampilkan data minimal untuk role yang berwenang.

**File yang terlibat:** `app/Filament/Pages/Clustering/WorkflowMonitoring.php`, service monitoring, tests.

**Kriteria selesai:**
- [ ] Data hanya status berjalan.
- [ ] Tidak ada data berjalan dikirim ke Python.
- [ ] Query scope dan permission lulus.

**Status:** ⬜ Belum Dikerjakan

---

### S5-T01 — RBAC, scope wilayah, dan audit security

**Branch:** `fix/ai-s5-t01-clustering-security`  
**Dependensi:** S4-T01, S4-T04, S4-T05  
**Rujukan:** `01_PRODUCT_SPECIFICATION.md` §5; `05_IMPLEMENTATION_RULES.md` §5

**Yang harus dikerjakan:**
1. Tambahkan permission clustering yang disepakati.
2. Pastikan `admin_kabupaten` memiliki akses sesuai unit/regency scope.
3. Pastikan kecamatan/kelurahan tidak dapat menjalankan atau membaca agregat kabupaten.
4. Review `User::isInOrganizationScope()` terutama perilaku user tanpa `organization_unit_id`.
5. Tambahkan test untuk role yang boleh dan tidak boleh.
6. Uji Livewire action dengan ID run yang dimanipulasi.
7. Audit log mencatat siapa yang menjalankan run dan parameter penting.

**File yang terlibat:** `database/seeders/RoleAndPermissionSeeder.php`, policies, Filament pages/resources, `User` scope bila perlu, tests.

**Kriteria selesai:**
- [ ] Positive/negative RBAC tests lulus.
- [ ] User tanpa organization scope tidak otomatis memperoleh akses global kecuali `super_admin` yang ditetapkan secara eksplisit.
- [ ] Manipulasi ID tidak menimbulkan data leak.
- [ ] Semua action sensitif mengulang authorization server-side.

**Status:** ⬜ Belum Dikerjakan

---

### S5-T02 — Performance dan reproducibility verification

**Branch:** `test/ai-s5-t02-clustering-performance`  
**Dependensi:** S5-T01  
**Rujukan:** `02_TECHNICAL_DESIGN.md` §9–12; `04_SIMULATION_AND_TESTING.md` §7–10

**Yang harus dikerjakan:**
1. Benchmark metrics aggregation dengan ukuran dataset bertahap.
2. Pastikan Python runtime timeout dan memory behavior terukur.
3. Test reproducibility dengan seed/versi/input hash sama.
4. Periksa query plan dan index.
5. Uji dua run paralel.
6. Catat hasil aktual benchmark; jangan mengarang angka performa.

**File yang terlibat:** tests performance, benchmark support, dokumen hasil pengujian.

**Kriteria selesai:**
- [ ] Benchmark dijalankan dan hasil dicatat.
- [ ] Tidak ada collision file sementara.
- [ ] Reproducibility test lulus.
- [ ] Tidak ada query full scan yang tidak dapat diterima pada dataset target tanpa alasan.

**Status:** ⬜ Belum Dikerjakan

---

### S5-T03 — UAT dan release gate

**Branch:** `test/ai-s5-t03-clustering-uat`  
**Dependensi:** semua task S0–S5 sebelumnya  
**Rujukan:** `01_PRODUCT_SPECIFICATION.md`, `02_TECHNICAL_DESIGN.md`, `03_FILAMENT_UI_SPECIFICATION.md`, `04_SIMULATION_AND_TESTING.md`, `05_IMPLEMENTATION_RULES.md`

**Yang harus dikerjakan:**
1. Jalankan seluruh test Laravel dan Python.
2. Jalankan Pint dan pemeriksaan static analysis yang tersedia.
3. Uji UAT dengan database simulasi, lalu UAT aktual hanya dengan data yang disetujui pemilik proses.
4. Verifikasi hasil dashboard tidak menyebut data simulasi sebagai aktual.
5. Verifikasi scope RBAC dan tidak ada PII pada output.
6. Verifikasi status gagal, score rendah, data kurang, dan empty state.
7. Tulis `docs/ai-clustering/UAT-REPORT.md`.
8. Stop sebelum production deployment; minta persetujuan pemilik sistem.

**File yang terlibat:** `docs/ai-clustering/UAT-REPORT.md` dan perbaikan task terpisah bila ditemukan bug.

**Kriteria selesai:**
- [ ] Seluruh automated tests lulus.
- [ ] Seluruh manual cases dilaporkan LULUS/GAGAL/PERLU CEK MANUAL.
- [ ] Hasil aktual disetujui pemilik proses.
- [ ] Tidak ada deployment otomatis dari task ini.

**Status:** ⬜ Belum Dikerjakan

---

## 5. Checklist quality gate global

### 5.1 Laravel

- [ ] `php artisan test` lulus.
- [ ] `vendor/bin/pint --test` lulus.
- [ ] Migration up/down lulus pada testing DB.
- [ ] Filament pages/actions/features lulus.
- [ ] Tidak ada N+1 kritis.

### 5.2 Python

- [ ] Semua pytest lulus.
- [ ] Input/output contract tervalidasi.
- [ ] Random state dan n_init eksplisit.
- [ ] Output reproducible untuk versi/parameter/input sama.

### 5.3 Data and security

- [ ] Actual/simulation terisolasi.
- [ ] Workflow invalid dikecualikan dengan reason.
- [ ] Tidak ada PII ke Python/log/chart.
- [ ] RBAC dan scope wilayah lulus.
- [ ] Snapshot wilayah historis teruji.

### 5.4 Product

- [ ] Preflight dapat menjelaskan kelayakan data.
- [ ] Pengajuan berjalan terpisah dari clustering.
- [ ] Chart menjaga unit metrik.
- [ ] Map tidak tampil sebelum geometri valid.
- [ ] Histori run tidak ditimpa.
- [ ] Kualitas cluster ditampilkan apa adanya.

## 6. Template laporan task

Setiap AI agent wajib memberikan laporan berikut:

| Kriteria | Status | Bukti/output |
|---|---|---|
| Kriteria 1 | LULUS/GAGAL/PERLU CEK MANUAL | Ringkasan perintah/output |
| Kriteria 2 | LULUS/GAGAL/PERLU CEK MANUAL | Ringkasan perintah/output |

Tambahkan:

- File yang dibuat/diubah/dihapus.
- Test yang dijalankan.
- Hasil test sebenarnya.
- Risiko atau keterbatasan yang ditemukan.
- Konfirmasi tidak mengubah file di luar allowlist.
- Status commit/branch/PR (jangan lakukan push/merge tanpa izin).

## 7. Changelog

| Versi | Tanggal | Perubahan |
|---|---|---|
| 1.0.0 | 24 November 2026 | Draft awal rencana Engineering Plan SAHABAT Intelligence berdasarkan audit ZIP dan keputusan produk dalam percakapan. |
