<?php

namespace App\Services;

/**
 * Generator acak deterministik (xorshift64) agar hasil K-Means dapat direproduksi
 * dengan seed yang sama, tanpa bergantung pada state global mt_rand().
 */
class SeededRandom
{
    private int $state;

    public function __construct(int $seed)
    {
        // xorshift tidak boleh bernilai nol.
        $this->state = $seed === 0 ? 0x9E3779B97F4A7C15 : $seed;
    }

    public function nextInt(int $max): int
    {
        if ($max <= 0) {
            return 0;
        }

        return $this->nextRaw() % $max;
    }

    /** Bilangan pada rentang [0, 1). */
    public function nextFloat(): float
    {
        return (($this->nextRaw() >> 11) & 0x1FFFFFFFFFFFFF) / 9007199254740992.0;
    }

    private function nextRaw(): int
    {
        $x = $this->state;
        $x ^= $x << 13;
        $x ^= ($x >> 7) & 0x01FFFFFFFFFFFFFF;
        $x ^= $x << 17;
        $this->state = $x;

        return $x & PHP_INT_MAX;
    }
}
