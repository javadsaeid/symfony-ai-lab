<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Step 10 — pgvector: enable the extension and add the embedding column.
 *
 * Hand-written on purpose: `diff` could generate the ALTER (the column
 * is mapped via the custom `vector` DBAL type), but not the
 * `CREATE EXTENSION` — and hand-writing makes the 768-dimension choice
 * explicit. With the type registered in doctrine.yaml (`dbal.types`
 * + `dbal.mapping_types`), `doctrine:schema:validate` passes and a
 * follow-up `migrations:diff` correctly reports no changes; without
 * that registration both crash with `Unknown database type "vector"`.
 */
final class Version20261224120000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Step 10: pgvector extension + activity.embedding vector(768)';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('CREATE EXTENSION IF NOT EXISTS vector');
        // 768 = dimensions of nomic-embed-text (TextEmbedder::DIMENSIONS).
        // Changing the embedding model means a new column dimension here.
        $this->addSql('ALTER TABLE activity ADD COLUMN embedding vector(768) DEFAULT NULL');
        // No index yet: exact cosine scan is fine for a handful of notes.
        // At real scale add e.g.:
        // CREATE INDEX idx_activity_embedding_hnsw
        //   ON activity USING hnsw (embedding vector_cosine_ops);
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE activity DROP COLUMN embedding');
        $this->addSql('DROP EXTENSION IF EXISTS vector');
    }
}
