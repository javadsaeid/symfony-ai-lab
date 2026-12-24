<?php

namespace App\Tests\Agent\Tool;

use App\Agent\Tool\CurrentTimeTool;
use PHPUnit\Framework\TestCase;

final class CurrentTimeToolTest extends TestCase
{
    public function testUtcReturnsFormattedNow(): void
    {
        $result = (new CurrentTimeTool())();

        self::assertMatchesRegularExpression('/^\d{4}-\d{2}-\d{2} \d{2}:\d{2}:\d{2} \([A-Za-z]+\) [A-Z+0-9-]+$/', $result);
        self::assertStringStartsWith(gmdate('Y-m-d'), $result);
    }

    public function testNamedTimezoneIsUsed(): void
    {
        $result = (new CurrentTimeTool())('Asia/Tehran');

        // Abbreviation for the format() "T" placeholder varies by tzdata
        // (IRST vs +0330) — assert the UTC offset instead.
        self::assertStringContainsString('+0330', $result);
    }

    public function testUnknownTimezoneThrows(): void
    {
        $this->expectException(\DateInvalidTimeZoneException::class);

        (new CurrentTimeTool())('Foo/Bar');
    }
}
