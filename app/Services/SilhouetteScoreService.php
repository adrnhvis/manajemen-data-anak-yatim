<?php

namespace App\Services;

use InvalidArgumentException;

/**
 * Silhouette Score (Rousseeuw, 1987) berdasarkan label cluster hasil K-Means.
 *
 * s(i) = (b(i) - a(i)) / max(a(i), b(i)); titik pada cluster singleton bernilai 0.
 */
class SilhouetteScoreService
{
    /**
     * @param  list<list<float>>  $points  matriks [n][d] yang sudah distandardisasi
     * @param  list<int>  $labels
     * @return array{score: float, per_point: list<float>}
     */
    public function score(array $points, array $labels): array
    {
        $n = count($points);
        if (count($labels) !== $n) {
            throw new InvalidArgumentException('Jumlah label tidak sama dengan jumlah data.');
        }

        $clusterSizes = array_count_values($labels);
        if (count($clusterSizes) < 2) {
            throw new InvalidArgumentException('Silhouette Score memerlukan minimal 2 cluster.');
        }

        $perPoint = [];
        for ($i = 0; $i < $n; $i++) {
            $own = $labels[$i];
            if ($clusterSizes[$own] === 1) {
                $perPoint[] = 0.0;

                continue;
            }

            $sumByCluster = [];
            for ($j = 0; $j < $n; $j++) {
                if ($i === $j) {
                    continue;
                }
                $sumByCluster[$labels[$j]] = ($sumByCluster[$labels[$j]] ?? 0.0)
                    + KMeansClusteringService::distance($points[$i], $points[$j]);
            }

            $a = $sumByCluster[$own] / ($clusterSizes[$own] - 1);

            $b = INF;
            foreach ($sumByCluster as $cluster => $sum) {
                if ($cluster !== $own) {
                    $b = min($b, $sum / $clusterSizes[$cluster]);
                }
            }

            $denominator = max($a, $b);
            $perPoint[] = $denominator > 0.0 ? ($b - $a) / $denominator : 0.0;
        }

        return [
            'score' => array_sum($perPoint) / $n,
            'per_point' => $perPoint,
        ];
    }
}
