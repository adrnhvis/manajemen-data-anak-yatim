{{-- Halaman analisis K-Means manual. Seluruh angka berasal dari ClusterAnalysisService. --}}
<x-filament-panels::page>
    @php
        $preview = $this->preview;
        $run = $this->activeRunId ? \App\Models\ClusterRun::query()->with('results')->find($this->activeRunId) : null;
        $runs = $this->savedRuns();
    @endphp

    {{ $this->form }}

    @if ($preview)
        <x-filament::section heading="Informasi Dataset" description="Ringkasan sebelum analisis dijalankan. Pengajuan berjalan hanya sebagai informasi monitoring.">
            <dl class="grid grid-cols-2 gap-4 md:grid-cols-4 text-sm">
                <div><dt class="text-gray-500">Pengajuan dalam periode (non-draft)</dt><dd class="font-semibold">{{ $preview['dataset']['applications_total'] }}</dd></div>
                <div><dt class="text-gray-500">Selesai (verified/rejected)</dt><dd class="font-semibold">{{ $preview['dataset']['applications_final'] }}</dd></div>
                <div><dt class="text-gray-500">Masih berjalan (monitoring)</dt><dd class="font-semibold">{{ $preview['dataset']['applications_in_progress'] }}</dd></div>
                <div><dt class="text-gray-500">Pengajuan dipakai analisis</dt><dd class="font-semibold">{{ $preview['dataset']['applications_in_dataset'] }}</dd></div>
                <div><dt class="text-gray-500">Total kelurahan/desa</dt><dd class="font-semibold">{{ $preview['dataset']['villages_total'] }}</dd></div>
                <div><dt class="text-gray-500">Memenuhi syarat</dt><dd class="font-semibold">{{ count($preview['dataset']['eligible']) }}</dd></div>
                <div><dt class="text-gray-500">Dikeluarkan (pengajuan kurang)</dt><dd class="font-semibold">{{ count($preview['dataset']['excluded']) }}</dd></div>
                <div><dt class="text-gray-500">Belum pernah mengajukan</dt><dd class="font-semibold">{{ $preview['dataset']['without_applications'] }}</dd></div>
            </dl>
            <p class="mt-3 text-sm text-gray-500">Nilai K yang valid: 2 sampai {{ $preview['max_k'] }}.</p>
            @if ($preview['dataset']['without_history'] > 0)
                <p class="mt-2 text-sm text-warning-600">{{ $preview['dataset']['without_history'] }} pengajuan non-draft tidak memiliki riwayat workflow sehingga tidak dianalisis.</p>
            @endif
        </x-filament::section>
    @endif

    @if ($run)
        <x-filament::section heading="Hasil Analisis" description="Hasil K-Means aktual untuk run ini.">
            <dl class="grid grid-cols-2 gap-4 md:grid-cols-4 text-sm">
                <div><dt class="text-gray-500">Jumlah cluster (K)</dt><dd class="font-semibold">{{ $run->k }}</dd></div>
                <div><dt class="text-gray-500">Wilayah dianalisis</dt><dd class="font-semibold">{{ $run->n_clustered }}</dd></div>
                <div><dt class="text-gray-500">Silhouette Score</dt><dd class="font-semibold">{{ number_format($run->silhouette, 4, ',', '.') }}</dd></div>
                <div><dt class="text-gray-500">Inertia (WCSS)</dt><dd class="font-semibold">{{ number_format($run->inertia, 4, ',', '.') }}</dd></div>
            </dl>
            <p class="mt-3 text-sm">
                Silhouette {{ number_format($run->silhouette, 3, ',', '.') }} berarti: {{ $run->qualityLabel() }}.
                Nilai mendekati +1 menunjukkan pemisahan cluster yang baik; mendekati 0 menunjukkan wilayah antar-cluster tumpang tindih; mendekati -1 menunjukkan indikasi wilayah lebih dekat ke cluster lain. Nilai ini bukan standar kualitas universal.
            </p>

            <h3 class="mt-6 font-semibold">Karakteristik cluster (centroid, skala asli)</h3>
            <div class="overflow-x-auto">
                <table class="mt-2 w-full text-sm">
                    <thead><tr class="text-left text-gray-500"><th>Cluster</th><th>Wilayah</th><th>Revisi/pengajuan</th><th>Proporsi ditolak</th><th>Hari merespons revisi</th><th>Hari draft→diajukan</th></tr></thead>
                    <tbody>
                        @foreach ($run->centroids as $centroid)
                            <tr class="border-t">
                                <td class="py-1">{{ $centroid['cluster_label'] }}</td>
                                <td>{{ $centroid['size'] }}</td>
                                <td>{{ number_format($centroid['means']['avg_returns'], 2, ',', '.') }}</td>
                                <td>{{ number_format($centroid['means']['reject_rate'] * 100, 1, ',', '.') }}%</td>
                                <td>{{ number_format($centroid['means']['avg_resubmit_days'], 1, ',', '.') }}</td>
                                <td>{{ number_format($centroid['means']['avg_first_submit_days'], 1, ',', '.') }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>

            <h3 class="mt-6 font-semibold">Wilayah dan cluster</h3>
            <div class="overflow-x-auto">
                <table class="mt-2 w-full text-sm">
                    <thead><tr class="text-left text-gray-500"><th>Kelurahan/Desa</th><th>Kecamatan</th><th>Cluster</th><th>Pengajuan</th><th>Revisi/pengajuan</th><th>Ditolak</th><th>Hari draft→diajukan</th></tr></thead>
                    <tbody>
                        @foreach ($run->results->sortBy('village_name') as $result)
                            <tr class="border-t">
                                <td class="py-1">{{ $result->village_name }}</td>
                                <td>{{ $result->district_name }}</td>
                                <td>{{ $result->cluster_label }}</td>
                                <td>{{ $result->applications_count }}</td>
                                <td>{{ number_format($result->avg_returns, 2, ',', '.') }}</td>
                                <td>{{ number_format($result->reject_rate * 100, 0) }}%</td>
                                <td>{{ number_format($result->avg_first_submit_days, 1, ',', '.') }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </x-filament::section>
    @endif

    @if (count($runs) > 0)
        <x-filament::section heading="Riwayat analisis Anda" description="Setiap kali dijalankan, disimpan sebagai run terpisah untuk dibandingkan.">
            <div class="overflow-x-auto">
                <table class="w-full text-sm">
                    <thead><tr class="text-left text-gray-500"><th>Waktu</th><th>Periode</th><th>Min. pengajuan</th><th>K</th><th>Wilayah</th><th>Silhouette</th><th>Inertia</th></tr></thead>
                    <tbody>
                        @foreach ($runs as $saved)
                            <tr class="border-t">
                                <td class="py-1">{{ $saved->created_at->format('d/m/Y H:i') }}</td>
                                <td>{{ $saved->period_year ?? 'Semua' }}</td>
                                <td>{{ $saved->min_applications }}</td>
                                <td>{{ $saved->k }}</td>
                                <td>{{ $saved->n_clustered }}</td>
                                <td>{{ number_format($saved->silhouette, 4, ',', '.') }}</td>
                                <td>{{ number_format($saved->inertia, 4, ',', '.') }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </x-filament::section>
    @endif
</x-filament::page>
