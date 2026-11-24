# 05 — Implementation Rules

Aturan ini wajib diikuti oleh developer dan AI coding agent selama implementasi modul clustering.

## 1. Arsitektur

1. Pertahankan Laravel 13 + Filament 5 pada project yang sudah ada.
2. Gunakan panel Filament `admin` yang sekarang; tidak membuat panel baru tanpa keputusan eksplisit.
3. Filament Page/Widget hanya bertanggung jawab atas state UI, validasi input awal, dan pemanggilan service/action.
4. Logika agregasi metrik berada di service domain, bukan dalam Page atau Widget.
5. K-Means dan StandardScaler dijalankan oleh Python; Python tidak mengakses database.
6. Laravel mengirim data JSON yang telah divalidasi ke proses Python dan memvalidasi JSON output sebelum penyimpanan.
7. Setiap run mempunyai `cluster_run_id` dan status proses.

## 2. Data dan metrik

1. Aplikasi selesai adalah `verified` atau `rejected`.
2. Aplikasi berjalan adalah `submitted`, `revision_required`, atau `validated`.
3. `draft` tidak dianalisis.
4. Periode tahun dan rentang tahun menggunakan `applications.period_year`.
5. Mode rentang tanggal menggunakan `applications.created_at`.
6. Gunakan snapshot `applications.origin_village_id` setelah migration tersedia; jangan bergantung pada alamat anak yang dapat berubah untuk atribusi historis.
7. Gunakan `workflow_histories.acted_at` untuk durasi dan urutan tindakan.
8. Jangan memakai `applications.submitted_at` untuk submit pertama karena service saat ini menulis ulang kolom tersebut pada submit ulang.
9. Satu aplikasi dengan histori yang tidak lengkap tidak boleh ditafsirkan sebagai aplikasi tanpa revisi.
10. Simpan jumlah aplikasi yang dikecualikan dan kode penyebabnya.
11. Metrik utama tidak boleh menggunakan data pribadi anak, NIK, rekening, dokumen, atau alamat rinci.

## 3. Simulation isolation

1. Seeder simulasi hanya boleh berjalan pada `local` atau `testing`.
2. Data simulasi wajib memiliki penanda eksplisit (`applications.is_simulation = true`).
3. Query aktual wajib membatasi `is_simulation = false`.
4. Query simulasi wajib membatasi `is_simulation = true`.
5. Jangan menentukan sumber run dari keberadaan seeder atau keberadaan satu data simulasi.
6. Jangan memakai wilayah fiktif pada database production.

## 4. K-Means

1. StandardScaler wajib dijalankan sebelum K-Means.
2. Simpan scaler metadata.
3. `random_state` dan `n_init` harus eksplisit dan dicatat.
4. Auto K membandingkan rentang kandidat 2 sampai max K yang valid untuk jumlah sampel.
5. Silhouette Score dihitung pada data yang sudah distandardisasi.
6. Kandidat yang memiliki cluster kosong atau tidak memenuhi minimum anggota cluster harus ditolak sesuai konfigurasi proyek.
7. K-Means cluster index tidak stabil antar-run; jangan gunakan cluster index sebagai label bisnis permanen.
8. Label manusia dibentuk dari centroid yang diinterpretasikan dan selalu menyertakan metrik pendukung.
9. Silhouette Score bukan accuracy score.
10. Bila kualitas cluster rendah, tampilkan peringatan dan batasi rekomendasi.

## 5. Keamanan dan otorisasi

1. Buat permission khusus untuk melihat, menjalankan, dan mengelola konfigurasi clustering.
2. Batasi halaman run dan hasil agregat kabupaten kepada role yang memang berwenang.
3. Lakukan otorisasi pada server setiap action, bukan hanya menyembunyikan navigation item.
4. Re-query dan authorize `ClusterRun` berdasarkan ID pada setiap Livewire action; jangan percaya record publik dari state browser.
5. Validasi periode, min apps, K, dataset source, dan run ID di server.
6. Di production, tolak sumber data simulasi walaupun request dipalsukan.
7. Jangan pernah menaruh NIK, nama anak, rekening, dokumen, atau catatan sensitif ke payload Python, insight, atau log.
8. Jangan tampilkan data hasil yang mencakup wilayah di luar scope user.
9. Audit siapa menjalankan analisis, kapan, dan dengan parameter apa.
10. Jangan berikan permission run clustering kepada `admin_kecamatan` atau `admin_kelurahan` tanpa keputusan bisnis eksplisit.

**Catatan audit kode saat ini:** `User::isInOrganizationScope()` pada source ZIP mengembalikan `true` bila `organization_unit_id` kosong (kecuali jika `super_admin` juga true). Pola ini perlu ditinjau karena akun non-super-admin tanpa unit organisasi dapat memperoleh scope luas bila method tersebut dipakai langsung. Untuk modul clustering, jangan mengandalkan method itu tanpa memastikan perilakunya sudah diperketat dan dites.

## 6. Process dan file sementara

1. Konfigurasi path binary Python melalui config/env; tidak hardcode `python`, `python3`, atau path Windows.
2. Batasi process timeout.
3. Gunakan nama file sementara unik per run/ULID.
4. Simpan input/output di private storage atau temporary directory non-public.
5. Hapus file input/output dalam `finally`, termasuk ketika process gagal.
6. Validasi output JSON: schema, tipe data, jumlah assignment, ID tidak duplikat, label dalam rentang K, dan nilai numerik finite.
7. Jangan menyimpan output setengah jadi sebagai run completed.
8. Catat stdout/stderr yang aman; jangan catat payload pribadi.
9. Gunakan queue untuk menjalankan analisis dari browser.
10. Pastikan dua run paralel tidak menggunakan file output yang sama.

## 7. Database dan histori

1. Run lama tidak boleh tertimpa oleh run baru.
2. Semua hasil merujuk ke parent `cluster_runs`.
3. Penyimpanan `cluster_results` dilakukan dalam transaksi.
4. Gagal proses mengubah status run menjadi `failed` dan menyimpan pesan operator yang aman.
5. Simpan parameter, versi algoritma, versi scikit-learn, scaler metadata, K scores, centroid, dan input hash.
6. Jangan menyediakan edit manual pada label/assignment yang seolah hasil algoritma; bila interpretasi diubah, simpan versi/metadata terpisah.
7. Jangan menyediakan delete run normal di UI tanpa retention policy dan audit.

## 8. UI/UX

1. Form harus membedakan `min_applications_per_village` dari `min_eligible_villages`.
2. “Pengajuan Berjalan” bukan pilihan dataset untuk K-Means utama; navigasikan ke Monitoring.
3. Hasil preflight tidak menggantikan validasi server saat run dimulai.
4. Setiap angka memiliki label, periode, sumber aktual/simulasi, dan jumlah sampel.
5. Grafik dengan satuan berbeda tidak boleh menggunakan satu skala mentah yang menyesatkan.
6. Peta hanya boleh muncul bila tersedia geometri/koordinat terverifikasi.
7. Empty state harus menyebut alasan: tidak ada data, kurang wilayah, kurang pengajuan, atau histori tidak lengkap.
8. Jangan menampilkan insight kausal yang tidak didukung oleh data.
9. Desain harus responsif dan mengikuti theme Filament.

## 9. Testing dan Git

1. Setiap task harus memiliki kriteria selesai yang dapat diverifikasi.
2. Task tidak boleh mengubah file di luar allowlist tanpa memperbarui scope task terlebih dahulu.
3. Jalankan test terkait, seluruh test suite, Pint, dan pemeriksaan build yang relevan.
4. Jangan menjalankan `migrate:fresh` pada database yang berisi data penting atau production.
5. Jangan commit file `.env`, kredensial, data asli, file input JSON, atau hasil simulasi besar.
6. Jangan push, merge, deploy, atau menghapus branch tanpa instruksi/otorisasi eksplisit pengguna.
7. AI agent dilarang mengklaim test lulus bila tidak menjalankan perintah verifikasi.
8. Setiap migration harus direview manusia sebelum merge.
9. Untuk perubahan RBAC atau scope data, wajib ada test positif dan negatif.
10. Jika dokumen dan source aktual bertentangan, berhenti dan laporkan lokasi perbedaan; jangan diam-diam mengubah sumber kebenaran.

## 10. Quality gates rilis

- Semua PHPUnit/Laravel tests lulus.
- Semua Python tests lulus.
- Pint lulus.
- Tidak ada query N+1 pada halaman hasil.
- Tidak ada data aktual yang tercampur dengan simulasi.
- Pengujian RBAC dan scope lulus.
- Test histori tidak lengkap lulus.
- Test reproducibility lulus.
- UAT dengan data yang disetujui pemilik proses dilakukan.
- Silhouette Score dan keterbatasannya dijelaskan kepada pengguna.
- Tidak ada data pribadi anak dalam chart, insight, log, atau export.
