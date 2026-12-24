<?php

namespace App\Demo;

/**
 * Shared demo content: the sample questions and the example sales note
 * used by the home page, chat suggestions and the CRM intake card.
 * Keeping them in one place avoids drift between pages.
 */
final class DemoContent
{
    /** @var list<string> one-click demo questions (chat page + home page) */
    public const QUESTIONS = [
        "What's stuck in my pipeline?",
        'Tell me everything about Acme Manufacturing',
        'Which open deal is worth the most?',
        'How much money is in each stage?',
    ];

    /** Example free-text note for the "add a deal from a note" card */
    public const EXAMPLE_NOTE = 'Acme wants 50k for a warehouse automation project, close in March';
}
