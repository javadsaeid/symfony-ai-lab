<?php

namespace App\Agent\Tool;

use App\Repository\ActivityRepository;
use App\Repository\CompanyRepository;
use App\Repository\ContactRepository;
use Symfony\AI\Agent\Toolbox\Attribute\AsTool;

/**
 * STEP 7 — the "deep dive" tool: everything about ONE company.
 *
 * Notice what this tool does NOT do: it doesn't accept an ID. The model
 * only ever knows human names ("acme"), so we resolve the name ourselves
 * with find_companies-style matching and return a friendly error if the
 * name is ambiguous or unknown.
 */
#[AsTool(
    name: 'company_profile',
    description: 'Loads the full CRM profile of ONE company: industry, website, all contacts, '
        .'all deals with stages and values, and the recent activity timeline (calls, emails, '
        .'meetings with notes). Use after find_companies when you need details, summaries or '
        .'"what happened lately" answers about a specific customer.',
)]
final class CompanyProfileTool
{
    public function __construct(
        private readonly CompanyRepository $companies,
        private readonly ContactRepository $contacts,
        private readonly ActivityRepository $activities,
    ) {
    }

    public function __invoke(string $company): string
    {
        // Resolve the human name → entity (first match of our own search)
        $matches = $this->companies->search($company);
        if (!$matches) {
            return \sprintf('No company named "%s" in the CRM. Use find_companies to list candidates.', $company);
        }

        $found = $matches[0];
        $name = $found->getName();

        // Ambiguity check — better to ask than to guess wrong
        if (\count($matches) > 1 && 0 !== strcasecmp($name, $company)) {
            $others = array_map(static fn ($c) => $c->getName(), $matches);

            return \sprintf(
                '"%s" matches %d companies (%s). Ask the user which one, or retry with the exact name.',
                $company, count($matches), implode(', ', $others),
            );
        }

        $lines = [\sprintf('COMPANY: %s', $name)];
        $lines[] = \sprintf('Industry: %s | Website: %s | Created: %s',
            $found->getIndustry() ?? 'unknown',
            $found->getWebsite() ?? '-',
            $found->getCreatedAt()->format('Y-m-d'),
        );

        $lines[] = '';
        $lines[] = 'CONTACTS:';
        foreach ($this->contacts->findByCompany($found->getId()) as $contact) {
            $lines[] = \sprintf('- %s <%s>%s',
                $contact->getFullName(),
                $contact->getEmail(),
                $contact->getPhone() ? ' | '.$contact->getPhone() : '',
            );
        }

        $lines[] = '';
        $lines[] = 'DEALS:';
        foreach ($found->getDeals() as $deal) {
            $lines[] = \sprintf('- [%s] %s — €%s%s',
                $deal->getStage(),
                $deal->getTitle(),
                $deal->getValue(),
                $deal->getExpectedCloseDate() ? ' (close '.$deal->getExpectedCloseDate()->format('Y-m-d').')' : '',
            );
        }

        // Free-text notes — the richest input for summaries ("what happened lately?")
        $lines[] = '';
        $lines[] = 'RECENT ACTIVITIES:';
        $timeline = $this->activities->timelineForAi($found->getId(), 10);
        foreach ($timeline as $entry) {
            $lines[] = '- '.$entry;
        }

        if (!$timeline) {
            $lines[] = '- none logged';
        }

        return implode("\n", $lines);
    }
}
