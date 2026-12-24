<?php

namespace App\Ai;

/**
 * STEP 10 LESSON — format floats as a pgvector literal: "[0.1,-0.2,...]".
 *
 * The `activity.embedding` column is mapped in the Activity entity
 * via the custom `vector` DBAL type (App\Doctrine\Type\VectorType,
 * which itself uses this formatter). The repository's similarity
 * search additionally binds this literal in raw SQL
 * (`embedding <=> :vector::vector`), because DQL has no `<=>`.
 * Formatting is strict:
 * empty/non-numeric/non-finite input is a programming error, not
 * something to silently coerce.
 */
final class VectorLiteral
{
    /**
     * @param array<int, mixed> $values
     *
     * @throws \InvalidArgumentException on empty, non-numeric or non-finite values
     */
    public static function format(array $values): string
    {
        if ([] === $values) {
            throw new \InvalidArgumentException('A vector needs at least one dimension.');
        }

        $parts = [];
        foreach ($values as $value) {
            if (!\is_int($value) && !\is_float($value)) {
                throw new \InvalidArgumentException('Vector values must be numbers.');
            }
            if (!is_finite((float) $value)) {
                throw new \InvalidArgumentException('Vector values must be finite.');
            }
            $parts[] = number_format((float) $value, 6, '.', '');
        }

        return '['.implode(',', $parts).']';
    }
}
