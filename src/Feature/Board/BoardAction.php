<?php

declare(strict_types=1);

namespace voku\AgentUi\Feature\Board;

use DateTimeImmutable;
use RuntimeException;
use UnexpectedValueException;
use voku\AgentUi\Feature\HumanDecision\DecisionPanel;
use voku\AgentUi\Http\FlashNotice;
use voku\AgentUi\Http\Request;
use voku\AgentUi\Http\Response;
use voku\AgentUi\Integration\AgentKanban\BoardProjectionGateway;
use voku\AgentUi\Integration\AgentKanban\CardMutationGateway;
use voku\AgentUi\Integration\AgentKanban\CardSnapshot;
use voku\AgentUi\Integration\AgentLoop\WorkflowCoordinationGateway;
use voku\AgentUi\Integration\AgentLoopRunner\RunnerGatewayInterface;
use voku\AgentUi\Security\CsrfTokenManager;
use voku\AgentUi\View\TemplateRenderer;

final readonly class BoardAction
{
    /** Filter for tasks agent-loop lists as waiting on a human. */
    public const string FILTER_NEEDS_YOU = 'needs_you';

    /** Filter for cards agent-loop-runner observes as running. */
    public const string FILTER_RUNNING = 'running';

    /** Filter for tasks agent-loop lists as blocked, and cards in the BLOCKED lane. */
    public const string FILTER_BLOCKED = 'blocked';

    /** Filter for cards whose lane and workflow state disagree. */
    public const string FILTER_DISAGREEMENT = 'disagreement';

    public function __construct(
        private BoardProjectionGateway $board,
        private CardMutationGateway $mutation,
        private WorkflowCoordinationGateway $coordination,
        private DecisionPanel $panel,
        private CsrfTokenManager $csrf,
        private TemplateRenderer $templates,
        private ?RunnerGatewayInterface $runner = null,
        private FlashNotice $notice = new FlashNotice(),
    ) {
    }

    /**
     * The one overview: what waits on a human, with the form that records it, above the cards in their lanes.
     *
     * agent-loop is read once, for every task it knows. Its groups say what needs a human and what is blocked;
     * nothing is derived here. A task without a card, and a project without a board, still show.
     */
    public function __invoke(Request $request): Response
    {
        $board = null;
        $boardError = null;
        try {
            $board = $this->board->board($request->query['board'] ?? null);
        } catch (RuntimeException $exception) {
            // The owner's own reason; the rest of the page still shows.
            $boardError = $exception->getMessage();
        }

        try {
            $view = $this->coordination->coordination(new DateTimeImmutable());
            [$groups, $unreadable] = [$view->groups, $view->unreadableSources];
        } catch (UnexpectedValueException $exception) {
            // A view this UI cannot read must not take the cards away; the page says what is missing.
            [$groups, $unreadable] = [[], [['source' => 'agent-loop', 'error' => $exception->getMessage()]]];
        }
        $tasks = [];
        $needsYou = [];
        $withoutCard = [];
        foreach ($groups as $group => $entries) {
            foreach ($entries as $entry) {
                $entry['group'] = $group;
                $tasks[$entry['task_id']] = $entry;
                if ($group === 'human_decision') {
                    $needsYou[$entry['task_id']] = $entry;
                } elseif ($entry['board'] === null && $group !== 'completed') {
                    $withoutCard[] = $entry;
                }
            }
        }

        $titles = [];
        $runners = [];
        $matching = [self::FILTER_NEEDS_YOU => [], self::FILTER_RUNNING => [], self::FILTER_BLOCKED => [], self::FILTER_DISAGREEMENT => []];
        foreach ($board->cards ?? [] as $card) {
            $titles[$card->id] = $card->title;
            $task = $tasks[$card->id] ?? null;
            $runners[$card->id] = $this->runner?->isInstalled() === true ? $this->runner->observe($card->id) : null;
            foreach ([
                self::FILTER_NEEDS_YOU => isset($needsYou[$card->id]),
                self::FILTER_RUNNING => $runners[$card->id]?->processRunning() === true,
                self::FILTER_BLOCKED => ($task['group'] ?? null) === 'blocked' || $card->lane === 'BLOCKED' || $runners[$card->id]?->attemptInterrupted() === true,
                self::FILTER_DISAGREEMENT => ($task['disagreements'] ?? []) !== [],
            ] as $filter => $matches) {
                if ($matches) {
                    $matching[$filter][$card->id] = true;
                }
            }
        }

        $query = trim($request->query['q'] ?? '');
        $filter = isset($matching[$request->query['show'] ?? '']) ? $request->query['show'] : '';
        $cards = array_values(array_filter(
            $board->cards ?? [],
            static fn(CardSnapshot $card): bool => ($filter === '' || isset($matching[$filter][$card->id])) && self::matchesText($card, $query),
        ));

        // One decision is open at a time: the requested one, else the first that waits. agent-loop leaves a review
        // acknowledgement and the Learning decision to the agent, so neither waits on a human; asked for one task,
        // it still says whether a human may record it.
        $requested = $request->query['decide'] ?? '';
        $open = $requested === '' ? (reset($needsYou) ?: null) : ($tasks[$requested] ?? null);
        $parameters = ['board' => count($board->boards ?? []) > 1 ? $board?->id : null, 'q' => $query, 'show' => $filter];

        return Response::html($this->templates->render('board/index', [
            'board' => $board,
            'board_error' => $boardError,
            'cards' => $cards,
            'tasks' => $tasks,
            'titles' => $titles,
            'needs_you' => $needsYou,
            'without_card' => $withoutCard,
            'unreadable' => $unreadable,
            'open_task_id' => $open['task_id'] ?? null,
            'selected' => $requested === '' || isset($needsYou[$requested]) ? null : ($open ?? ['task_id' => $requested]),
            'decision_html' => $open === null || $open['error'] !== null ? null : $this->panel->html($open['task_id'], $open['decision_card'], self::url($parameters)),
            'url_parameters' => $parameters,
            'runners' => $runners,
            'counts' => array_map(count(...), $matching),
            'query' => $query,
            'filter' => $filter,
            'csrf_token' => $this->csrf->token(),
        ]));
    }

    /** @param array<string, ?string> $parameters */
    public static function url(array $parameters): string
    {
        $query = http_build_query(array_filter($parameters, static fn(?string $value): bool => $value !== null && $value !== ''));

        return '/' . ($query === '' ? '' : '?' . $query);
    }

    private static function matchesText(CardSnapshot $card, string $query): bool
    {
        return $query === '' || mb_stripos(implode("\n", [$card->id, $card->title, $card->summary, $card->taskBrief, $card->assignee ?? '', $card->claimActor ?? '']), $query) !== false;
    }

    public function newCard(Request $request): Response
    {
        $boardId = $request->query['board'] ?? null;
        $board = $this->board->board($boardId);
        $suggestedId = $this->mutation->suggestNextId($boardId);
        $lanes = $this->mutation->availableLanes($boardId);

        $initialTitle = $request->query['title'] ?? '';
        $initialSummary = $request->query['summary'] ?? '';
        $initialBrief = $request->query['brief'] ?? '';

        return Response::html($this->templates->render('board/new', [
            'board' => $board,
            'suggested_id' => $suggestedId,
            'lanes' => $lanes,
            'initial_title' => $initialTitle,
            'initial_summary' => $initialSummary,
            'initial_brief' => $initialBrief,
            'csrf_token' => $this->csrf->token(),
        ]));
    }

    public function createCard(Request $request): Response
    {
        $this->csrf->assertValid($request->body['_csrf'] ?? null);

        $cardId = $request->requiredString('card_id', 50);
        $title = $request->requiredString('title', 500);
        $lane = $request->requiredString('lane', 50);
        $status = $request->optionalString('status') ?? '';
        $summary = $request->optionalString('summary') ?? '';
        $taskBrief = $request->optionalString('task_brief') ?? '';
        $nextAction = $request->optionalString('next_action') ?? '';
        $validation = $request->optionalString('validation') ?? '';
        $boardId = $request->optionalString('board_id');

        $priority = null;
        if (isset($request->body['priority']) && $request->body['priority'] !== '') {
            $p = (int) $request->body['priority'];
            if ($p >= 1 && $p <= 5) {
                $priority = $p;
            }
        }
        $assignee = $request->optionalString('assignee');

        $snapshot = $this->mutation->create(
            cardId: $cardId,
            title: $title,
            lane: $lane,
            status: $status,
            summary: $summary,
            taskBrief: $taskBrief,
            nextAction: $nextAction,
            validation: $validation,
            priority: $priority,
            assignee: $assignee,
            boardId: $boardId,
        );

        $this->notice->record('Card %s created successfully.', $snapshot->id);

        return Response::redirect('/task/' . rawurlencode($snapshot->id));
    }
}
