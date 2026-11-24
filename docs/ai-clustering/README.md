# SAHABAT Intelligence — Dokumentasi Implementasi AI Clustering

**Status:** Draft teknis untuk implementasi  
**Target aplikasi:** SAHABAT / Manajemen Data Anak Yatim  
**Stack yang ditemukan pada source ZIP:** Laravel `^13.17`, PHP `^8.3`, Filament `~5.0`, MySQL, Spatie Laravel Permission  
**Tanggal penyusunan:** 24 November 2026

Dokumen ini menjadi paket spesifikasi dan rencana implementasi modul **Analisis Kinerja Administrasi Wilayah** menggunakan K-Means Clustering. Tujuan modul adalah mengelompokkan pola proses administrasi pengajuan berdasarkan wilayah asal pengajuan, bukan menentukan kelayakan anak menerima bantuan.

## Isi paket

| File | Isi |
|---|---|
| [01_PRODUCT_SPECIFICATION.md](01_PRODUCT_SPECIFICATION.md) | Tujuan, ruang lingkup, aktor, fitur, dan kriteria penerimaan produk |
| [02_TECHNICAL_DESIGN.md](02_TECHNICAL_DESIGN.md) | Sumber data, relasi, rumus metrik, aturan periode, algoritma, skema penyimpanan |
| [03_FILAMENT_UI_SPECIFICATION.md](03_FILAMENT_UI_SPECIFICATION.md) | Spesifikasi form input, dashboard hasil, halaman detail, histori, dan pemetaan komponen Filament |
| [04_SIMULATION_AND_TESTING.md](04_SIMULATION_AND_TESTING.md) | Strategi data simulasi, seeder, skenario uji, dan batasan data uji |
| [05_IMPLEMENTATION_RULES.md](05_IMPLEMENTATION_RULES.md) | Aturan keamanan, RBAC, konsistensi data, Python process, dan aturan AI coding agent |
| [06_ENGINEERING_PLAN.md](06_ENGINEERING_PLAN.md) | TODO atomik, dependensi, daftar file, dan kriteria selesai |
| [07_AI_AGENT_PROMPT_TEMPLATE.md](07_AI_AGENT_PROMPT_TEMPLATE.md) | Prompt universal untuk mengerjakan satu task dengan AI coding agent |
| [references/input-analysis-form-reference.png](references/input-analysis-form-reference.png) | Screenshot referensi form yang diberikan pengguna |

## Cara menggunakan paket ini

1. Salin folder `ai-clustering` ke folder `docs/` di root repository SAHABAT.
2. Baca `01_PRODUCT_SPECIFICATION.md` dan `02_TECHNICAL_DESIGN.md` terlebih dahulu.
3. Periksa keputusan yang bertanda **PERLU KONFIRMASI BISNIS** sebelum membuat migration atau mengubah workflow.
4. Jalankan task pada `06_ENGINEERING_PLAN.md` sesuai dependensi. Jangan mengambil task yang dependensinya belum selesai dan ter-merge ke branch utama.
5. Untuk setiap task, gunakan `07_AI_AGENT_PROMPT_TEMPLATE.md` dan ganti `{TASK_ID}`.
6. Jalankan seluruh kriteria selesai dan minta review manusia sebelum merge.

## Keputusan utama yang sudah ditetapkan

- Unit analisis: kelurahan/desa asal pengajuan.
- Cakupan metrik: keseluruhan proses dari pengajuan sampai keputusan akhir kabupaten (end-to-end), bukan penilaian per level pemerintahan atau per petugas.
- Metode: K-Means Clustering.
- Fitur utama: rata-rata revisi, tingkat penolakan, rata-rata waktu pengiriman ulang, dan rata-rata waktu submit pertama.
- Pengajuan selesai (`verified`, `rejected`) masuk clustering utama.
- Pengajuan berjalan (`submitted`, `revision_required`, `validated`) masuk halaman monitoring terpisah dan tidak dicampur ke K-Means utama.
- Periode dapat dipilih berdasarkan satu tahun, rentang tahun, atau rentang tanggal.
- Pemilihan K otomatis menggunakan Silhouette Score, dengan opsi K manual untuk administrator berwenang.
- Normalisasi menggunakan StandardScaler.
- Hasil analisis dan parameternya disimpan sebagai histori, tidak ditimpa.
- Antarmuka dibangun di panel Filament yang sudah ada, bukan membuat panel baru.

## Catatan audit sumber proyek

Paket ini disusun dengan memeriksa `manajemen-data-anak-yatim.zip` yang tersedia pada percakapan. Audit menemukan bahwa proyek saat ini menggunakan Laravel 13 dan Filament 5, memiliki tabel `applications`, `workflow_histories`, `children`, `addresses`, `villages`, `districts`, dan `organization_units`, serta belum memiliki implementasi clustering pada source yang diaudit.

ZIP sumber yang diperiksa juga menyertakan `.env` dan `.git`. Jangan mengunggah ulang arsip seperti itu. Pastikan `.env` tidak dibagikan dan tinjau/rotasi kredensial apa pun di dalamnya bila masih aktif. Jangan membagikan isi `.env` melalui chat.

## Referensi Filament

- [Filament 5 — Overview](https://filamentphp.com/docs/5.x/introduction/overview)
- [Filament 5 — Forms](https://filamentphp.com/docs/5.x/forms/overview)
- [Filament 5 — Widgets](https://filamentphp.com/docs/5.x/widgets/overview)
- [Filament 5 — Stats overview widgets](https://filamentphp.com/docs/5.x/widgets/stats-overview)
- [Filament 5 — Custom widgets](https://filamentphp.com/docs/5.x/widgets/custom-widgets)
- [Filament 5 — Actions](https://filamentphp.com/docs/5.x/actions/overview)
- [Filament 5 — Table filters](https://filamentphp.com/docs/5.x/tables/filters/overview)

> Dokumen ini adalah spesifikasi awal berdasarkan source ZIP yang diaudit, bukan klaim bahwa fitur sudah terimplementasi. Seluruh kode dan migration di dalam Engineering Plan masih berstatus TODO sampai benar-benar dibuat dan diuji di repository aktif.
