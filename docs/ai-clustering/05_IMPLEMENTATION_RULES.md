# 05 — Implementation Rules

Berlaku untuk semua task SAHABAT Intelligence. Bila bertentangan, urutan prioritas: **kode repository → `CLAUDE.md` / `.ai/rules` → dokumen ini**. Branch target GitHub harus dikonfirmasi dari remote; nama branch lokal saja tidak membuktikan branch target tersedia.

## 1. Arsitektur

1. Stack mengikuti versi yang terpasang di repository (PHP 8.3, Laravel 13, Filament 5, Spatie Permission, Python/numpy/scikit-learn). Jangan menambah dependensi tanpa persetujuan.
2. Pakai panel `admin` yang sudah ada. Jangan membuat panel baru.
3. Halaman clustering berada di grup sidebar **SAHABAT Intelligence**.
4. Logika metrik dan eksekusi berada di service (`WorkflowMetricsService`, `App\Services\Clustering\*`), bukan di Page/Widget/Blade.
5. Python tidak mengakses database. Input hanya dari JSON yang dibuat Laravel.
6. Buat file dengan `php artisan make:* --no-interaction` bila ada generator-nya.
7. Ikuti konvensi file saudara (sibling) yang sudah ada.

## 2. Data dan metrik

1. Clustering hanya memakai `ApplicationStatus::VERIFIED` dan `ApplicationStatus::REJECTED`.
2. Wilayah diambil dari `applications.origin_village_id`, fallback `addresses.village_id` bila kosong.
3. Durasi dihitung dari `workflow_histories.acted_at` (bukan `applications.submitted_at`).
4. Pengajuan dengan histori tidak lengkap dikecualikan dan dihitung jumlahnya.
5. Jangan mengirim NIK, nama anak, nomor KK, nomor rekening, dokumen, atau catatan ke Python, log, maupun UI analitik.

## 3. Simulasi

1. Seeder simulasi hanya untuk `local`/`testing`.
2. Sumber run ditentukan eksplisit (`actual`/`simulation`) lewat `applications.is_simulation`, bukan `WorkflowSimulationSeeder::exists()`.
3. Di production, opsi simulasi disembunyikan dan ditolak di server.

## 4. K-Means

1. Pipeline: imputasi median → `log1p` fitur durasi → `StandardScaler` → `KMeans(n_init=20, random_state=42)`.
2. K otomatis 2..6 berdasarkan Silhouette, dengan batas ukuran cluster minimum.
3. Centroid disimpan dalam satuan asli.
4. Silhouette < 0,25 wajib diberi peringatan.

## 5. Akses

1. Permission memakai format repo `verb resource` dan di-seed idempotent.
2. `test clustering` hanya diberikan ke `admin_kabupaten`; Uji Manual harus menolak `super_admin` sekalipun ia dapat mengakses halaman analisis lain.
3. Cek role/permission di server: `canAccess()` Page/Resource, action, dan query. Menyembunyikan navigasi saja tidak cukup.
4. Scope analisis `admin_kabupaten` mengikuti `users.organization_unit_id` → `OrganizationUnit`; tidak ada kolom `users.regency_id`.
5. Action yang menerima ID run wajib mengambil ulang record dan memeriksa akses.
6. Uji Manual MVP hanya menerima empat indikator agregat manual/contoh; jangan query dataset aktual, menyimpan run, atau menerima PII.

## 6. Python dan file sementara

1. Binary dari `config('clustering.python_binary')` (env `CLUSTERING_PYTHON_BINARY`, default `python` di Windows, `python3` selain itu).
2. Timeout dari `config('clustering.timeout_seconds')`.
3. File `storage/app/private/clustering/input-{ulid}.json` dan `output-{ulid}.json`.
4. Seluruh proses (tulis input → jalankan → baca output) berada di dalam `try`, penghapusan file di `finally`.

## 7. Verifikasi dan workflow Git/PR

1. PHP: `vendor/bin/pint --dirty --format agent` setelah mengubah file PHP.
2. Test: `php artisan test --compact` (atau `--filter=NamaTest` untuk yang relevan).
3. Python (bila diubah): `python -m unittest discover resources/python/tests`.
4. Jangan commit `.env`, database SQLite, file JSON sementara, `.venv/`.
5. Jangan `migrate:fresh` pada database yang berisi data penting.
6. Satu kartu = satu branch baru. Branch task berikutnya dibuat dari target setelah PR sebelumnya di-merge; jangan menumpuk branch dependen tanpa instruksi.
7. Sebelum mulai, catat `git status --short --branch`, commit, dan target PR remote. Jangan stage/commit perubahan lokal yang bukan file scope task.
8. Setelah verifikasi, commit hanya file task, lalu push branch untuk PR manual. Jangan membuat PR atau merge otomatis.
9. Jangan menghapus branch atau melakukan force-push. Jika push ditolak atau target branch tidak ditemukan, berhenti dan laporkan.
10. Jangan klaim test lulus tanpa menjalankannya.

## 8. Atribusi

Jangan mencantumkan AI sebagai pembuat atau kontributor dalam bentuk apa pun:

1. **Dilarang** menambahkan trailer `Co-Authored-By:` yang menyebut AI (Claude, Copilot, ChatGPT, Gemini, atau lainnya) pada commit message.
2. **Dilarang** menulis "Generated with ...", "dibuat oleh AI", emoji 🤖, atau tautan ke produk AI pada commit message, deskripsi pull request, issue, komentar, release note, maupun README.
3. **Dilarang** menambahkan AI sebagai contributor di GitHub, baik lewat trailer commit, `.mailmap`, maupun file atribusi.
4. Commit message ditulis biasa: tipe, ringkasan, dan penjelasan bila perlu. Tanpa tanda tangan AI.
5. Commit message hanya memuat ringkasan teknis task. Jangan menambah trailer atribusi.

## 9. Laporan setiap task

Setelah task selesai, berikan ringkasan perubahan, daftar file, bukti verifikasi, risiko/task berikutnya, dan deskripsi PR manual singkat. Jangan menyatakan task selesai bila ada verifikasi wajib yang belum dijalankan.
