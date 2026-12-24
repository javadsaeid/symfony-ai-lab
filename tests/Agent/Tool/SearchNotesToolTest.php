<?php

namespace App\Tests\Agent\Tool;

use App\Agent\Tool\SearchNotesTool;
use App\Ai\TextEmbedder;
use App\Repository\ActivityRepository;
use PHPUnit\Framework\TestCase;

final class SearchNotesToolTest extends TestCase
{
    public function testWithoutEmbeddingsReturnsInstructionsAndNeverEmbeds(): void
    {
        $activities = $this->createMock(ActivityRepository::class);
        $activities->method('hasEmbeddings')->willReturn(false);

        $embedder = $this->createMock(TextEmbedder::class);
        $embedder->expects(self::never())->method('embed');

        $tool = new SearchNotesTool($activities, $embedder);

        self::assertStringContainsString('crm:embed-activities', $tool('discounts?'));
    }

    public function testReturnsClosestNotesFormatted(): void
    {
        $activities = $this->createMock(ActivityRepository::class);
        $activities->method('hasEmbeddings')->willReturn(true);
        $activities->method('findSimilarByEmbedding')
            ->with([0.1, 0.2], 2)
            ->willReturn([[
                'type' => 'call',
                'subject' => 'Pricing discussion',
                'body' => 'Wants a 10% discount. Decision meeting with their CFO next week.',
                'happened_at' => '2026-12-10 10:30:00',
                'first_name' => 'Maria',
                'last_name' => 'Schmidt',
                'company_name' => 'Acme Manufacturing',
                'distance' => 0.3457,
            ]]);

        $embedder = $this->createMock(TextEmbedder::class);
        $embedder->method('embed')->with('discount and CFO')->willReturn([0.1, 0.2]);

        $tool = new SearchNotesTool($activities, $embedder);
        $result = $tool('discount and CFO', 2);

        self::assertStringContainsString('[call] Pricing discussion (Maria Schmidt, Acme Manufacturing, 2026-12-10)', $result);
        self::assertStringContainsString('[distance 0.3457]', $result);
        self::assertStringContainsString('10% discount', $result);
    }

    public function testLimitIsClampedToFive(): void
    {
        $activities = $this->createMock(ActivityRepository::class);
        $activities->method('hasEmbeddings')->willReturn(true);
        $activities->expects(self::once())
            ->method('findSimilarByEmbedding')
            ->with(self::anything(), 5)
            ->willReturn([]);

        $embedder = $this->createMock(TextEmbedder::class);
        $embedder->method('embed')->willReturn([0.0]);

        (new SearchNotesTool($activities, $embedder))('anything', 99);
    }

    public function testEmbedderFailureBecomesHelpfulToolMessage(): void
    {
        $activities = $this->createMock(ActivityRepository::class);
        $activities->method('hasEmbeddings')->willReturn(true);

        $embedder = $this->createMock(TextEmbedder::class);
        $embedder->method('embed')->willThrowException(new \RuntimeException('Model not found'));

        $result = (new SearchNotesTool($activities, $embedder))('discounts?');

        self::assertStringContainsString('Semantic search is unavailable', $result);
        self::assertStringContainsString('nomic-embed-text', $result);
    }
}
