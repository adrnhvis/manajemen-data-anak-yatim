<?php

namespace App\Services;

use InvalidArgumentException;

/**
 * K-Means (Lloyd) dengan inisialisasi K-Means++ dan beberapa percobaan acak.
 *
 * Berjalan deterministik untuk seed yang sama. Jarak yang dipakai adalah Euclidean.
 * Input harus sudah distandardisasi oleh pemanggil (lihat ClusterDatasetService).
 */
class KMeansClusteringService
{
    public const ALGORITHM_VERSION = 'kmeans-php-1.0';

    public const MAX_ITERATIONS = 300;

    public const TOLERANCE = 1e-6;

    public const N_INIT = 10;

    /**
     * @param  list<list<float>>  $points  matriks [n][d] yang sudah distandardisasi
     * @return array{labels: list<int>, centroids: list<list<float>>, inertia: float, seed: int}
     */
    public function cluster(array $points, int $k, int $seed): array
    {
        $n = count($points);
        if ($k < 2 || $k > $n - 1) {
            throw new InvalidArgumentException("Nilai k={$k} tidak valid untuk {$n} data (harus 2 <= k <= n-1).");
        }

        $rng = new SeededRandom($seed);
        $best = null;

        for ($attempt = 0; $attempt < self::N_INIT; $attempt++) {
            $run = $this->runOnce($points, $k, $rng);
            if ($best === null || $run['inertia'] < $best['inertia']) {
                $best = $run;
            }
        }

        $best['seed'] = $seed;

        return $best;
    }

    /**
     * @param  list<list<float>>  $points
     * @return array{labels: list<int>, centroids: list<list<float>>, inertia: float}
     */
    private function runOnce(array $points, int $k, SeededRandom $rng): array
    {
        $centroids = $this->initPlusPlus($points, $k, $rng);
        $labels = array_fill(0, count($points), 0);

        for ($iteration = 0; $iteration < self::MAX_ITERATIONS; $iteration++) {
            $labels = $this->assign($points, $centroids);
            $updated = $this->recomputeCentroids($points, $labels, $k, $centroids);

            $shift = 0.0;
            foreach ($centroids as $c => $centroid) {
                $shift = max($shift, self::distance($centroid, $updated[$c]));
            }
            $centroids = $updated;

            if ($shift <= self::TOLERANCE) {
                break;
            }
        }

        $labels = $this->assign($points, $centroids);
        $inertia = 0.0;
        foreach ($points as $i => $point) {
            $inertia += self::squaredDistance($point, $centroids[$labels[$i]]);
        }

        return ['labels' => $labels, 'centroids' => $centroids, 'inertia' => $inertia];
    }

    /**
     * @param  list<list<float>>  $points
     * @return list<list<float>>
     */
    private function initPlusPlus(array $points, int $k, SeededRandom $rng): array
    {
        $n = count($points);
        $centroids = [$points[$rng->nextInt($n)]];
        $minSquared = array_map(fn (array $p) => self::squaredDistance($p, $centroids[0]), $points);

        while (count($centroids) < $k) {
            $total = array_sum($minSquared);
            if ($total <= 0.0) {
                // Semua titik identik dengan centroid yang ada; pilih titik apa pun secara deterministik.
                $centroids[] = $points[$rng->nextInt($n)];
            } else {
                $target = $rng->nextFloat() * $total;
                $cumulative = 0.0;
                $chosen = $n - 1;
                foreach ($minSquared as $i => $d) {
                    $cumulative += $d;
                    if ($cumulative >= $target) {
                        $chosen = $i;
                        break;
                    }
                }
                $centroids[] = $points[$chosen];
            }

            $newest = end($centroids);
            foreach ($points as $i => $point) {
                $minSquared[$i] = min($minSquared[$i], self::squaredDistance($point, $newest));
            }
        }

        return $centroids;
    }

    /**
     * @param  list<list<float>>  $points
     * @param  list<list<float>>  $centroids
     * @return list<int>
     */
    private function assign(array $points, array $centroids): array
    {
        $labels = [];
        foreach ($points as $point) {
            $bestIndex = 0;
            $bestDistance = INF;
            foreach ($centroids as $c => $centroid) {
                $d = self::squaredDistance($point, $centroid);
                if ($d < $bestDistance) {
                    $bestDistance = $d;
                    $bestIndex = $c;
                }
            }
            $labels[] = $bestIndex;
        }

        return $labels;
    }

    /**
     * Cluster kosong dipertahankan di posisi centroid lamanya agar tidak menghilangkan indeks cluster.
     *
     * @param  list<list<float>>  $points
     * @param  list<int>  $labels
     * @param  list<list<float>>  $previous
     * @return list<list<float>>
     */
    private function recomputeCentroids(array $points, array $labels, int $k, array $previous): array
    {
        $dimensions = count($points[0]);
        $sums = array_fill(0, $k, array_fill(0, $dimensions, 0.0));
        $counts = array_fill(0, $k, 0);

        foreach ($points as $i => $point) {
            $c = $labels[$i];
            $counts[$c]++;
            foreach ($point as $j => $value) {
                $sums[$c][$j] += $value;
            }
        }

        $centroids = [];
        for ($c = 0; $c < $k; $c++) {
            $centroids[] = $counts[$c] === 0
                ? $previous[$c]
                : array_map(fn (float $sum) => $sum / $counts[$c], $sums[$c]);
        }

        return $centroids;
    }

    /** @param  list<float>  $a  @param  list<float>  $b */
    public static function squaredDistance(array $a, array $b): float
    {
        $sum = 0.0;
        foreach ($a as $j => $value) {
            $diff = $value - $b[$j];
            $sum += $diff * $diff;
        }

        return $sum;
    }

    /** @param  list<float>  $a  @param  list<float>  $b */
    public static function distance(array $a, array $b): float
    {
        return sqrt(self::squaredDistance($a, $b));
    }
}
