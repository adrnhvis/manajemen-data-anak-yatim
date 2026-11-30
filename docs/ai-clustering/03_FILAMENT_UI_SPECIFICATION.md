# 03 — Filament UI Specification

## 1. Panel dan grup sidebar

Semua halaman menggunakan panel Filament `admin` yang sudah ada. Daftarkan grup **SAHABAT Intelligence** pada `AdminPanelProvider`; jangan membuat panel baru. Pertahankan widget clustering di `ReportPage`.

Halaman Uji Manual harus menjadi halaman dan menu tersendiri dalam grup yang sama. Menu ditampilkan hanya untuk `admin_kabupaten` dengan permission `test clustering`; `super_admin` dan role lain tidak boleh melihat atau membuka route tersebut.

## 2. Menu target

| Urutan | Label | Class target | Ikon | Permission |
|---:|---|---|---|---|
| 1 | K-Means Silhouette | `App\Filament\Pages\Clustering\ClusterDashboard` | `heroicon-o-sparkles` | `view clustering` |
| 2 | Jalankan Analisis | `App\Filament\Pages\Clustering\RunClustering` | `heroicon-o-play-circle` | `run clustering` |
| 3 | Uji Manual K-Means | `App\Filament\Pages\Clustering\ManualClusteringTest` | `heroicon-o-beaker` | `test clustering` |
| 4 | Riwayat Analisis | `App\Filament\Resources\ClusterRuns\ClusterRunResource` | `heroicon-o-archive-box` | `view clustering` |

Class di atas adalah target engineering plan, bukan bukti bahwa class sudah ada. Setiap page/resource memeriksa akses di server melalui `canAccess()` dan authorization action/query.

Role target:

- `super_admin`: halaman analisis tersimpan, dashboard, dan riwayat sesuai permission; tidak boleh membuka Uji Manual.
- `admin_kabupaten`: halaman yang diizinkan, data analisis dibatasi ke kabupaten organisasinya, termasuk Uji Manual.
- `admin_kecamatan` dan `admin_kelurahan`: tidak mengakses halaman clustering.

## 3. Jalankan Analisis

### Konfigurasi

- Tahun dari `applications.period_year`.
- Sumber `actual`/`simulation`; opsi simulasi disembunyikan dan ditolak server pada production atau tanpa `use simulation data`.
- Mode K otomatis atau manual 2..6.
- Minimum pengajuan per wilayah, default 5; minimum wilayah eligible 10.
- Ringkasan metode: imputasi median → `log1p` fitur durasi → `StandardScaler` → K-Means → Silhouette.

### Preflight

Preflight menampilkan:

- total wilayah, eligible, di bawah minimum, dan tanpa pengajuan;
- pengajuan valid dan dikecualikan;
- status siap/tidak siap dan alasan yang dapat ditindaklanjuti.

Jika tidak siap, **Mulai Analisis** tidak dijalankan. Server tetap mengulang pemeriksaan saat action dieksekusi.

### Hasil

Eksekusi analisis tersimpan bersifat sinkron untuk dataset kecil. Sukses menampilkan notifikasi dan mengarahkan ke dashboard run tersebut. Gagal menampilkan pesan aman tanpa path server atau detail rahasia.

## 4. Dashboard K-Means Silhouette

- Pilih run selesai, default terbaru.
- Tampilkan banner jelas bila sumbernya simulasi.
- Kartu ringkasan: K, Silhouette + kualitas, jumlah wilayah terklaster/dikecualikan, aplikasi valid/dikecualikan, sumber.
- Gunakan widget distribusi, scatter plot, centroid dalam satuan asli, dan tabel anggota.
- Beri peringatan saat Silhouette < 0,25.
- Sediakan empty state.
- Widget `ReportPage` tidak boleh rusak ketika dashboard baru memilih run selain yang terbaru.

## 5. Uji Manual K-Means — halaman tersendiri

Tidak ada tab Data Asli. Halaman ini tidak mengakses database dataset pengajuan dan tidak menyimpan run.

### Form input

- Tabel dinamis dengan empat kolom angka: `avg_returns`, `reject_rate`, `avg_resubmit_days`, `avg_first_submit_days`.
- Identifier dihasilkan aplikasi (contoh `Wilayah 1`), bukan kolom teks bebas untuk data pribadi.
- Tombol **Isi Data Contoh** mengisi data sintetis yang cukup bervariasi dan tidak berasal dari database.
- Mode K otomatis atau manual (2..6).
- Minimal 10 baris; semua nilai harus finite; `reject_rate` 0..1; nilai lain non-negatif; durasi boleh kosong jika tidak tersedia.
- Validasi dilakukan di server sebelum menjalankan Python. Pesan error menyebut baris/kolom tanpa menampilkan payload sensitif.

### Output

- K terpilih, Silhouette + label kualitas, skor kandidat K, centroid, ukuran cluster, dan assignment.
- Label yang jelas: **Uji coba — tidak disimpan**.
- Hasil sementara tidak ditulis ke `cluster_runs`, `cluster_results`, file laporan, atau log.
- Hanya role `admin_kabupaten` dapat membuka page dan menjalankan action; access test harus memastikan `super_admin` juga ditolak.

### Alur Uji Manual

```mermaid
flowchart TD
    A["admin_kabupaten membuka Uji Manual"] --> B["Mengisi indikator atau memakai data contoh"]
    B --> C["Validasi server"]
    C --> D{"Input valid?"}
    D -->|Tidak| E["Tampilkan kolom/baris yang perlu diperbaiki"]
    D -->|Ya| F["Jalankan K-Means pada input agregat"]
    F --> G["Tampilkan Silhouette, centroid, dan assignment"]
    G --> H["Buang hasil sementara; tidak menyimpan run"]
```

## 6. Riwayat Analisis

- Daftar read-only: waktu, tahun, sumber, mode K, K, Silhouette, kualitas, jumlah wilayah, status, dan pemohon.
- Filter sumber/status.
- Detail run menampilkan parameter, `k_scores`, centroid, metadata versi, dan pesan error aman.
- `canCreate()`, `canEdit()`, dan `canDelete()` bernilai `false`.

## 7. Privasi dan akses

- Jangan menampilkan, mengirim ke Python, atau mencatat nama anak, NIK, nomor KK, rekening, dokumen, alamat rinci, atau catatan.
- Menu tersembunyi bukan authorization; cek role/permission pada server dan validasi ulang record/sumber.
- Jangan pernah menerima `cluster_run_id`/ID lain dari client tanpa mengambil ulang record dan menguji scope akses.
