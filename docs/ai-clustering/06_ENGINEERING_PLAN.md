# 06 — Engineering Plan

**Diperbarui:** 1 Desember 2026

Setiap kartu dikerjakan pada branch baru dan dikirim sebagai PR manual. Sebelum task dimulai, verifikasi target branch pada remote; branch lokal `fix-feat/k-means` tidak otomatis tersedia di GitHub. Task dependen baru dimulai setelah PR sebelumnya di-merge. Jangan memasukkan perubahan lokal di luar file scope task ke commit.

Uji Manual dipangkas menjadi MVP input manual/contoh, halaman terpisah untuk `admin_kabupaten`, tanpa query dataset aktual dan tanpa penyimpanan. Sasaran implementasi ringkas bukan jaminan waktu; jangan melewati authorization, validasi, atau test.

Status: `⬜ Belum` · `🔄 Dikerjakan` · `🟡 Perlu Review` · `✅ Selesai` · `⛔ Terblokir`

## Urutan

```text
S0  Baseline        S0-T01 ✅ → S0-T02 ✅ → S0-T03 ⬜
S1  Data & metrik   S1-T01 🟡 → S1-T02 → S1-T03 → S1-T04
S2  Simulasi & Py   S2-T01 (butuh S1-T04) · S2-T02 (butuh S1-T03)
S3  Penyimpanan     S3-T01 → S3-T02
S4  UI Filament     S4-T01 → S4-T02 → S4-T03 → S4-T04a → S4-T04b → S4-T05
S5  Verifikasi      S5-T01
OPT Opsional        OPT-01 · OPT-02 (setelah S5-T01)
```

Tiap task: jalankan `vendor/bin/pint --dirty --format agent` bila mengubah PHP, dan `php artisan test --compact` di akhir.

Status kartu tidak boleh dinaikkan menjadi ✅ hanya karena file tersedia. Gunakan 🟡 untuk perubahan yang sudah ada tetapi masih perlu review/verifikasi, dan ✅ setelah kriteria selesai dibuktikan. Perubahan lokal/untracked bukan bukti perubahan sudah di-merge.

---

### S0-T01 — Audit baseline
**Status:** ✅ Selesai. Hasil audit tercatat di `02_TECHNICAL_DESIGN.md` §1.

### S0-T02 — Laravel Boost & `.gitignore`
**Status:** ✅ Selesai. `laravel/boost` 2.10.3 terpasang, `/.venv/` sudah di `.gitignore`.

### S0-T03 — Bersihkan baseline test & style
- **Dependensi:** S0-T02
- **Langkah:**
  1. Cek apakah kegagalan juga terjadi di `HEAD` (`git worktree add ../baseline HEAD`, jalankan test di sana, lalu `git worktree remove`). Jangan pakai `git stash`.
  2. Perbaiki `ApplicationReviewPageTest::test_review_page_denies_applications_outside_the_district` dan `ChildViewTest::test_district_admin_can_view_children_in_district_but_not_outside`. Tentukan apakah yang salah test atau scope kode, lalu laporkan.
  3. Perbaiki error `WorkflowSimulationSeederTest::test_simulation_refuses_to_run_in_production` (mock `askQuestion` tanpa ekspektasi).
  4. Jalankan `vendor/bin/pint --format agent` untuk 8 file yang belum sesuai style.
- **Kriteria selesai:** `php artisan test --compact` hijau; `vendor/bin/pint --format agent` dijalankan ulang dan tidak ada file yang diubah lagi.
- **Status:** ⬜

### S1-T01 — Migrasi `origin_village_id` & `is_simulation`
- **Dependensi:** S0-T03
- **Sudah dikerjakan (belum di-commit):** `database/migrations/2026_11_24_000001_add_origin_village_and_simulation_to_applications_table.php` (kolom, index, backfill, `down()`), `tests/Feature/ApplicationOriginMigrationTest.php`, fillable + cast di `app/Models/Application.php`, `/.venv/` di `.gitignore`.
- **Sisa:** review migrasi; pastikan `php artisan migrate` dan `php artisan migrate:rollback --step=1` berhasil pada database test.
- **Kriteria selesai:** `php artisan test --compact --filter=ApplicationOriginMigrationTest` lulus; rollback berhasil.
- **Status:** 🟡

### S1-T02 — Snapshot `origin_village_id` saat `Application` dibuat
- **Dependensi:** S1-T01
- **File:** `app/Models/Application.php`, `database/factories/ApplicationFactory.php` (bila ada), `tests/Feature/ApplicationOriginSnapshotTest.php`
- **Langkah:**
  1. Tambah relasi `originVillage(): BelongsTo`.
  2. Event `creating`: isi `origin_village_id` dari alamat anak bila kosong.
  3. Event `updating`: tolak/abaikan perubahan `origin_village_id` bila status bukan `draft`.
- **Kriteria selesai:** pengajuan baru otomatis terisi; perubahan alamat anak tidak mengubah pengajuan yang sudah submit; test lulus.
- **Status:** ⬜

### S1-T03 — `config/clustering.php`
- **Dependensi:** S1-T02
- **File:** `config/clustering.php`, `.env.example`
- **Langkah:** buat config sesuai `02_TECHNICAL_DESIGN.md` §5; tambah `CLUSTERING_PYTHON_BINARY=` di `.env.example`.
- **Kriteria selesai:** `php artisan config:show clustering` menampilkan nilai yang benar.
- **Status:** ⬜

### S1-T04 — Upgrade `WorkflowMetricsService`
- **Dependensi:** S1-T03
- **File:** `app/Services/WorkflowMetricsService.php`, `tests/Feature/WorkflowMetricsServiceTest.php`
- **Langkah:**
  1. Tambah parameter `string $datasetSource = 'actual'` dan filter `applications.is_simulation`.
  2. Filter status `verified`/`rejected`.
  3. Wilayah = `COALESCE(origin_village_id, addresses.village_id)`.
  4. Kecualikan histori tidak lengkap, kembalikan jumlahnya.
  5. Tambah method `preflight(int $year, string $datasetSource, int $minApplications): array` berisi jumlah wilayah total/eligible/dikecualikan dan pengajuan valid/dikecualikan.
  6. Pertahankan kompatibilitas pemanggil lama (`RunWorkflowClustering`, widget).
- **Kriteria selesai:** skenario SIM-03 s.d. SIM-09 tertutup test; `php artisan test --compact --filter=WorkflowMetricsServiceTest` lulus.
- **Status:** ⬜

### S2-T01 — Seeder mengisi `is_simulation` & `origin_village_id`
- **Dependensi:** S1-T04
- **File:** `database/seeders/WorkflowSimulationSeeder.php`, `tests/Feature/WorkflowSimulationSeederTest.php`
- **Kriteria selesai:** SIM-01 dan SIM-02 lulus.
- **Status:** ⬜

### S2-T02 — Hardening `cluster_workflow.py` + test Python
- **Dependensi:** S1-T03
- **File:** `resources/python/cluster_workflow.py`, `resources/python/tests/test_cluster_workflow.py`
- **Langkah:** sesuai `02_TECHNICAL_DESIGN.md` §4 "Tambahan yang direncanakan".
- **Kriteria selesai:** `python -m unittest discover resources/python/tests` lulus; SIM-11, SIM-12 tertutup.
- **Status:** ⬜

### S3-T01 — Perluasan `cluster_runs` & `cluster_results`
- **Dependensi:** S1-T04, S2-T02
- **File:** migrasi baru `extend_cluster_runs_and_results_tables`, `app/Models/ClusterRun.php`, `app/Models/ClusterResult.php`
- **Langkah:** kolom sesuai `02_TECHNICAL_DESIGN.md` §6; casts; relasi `requester()`; scope `completed()`.
- **Kriteria selesai:** migrate + rollback berhasil; data run lama tetap terbaca.
- **Status:** ⬜

### S3-T02 — `PythonProcessRunner`, `ClusteringRunService`, refactor command
- **Dependensi:** S3-T01
- **File:** `app/Services/Clustering/PythonProcessRunner.php`, `app/Services/Clustering/ClusteringRunService.php`, `app/Console/Commands/RunWorkflowClustering.php`, `tests/Feature/ClusteringPipelineTest.php`
- **Langkah:** sesuai `02_TECHNICAL_DESIGN.md` §7. Command memakai service; sumber data hanya dari `--simulation`.
- **Kriteria selesai:** SIM-10 dan SIM-13 lulus; kegagalan Python menghasilkan run `failed`; `php artisan clustering:run --simulation` berhasil setelah seeder dijalankan.
- **Status:** ⬜

### S4-T01 — Permission & grup sidebar
- **Dependensi:** S3-T02
- **File:** `database/seeders/RoleAndPermissionSeeder.php`, `app/Providers/Filament/AdminPanelProvider.php`
- **Langkah:** tambah permission `view clustering`, `run clustering`, `use simulation data` sesuai role; berikan `test clustering` hanya kepada `admin_kabupaten`; daftarkan grup `SAHABAT Intelligence` di `navigationGroups()`.
- **Kriteria selesai:** seeder idempotent; `test clustering` hanya dimiliki `admin_kabupaten`; authorization test menolak role lain termasuk `super_admin`.
- **Status:** ⬜

### S4-T02 — Halaman Jalankan Analisis
- **Dependensi:** S4-T01
- **File:** `app/Filament/Pages/Clustering/RunClustering.php`, view Blade terkait
- **Spesifikasi:** `03_FILAMENT_UI_SPECIFICATION.md` §3
- **Kriteria selesai:** preflight tampil; run tersimpan; opsi simulasi tertolak tanpa permission.
- **Status:** ⬜

### S4-T03 — Dashboard K-Means Silhouette
- **Dependensi:** S4-T02
- **File:** `app/Filament/Pages/Clustering/ClusterDashboard.php`, widget di `app/Filament/Widgets/` (pakai ulang widget lama)
- **Spesifikasi:** `03_FILAMENT_UI_SPECIFICATION.md` §4
- **Kriteria selesai:** dashboard menampilkan run terpilih; empty state; `ReportPage` tetap berfungsi.
- **Status:** ⬜

### S4-T04a — Uji Manual: halaman, akses, dan form
- **Dependensi:** S4-T01
- **File:** `app/Filament/Pages/Clustering/ManualClusteringTest.php`, view Blade terkait, `tests/Feature/Filament/ClusteringPagesTest.php`
- **Spesifikasi:** `01_PRODUCT_SPECIFICATION.md` §6, `03_FILAMENT_UI_SPECIFICATION.md` §5
- **Langkah:** buat halaman/menu tersendiri di grup SAHABAT Intelligence; hanya `admin_kabupaten` yang dapat membuka/menggunakannya. Buat form angka agregat, tombol data contoh sintetis, pilihan K, dan validasi server.
- **Kriteria selesai:** role lain termasuk `super_admin` ditolak; minimal baris, rentang, nilai finite, dan batas K divalidasi; input invalid tidak memanggil Python; tidak ada tab Data Asli.
- **Status:** ⬜

### S4-T04b — Uji Manual: eksekusi dan hasil sementara
- **Dependensi:** S4-T04a, S3-T02
- **File:** `app/Filament/Pages/Clustering/ManualClusteringTest.php`, view Blade terkait, `tests/Feature/Filament/ClusteringPagesTest.php`
- **Spesifikasi:** `01_PRODUCT_SPECIFICATION.md` §6, `03_FILAMENT_UI_SPECIFICATION.md` §5, `02_TECHNICAL_DESIGN.md` §8
- **Langkah:** panggil runner bersama tanpa service persistence; tampilkan K, Silhouette, skor kandidat, centroid dan assignment; beri label **Uji coba — tidak disimpan**.
- **Kriteria selesai:** SIM-15 dan SIM-18 lulus; tidak ada query dataset aktual, tidak ada PII/log/export, dan jumlah `cluster_runs` serta `cluster_results` tidak bertambah.
- **Status:** ⬜

### S4-T05 — Riwayat Analisis
- **Dependensi:** S4-T01, S3-T01
- **File:** `app/Filament/Resources/ClusterRuns/ClusterRunResource.php`, `Pages/ListClusterRuns.php`, `Pages/ViewClusterRun.php`
- **Spesifikasi:** `03_FILAMENT_UI_SPECIFICATION.md` §6
- **Kriteria selesai:** tidak ada aksi create/edit/delete; run gagal menampilkan pesan error.
- **Status:** ⬜

### S5-T01 — Verifikasi akhir
- **Dependensi:** S4-T02, S4-T03, S4-T04b, S4-T05
- **File:** `tests/Feature/Filament/ClusteringPagesTest.php`
- **Langkah:** test akses (SIM-14); test reproduksibilitas dua run dengan input sama; jalankan seluruh test PHP dan Python serta Pint.
- **Kriteria selesai:** semua test lulus; Pint bersih.
- **Status:** ⬜

---

## Opsional

### OPT-01 — Monitoring Pengajuan Berjalan
- **File:** `app/Filament/Pages/Clustering/WorkflowMonitoring.php`
- **Isi:** daftar `submitted`/`revision_required`/`validated`, umur pengajuan, waktu sejak tindakan terakhir, jumlah revisi.
- **Status:** ⬜ (boleh dilewati)

### OPT-02 — Perbandingan Wilayah
- **File:** `app/Filament/Pages/Clustering/ClusterComparison.php`
- **Isi:** pilih 2–5 wilayah dalam satu run, tampilkan 4 indikator berdampingan.
- **Status:** ⬜ (boleh dilewati)
