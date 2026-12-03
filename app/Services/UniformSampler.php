<?php

namespace App\Services;

use Closure;

class UniformSampler
{
    public function choose(array $candidates, int $count, ?Closure $integer = null): array
    {
        $integer ??= random_int(...);
        $last = count($candidates) - 1;

        for ($i = 0; $i < $count; $i++) {
            $index = $integer($i, $last);
            [$candidates[$i], $candidates[$index]] = [$candidates[$index], $candidates[$i]];
        }

        return array_slice($candidates, 0, $count);
    }
}
