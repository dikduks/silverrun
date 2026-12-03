<?php

namespace Tests\Unit;

use App\Services\UniformSampler;
use PHPUnit\Framework\TestCase;

class UniformSamplerTest extends TestCase
{
    public function test_every_candidate_is_reachable_and_batches_do_not_repeat(): void
    {
        $sampler = new UniformSampler;
        $candidates = [15, 20, 42, 91];
        foreach ($candidates as $index => $candidate) {
            self::assertSame([$candidate], $sampler->choose($candidates, 1, fn () => $index));
        }
        self::assertSame([91, 15, 20, 42], $sampler->choose($candidates, 4, fn ($min, $max) => $max));
        self::assertSame($candidates, $sampler->choose($candidates, 4, fn ($min) => $min));
    }
}
