<?php

namespace App\Agent\Tool;

use App\Repository\CompanyRepository;
use Symfony\AI\Agent\Toolbox\Attribute\AsTool;

/**
 * STEP 7 — search the real `company` table.
 *
 * Returns a compact list so the model can see ALL candidates at once and
 * pick the right one (or ask the user to clarify) BEFORE loading a full
 * profile with another tool call.
 */
#[AsTool(
    name: 'find_companies',
    description: 'Searches CRM companies by (partial) name or industry, e.g. query "acme" '
        .'or "logistics". Returns matching companies with industry, website and how many '
        .'contacts/deals they have. First tool to use when the user names a customer.',
)]
final class CompanySearchTool
{
    public function __construct(private readonly CompanyRepository $companies)
    {
    }

    public function __invoke(string $query): string
    {
        $matches = $this->companies->search($query);

        if (!$matches) {
            // Helpful error → the model can correct itself instead of inventing data
            return \sprintf('No company matches "%s". Try a shorter or different query.', $query);
        }

        $lines = [];
        foreach ($matches as $company) {
            $lines[] = \sprintf(
                '- %s | industry: %s | website: %s | contacts: %d | deals: %d',
                $company->getName(),
                $company->getIndustry() ?? 'unknown',
                $company->getWebsite() ?? '-',
                $company->getContacts()->count(),   // lazy-loads the collection
                $company->getDeals()->count(),
            );
        }

        return \sprintf("%d match(es):\n%s", count($matches), implode("\n", $lines));
    }
}
