<?php

namespace App\Agent\Tool;

use Symfony\AI\Agent\Toolbox\Attribute\AsTool;

/**
 * A tool gives the model access to something it cannot know on its own —
 * here: the actual current time (models only know their training data).
 */
#[AsTool(
    name: 'current_time',
    description: 'Returns the current date and time in the given IANA timezone (e.g. "Asia/Tehran", "UTC"). Use it whenever the user asks what time or date it is now.',
)]
final class CurrentTimeTool
{
    public function __invoke(string $timezone = 'UTC'): string
    {
        $now = new \DateTimeImmutable('now', new \DateTimeZone($timezone));

        return $now->format('Y-m-d H:i:s (l) T');
    }
}
