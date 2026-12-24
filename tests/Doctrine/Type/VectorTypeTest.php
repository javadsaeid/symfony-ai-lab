<?php

namespace App\Tests\Doctrine\Type;

use App\Doctrine\Type\VectorType;
use Doctrine\DBAL\Platforms\AbstractPlatform;
use Doctrine\DBAL\Platforms\PostgreSQL120Platform;
use PHPUnit\Framework\TestCase;

final class VectorTypeTest extends TestCase
{
    private AbstractPlatform $platform;
    private VectorType $type;

    protected function setUp(): void
    {
        // The type ignores the platform; a real one is the simplest stub.
        $this->platform = new PostgreSQL120Platform();
        $this->type = new VectorType();
    }

    public function testConvertsArrayToDatabaseLiteral(): void
    {
        self::assertSame('[1.000000,-0.500000]', $this->type->convertToDatabaseValue([1, -0.5], $this->platform));
    }

    public function testConvertsDatabaseStringToFloatArray(): void
    {
        self::assertSame([0.1, 0.2], $this->type->convertToPHPValue('[0.1,0.2]', $this->platform));
    }

    public function testNullPassesThroughBothWays(): void
    {
        self::assertNull($this->type->convertToDatabaseValue(null, $this->platform));
        self::assertNull($this->type->convertToPHPValue(null, $this->platform));
    }

    public function testDeclarationPinsEmbeddingDimensions(): void
    {
        self::assertSame('vector(768)', $this->type->getSQLDeclaration([], $this->platform));
    }
}
