<?php

namespace App\Tests\Entity;

use App\Entity\Deal;
use App\Entity\DealStageChange;
use PHPUnit\Framework\TestCase;

final class DealStageChangeTest extends TestCase
{
    public function testCreationEntryLabel(): void
    {
        $change = (new DealStageChange())
            ->setFromStage(null)
            ->setToStage('lead')
            ->setSource('intake');

        self::assertSame('(created) → lead', $change->label());
    }

    public function testTransitionEntryLabel(): void
    {
        $change = (new DealStageChange())
            ->setFromStage('proposal')
            ->setToStage('won')
            ->setSource('manual');

        self::assertSame('proposal → won', $change->label());
    }

    public function testDealSyncsBothSides(): void
    {
        $deal = new Deal();
        $change = (new DealStageChange())->setToStage('qualified')->setSource('seed');

        $deal->addStageChange($change);

        self::assertTrue($deal->getStageChanges()->contains($change));
        self::assertSame($deal, $change->getDeal());
    }

    public function testInvalidStageIsRejected(): void
    {
        $this->expectException(\InvalidArgumentException::class);

        (new DealStageChange())->setToStage('thinking');
    }

    public function testInvalidSourceIsRejected(): void
    {
        $this->expectException(\InvalidArgumentException::class);

        (new DealStageChange())->setToStage('lead')->setSource('sql');
    }
}
