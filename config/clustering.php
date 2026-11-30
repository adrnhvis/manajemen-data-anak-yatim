<?php

return [
    'python_binary' => env('CLUSTERING_PYTHON_BINARY', PHP_OS_FAMILY === 'Windows' ? 'python' : 'python3'),
    'timeout_seconds' => 120,
    'min_applications_per_village' => 5,
    'min_eligible_villages' => 10,
    'k_min' => 2,
    'k_max' => 6,
];
