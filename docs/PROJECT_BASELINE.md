# PROJECT BASELINE

Hasil audit sekali yang divalidasi dari kode, `composer show --direct`, dan `docs/ai-clustering/`. Agent membaca file ini di setiap task, lalu hanya membuka source yang berkaitan. Audit ulang hanya bila ada perubahan arsitektur atau konflik dengan baseline ini.

Dibuat: 2026-12-01 · Branch saat audit: `docs/clustering-manual-mvp`

## 1. Stack dan versi (terpasang)

| Komponen | Versi |
|---|---|
| PHP | 8.3.18 (requirement `^8.3`) |
| Laravel framework | 13.33.0 |
| Filament | 5.9.0 (panel `admin`) |
| spatie/laravel-permission | 8.3.0 |
| PHPUnit | 12.5.36 |
| Laravel Pint | 1.32.1 |
| Laravel Boost | 2.10.1 |
| Node | v22.20.0; Vite 8, Tailwind 4 (devDependencies) |
| Python | numpy, scikit-learn (untuk clustering) |

Jangan menambah dependensi tanpa persetujuan.

## 2. Struktur direktori penting

- `app/Models/` — Application, Child, Person, Household, Address, Document, DocumentVersion, WorkflowHistory, OrganizationUnit, Province/Regency/District/Village, ClusterRun, ClusterResult, AuditLog, BankAccount, ChildRelationship, User.
- `app/Services/` — `WorkflowMetricsService`, `ApplicationWorkflowService`, `ApplicationProgressService`, `DashboardService`, `DocumentService`, `DocumentChecklistService`. Subfolder `Clustering\*` ditargetkan oleh rencana, belum ada.
- `app/Policies/` — satu policy per model utama (ApplicationPolicy, ChildPolicy, DocumentPolicy, dst.).
- `app/Enums/` — ApplicationStatus, ReviewLevel, Gender, LivingWith, PersonStatus, RelationshipType, OrganizationUnitType, BankAccountHolderType.
- `app/Filament/Resources/` dan `app/Filament/Pages|Widgets/`.
- `app/Console/Commands/RunWorkflowClustering.php` — command `clustering:run`.
- `config/clustering.php` — konfigurasi clustering (status: ada di working tree, belum di-commit).
- `resources/python/cluster_workflow.py` — skrip K-Means.
- `routes/web.php` — hanya redirect `/` → `/admin` dan route download dokumen `documents.download`.
- `database/migrations/` — skema sejak `2026_09_22` (ULID untuk users dan permission model ids).
- `database/seeders/` — `RoleAndPermissionSeeder`, `UserSeeder`, `DummyDataSeeder`, `DummyDataForRolesSeeder`, `WorkflowSimulationSeeder`.
- `tests/Feature/` dan `tests/Unit/` — suite `Unit` dan `Feature` di `phpunit.xml`.
- `docs/ai-clustering/` — spesifikasi fitur SAHABAT Intelligence (01–07). Kode adalah sumber kebenaran; dokumen status bisa tertinggal.

## 3. Arsitektur dan pola coding

- Logika bisnis di service, bukan di Page/Widget/Blade. Page/Widget hanya memanggil service.
- Alur workflow pengajuan memakai `ApplicationStatus` dan `workflow_histories` (`acted_at`) untuk histori.
- Scope wilayah: `users.organization_unit_id` → `OrganizationUnit`. Tidak ada `users.regency_id`.
- Konvensi PHP (dari `CLAUDE.md`): kurung kurawal untuk semua struktur kontrol; constructor property promotion; return type dan type hint eksplisit; PHPDoc dengan array shape; komentar inline hanya untuk logika kompleks.
- Nama variabel dan method deskriptif.
- Buat file baru dengan `php artisan make:* --no-interaction`; ikuti file saudara (sibling).
- Route bernama dan `route()` untuk URL.
- Model baru wajib punya factory dan seeder. Test memakai factory yang ada beserta state-nya.
- Jangan membuat folder dasar baru tanpa persetujuan.

## 4. Keamanan dan RBAC

Role (Spatie): `super_admin`, `admin_kabupaten`, `admin_kecamatan`, `admin_kelurahan`.

Aturan:

- Otorisasi dicek di server: `canAccess()` pada Page/Resource, policy, action, dan query. Menyembunyikan navigasi saja tidak cukup.
- Permission memakai format `verb resource` dan di-seed secara idempotent.
- Action yang menerima ID record wajib mengambil ulang record dan memeriksa akses.
- Dokumen diunduh lewat route `documents.download` dengan middleware `web`, `auth`, dan `DocumentService::download`.
- Clustering (rencana, `docs/ai-clustering/05`):
  - Hanya status `VERIFIED` dan `REJECTED` yang dipakai.
  - Wilayah: `COALESCE(applications.origin_village_id, addresses.village_id)`.
  - Data simulasi hanya di `local`/`testing`; sumber run eksplisit lewat `applications.is_simulation`.
  - Jangan kirim atau log NIK, nama anak, nomor KK, nomor rekening, dokumen, atau catatan ke Python, log, atau UI analitik.
  - Uji Manual hanya untuk role `admin_kabupaten` (super_admin ditolak), tanpa query data aktual dan tanpa penyimpanan run.
- Jangan membaca `.env` atau menampilkan secret.

## 5. Konvensi database

- Primary key user dan permission model: ULID.
- Migrasi bersifat non-destruktif; jangan `migrate:fresh` pada database yang berisi data.
- Snapshot wilayah: kolom `applications.origin_village_id` (migrasi `2026_11_24_000001`) dengan backfill.
- Tabel clustering: `cluster_runs` dan `cluster_results` (+ `is_simulation` di `cluster_runs`).
- Kolom yang direncanakan dan belum ada: `dataset_source`, `status`, `k_mode`, `n_applications`, `n_applications_excluded`, `python_version`, `sklearn_version`, `error_message`, `requested_by`, `distance_to_centroid`. Cocokkan dengan schema aktif sebelum membuat migrasi.

## 6. Perintah

```bash
# Format PHP (wajib setelah ubah file PHP)
vendor/bin/pint --dirty --format agent

# Test: sempit dulu, lalu lebih luas
php artisan test --compact --filter=NamaTest
php artisan test --compact tests/Feature/NamaTest.php

# Route dan konfigurasi
php artisan route:list --name=...
php artisan config:show clustering

# Frontend
npm run build      # bila tampilan tidak muncul / error Vite manifest

# Python clustering (bila diubah)
python -m unittest discover resources/python/tests
```

Catatan: `composer run test` menjalankan `config:clear` lalu `artisan test`.

## 6a. Hasil perintah yang sudah dijalankan (snapshot, jangan dijalankan ulang)

Diambil sekali pada 2026-12-01. Agent cukup membaca bagian ini, tidak perlu menjalankan ulang kecuali kode terkait berubah.

**Route (`php artisan route:list --except-vendor`), 10 route:**

| Method | URI | Nama | Komponen |
|---|---|---|---|
| ANY | `/` | home | redirect ke `/admin` |
| GET | `admin` | filament.admin.pages.dashboard | `Pages\Dashboard` |
| GET | `admin/applications` | filament.admin.resources.applications.index | `ApplicationResource` |
| GET | `admin/applications/{record}` | filament.admin.resources.applications.view | `ApplicationResource` |
| GET | `admin/children` | filament.admin.resources.children.index | `ChildResource` |
| GET | `admin/children/create` | filament.admin.resources.children.create | `ChildResource` |
| GET | `admin/children/{record}` | filament.admin.resources.children.view | `ChildResource` |
| GET | `admin/children/{record}/edit` | filament.admin.resources.children.edit | `ChildResource` |
| GET | `admin/report-page` | filament.admin.pages.report-page | `Pages\ReportPage` |
| GET | `documents/download/{version}` | documents.download | `routes/web.php` |

Belum ada route halaman clustering, Uji Manual, atau dashboard analisis.

**Config `clustering` (`php artisan config:show clustering`):**
`python_binary=python`, `timeout_seconds=120`, `min_applications_per_village=5`, `min_eligible_villages=10`, `k_min=2`, `k_max=6`.

**Enum `ApplicationStatus` (nilai string):** `draft`, `submitted`, `revision_required`, `validated`, `verified`, `rejected`. Metode: `label()`, `color()`, `chartColor()`, `bucket()`. Clustering hanya memakai `verified` dan `rejected`.

**Enum lain:** `ReviewLevel` = `village`, `district`, `regency`.

**Permission yang di-seed (`RoleAndPermissionSeeder`), format `verb resource`:**
- Anak: `view|create|update|delete|submit children`
- Pengajuan: `view|create|update|submit|review|validate|verify|reject applications`, `request revision`
- Dokumen: `view|upload|update|delete documents`
- Laporan: `view reports`, `export reports`
- Admin: `manage users`, `manage roles`, `manage permissions`, `manage organization`, `manage master data`, `view audit logs`

**Tidak ada permission clustering** (`test clustering`, `view clustering`) dan tidak ada role/permission untuk grup SAHABAT Intelligence. Ini sesuai dengan status "belum ada" di `docs/ai-clustering`.

**Matriks role (ringkas, dari seeder):**
- `super_admin`: manage (users, roles, permissions, organization, master data, audit logs), view children, view applications, view documents, view reports. Tidak punya `verify applications`.
- `admin_kabupaten`: view children, view applications, verify applications, reject applications, request revision, view documents, view reports, export reports.
- `admin_kecamatan`: view children, view applications, review, validate, reject, request revision, view documents, view reports.
- `admin_kelurahan`: CRUD dan submit children, view/create/update/submit applications, view/upload/update/delete documents, view reports.

**Filament (panel `admin`):**
- Resources: `ApplicationResource` (dengan `ApplicationReviewActions`), `ChildResource`.
- Pages: `Dashboard`, `ReportPage`.
- Widgets: `ReportStatusStats`, `ClusterResultsTable`, `ClusterScatterChart`, `ClusterSizeChart`, `ClusterSummaryStats`.
- Dashboard dan widget dikelompokkan di `app/Filament/Widgets/Dashboard/`.

**Python:**
- `resources/python/cluster_workflow.py` (ada), `resources/python/requirements.txt` (ada).
- **`resources/python/tests/` belum ada.** Perintah `python -m unittest discover resources/python/tests` akan gagal sampai S2-T02 dikerjakan.

**Git ignore yang relevan:**
- **`/docs/*.md` diabaikan git.** Artinya `docs/PROJECT_BASELINE.md` tidak akan ter-commit kecuali ditambahkan paksa (`git add -f`) atau aturan `.gitignore` diubah. Keputusan ini perlu persetujuan Anda, sebab mengubah `.gitignore` berarti mengubah konfigurasi proyek.
- `.env`, `/vendor`, `/node_modules`, `/.venv/`, `/public/build`, dan file cache test sudah diabaikan.

**Yang belum diverifikasi (tidak dicek di snapshot ini):**
- Daftar perintah `clustering:run` lewat `php artisan list clustering` tidak menampilkan output yang bisa dibaca. Keberadaan command diambil dari `docs/ai-clustering/README.md` dan `RunWorkflowClustering.php`.
- Hasil test suite belum dijalankan.

## 7. Lokasi source penting untuk clustering

- Command: `app/Console/Commands/RunWorkflowClustering.php`
- Metrik: `app/Services/WorkflowMetricsService.php`
- Model: `app/Models/ClusterRun.php`, `app/Models/ClusterResult.php`, `app/Models/Application.php`
- Widget: `app/Filament/Widgets/ClusterResultsTable.php`
- Seeder simulasi: `database/seeders/WorkflowSimulationSeeder.php`
- Skrip Python: `resources/python/cluster_workflow.py`
- Config: `config/clustering.php`
- Test terkait: `tests/Feature/WorkflowMetricsServiceTest.php`, `WorkflowSimulationSeederTest.php`, `ApplicationOriginMigrationTest.php`, `ApplicationOriginSnapshotTest.php`

Status (per dokumen dan kode yang diperiksa):
- Sudah ada: command, metrik, model, migrasi awal, seeder, widget di `ReportPage`, skrip Python, snapshot wilayah.
- Belum ada: halaman analisis/dashboard/riwayat di sidebar, permission clustering, grup navigasi **SAHABAT Intelligence**, halaman Uji Manual, `App\Services\Clustering\*`, hardening Python dan test Python (S2-T02).

## 8. Workflow Git dan PR

- Satu kartu task = satu branch baru. Branch dependen dibuat dari target setelah PR sebelumnya di-merge.
- Sebelum mulai: catat `git status --short --branch` dan target remote.
- Commit hanya file task; jangan stage perubahan lokal di luar scope.
- Push untuk PR manual. Jangan membuat atau merge PR otomatis. Jangan force-push atau hapus branch.
- Jangan klaim test lulus tanpa menjalankannya.
- Atribusi AI: aturan proyek (`docs/ai-clustering/05` §8) melarang trailer `Co-Authored-By` yang menyebut AI dan tanda "Generated with" pada commit maupun PR. Ikuti aturan ini kecuali pengguna menyatakan lain.

## 9. Kondisi working tree saat audit

Ada perubahan lokal belum di-commit (≈16 file modifikasi dan 4 file baru, termasuk `config/clustering.php`, migrasi `2026_11_24_000001`, dan dua test snapshot origin). Perubahan ini belum tentu bagian dari branch dokumentasi; tinjau sebelum commit.
