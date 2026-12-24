<?php

namespace App\Controller;

use App\Ai\DealDraft;
use App\Ai\DealDrafter;
use App\Crm\DealIntake;
use Symfony\AI\Platform\Exception\ValidationException;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Component\Validator\ConstraintViolationInterface;
use Symfony\Component\Validator\Validator\ValidatorInterface;

/**
 * STEP 8 LESSON — the WRITE side: free text → typed draft → human confirm → row.
 *
 * Two JSON endpoints:
 *   POST /crm/deal/draft    { note }   → model fills a DealDraft. NOTHING is saved.
 *   POST /crm/deal/confirm  { fields } → validate again, then INSERT the deal.
 *
 * Why two steps? "Human in the loop": an LLM can misread a price or invent
 * a date. Showing the draft as an editable form lets a person correct it
 * before anything touches the database. The confirm endpoint re-validates
 * because it must never trust its input — even its own frontend.
 */
final class DealIntakeController
{
    public function __construct(
        private readonly DealDrafter $drafter,
        private readonly DealIntake $intake,
        private readonly ValidatorInterface $validator,
        private readonly UrlGeneratorInterface $urlGenerator,
    ) {
    }

    #[Route('/crm/deal/draft', name: 'app_crm_deal_draft', methods: ['POST'])]
    public function draft(Request $request): JsonResponse
    {
        $payload = json_decode($request->getContent(), true);
        $note = \is_array($payload) ? trim((string) ($payload['note'] ?? '')) : '';

        if ('' === $note) {
            return new JsonResponse(['error' => 'Please write a short sales note first.'], 400);
        }

        try {
            $draft = $this->drafter->draft($note);
        } catch (ValidationException $e) {
            // The model returned JSON, but it broke a DTO constraint
            // (e.g. empty title or negative value). Nothing was saved.
            return new JsonResponse([
                'error' => 'The model draft failed validation. Try rephrasing the note.',
                'violations' => $this->describe($e->getViolations()),
            ], 422);
        } catch (\Throwable $e) {
            // Platform/transport failure, e.g. Ollama is not running.
            return new JsonResponse(['error' => 'AI request failed: '.$e->getMessage()], 502);
        }

        // Plain array, safe to send back to the browser.
        return new JsonResponse([
            'title' => $draft->title,
            'company' => $draft->company,
            'value' => $draft->value,
            'stage' => $draft->stage,
            'closeDate' => $draft->closeDate,
        ]);
    }

    #[Route('/crm/deal/confirm', name: 'app_crm_deal_confirm', methods: ['POST'])]
    public function confirm(Request $request): JsonResponse
    {
        $payload = json_decode($request->getContent(), true);
        if (!\is_array($payload)) {
            return new JsonResponse(['error' => 'Invalid JSON body.'], 400);
        }

        // The SAME DTO validates BOTH paths: model output AND human edits.
        // Constraints live in DealDraft; the validator enforces them here.
        $draft = new DealDraft();
        $draft->title = trim((string) ($payload['title'] ?? ''));
        $draft->company = trim((string) ($payload['company'] ?? ''));
        // Non-numeric value → -1 so PositiveOrZero reports a clear error.
        $draft->value = is_numeric($payload['value'] ?? null) ? (float) $payload['value'] : -1.0;
        $draft->stage = (string) ($payload['stage'] ?? '');
        $draft->closeDate = trim((string) ($payload['closeDate'] ?? ''));

        $violations = $this->validator->validate($draft);
        if (\count($violations) > 0) {
            return new JsonResponse([
                'error' => 'Please fix the highlighted fields.',
                'violations' => $this->describe($violations),
            ], 422);
        }

        $deal = $this->intake->save($draft);
        $company = $deal->getCompany();

        return new JsonResponse([
            'ok' => true,
            'dealId' => $deal->getId(),
            'title' => $deal->getTitle(),
            'company' => $company->getName(),
            'companyUrl' => $this->urlGenerator->generate('app_crm_company', ['id' => $company->getId()]),
            'stage' => $deal->getStage(),
            'value' => $deal->getValue(),
        ], 201);
    }

    /**
     * Turn validator violations into a list the JS UI can display.
     *
     * @param iterable<ConstraintViolationInterface> $violations
     *
     * @return list<array{field: string, message: string}>
     */
    private function describe(iterable $violations): array
    {
        $out = [];
        foreach ($violations as $violation) {
            $out[] = [
                'field' => $violation->getPropertyPath(),
                'message' => (string) $violation->getMessage(),
            ];
        }

        return $out;
    }
}
