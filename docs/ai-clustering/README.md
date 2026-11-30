# SAHABAT Intelligence — Dokumentasi K-Means Clustering

Dokumen ini merencanakan pengembangan analisis pola proses administrasi pengajuan per desa/kelurahan. Kode repository adalah sumber kebenaran; setiap klaim implementasi harus diperiksa terhadap kode, bukan disimpulkan dari status rencana.

## Status saat ini

Implementasi yang sudah ada:

- Command `clustering:run` di `app/Console/Commands/RunWorkflowClustering.php`.
- Penghitungan metrik workflow di `app/Services/WorkflowMetricsService.php`.
- Model, migrasi awal, seeder simulasi, dan widget clustering yang masih digunakan di `ReportPage`.
- Skrip `resources/python/cluster_workflow.py`.
- Snapshot wilayah, filter sumber aktual/simulasi pada service metrik, preflight, dan konfigurasi clustering sudah mulai diterapkan di source.

Command saat ini masih dapat menandai run sebagai simulasi berdasarkan keberadaan data seeder; itu bukan pengganti filter sumber dataset yang eksplisit dan harus dirapikan pada task pipeline.

Belum tersedia dalam aplikasi saat ini:

- Halaman analisis/dashboard/riwayat clustering di sidebar Filament.
- Permission clustering dan grup navigasi SAHABAT Intelligence.
- Halaman Uji Manual terpisah.
- Hardening tambahan dan test Python pada S2-T02.
- Runner/service aplikasi yang direncanakan untuk eksekusi aman, pembersihan file sementara, dan penyimpanan run.

Catatan ini menggambarkan status source yang perlu diverifikasi kembali sebelum setiap task. Status kartu di [06_ENGINEERING_PLAN.md](06_ENGINEERING_PLAN.md) tidak menggantikan pemeriksaan kode atau test.
Perubahan source lokal yang belum di-commit/merge tidak otomatis menjadi bagian dari branch dokumentasi atau bukti bahwa task selesai.

## Dokumen

| File | Isi |
|---|---|
| [01_PRODUCT_SPECIFICATION.md](01_PRODUCT_SPECIFICATION.md) | Tujuan, aktor, ruang lingkup, dan acceptance criteria |
| [02_TECHNICAL_DESIGN.md](02_TECHNICAL_DESIGN.md) | Metrik, kontrak Python, keamanan, penyimpanan, dan alur |
| [03_FILAMENT_UI_SPECIFICATION.md](03_FILAMENT_UI_SPECIFICATION.md) | Navigasi, halaman analisis, Uji Manual, dan dashboard |
| [04_SIMULATION_AND_TESTING.md](04_SIMULATION_AND_TESTING.md) | Dataset simulasi dan skenario verifikasi |
| [05_IMPLEMENTATION_RULES.md](05_IMPLEMENTATION_RULES.md) | Aturan akses, privasi, test, dan workflow branch/PR |
| [06_ENGINEERING_PLAN.md](06_ENGINEERING_PLAN.md) | Task berurutan, dependensi, file scope, dan kriteria selesai |
| [07_AI_AGENT_PROMPT_TEMPLATE.md](07_AI_AGENT_PROMPT_TEMPLATE.md) | Template instruksi untuk satu task per branch |

## Alur utama

```mermaid
flowchart TD
    A["Admin membuka Analisis Clustering"] --> B["Mengisi konfigurasi form"]
    B --> C["Validasi dataset / preflight"]
    C --> D{"Dataset layak?"}
    D -->|Tidak| E["Tampilkan alasan dan langkah perbaikan"]
    D -->|Ya| F["Menghitung metrik wilayah"]
    F --> G["Normalisasi data"]
    G --> H["Menentukan K optimal"]
    H --> I["Menjalankan K-Means"]
    I --> J["Evaluasi Silhouette Score"]
    J --> K["Simpan hasil analisis"]
    K --> L["Dashboard hasil clustering"]
    L --> M["Visualisasi dan laporan"]
```

Preflight boleh menghitung metrik agregat untuk mengetahui kelayakan dataset. Jika gagal, proses Python dan penyimpanan run tidak dijalankan. Uji Manual adalah alur terpisah: hanya input indikator agregat yang dimasukkan pengguna atau contoh sintetis, tidak membaca dataset aktual, dan tidak menyimpan run.

## Cakupan Uji Manual MVP

- Halaman Filament tersendiri di grup **SAHABAT Intelligence**, hanya dapat dilihat dan dibuka oleh role `admin_kabupaten`.
- Input hanya empat indikator numerik agregat dan pilihan K otomatis/manual; sediakan tombol pengisian data contoh sintetis.
- Tidak ada tab Data Asli, query ke data anak/pengajuan, penyimpanan `cluster_runs`, atau ekspor.
- Jangan memasukkan identitas atau atribut pribadi ke input, log, maupun hasil.
- Sasaran implementasi ringkas adalah sasaran lunak, bukan SLA atau jaminan waktu. Pertahankan validasi, otorisasi server, dan test.

## Cara mengerjakan

1. Kerjakan satu kartu task dari [06_ENGINEERING_PLAN.md](06_ENGINEERING_PLAN.md) pada branch baru.
2. Buat branch lanjutan setelah PR task sebelumnya di-merge; push branch untuk PR manual, jangan membuat PR otomatis.
3. Setelah task selesai, berikan ringkasan dan deskripsi PR singkat tanpa atribusi pembuat.
4. Jangan memasukkan perubahan lokal di luar file scope task ke commit.
