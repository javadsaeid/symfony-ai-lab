<?php

namespace App\Tests\Ai;

use App\Ai\VectorLiteral;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class VectorLiteralTest extends TestCase
{
    public function testFormatsPgvectorLiteral(): void
    {
        self::assertSame('[1.000000,-0.500000,0.250000]', VectorLiteral::format([1, -0.5, 0.25]));
    }

    /** @return iterable<string, array{0: array<int, mixed>}> */
    public static function invalidVectors(): iterable
    {
        yield 'empty' => [[]];
        yield 'non-numeric' => [['0.1']];
        yield 'nan' => [[\NAN]];
        yield 'infinite' => [[\INF]];
    }

    #[DataProvider('invalidVectors')]
    public function testRejectsInvalidVectors(array $values): void
    {
        $this->expectException(\InvalidArgumentException::class);

        VectorLiteral::format($values);
    }
}
