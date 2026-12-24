<?php

namespace App\Ai;

use App\Entity\Deal;
use Symfony\AI\Platform\Contract\JsonSchema\Attribute\Schema;
use Symfony\Component\Validator\Constraints as Assert;

/**
 * STEP 8 LESSON — the "contract" between the model and our code.
 *
 * When we call the agent with `['response_format' => DealDraft::class]`,
 * Symfony AI does TWO things with this class:
 *
 *   1. BEFORE the call: reflects this class into a JSON Schema and sends
 *      it to the model (Ollama's `format` parameter). The model's answer
 *      is *constrained* to match that schema — no free text, no extra keys.
 *
 *   2. AFTER the call: deserializes the JSON into an instance of THIS
 *      class and runs Symfony Validator on it. A bad answer (empty title,
 *      negative value, unknown stage) throws ValidationException — we
 *      never get to persist garbage.
 *
 * The `#[Schema(description: ...)]` strings are prompt engineering: they
 * become the JSON Schema `description` the model reads. Write them as
 * instructions, not as documentation.
 *
 * Rules for this DTO:
 *  - simple, flat fields the model can fill reliably
 *  - plain public properties (no constructor needed — the Serializer sets them)
 *  - nullable = a plain string with "" for "missing" (some local models
 *    struggle with JSON-schema `type: ["string", "null"]`)
 */
final class DealDraft
{
    #[Assert\NotBlank]
    #[Assert\Length(min: 3, max: 140)]
    #[Schema(description: 'Short, human-friendly title for the opportunity, e.g. "Warehouse automation project". Max 140 characters.')]
    public string $title = '';

    #[Assert\NotBlank]
    #[Assert\Length(max: 120)]
    #[Schema(description: 'Name of the customer company exactly as named by the user. If one of the known CRM companies is meant, use that exact name.')]
    public string $company = '';

    #[Assert\PositiveOrZero]
    #[Schema(
        description: 'Deal value in EUR as a number without currency symbol: "50k" means 50000, "€12,500" means 12500. Use 0 when no amount is mentioned.',
        example: 50000,
    )]
    public float $value = 0.0;

    /**
     * Locked to the same allowed list as Deal::STAGES — the schema gets
     * an `enum`, so the model literally cannot invent a sixth stage.
     */
    #[Assert\Choice(choices: Deal::STAGES)]
    #[Schema(description: 'Pipeline stage of this opportunity.', enum: Deal::STAGES)]
    public string $stage = 'lead';

    #[Assert\Date]
    #[Assert\Regex(pattern: '/^\d{4}-\d{2}-\d{2}$|^$/')]
    #[Schema(description: 'Expected close date as ISO "YYYY-MM-DD", or an empty string "" when the user did not mention a date. For a vague month like "March", use the last day of that month in the nearest future.')]
    public string $closeDate = '';

    /**
     * Convert the AI-friendly fields into the formats Doctrine expects.
     * Called only AFTER validation has passed.
     *
     * @return array{title: string, company: string, value: string, stage: string, closeDate: ?\DateTimeImmutable}
     */
    public function toArray(): array
    {
        return [
            'title' => $this->title,
            'company' => $this->company,
            'value' => number_format($this->value, 2, '.', ''),   // "50000.00" for NUMERIC(10,2)
            'stage' => $this->stage,
            'closeDate' => '' !== $this->closeDate
                ? \DateTimeImmutable::createFromFormat('!Y-m-d', $this->closeDate)
                : null,
        ];
    }
}
