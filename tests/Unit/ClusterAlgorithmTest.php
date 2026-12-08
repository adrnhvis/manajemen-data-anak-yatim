<?php

namespace Tests\Unit;

use App\Services\ClusterDatasetService;
use App\Services\KMeansClusteringService;
use App\Services\SeededRandom;
use App\Services\SilhouetteScoreService;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class ClusterAlgorithmTest extends TestCase
{
    #[Test]
    public function euclidean_distance_is_correct(): void
    {
        $this->assertEqualsWithDelta(5.0, KMeansClusteringService::distance([0.0, 0.0], [3.0, 4.0]), 1e-9);
        $this->assertEqualsWithDelta(25.0, KMeansClusteringService::squaredDistance([0.0, 0.0], [3.0, 4.0]), 1e-9);
    }

    #[Test]
    public function kmeans_separates_two_well_defined_groups(): void
    {
        $points = [
            [0.0, 0.0], [0.1, 0.0], [0.0, 0.1], [0.1, 0.1],
            [10.0, 10.0], [10.1, 10.0], [10.0, 10.1], [10.1, 10.1],
        ];

        $result = (new KMeansClusteringService)->cluster($points, 2, 42);

        $labels = $result['labels'];
        $this->assertSame($labels[0], $labels[1]);
        $this->assertSame($labels[0], $labels[2]);
        $this->assertSame($labels[4], $labels[5]);
        $this->assertNotSame($labels[0], $labels[4]);
        // Tiap kelompok: 4 titik berjarak 0,05 per sumbu dari centroid -> 4 x (0,0025+0,0025) = 0,02; dua kelompok = 0,04.
        $this->assertEqualsWithDelta(0.04, $result['inertia'], 1e-6);
    }

    #[Test]
    public function kmeans_is_reproducible_for_the_same_seed(): void
    {
        $points = [];
        $rng = new SeededRandom(7);
        for ($i = 0; $i < 30; $i++) {
            $points[] = [$rng->nextFloat() * 4, $rng->nextFloat() * 4];
        }

        $service = new KMeansClusteringService;
        $first = $service->cluster($points, 3, 99);
        $second = $service->cluster($points, 3, 99);

        $this->assertSame($first['labels'], $second['labels']);
        $this->assertEqualsWithDelta($first['inertia'], $second['inertia'], 1e-9);
    }

    #[Test]
    public function kmeans_rejects_invalid_k(): void
    {
        $points = [[0.0], [1.0], [2.0], [3.0]];

        $this->expectException(InvalidArgumentException::class);
        (new KMeansClusteringService)->cluster($points, 4, 1); // k harus <= n-1
    }

    #[Test]
    public function kmeans_rejects_k_below_two(): void
    {
        $this->expectException(InvalidArgumentException::class);
        (new KMeansClusteringService)->cluster([[0.0], [1.0], [2.0]], 1, 1);
    }

    #[Test]
    public function silhouette_is_one_for_perfectly_separated_clusters(): void
    {
        $points = [[0.0, 0.0], [0.0, 0.1], [10.0, 10.0], [10.0, 10.1]];

        $result = (new SilhouetteScoreService)->score($points, [0, 0, 1, 1]);

        // Titik dekat (jarak 0,1) vs kelompok jauh (jarak ~14,1): s ~ 0,993.
        $this->assertGreaterThan(0.99, $result['score']);
        $this->assertLessThan(1.0, $result['score']);
    }

    #[Test]
    public function silhouette_matches_hand_computed_value(): void
    {
        // Dua cluster 1-dimensi: {0, 1} dan {2}. Titik 2 adalah singleton.
        // i=0: a=1, b=2 -> s=(2-1)/2=0.5
        // i=1: a=1, b=1 -> s=0
        // i=2: singleton -> s=0
        $result = (new SilhouetteScoreService)->score([[0.0], [1.0], [2.0]], [0, 0, 1]);

        $this->assertEqualsWithDelta(0.5 / 3, $result['score'], 1e-9);
        $this->assertEqualsWithDelta(0.5, $result['per_point'][0], 1e-9);
        $this->assertEqualsWithDelta(0.0, $result['per_point'][2], 1e-9);
    }

    #[Test]
    public function silhouette_rejects_single_cluster(): void
    {
        $this->expectException(InvalidArgumentException::class);
        (new SilhouetteScoreService)->score([[0.0], [1.0], [2.0]], [0, 0, 0]);
    }

    #[Test]
    public function silhouette_handles_identical_points_without_division_by_zero(): void
    {
        $result = (new SilhouetteScoreService)->score([[1.0], [1.0], [1.0], [1.0]], [0, 0, 1, 1]);

        $this->assertFalse(is_nan($result['score']));
        $this->assertEqualsWithDelta(0.0, $result['score'], 1e-9);
    }

    #[Test]
    public function standardization_centres_and_scales_each_feature(): void
    {
        $eligible = [
            ['village_id' => 'a', 'avg_returns' => 0.0, 'reject_rate' => 0.0, 'avg_resubmit_days' => 1.0, 'avg_first_submit_days' => 1.0],
            ['village_id' => 'b', 'avg_returns' => 2.0, 'reject_rate' => 0.5, 'avg_resubmit_days' => 3.0, 'avg_first_submit_days' => 3.0],
            ['village_id' => 'c', 'avg_returns' => 4.0, 'reject_rate' => 1.0, 'avg_resubmit_days' => 5.0, 'avg_first_submit_days' => 5.0],
        ];

        $dataset = app(ClusterDatasetService::class);
        $result = $dataset->standardize($eligible);

        $column = array_column($result['matrix'], 0);
        $this->assertEqualsWithDelta(0.0, array_sum($column) / 3, 1e-9);
        $this->assertEqualsWithDelta(1.0, array_sum(array_map(fn ($v) => $v * $v, $column)) / 3, 1e-9);
    }

    #[Test]
    public function missing_values_are_imputed_with_median_not_zero(): void
    {
        $eligible = [
            ['village_id' => 'a', 'avg_returns' => 1.0, 'reject_rate' => 0.1, 'avg_resubmit_days' => null, 'avg_first_submit_days' => 2.0],
            ['village_id' => 'b', 'avg_returns' => 2.0, 'reject_rate' => 0.2, 'avg_resubmit_days' => 4.0, 'avg_first_submit_days' => 2.0],
            ['village_id' => 'c', 'avg_returns' => 3.0, 'reject_rate' => 0.3, 'avg_resubmit_days' => 6.0, 'avg_first_submit_days' => 2.0],
        ];

        $result = app(ClusterDatasetService::class)->standardize($eligible);

        // Median kolom avg_resubmit_days (4,6) = 5, bukan nol.
        $this->assertEqualsWithDelta(5.0, $result['medians'][2], 1e-9);
    }

    #[Test]
    public function constant_feature_column_does_not_produce_nan(): void
    {
        $eligible = [
            ['village_id' => 'a', 'avg_returns' => 1.0, 'reject_rate' => 0.0, 'avg_resubmit_days' => 1.0, 'avg_first_submit_days' => 1.0],
            ['village_id' => 'b', 'avg_returns' => 2.0, 'reject_rate' => 0.0, 'avg_resubmit_days' => 2.0, 'avg_first_submit_days' => 2.0],
        ];

        $matrix = app(ClusterDatasetService::class)->standardize($eligible)['matrix'];

        foreach ($matrix as $row) {
            foreach ($row as $value) {
                $this->assertFalse(is_nan($value));
            }
        }
    }
}
