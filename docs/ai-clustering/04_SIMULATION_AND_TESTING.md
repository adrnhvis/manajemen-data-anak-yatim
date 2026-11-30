# 04 — Simulation Data and Testing

## 1. Data simulasi

`WorkflowSimulationSeeder` membuat dataset sintetis untuk verifikasi workflow dan clustering; data tersebut bukan data penerima bantuan sebenarnya. Seeder menolak production. Target S2-T01 mewajibkan seeder hanya digunakan di `local`/`testing` serta mengisi `applications.is_simulation = true` dan `origin_village_id`.

Seeder simulasi tidak dijalankan oleh default `DatabaseSeeder`. Jangan mencetak atau mengirim identitas sintetis/riil ke UI analitik, log, atau proses Python.

## 2. Isolasi dataset analisis tersimpan

1. Run aktual hanya mengambil `is_simulation = false`.
2. Run simulasi hanya mengambil `is_simulation = true`.
3. Sumber run dipilih eksplisit; keberadaan data seeder tidak boleh mengganti sumber secara diam-diam.
4. Opsi simulasi ditolak di production dan diperiksa melalui permission server.
5. Uji Manual tidak memilih atau membaca sumber aktual/simulasi; hanya input manual dan contoh sintetis.

## 3. Skenario uji

| ID | Skenario | Hasil yang diharapkan |
|---|---|---|
| SIM-01 | Seeder pada local/testing | Data sintetis terbentuk dengan flag simulasi dan wilayah asal terisi |
| SIM-02 | Seeder pada production | Tidak ada data ditulis; perintah berhenti dengan pesan aman |
| SIM-03 | Satu revisi | `avg_returns` dan durasi resubmit benar |
| SIM-04 | Beberapa revisi | Setiap revisi dipasangkan dengan submit berikutnya secara kronologis |
| SIM-05 | Tanpa revisi | `avg_returns = 0`, `avg_resubmit_days = null`, tanpa pembagian nol |
| SIM-06 | Histori tanpa submit atau revisi menggantung | Dikecualikan dan dihitung |
| SIM-07 | Durasi submit pertama | Menggunakan event `acted_at`, bukan nilai `submitted_at` yang dapat berubah |
| SIM-08 | Status non-terminal | Tidak masuk metrik clustering |
| SIM-09 | Dataset aktual bercampur simulasi | Tiap sumber tetap terisolasi |
| SIM-10 | Wilayah eligible kurang dari minimum | Preflight gagal dan tidak ada hasil run parsial |
| SIM-11 | Python dengan input simulasi yang sama | K, Silhouette, dan assignment deterministik untuk input sama |
| SIM-12 | Python menerima `NaN`, `Infinity`, input invalid atau <10 baris | Exit code bukan nol dan JSON error aman |
| SIM-13 | Proses Python sukses/gagal | File input/output sementara selalu dihapus |
| SIM-14 | Halaman clustering tersimpan | Role yang diizinkan mendapat akses; role lain mendapat 403 |
| SIM-15 | Uji Manual dengan 10+ baris valid | Hasil tampil dan jumlah `cluster_runs` tidak berubah |
| SIM-16 | Uji Manual dengan input tidak valid | Validasi server gagal dan proses Python tidak dipanggil |
| SIM-17 | Akses Uji Manual | `admin_kabupaten` diizinkan; `super_admin`, `admin_kecamatan`, dan `admin_kelurahan` ditolak; guest diarahkan ke autentikasi |
| SIM-18 | Data Uji Manual | Hanya input manual/contoh; tidak ada query data aktual, PII, persistence, atau ekspor |

## 4. Rencana test otomatis

Perluas test yang sudah ada bila sesuai:

- `tests/Feature/WorkflowMetricsServiceTest.php`
- `tests/Feature/WorkflowSimulationSeederTest.php`
- `tests/Feature/ApplicationOriginMigrationTest.php`
- `tests/Feature/ApplicationOriginSnapshotTest.php`

Test tambahan yang direncanakan:

- `tests/Feature/ClusteringPipelineTest.php`: preflight, runner, persistence, isolasi sumber, cleanup, kegagalan aman.
- `tests/Feature/Filament/ClusteringPagesTest.php`: authorization page/action, scope kabupaten, validasi manual, non-persistence.
- `resources/python/tests/test_cluster_workflow.py`: validasi finite, minimal baris, K, output, label, metadata, reproducibility.

Python dijalankan tanpa dependency test tambahan:

```powershell
python -m unittest discover resources/python/tests
```

## 5. Verifikasi per perubahan

- PHP: jalankan test terarah lalu `php artisan test --compact`; jalankan Pint jika PHP berubah.
- Python: jalankan unittest di atas jika file Python berubah.
- UI/authorization: test harus mencakup request langsung, bukan hanya keberadaan item menu.
- Database: gunakan database test. Jangan memakai `migrate:fresh` pada database penting.
- Catat output perintah yang benar-benar dijalankan; jangan menyatakan lulus tanpa bukti.
