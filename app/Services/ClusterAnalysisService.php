<?php

namespace App\Services;

use App\Enums\OrganizationUnitType;
use App\Models\ClusterResult;
use App\Models\ClusterRun;
use App\Models\User;
use Database\Seeders\WorkflowSimulationSeeder;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use InvalidArgumentException;

/**
 * Menjalankan analisis clustering manual atas permintaan pengguna.
 *
 * Dipanggil hanya dari aksi tombol "Jalankan Analisis". Tidak ada pemicu otomatis.
 */
class ClusterAnalysisService
{
    /** Minimum jumlah wilayah agar K-Means dan silhouette bermakna. */
    public const MIN_ELIGIBLE_REGIONS = 3;

    public const DEFAULT_SEED = 42;

    public function __construct(
        private readonly ClusterDatasetService $datasets,
        private readonly KMeansClusteringService $kmeans,
        private readonly SilhouetteScoreService $silhouette,
    ) {}

    /**
     * @return array{dataset: array<string, mixed>, max_k: int}
     */
    public function preview(User $user, ?int $periodYear, int $minApplications): array
    {
        $this->authorizeUser($user);

        $dataset = $this->datasets->build($periodYear, $minApplications);

        return ['dataset' => $dataset, 'max_k' => max(0, count($dataset['eligible']) - 1)];
    }

    public function run(User $user, ?int $periodYear, int $minApplications, int $k, int $seed = self::DEFAULT_SEED): ClusterRun
    {
        $this->authorizeUser($user);

        $dataset = $this->datasets->build($periodYear, $minApplications);
        $eligible = $dataset['eligible'];
        $eligibleCount = count($eligible);

        if ($eligibleCount < self::MIN_ELIGIBLE_REGIONS) {
            throw new InvalidArgumentException("Hanya {$eligibleCount} wilayah yang memenuhi syarat; minimal ".self::MIN_ELIGIBLE_REGIONS.' wilayah diperlukan.');
        }

        if ($k < 2 || $k > $eligibleCount - 1) {
            throw new InvalidArgumentException('Nilai K harus di antara 2 dan '.($eligibleCount - 1)." untuk {$eligibleCount} wilayah.");
        }

        $standardized = $this->datasets->standardize($eligible);
        $clustering = $this->kmeans->cluster($standardized['matrix'], $k, $seed);
        $silhouette = $this->silhouette->score($standardized['matrix'], $clustering['labels']);

        $labels = $this->orderLabels($clustering, $standardized['matrix'], $k);

        return DB::transaction(function () use ($user, $periodYear, $minApplications, $k, $seed, $dataset, $eligible, $standardized, $clustering, $silhouette, $labels) {
            $run = ClusterRun::query()->create([
                'user_id' => $user->id,
                'period_year' => $periodYear,
                // Data simulasi harus selalu tampil jelas sebagai SIMULASI, sama seperti clustering:run.
                'is_simulation' => WorkflowSimulationSeeder::exists(),
                'k' => $k,
                'silhouette' => round($silhouette['score'], 6),
                'quality' => $this->quality($silhouette['score']),
                'inertia' => round($clustering['inertia'], 6),
                'n_clustered' => count($eligible),
                'n_excluded' => count($dataset['excluded']),
                'n_without_applications' => $dataset['without_applications'],
                'min_applications' => $minApplications,
                'random_seed' => $seed,
                'algorithm_version' => KMeansClusteringService::ALGORITHM_VERSION,
                'feature_names' => ClusterDatasetService::FEATURES,
                'feature_configuration' => [
                    'features' => ClusterDatasetService::FEATURES,
                    'transforms' => $standardized['transforms'],
                    'means' => $standardized['means'],
                    'stds' => $standardized['stds'],
                    'medians' => $standardized['medians'],
                    'initialization' => 'k-means++',
                    'n_init' => KMeansClusteringService::N_INIT,
                    'distance' => 'euclidean',
                ],
                'centroids' => $this->centroidSummary($clustering, $standardized, $labels),
                'k_scores' => [],
            ]);

            $now = now();
            $rows = [];
            foreach ($eligible as $i => $row) {
                $rows[] = [
                    'id' => (string) Str::ulid(),
                    'cluster_run_id' => $run->id,
                    'village_id' => $row['village_id'],
                    'village_name' => $row['village_name'],
                    'district_name' => $row['district_name'],
                    'is_clustered' => true,
                    'cluster_index' => $labels['rank_of'][$clustering['labels'][$i]],
                    'cluster_label' => $labels['name_of'][$labels['rank_of'][$clustering['labels'][$i]]],
                    'applications_count' => $row['applications_count'],
                    'avg_returns' => $row['avg_returns'],
                    'reject_rate' => $row['reject_rate'],
                    'avg_resubmit_days' => $row['avg_resubmit_days'],
                    'avg_first_submit_days' => $row['avg_first_submit_days'],
                    'created_at' => $now,
                    'updated_at' => $now,
                ];
            }

            foreach (array_chunk($rows, 200) as $chunk) {
                ClusterResult::query()->insert($chunk);
            }

            return $run->load('results');
        });
    }

    /**
     * Urutkan cluster dari paling lancar (rata-rata z-score terendah) ke paling berat.
     *
     * @return array{rank_of: array<int, int>, name_of: list<string>}
     */
    private function orderLabels(array $clustering, array $matrix, int $k): array
    {
        $burden = array_fill(0, $k, 0.0);
        $size = array_fill(0, $k, 0);
        foreach ($clustering['labels'] as $i => $label) {
            $burden[$label] += array_sum($matrix[$i]) / count($matrix[$i]);
            $size[$label]++;
        }
        $average = [];
        for ($c = 0; $c < $k; $c++) {
            $average[$c] = $size[$c] > 0 ? $burden[$c] / $size[$c] : 0.0;
        }

        $order = array_keys($average);
        usort($order, fn (int $a, int $b) => $average[$a] <=> $average[$b] ?: $a <=> $b);

        $rankOf = [];
        foreach ($order as $rank => $original) {
            $rankOf[$original] = $rank;
        }

        $names = [];
        foreach (range(0, $k - 1) as $rank) {
            $names[$rank] = 'Kelompok '.($rank + 1);
        }

        return ['rank_of' => $rankOf, 'name_of' => $names];
    }

    /**
     * @return list<array{cluster_index: int, cluster_label: string, size: int, means: array<string, float>}>
     */
    private function centroidSummary(array $clustering, array $standardized, array $labels): array
    {
        $summary = [];
        $k = count($clustering['centroids']);
        for ($c = 0; $c < $k; $c++) {
            $rank = $labels['rank_of'][$c];
            $means = [];
            foreach (ClusterDatasetService::FEATURES as $j => $feature) {
                // Centroid dinyatakan dalam skala asli (sebelum z-score), agar mudah dibaca.
                $means[$feature] = round(
                    $clustering['centroids'][$c][$j] * $standardized['stds'][$j] + $standardized['means'][$j],
                    4
                );
            }
            $size = 0;
            foreach ($clustering['labels'] as $label) {
                $size += $label === $c ? 1 : 0;
            }
            $summary[] = [
                'cluster_index' => $rank,
                'cluster_label' => $labels['name_of'][$rank],
                'size' => $size,
                'means' => $means,
            ];
        }
        usort($summary, fn (array $a, array $b) => $a['cluster_index'] <=> $b['cluster_index']);

        return $summary;
    }

    private function quality(float $score): string
    {
        return match (true) {
            $score >= 0.5 => 'baik',
            $score >= 0.25 => 'lemah',
            default => 'tidak_bermakna',
        };
    }

    /**
     * Akses hanya untuk super admin atau admin tingkat kabupaten (pemeriksaan backend, bukan hanya sidebar).
     */
    private function authorizeUser(User $user): void
    {
        $allowed = $user->hasRole('super_admin')
            || ($user->hasRole('admin_kabupaten')
                && $user->organizationUnit?->type === OrganizationUnitType::REGENCY);

        if (! $allowed) {
            throw new AuthorizationException('Analisis clustering hanya dapat dijalankan oleh admin kabupaten.');
        }
    }
}
