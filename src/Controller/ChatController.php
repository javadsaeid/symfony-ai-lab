<?php

namespace App\Controller;

use App\Demo\DemoContent;
use Symfony\AI\Agent\AgentInterface;
use Symfony\AI\Platform\Message\Message;
use Symfony\AI\Platform\Message\MessageBag;
use Symfony\AI\Platform\Message\MessageInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Twig\Environment;

final class ChatController
{
    public function __construct(
        // The bundle only auto-aliases AgentInterface when there is exactly
        // ONE agent. Since Step 8 configures a second agent (deal_drafter),
        // we name the conversational one explicitly:
        #[Autowire(service: 'ai.agent.default')]
        private readonly AgentInterface $agent,
        private readonly Environment $twig,
    ) {
    }

    /**
     * Renders the chat page. On reload the existing conversation is
     * re-rendered from the session.
     */
    #[Route('/chat', name: 'app_chat', methods: ['GET'])]
    public function index(Request $request): Response
    {
        return new Response($this->twig->render('chat/index.html.twig', [
            'history' => $request->getSession()->get('chat_history', []),
            'suggestions' => DemoContent::QUESTIONS,
            // Deep links like /chat?q=What's+stuck... pre-fill (and auto-ask)
            // the question — used by the "Ask AI" buttons on CRM pages.
            'prefill' => mb_substr(trim((string) $request->query->get('q', '')), 0, 500),
        ]));
    }

    /**
     * "New chat" button: forget the conversation stored in the session.
     */
    #[Route('/chat/clear', name: 'app_chat_clear', methods: ['POST'])]
    public function clear(Request $request): JsonResponse
    {
        $request->getSession()->remove('chat_history');

        return new JsonResponse(['ok' => true]);
    }

    /**
     * AJAX endpoint: receives one message as JSON (or form data), calls the
     * agent and answers with JSON. The page never reloads.
     */
    #[Route('/chat/message', name: 'app_chat_message', methods: ['POST'])]
    public function send(Request $request): JsonResponse
    {
        $session = $request->getSession();

        /** @var list<array{role: string, content: string}> $history */
        $history = $session->get('chat_history', []);

        // getPayload() reads JSON bodies and form bodies alike
        $question = trim((string) $request->getPayload()->get('message', ''));
        if ('' === $question) {
            return new JsonResponse(['error' => 'Message must not be empty.'], 422);
        }

        $history[] = ['role' => 'user', 'content' => $question];

        // The agent itself is STATELESS: it only sees the messages you pass
        // in, so the full conversation is rebuilt from the session history.
        $messages = array_map(
            static fn (array $turn): MessageInterface => 'user' === $turn['role']
                ? Message::ofUser($turn['content'])
                : Message::ofAssistant($turn['content']),
            $history,
        );

        $answer = $this->agent->call(new MessageBag(...$messages))->getContent();

        $history[] = ['role' => 'assistant', 'content' => $answer];
        $session->set('chat_history', $history);

        return new JsonResponse(['role' => 'assistant', 'content' => $answer]);
    }
}
