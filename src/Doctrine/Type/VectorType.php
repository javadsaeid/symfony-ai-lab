<?php

declare(strict_types=1);

namespace App\Doctrine\Type;

use App\Ai\TextEmbedder;
use App\Ai\VectorLiteral;
use Doctrine\DBAL\Platforms\AbstractPlatform;
use Doctrine\DBAL\Types\Type;

/**
 * STEP 10 LESSON — a minimal custom DBAL type for pgvector columns.
 *
 * Doctrine ORM ships no pgvector type, so without this class the
 * `activity.embedding` column is "unknown" to Doctrine: schema
 * validation crashes with `Unknown database type "vector"` and
 * migrations:diff cannot reason about the column. Registering the
 * type (config/packages/doctrine.yaml: dbal.types.vector) and
 * mapping it on the entity fixes both.
 *
 * The dimension is fixed to the embedding model's (768 for
 * nomic-embed-text) — changing models means changing this type,
 * the migration, and re-embedding, in that order.
 *
 * PHP representation: list<float>|null. Database representation:
 * the pgvector text literal "[0.1,-0.2,...]" (see VectorLiteral).
 * Note the custom SQL for the `<=>` distance operator still lives
 * in ActivityRepository::findSimilarByEmbedding() — DQL cannot
 * express it, custom types or not.
 */
final class VectorType extends Type
{
    public function getSQLDeclaration(array $column, AbstractPlatform $platform): string
    {
        return \sprintf('vector(%d)', TextEmbedder::DIMENSIONS);
    }

    public function convertToDatabaseValue(mixed $value, AbstractPlatform $platform): ?string
    {
        if (null === $value) {
            return null;
        }
        if (\is_string($value)) {
            return $value;
        }
        if (\is_array($value)) {
            return VectorLiteral::format($value);
        }

        throw new \InvalidArgumentException('Vector values must be an array of numbers, a vector literal string, or null.');
    }

    /**
     * @return list<float>|null
     */
    public function convertToPHPValue(mixed $value, AbstractPlatform $platform): ?array
    {
        if (null === $value) {
            return null;
        }
        if (\is_array($value)) {
            return array_map('floatval', $value);
        }
        if (\is_string($value)) {
            $trimmed = trim($value, " []");
            if ('' === $trimmed) {
                return [];
            }

            return array_map('floatval', explode(',', $trimmed));
        }

        throw new \InvalidArgumentException('Cannot convert value to a vector array.');
    }
}
