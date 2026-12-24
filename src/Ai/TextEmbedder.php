<?php

namespace App\Ai;

use Symfony\AI\Platform\PlatformInterface;
use Symfony\AI\Platform\Vector\VectorInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * STEP 10 LESSON — text in, vector out, via the Symfony AI platform.
 *
 * No hand-rolled HTTP: the Ollama platform already speaks embeddings.
 * When the model (`nomic-embed-text`) declares the EMBEDDINGS capability
 * (its /api/show metadata), invoking it with a plain string returns a
 * VectorResult instead of text — see OllamaModelCatalog + OllamaClient
 * in the platform bridge. Agents chat; platforms embed. Same pipe.
 *
 * The model must be pulled once:
 *   docker compose exec ollama ollama pull nomic-embed-text
 */
class TextEmbedder
{
    public const MODEL = 'nomic-embed-text';

    /** nomic-embed-text produces 768-dimensional vectors; the DB column matches. */
    public const DIMENSIONS = 768;

    public function __construct(
        // PlatformInterface, not ProviderInterface: in dev/debug the
        // ai.platform.ollama service is decorated with TraceablePlatform,
        // which only implements the broader PlatformInterface contract.
        #[Autowire(service: 'ai.platform.ollama')]
        private readonly PlatformInterface $platform,
    ) {
    }

    /**
     * @return list<float> exactly self::DIMENSIONS numbers
     *
     * @throws \RuntimeException when the provider returns no usable vector
     *                           (model not pulled, wrong model, Ollama down)
     */
    public function embed(string $text): array
    {
        // Platform invoke() is lazy: DeferredResult ->getResult()
        // converts the raw response (a VectorResult for embeddings).
        $vectors = $this->platform->invoke(self::MODEL, $text)->getResult()->getContent();

        if (!\is_array($vectors) || [] === $vectors || !$vectors[0] instanceof VectorInterface) {
            throw new \RuntimeException(\sprintf(
                'Embedding model "%s" returned no vector. Is it pulled? (docker compose exec ollama ollama pull %s)',
                self::MODEL,
                self::MODEL,
            ));
        }

        $data = $vectors[0]->getData();

        if (self::DIMENSIONS !== \count($data)) {
            throw new \RuntimeException(\sprintf(
                'Expected a %d-dimensional vector from "%s", got %d. Re-embed after changing models (crm:embed-activities --force) and keep the DB column dimension in sync (see the Step 10 migration).',
                self::DIMENSIONS,
                self::MODEL,
                \count($data),
            ));
        }

        return array_values($data);
    }
}
