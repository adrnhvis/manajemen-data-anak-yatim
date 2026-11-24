# 04 — Simulation Data and Testing Strategy

## 1. Tujuan data simulasi

Data simulasi digunakan untuk menguji pipeline:

`Seeder -> applications -> workflow_histories -> WorkflowMetricsService -> Python -> K-Means -> cluster_runs/cluster_results -> Filament dashboard`.

Data simulasi tidak boleh dipresentasikan sebagai statistik Kabupaten Pelalawan yang sebenarnya dan tidak boleh masuk ke analisis aktual.

## 2. Temuan seeder saat ini

### 2.1 `RegionSeeder`

Seeder yang diaudit membuat contoh:

- 5 desa/kelurahan di Kabupaten Pelalawan (3 di Pangkalan Kerinci, 2 di Bandar Sei Kijang);
- 2 desa/kelurahan di Kabupaten Kampar.

Ini hanya data master contoh, bukan daftar lengkap wilayah Pelalawan. Dengan hanya lima wilayah Pelalawan pada fixture tersebut, threshold minimum 10 wilayah eligible tidak mungkin tercapai. Jangan memasukkan wilayah Kampar untuk memenuhi jumlah sampel analisis Pelalawan.

### 2.2 `DummyDataSeeder`

Seeder saat ini memilih status aplikasi secara acak, tetapi untuk setiap aplikasi non-draft hanya menulis satu histori awal `draft -> submitted`. Ia tidak membuat rangkaian event `request_revision`, submit ulang, validate, verify, atau reject secara lengkap.

Akibatnya, data itu tidak layak digunakan untuk menguji rata-rata revisi dan waktu pengiriman ulang. Status akhir di `applications` tidak dapat menggantikan histori yang hilang.

## 3. Desain seeder simulasi

Buat `WorkflowSimulationSeeder` terpisah dari `DummyDataSeeder`.

Prinsip:

1. Hanya boleh dijalankan pada `local` atau `testing`; tolak jika `app()->environment('production')`.
2. Gunakan database khusus testing/simulation, bukan database production.
3. Setiap aplikasi sintetis diberi tanda `is_simulation = true` setelah migration tersedia.
4. Gunakan nama wilayah fiktif yang jelas seperti `SIMULASI Desa 001`; jangan memakai nama fiktif seolah nama resmi.
5. Buat minimal 30 wilayah sintetis di database testing untuk pengujian algoritma multi-cluster. Angka ini adalah ukuran fixture teknis, bukan jumlah wilayah resmi kabupaten.
6. Gunakan random seed tetap agar hasil metrik stabil ketika test dijalankan ulang.
7. Simpan ground-truth pola sintetis hanya dalam metadata test, jangan pernah menjadi fitur input K-Means.
8. Buat transisi status chronological dan konsisten dengan `ApplicationWorkflowService`.
9. Hindari NIK, rekening, nama, alamat, atau dokumen asli; gunakan data fiktif yang tidak menyerupai data nyata.

## 4. Pola simulasi

Buat tiga pola sintetis yang cukup berbeda agar pipeline dapat diuji. Nilai berikut adalah parameter generator, bukan target penilaian wilayah nyata.

| Pola sintetis | Rata-rata revisi | Tingkat penolakan | Waktu kirim ulang | Submit pertama |
|---|---:|---:|---:|---:|
| Pola A | 0,5 | 5% | 1,5 hari | 1 hari |
| Pola B | 2,0 | 15% | 4 hari | 3 hari |
| Pola C | 4,5 | 35% | 8 hari | 6 hari |

Tambahkan noise wajar pada jumlah revisi dan durasi sehingga data tidak semuanya memiliki nilai identik. Distribusikan 30 wilayah pada tiga pola untuk fixture terkontrol. Uji juga dataset dengan pola tumpang tindih dan outlier.

## 5. Urutan workflow sintetis

Contoh aplikasi dengan satu revisi:

| Waktu | Action | From | To |
|---|---|---|---|
| 2 Jan, 09:00 | submit | draft | submitted |
| 5 Jan, 10:00 | request_revision | submitted | revision_required |
| 8 Jan, 14:00 | submit | revision_required | submitted |
| 10 Jan, 11:00 | validate | submitted | validated |
| 12 Jan, 13:00 | verify | validated | verified |

Contoh aplikasi yang ditolak:

| Waktu | Action | From | To |
|---|---|---|---|
| 2 Jan, 09:00 | submit | draft | submitted |
| 4 Jan, 11:00 | reject | submitted | rejected |

Contoh aplikasi berjalan berhenti di `revision_required` dan **tidak** dipakai untuk clustering utama; ia hanya dipakai untuk monitoring.

## 6. Strategi pemisahan simulasi dan aktual

Rekomendasi: kolom `applications.is_simulation` bertipe boolean, default `false`, index pada query penting. `WorkflowMetricsService` wajib menerima sumber data eksplisit dan menambahkan kondisi:

- actual: `is_simulation = false`;
- simulation: `is_simulation = true`.

Jangan mendeteksi simulasi dengan cara “ada satu seeder simulasi di database, maka seluruh run dianggap simulasi”. Deteksi tersebut akan salah bila data aktual dan simulasi hidup berdampingan. Simpan `dataset_source` pada `cluster_runs` dan validasi semua aplikasi yang dibaca sesuai sumber yang dipilih.

Untuk production, pilihan simulation disembunyikan dan ditolak di server.

## 7. Skenario pengujian

| ID | Skenario | Hasil yang diharapkan |
|---|---|---|
| SIM-01 | Seeder membangun workflow normal | Setiap aplikasi memiliki chain status valid |
| SIM-02 | Satu aplikasi satu revisi | X1 = 1 dan X3 sesuai selisih request_revision ke submit ulang |
| SIM-03 | Aplikasi beberapa revisi | Setiap revision dipasangkan dengan submit ulang berikutnya yang tepat |
| SIM-04 | Tidak ada revisi | X1 = 0 dan X3 structural zero = 0 |
| SIM-05 | Ada revision tetapi submit ulang hilang | Aplikasi ditandai histori tidak lengkap dan dikecualikan |
| SIM-06 | Submit pertama hilang | Aplikasi dikecualikan dari metrik utama |
| SIM-07 | Status terminal tidak cocok dengan histori terakhir | Aplikasi dikecualikan dan alasan dicatat |
| SIM-08 | Wilayah di bawah minimum aplikasi | Wilayah dikecualikan dengan reason |
| SIM-09 | Jumlah wilayah eligible kurang dari 10 | Run tidak menghasilkan cluster |
| SIM-10 | Dataset memiliki 30 wilayah tiga pola sintetis | K otomatis memilih kandidat valid; output deterministik untuk seed/versi sama |
| SIM-11 | Data aktual dan simulasi bercampur | Run aktual hanya memakai `is_simulation=false` |
| SIM-12 | Input berisi null/NaN/Infinity | Python menolak input dengan pesan validasi terstruktur |
| SIM-13 | Kandidat K memiliki cluster singleton | Kandidat ditolak bila minimum cluster size proyek tidak terpenuhi |
| SIM-14 | Silhouette rendah | Run tetap dilaporkan dengan peringatan atau ditolak sesuai aturan kualitas; tidak diberi label baik secara paksa |
| SIM-15 | User kecamatan mengakses halaman run | 403 / akses ditolak |
| SIM-16 | User kabupaten mengubah run ID milik run di luar scope | Data tidak bocor; query tetap di-scope |
| SIM-17 | Python timeout/non-zero exit | Run menjadi `failed`, tidak ada assignment parsial |
| SIM-18 | Menjalankan dua run bersamaan | Tidak terjadi saling menimpa file input/output atau data hasil |

## 8. Test otomatis yang dibutuhkan

### Unit tests PHP

- `WorkflowMetricsServiceTest`
- `WorkflowHistoryPairingTest`
- `ClusterEligibilityTest`
- `ClusterRunParameterValidationTest`
- `ClusterLabelInterpreterTest`

### Feature tests Laravel/Filament

- `ClusteringAuthorizationTest`
- `RunClusteringPageTest`
- `ClusterRunQueueTest`
- `ClusterRunPersistenceTest`
- `ClusterHistoryPageTest`
- `WorkflowMonitoringPageTest`
- `SimulationIsolationTest`

### Python tests

- `test_input_validation.py`
- `test_scaling.py`
- `test_auto_k_selection.py`
- `test_manual_k.py`
- `test_singleton_cluster_rejected.py`
- `test_reproducibility.py`

## 9. Manual UAT

1. Jalankan seeder hanya pada database lokal khusus simulasi.
2. Pilih sumber `simulation`, periode yang memiliki data, K otomatis.
3. Periksa preflight dan jumlah wilayah eligible.
4. Jalankan analisis dan tunggu status `completed`.
5. Periksa distribusi cluster, centroid, skor silhouette, dan daftar wilayah.
6. Jalankan ulang dengan parameter sama; bandingkan hasil, input hash, versi library, dan assignment.
7. Jalankan sumber `actual`; pastikan aplikasi simulasi tidak muncul.
8. Login dengan role kecamatan/kelurahan; pastikan halaman dan data analisis tidak dapat diakses.
9. Hapus/bersihkan database simulasi setelah uji bila tidak lagi diperlukan.

## 10. Definisi selesai pengujian

Pengujian belum dianggap lulus hanya karena Python mengembalikan label cluster. Pengujian harus membuktikan perhitungan metrik benar, histori tidak lengkap ditangani, isolation aktual/simulasi berjalan, akses RBAC benar, output dapat direproduksi, dan hasil yang buruk/ambigu ditampilkan sebagai kualitas rendah — bukan dipoles menjadi insight positif.
