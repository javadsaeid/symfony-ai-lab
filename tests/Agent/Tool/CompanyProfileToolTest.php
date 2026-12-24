<?php

namespace App\Tests\Agent\Tool;

use App\Agent\Tool\CompanyProfileTool;
use App\Entity\Company;
use App\Repository\ActivityRepository;
use App\Repository\CompanyRepository;
use App\Repository\ContactRepository;
use PHPUnit\Framework\TestCase;

final class CompanyProfileToolTest extends TestCase
{
    public function testUnknownCompanyReturnsHelpfulMessage(): void
    {
        $companies = $this->createMock(CompanyRepository::class);
        $companies->method('search')->with('Nope')->willReturn([]);

        $tool = new CompanyProfileTool($companies, $this->createMock(ContactRepository::class), $this->createMock(ActivityRepository::class));

        self::assertStringContainsString('No company named "Nope"', $tool('Nope'));
    }

    public function testAmbiguousNameAsksForClarificationInsteadOfGuessing(): void
    {
        $one = (new Company())->setName('Acme One');
        $two = (new Company())->setName('Acme Two');

        $companies = $this->createMock(CompanyRepository::class);
        $companies->method('search')->with('acme')->willReturn([$one, $two]);

        $tool = new CompanyProfileTool($companies, $this->createMock(ContactRepository::class), $this->createMock(ActivityRepository::class));

        $result = $tool('acme');

        self::assertStringContainsString('matches 2 companies', $result);
        self::assertStringContainsString('Ask the user which one', $result);
    }
}
