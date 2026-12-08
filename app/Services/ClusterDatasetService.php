<?php

namespace App\Services;

use App\Enums\ApplicationStatus;
use App\Models\Application;

/**
 * Menyiapkan dataset wilayah (kelurahan/desa) untuk K-Means.
 *
 * Unit analisis adalah wilayah, bukan anak. Hanya indikator agregat dari
 * WorkflowMetricsService yang dipakai; tidak ada data identitas anak/wali.
 */
class ClusterDatasetService
{
    /** Fitur clustering. Semuanya bersifat "makin besar makin berat beban administrasi". */
    public const FEATURES = ['avg_returns', 'reject_rate', 'avg_resubmit_days', 'avg_first_submit_days'];

    /** Fitur durasi memakai transformasi log1p sebelum standardisasi (distribusi miring). */
    private const LOG_FEATURES = ['avg_resubmit_days', 'avg_first_submit_days'];

    public function __construct(private readonly WorkflowMetricsService $metrics) {}

    /**
     * @return array{
     *     period_year: ?int,
     *     min_applications: int,
     *     villages_total: int,
     *     eligible: list<array<string, mixed>>,
     *     excluded: list<array<string, mixed>>,
     *     without_applications: int,
     *     without_history: int,
     *     applications_total: int,
     *     applications_final: int,
     *     applications_in_progress: int,
     *     applications_in_dataset: int,
     *     applications_in_progress_total: int,
     * }
     */
    public function build(?int $periodYear, int $minApplications): array
    {
        $metrics = $this->metrics->villageMetrics($periodYear, finalOnly: true);
        $rows = collect($metrics['rows']);

        $eligible = $rows->where('applications_count', '>=', $minApplications)->values();
        $excluded = $rows->where('applications_count', '<', $minApplications)->values();

        $summary = $this->applicationSummary($periodYear);

        return [
            'period_year' => $periodYear,
            'min_applications' => $minApplications,
            'villages_total' => $metrics['villages_total'],
            'eligible' => $eligible->all(),
            'excluded' => $excluded->all(),
            'without_applications' => $metrics['villages_total'] - $rows->count(),
            'without_history' => $metrics['without_history'],
            'applications_total' => $summary['total'],
            'applications_final' => $summary['final'],
            'applications_in_progress' => $summary['in_progress'],
            'applications_in_dataset' => (int) $eligible->sum('applications_count'),
        ];
    }

    /**
     * Ringkasan jumlah pengajuan untuk informasi dataset (tidak dipakai sebagai fitur).
     * Draft belum diajukan sehingga tidak dihitung sebagai "berjalan".
     *
     * @return array{total: int, final: int, in_progress: int}
     */
    private function applicationSummary(?int $periodYear): array
    {
        $query = Application::query()
            ->join('children', 'children.id', '=', 'applications.child_id')
            ->whereNull('children.deleted_at')
            ->whereNot('applications.status', ApplicationStatus::DRAFT->value)
            ->when($periodYear, fn ($q) => $q->where('applications.period_year', $periodYear));

        $total = (clone $query)->count();
        $final = (clone $query)
            ->whereIn('applications.status', [ApplicationStatus::VERIFIED->value, ApplicationStatus::REJECTED->value])
            ->count();

        return ['total' => $total, 'final' => $final, 'in_progress' => $total - $final];
    }

    /**
     * Mengubah baris wilayah menjadi matriks fitur, lalu memberi imputasi median dan standardisasi Z-score.
     *
     * @param  list<array<string, mixed>>  $eligible
     * @return array{matrix: list<list<float>>, means: list<float>, stds: list<float>, medians: list<float>, village_ids: list<string>, transforms: list<string>}
     */
    public function standardize(array $eligible): array
    {
        $dimensions = count(self::FEATURES);
        $n = count($eligible);

        $raw = [];
        foreach ($eligible as $row) {
            $raw[] = array_map(fn (string $f) => $row[$f] ?? null, self::FEATURES);
        }

        $medians = [];
        for ($j = 0; $j < $dimensions; $j++) {
            $column = array_values(array_filter(array_column($raw, $j), fn ($v) => $v !== null));
            $medians[$j] = $column === [] ? 0.0 : $this->median($column);
        }

        // Nilai kosong diimputasi median kolom (bukan nol), agar tidak mengubah arti indikator.
        $transformed = [];
        foreach ($raw as $i => $row) {
            for ($j = 0; $j < $dimensions; $j++) {
                $value = $row[$j] ?? $medians[$j];
                if (in_array(self::FEATURES[$j], self::LOG_FEATURES, true)) {
                    $value = log(1 + max(0.0, (float) $value));
                }
                $transformed[$i][$j] = (float) $value;
            }
        }

        $means = [];
        $stds = [];
        for ($j = 0; $j < $dimensions; $j++) {
            $column = array_column($transformed, $j);
            $mean = array_sum($column) / $n;
            $variance = array_sum(array_map(fn (float $v) => ($v - $mean) ** 2, $column)) / $n;
            $means[$j] = $mean;
            $stds[$j] = sqrt($variance);
        }

        $matrix = [];
        foreach ($transformed as $row) {
            $matrix[] = array_map(
                fn (int $j) => $stds[$j] > 0.0 ? ($row[$j] - $means[$j]) / $stds[$j] : 0.0,
                range(0, $dimensions - 1)
            );
        }

        return [
            'matrix' => $matrix,
            'means' => $means,
            'stds' => $stds,
            'medians' => $medians,
            'village_ids' => array_map(fn (array $row) => (string) $row['village_id'], $eligible),
            'transforms' => array_map(
                fn (string $f) => in_array($f, self::LOG_FEATURES, true) ? 'log1p + z-score' : 'z-score',
                self::FEATURES
            ),
        ];
    }

    /** @param  list<float|int>  $values */
    private function median(array $values): float
    {
        sort($values);
        $count = count($values);
        $middle = intdiv($count, 2);

        return $count % 2 === 0
            ? ($values[$middle - 1] + $values[$middle]) / 2
            : (float) $values[$middle];
    }
}
