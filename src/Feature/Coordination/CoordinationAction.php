<?php

declare(strict_types=1);

namespace voku\AgentUi\Feature\Coordination;

use DateTimeImmutable;
use InvalidArgumentException;
use Throwable;
use UnexpectedValueException;
use voku\AgentUi\Http\Request;
use voku\AgentUi\Http\Response;
use voku\AgentUi\Http\Router;
use voku\AgentUi\Integration\AgentKanban\BoardProjectionGateway;
use voku\AgentUi\Integration\AgentLoop\WorkflowCoordinationGateway;
use voku\AgentUi\View\TemplateRenderer;

/**
 * GET /coordination: agent-loop's read-only, workspace-wide coordination view (`workflow status --all`).
 * It renders the owner's groups as they are and offers no action; the full decision card stays on the task page.
 * A coordination view this UI cannot read is shown with the gateway's reason instead of a generic failure.
 * A task links to its task page only when that page opens: the route accepts the exact id and agent-kanban
 * holds its card, active or archived, as the task page itself asks the board owner.
 */
final readonly class CoordinationAction
{
    public function __construct(
        private WorkflowCoordinationGateway $gateway,
        private BoardProjectionGateway $board,
        private TemplateRenderer $templates,
    ) {
    }

    public function __invoke(): Response
    {
        try {
            $view = $this->gateway->coordination(new DateTimeImmutable());
        } catch (UnexpectedValueException $exception) {
            return Response::html($this->templates->render('error/index', [
                'status' => 503,
                'heading' => 'Coordination view unavailable',
                'message' => $exception->getMessage(),
                'note' => "agent-loop's coordination view was read but not rendered; nothing was changed.",
            ]), 503);
        }

        $taskPages = [];
        foreach ($view->groups as $entries) {
            foreach ($entries as $entry) {
                $taskPages[$entry['task_id']] ??= $this->taskPage($entry['task_id']);
            }
        }

        return Response::html($this->templates->render('coordination/index', ['view' => $view, 'taskPages' => $taskPages]));
    }

    /**
     * GET /coordination/decision?task=<id>: the full decision card agent-loop's coordination view carries for a task,
     * read-only. It exists for tasks the task page cannot open (an id only a Contract, Run or Session knows), so the
     * owner's card is shown whole before anyone is asked, as the view's note requires. It records nothing: the
     * decision is answered through agent-loop.
     */
    public function decision(Request $request): Response
    {
        $taskId = $request->query['task'] ?? '';
        try {
            $view = $this->gateway->coordination(new DateTimeImmutable());
        } catch (UnexpectedValueException $exception) {
            return Response::html($this->templates->render('error/index', [
                'status' => 503,
                'heading' => 'Coordination view unavailable',
                'message' => $exception->getMessage(),
                'note' => "agent-loop's coordination view was read but not rendered; nothing was changed.",
            ]), 503);
        }

        foreach ($view->groups as $entries) {
            foreach ($entries as $entry) {
                if ($entry['task_id'] === $taskId && $entry['decision_card'] !== null) {
                    return Response::html($this->templates->render('coordination/decision', [
                        'taskId' => $taskId,
                        'decisionCard' => $entry['decision_card'],
                        'nextActionKind' => $entry['next_action_kind'],
                        'nextAction' => $entry['next_action'],
                        'taskPage' => $this->taskPage($taskId),
                        'observedAt' => $view->observedAt,
                    ]));
                }
            }
        }

        return Response::html($this->templates->render('error/index', [
            'status' => 404,
            'heading' => 'No pending decision',
            'message' => sprintf("agent-loop's coordination view holds no decision card for task %s.", $taskId),
            'note' => 'The decision may have been answered, or the task id is not one agent-loop knows.',
        ]), 404);
    }

    /**
     * The task page path; false when agent-kanban holds no card for the task (or the route cannot open the id);
     * null when the board could not be asked, so the page claims neither.
     */
    private function taskPage(string $taskId): string|false|null
    {
        $path = Router::taskPath($taskId);
        if ($path === null) {
            return false;
        }

        try {
            $this->board->card($taskId);
        } catch (InvalidArgumentException) {
            return false;
        } catch (Throwable) {
            return null;
        }

        return $path;
    }
}
