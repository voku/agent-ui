<?php

declare(strict_types=1);

namespace voku\AgentUi\Integration\AgentKanban;

use DateTimeInterface;
use voku\AgentKanban\Cli\BoardContext;
use voku\AgentKanban\Cli\BoardContextFactory;
use voku\AgentKanban\Domain\Card;
use voku\AgentKanban\Domain\CardId;
use voku\AgentKanban\Domain\CardRestore;
use voku\AgentKanban\Exception\ConfigurationException;
use voku\AgentKanban\Exception\NotFoundException;
use voku\AgentKanban\Transition\TransitionPolicy;
use voku\AgentLoop\ProjectLayout;
use voku\AgentUi\Http\RequestRejected;

final class BoardProjectionGateway
{
    private readonly ProjectLayout $layout;

    /**
     * agent-loop's board root, resolved once for this gateway.
     *
     * Resolving it walks the whole board tree, archive included, to refuse a
     * symbolic link. One request builds one gateway, so the walk now runs once
     * per request instead of once per card: with a thousand card files each walk
     * cost more than a millisecond.
     */
    private ?string $boardRoot = null;

    public function __construct(string $projectRoot)
    {
        $this->layout = new ProjectLayout($projectRoot);
    }

    public function board(?string $boardId = null): BoardSnapshot
    {
        $factory = new BoardContextFactory();
        $allContexts = $factory->createAll($this->boardRoot());

        $activeContext = $this->context($boardId);
        $activeKey = $activeContext->config->id ?? $activeContext->config->projectPrefix;
        $policy = new TransitionPolicy($activeContext->config);
        $cards = [];
        foreach ($activeContext->repository->loadAllLenient()->cards->all() as $c) {
            $cards[] = $this->snapshot($c, $activeKey, $policy->allowedTargets($c->lane));
        }

        $boards = [];
        foreach ($allContexts as $key => $ctx) {
            $boardKey = $ctx->config->id ?? ($key !== '' ? $key : $ctx->config->projectPrefix);
            $boardTitle = $ctx->config->title ?? $ctx->config->projectPrefix;
            $count = $ctx->repository->loadAllLenient()->cards->count();
            $boards[] = new BoardSummary(
                id: $boardKey,
                title: $boardTitle,
                projectPrefix: $ctx->config->projectPrefix,
                cardCount: $count,
                active: $boardKey === $activeKey || $ctx->config->projectPrefix === $activeContext->config->projectPrefix,
            );
        }

        return new BoardSnapshot(
            projectPrefix: $activeContext->config->projectPrefix,
            lanes: $activeContext->config->lanes,
            cards: $cards,
            id: $activeContext->config->id ?? $activeKey,
            title: $activeContext->config->title ?? $activeContext->config->projectPrefix,
            boards: $boards,
            // Only the empty state shows it, and counting reads every archived card file.
            archivedCount: $cards === [] ? $activeContext->repository->archivedCount() : 0,
        );
    }

    /** Null for a task without a card: its card is gone, its id is no card id, or the project has no usable board. */
    public function cardOrNull(string $taskId): ?CardSnapshot
    {
        if (CardId::tryFromString($taskId) === null) {
            return null;
        }

        try {
            return $this->card($taskId);
        } catch (ConfigurationException|RequestRejected) {
            return null;
        }
    }

    public function card(string $taskId): CardSnapshot
    {
        $factory = new BoardContextFactory();
        $allContexts = $factory->createAll($this->boardRoot());
        $cardId = CardId::fromString($taskId);

        foreach ($allContexts as $context) {
            try {
                $loaded = $context->repository->load($cardId);
                $transitions = (new TransitionPolicy($context->config))->allowedTargets($loaded->lane);
                $boardKey = $context->config->id ?? $context->config->projectPrefix;

                return $this->snapshot($loaded, $boardKey, $transitions, archivable: $context->config->archiveDirectory !== null);
            } catch (NotFoundException) {
                continue;
            }
        }

        // An archived card is still the board's record of the task: agent-kanban
        // reads it read-only, and no lane transition is offered for it.
        foreach ($allContexts as $context) {
            $archived = $context->repository->findArchived($cardId);
            if ($archived !== null) {
                return $this->snapshot($archived, $context->config->id ?? $context->config->projectPrefix, [], true);
            }
        }

        $context = $this->context();

        try {
            $loaded = $context->repository->load($cardId);
        } catch (NotFoundException $exception) {
            // An id no board holds is a page that does not exist, not a failure of
            // this control plane. Without this the operator got a 500 and a log
            // line for a mistyped task id, or for a governed task agent-loop knows
            // and agent-kanban has no card for.
            throw new RequestRejected('agent-kanban holds no card for task %s.', [$taskId], $exception);
        }

        $transitions = (new TransitionPolicy($context->config))->allowedTargets($loaded->lane);
        $boardKey = $context->config->id ?? $context->config->projectPrefix;

        return $this->snapshot($loaded, $boardKey, $transitions, archivable: $context->config->archiveDirectory !== null);
    }

    private function boardRoot(): string
    {
        return $this->boardRoot ??= $this->layout->boardRoot();
    }

    private function context(?string $boardId = null): BoardContext
    {
        return (new BoardContextFactory())->create($this->boardRoot(), null, null, $boardId);
    }

    /**
     * @param list<string> $allowedTransitions
     */
    private function snapshot(Card $card, ?string $boardId = null, array $allowedTransitions = [], bool $archived = false, bool $archivable = false): CardSnapshot
    {
        return new CardSnapshot(
            id: $card->id->toString(),
            title: $card->title,
            lane: $card->lane->toString(),
            status: $card->status->toString(),
            summary: $card->summary,
            nextAction: $card->nextAction,
            validation: $card->validation,
            priority: $card->priority,
            assignee: $card->assignee,
            taskBrief: $card->taskBrief,
            revision: $card->revision->toString(),
            claimActor: $card->claim?->actor,
            allowedTransitions: $allowedTransitions,
            boardId: $boardId,
            createdAt: $card->createdAt?->format(DateTimeInterface::ATOM),
            archived: $archived,
            archivable: $archivable,
            restoredBy: CardRestore::restoredBy($card),
            restoredAt: CardRestore::restoredAt($card)?->format(DateTimeInterface::ATOM),
        );
    }
}
