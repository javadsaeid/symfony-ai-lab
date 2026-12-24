<?php

namespace App\Ai;

use App\Repository\CompanyRepository;
use Symfony\AI\Agent\AgentInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * STEP 8 LESSON — free text in, typed PHP object out.
 *
 * This tiny service is the only place that knows how to call the
 * "deal_drafter" agent. Controllers and commands ask it for a DealDraft
 * and never see prompts or JSON.
 *
 * Why a SEPARATE agent (ai.agent.deal_drafter, configured in ai.yaml)?
 *  - the default chat agent has TOOLS; structured output + tools is a
 *    confusing mix for small local models (and Ollama's JSON-schema
 *    `format` does not combine with tool calling)
 *  - extraction wants its own short system prompt and no conversation
 *
 * `response_format => DealDraft::class` is the whole magic:
 *   - Symfony AI derives a JSON Schema from DealDraft and sends it as
 *     Ollama's `format` → the model MUST return JSON shaped like DealDraft
 *   - the reply is deserialized into a DealDraft instance and validated;
 *     a failed constraint throws ValidationException
 */
final class DealDrafter
{
    public function __construct(
        // The bundle creates one service per configured agent:
        // ai.agent.<name>. We pick ours by id.
        #[Autowire(service: 'ai.agent.deal_drafter')]
        private readonly AgentInterface $drafter,
        // Used only to give the model context: the company names that
        // already exist in the CRM, so it prefers exact matches.
        private readonly CompanyRepository $companies,
    ) {
    }

    /**
     * @param string $note free text from the sales rep
     *
     * @throws \Symfony\AI\Platform\Exception\ValidationException when the
     *         model returns something that violates the DTO constraints
     */
    public function draft(string $note): DealDraft
    {
        // The model has no clock and no database — supply the context it
        // needs IN THE PROMPT, every single time.
        $today = (new \DateTimeImmutable())->format('Y-m-d');
        $known = implode(', ', array_map(
            static fn ($company): string => $company->getName(),
            $this->companies->findAll(),
        ));

        $prompt = \sprintf(
            "Today is %s.\nKnown CRM companies: %s.\nSales note: %s",
            $today,
            $known,
            $note,
        );

        /** @var DealDraft $draft — guaranteed by response_format + validation */
        $draft = $this->drafter->call($prompt, ['response_format' => DealDraft::class])->getContent();

        return $draft;
    }
}
