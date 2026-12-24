<?php

namespace App\Controller;

use App\Demo\DemoContent;
use App\Entity\Conversation;
use App\Entity\ConversationMessage;
use App\Repository\ConversationMessageRepository;
use App\Repository\ConversationRepository;
use Doctrine\ORM\EntityManagerInterface;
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

/**
 * STEP 3 LESSON — web chat over AJAX. STEP 9 LESSON — the history now
 * lives in Doctrine (Conversation / ConversationMessage) instead of
 * the session. The session stores only the current conversation id:
 * a pointer, not the data. The agent is still stateless — every
 * request rebuilds the MessageBag from the most recent stored turns
 * (HISTORY_LIMIT), exactly as Step 3 rebuilt it from the session.
 */
final class ChatController
{
    /** Session key holding the current Conversation id (Step 9). */
    private const SESSION_CONVERSATION_KEY = 'chat_conversation_id';

    /** How many turns are re-sent to the model / rendered on load. */
    private const HISTORY_LIMIT = 20;

    public function __construct(
        // The bundle only auto-aliases AgentInterface when there is exactly
        // ONE agent. Since Step 8 configures a second agent (deal_drafter),
        // we name the conversational one explicitly:
        #[Autowire(service: 'ai.agent.default')]
        private readonly AgentInterface $agent,
        private readonly Environment $twig,
        private readonly EntityManagerInterface $em,
        private readonly ConversationRepository $conversations,
        private readonly ConversationMessageRepository $messages,
    ) {
    }

    /**
     * Renders the chat page. On reload the existing conversation is
     * re-rendered from the database (most recent turns).
     */
    #[Route('/chat', name: 'app_chat', methods: ['GET'])]
    public function index(Request $request): Response
    {
        $conversation = $this->currentConversation($request);
        $history = null === $conversation->getId()
            ? []
            : array_map(
                static fn (ConversationMessage $m): array => $m->toArray(),
                $this->messages->findRecentByConversation($conversation->getId(), self::HISTORY_LIMIT),
            );

        return new Response($this->twig->render('chat/index.html.twig', [
            'history' => $history,
            'suggestions' => DemoContent::QUESTIONS,
            // Deep links like /chat?q=What's+stuck... pre-fill (and auto-ask)
            // the question — used by the "Ask AI" buttons on CRM pages.
            'prefill' => mb_substr(trim((string) $request->query->get('q', '')), 0, 500),
        ]));
    }

    /**
     * "New chat" button: archive the current conversation in the
     * database and forget its id in the session. The next message
     * starts (and stores) a fresh Conversation — the old one remains
     * in the DB (Step 9) instead of being deleted with the session.
     */
    #[Route('/chat/clear', name: 'app_chat_clear', methods: ['POST'])]
    public function clear(Request $request): JsonResponse
    {
        $request->getSession()->remove(self::SESSION_CONVERSATION_KEY);

        return new JsonResponse(['ok' => true]);
    }

    /**
     * AJAX endpoint: receives one message as JSON (or form data),
     * persists the turn, calls the agent with the recent stored
     * history, persists the answer, and returns it as JSON.
     * The page never reloads.
     */
    #[Route('/chat/message', name: 'app_chat_message', methods: ['POST'])]
    public function send(Request $request): JsonResponse
    {
        $session = $request->getSession();

        // getPayload() reads JSON bodies and form bodies alike
        $question = trim((string) $request->getPayload()->get('message', ''));
        if ('' === $question) {
            return new JsonResponse(['error' => 'Message must not be empty.'], 422);
        }

        // Get-or-create the persisted conversation for this browser session.
        $conversation = $this->currentConversation($request);
        if (null === $conversation->getId()) {
            $conversation->setTitle(mb_substr($question, 0, 80));
            $this->em->persist($conversation);
        }

        // Persist the user turn FIRST, so the history we send (and keep)
        // already includes it. If the model then fails, the question is
        // still recorded — the answer simply never lands.
        $userTurn = (new ConversationMessage())
            ->setRole(ConversationMessage::ROLE_USER)
            ->setContent($question);
        $conversation->addMessage($userTurn);
        $conversation->touch();
        $this->em->persist($userTurn);
        $this->em->flush();

        $session->set(self::SESSION_CONVERSATION_KEY, $conversation->getId());

        // The agent itself is STATELESS: it only sees the messages you
        // pass in, so we rebuild them from the stored recent history.
        $history = $this->messages->findRecentByConversation($conversation->getId(), self::HISTORY_LIMIT);
        $messages = array_map(
            static fn (ConversationMessage $turn): MessageInterface => ConversationMessage::ROLE_USER === $turn->getRole()
                ? Message::ofUser($turn->getContent())
                : Message::ofAssistant($turn->getContent()),
            $history,
        );

        $answer = (string) $this->agent->call(new MessageBag(...$messages))->getContent();

        $assistantTurn = (new ConversationMessage())
            ->setRole(ConversationMessage::ROLE_ASSISTANT)
            ->setContent($answer);
        $conversation->addMessage($assistantTurn);
        $conversation->touch();
        $this->em->persist($assistantTurn);
        $this->em->flush();

        return new JsonResponse(['role' => 'assistant', 'content' => $answer]);
    }

    /**
     * The Conversation this session points at, or a fresh (not yet
     * persisted) one when the session has no id / the row is gone
     * (e.g. after a TRUNCATE). Callers persist it when they append
     * the first turn.
     */
    private function currentConversation(Request $request): Conversation
    {
        $id = $request->getSession()->get(self::SESSION_CONVERSATION_KEY);
        if (\is_int($id)) {
            $conversation = $this->conversations->find($id);
            if (null !== $conversation) {
                return $conversation;
            }
        }

        return new Conversation();
    }
}
