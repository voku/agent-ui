<?php

declare(strict_types=1);

namespace voku\AgentUi\Application;

use InvalidArgumentException;
use Throwable;
use voku\AgentKanban\Exception\ConfigurationException as BoardConfigurationException;
use voku\AgentKanban\Exception\ConflictException as BoardConflictException;
use voku\AgentKanban\Exception\ValidationException as BoardValidationException;
use voku\AgentLearning\ValidationException as LearningValidationException;
use voku\AgentLoop\Presentation\MessageCatalog;
use voku\AgentLoop\Workflow\WorkflowPresentationLanguage;
use voku\AgentUi\Feature\Board\BoardAction;
use voku\AgentUi\Feature\Commands\CommandsAction;
use voku\AgentUi\Feature\Context\ContextAction;
use voku\AgentUi\Feature\Coordination\CoordinationAction;
use voku\AgentUi\Feature\Evidence\EvidenceAction;
use voku\AgentUi\Feature\History\HistoryAction;
use voku\AgentUi\Feature\History\TaskActivityComposer;
use voku\AgentUi\Feature\Home\HomeAction;
use voku\AgentUi\Feature\HumanDecision\HumanDecisionAction;
use voku\AgentUi\Feature\Knowledge\DeliveredPrecedentComposer;
use voku\AgentUi\Feature\Knowledge\DreamAction;
use voku\AgentUi\Feature\Knowledge\KnowledgeAction;
use voku\AgentUi\Feature\Map\MapAction;
use voku\AgentUi\Feature\PromptWorkbench\PromptApplicabilityEvaluator;
use voku\AgentUi\Feature\PromptWorkbench\PromptComposer;
use voku\AgentUi\Feature\PromptWorkbench\PromptWorkbenchAction;
use voku\AgentUi\Feature\Runner\RunnerAction;
use voku\AgentUi\Feature\Search\GlobalSearch;
use voku\AgentUi\Feature\Search\SearchAction;
use voku\AgentUi\Feature\Setup\SetupAction;
use voku\AgentUi\Feature\Task\TaskAction;
use voku\AgentUi\Feature\Task\TaskContextComposer;
use voku\AgentUi\Feature\Task\WorkflowProgressAction;
use voku\AgentUi\Feature\Terminal\TerminalAction;
use voku\AgentUi\Feature\Work\WorkAction;
use voku\AgentUi\Http\Request;
use voku\AgentUi\Http\RequestRejected;
use voku\AgentUi\Http\Response;
use voku\AgentUi\Http\Router;
use voku\AgentUi\Integration\AgentKanban\BoardProjectionGateway;
use voku\AgentUi\Integration\AgentKanban\CardMutationGateway;
use voku\AgentUi\Integration\AgentLearning\LearningCatalogGateway;
use voku\AgentUi\Integration\AgentLoop\AuditTrailGateway;
use voku\AgentUi\Integration\AgentLoop\CommandCatalogGateway;
use voku\AgentUi\Integration\AgentLoop\DreamGateway;
use voku\AgentUi\Integration\AgentLoop\HumanDecisionGateway;
use voku\AgentUi\Integration\AgentLoop\RepositorySetupGateway;
use voku\AgentUi\Integration\AgentLoop\ReviewPolicyGateway;
use voku\AgentUi\Integration\AgentLoop\TaskTransparencyGateway;
use voku\AgentUi\Integration\AgentLoop\WorkflowCoordinationGateway;
use voku\AgentUi\Integration\AgentLoop\WorkflowProgressGateway;
use voku\AgentUi\Integration\AgentLoop\WorkflowProjectionGateway;
use voku\AgentUi\Integration\AgentLoop\WorkflowPromptGateway;
use voku\AgentUi\Integration\AgentLoopRunner\RunnerGateway;
use voku\AgentUi\Integration\AgentMap\CodeSearchGateway;
use voku\AgentUi\Integration\AgentMap\MapArtifactLocator;
use voku\AgentUi\Integration\AgentMap\MapProjectionGateway;
use voku\AgentUi\Integration\AgentMap\SourceViewGateway;
use voku\AgentUi\Integration\AgentRecallCompiler\ContextExplanationGateway;
use voku\AgentUi\Integration\AgentRecallCompiler\OperatingPromptCatalogGateway;
use voku\AgentUi\Runtime\ControlPlaneIdentity;
use voku\AgentUi\Runtime\TerminalCockpit;
use voku\AgentUi\Security\CsrfTokenManager;
use voku\AgentUi\View\TemplateRenderer;

final readonly class Application
{
    private Router $router;
    private HomeAction $home;
    private SetupAction $setup;
    private CommandsAction $commands;
    private CoordinationAction $coordination;
    private BoardAction $board;
    private KnowledgeAction $knowledge;
    private DreamAction $dream;
    private MapAction $map;
    private SearchAction $search;
    private TaskAction $task;
    private WorkflowProgressAction $progress;
    private PromptWorkbenchAction $prompts;
    private ContextAction $context;
    private WorkAction $work;
    private EvidenceAction $evidence;
    private HistoryAction $history;
    private HumanDecisionAction $humanDecision;
    private RunnerAction $runner;
    private TerminalAction $terminal;
    private ControlPlaneIdentity $identity;

    /** The language this server's pages render in. */
    private string $language;

    private TemplateRenderer $templates;

    public function __construct(string $projectRoot, string $templateRoot)
    {
        $board = new BoardProjectionGateway($projectRoot);
        $workflow = new WorkflowProjectionGateway($projectRoot);
        $workflowProgress = new WorkflowProgressGateway($projectRoot);
        $workflowPrompt = new WorkflowPromptGateway($projectRoot);
        $promptCatalog = new OperatingPromptCatalogGateway();
        $audit = new AuditTrailGateway($projectRoot);
        $decisions = new HumanDecisionGateway($projectRoot);
        $runner = new RunnerGateway($projectRoot);
        $context = new ContextExplanationGateway($projectRoot);
        $transparency = new TaskTransparencyGateway($projectRoot);
        $learning = new LearningCatalogGateway($projectRoot);
        $setup = new RepositorySetupGateway($projectRoot);
        $commandCatalog = new CommandCatalogGateway();
        $mutation = new CardMutationGateway($projectRoot);
        $mapArtifacts = new MapArtifactLocator($projectRoot);
        $map = new MapProjectionGateway($projectRoot, $mapArtifacts);
        $source = new SourceViewGateway($projectRoot, $mapArtifacts);
        $codeSearch = new CodeSearchGateway($projectRoot, $mapArtifacts, $map, $source);
        $taskContext = new TaskContextComposer($board, $workflow, $decisions);
        $csrf = new CsrfTokenManager();
        $terminal = new TerminalCockpit($projectRoot);
        $catalog = self::catalog($projectRoot);
        $this->language = $catalog->language;
        $templates = new TemplateRenderer($templateRoot, $catalog);
        $this->templates = $templates;
        $this->identity = ControlPlaneIdentity::fromProjectRoot($projectRoot);

        $this->router = new Router();
        $this->home = new HomeAction($board, $workflow, $setup, $learning, $map, $runner, $templates);
        $this->setup = new SetupAction($setup, $csrf, $templates, reviewPolicy: new ReviewPolicyGateway($projectRoot));
        $this->commands = new CommandsAction($commandCatalog, $templates);
        $this->coordination = new CoordinationAction(new WorkflowCoordinationGateway($projectRoot), $board, $templates);
        $this->board = new BoardAction($board, $mutation, $workflow, $decisions, $csrf, $templates, $runner);
        $this->knowledge = new KnowledgeAction($learning, $taskContext, new DeliveredPrecedentComposer($context, $learning), $templates, $board);
        $this->dream = new DreamAction(new DreamGateway($projectRoot), $csrf, $templates, board: $board);
        $this->map = new MapAction($map, $templates, $codeSearch, $source);
        $this->search = new SearchAction(
            new GlobalSearch($board, $learning, $map, $codeSearch, $promptCatalog),
            $templates,
        );
        $this->task = new TaskAction(
            $board,
            $workflow,
            $decisions,
            $runner,
            $context,
            $transparency,
            $mutation,
            $map,
            $taskContext,
            $csrf,
            $templates,
            terminal: $terminal,
        );
        $this->progress = new WorkflowProgressAction($board, $workflowProgress, $decisions, $runner, $csrf, $taskContext, $templates);
        $this->prompts = new PromptWorkbenchAction(
            $board,
            $workflowPrompt,
            $promptCatalog,
            $context,
            new PromptApplicabilityEvaluator(),
            new PromptComposer(),
            $taskContext,
            $templates,
        );
        $this->context = new ContextAction($board, $context, $transparency, $taskContext, $templates);
        $this->work = new WorkAction($board, $transparency, $taskContext, $templates);
        $this->evidence = new EvidenceAction($workflow, $audit, $taskContext, $templates);
        $this->history = new HistoryAction(
            $audit,
            new TaskActivityComposer($decisions, $learning, $board),
            $taskContext,
            $templates,
        );
        $this->humanDecision = new HumanDecisionAction($decisions, $csrf);
        $this->runner = new RunnerAction($runner, $csrf);
        $this->terminal = new TerminalAction($terminal, $csrf);
    }

    /** agent-ui's own text in the configured presentation language; English when that cannot be read. */
    private static function catalog(string $projectRoot): MessageCatalog
    {
        try {
            $language = WorkflowPresentationLanguage::resolve($projectRoot)->language;
        } catch (Throwable) {
            $language = MessageCatalog::SOURCE_LANGUAGE;
        }

        return MessageCatalog::forLanguage($language, dirname(__DIR__, 2) . '/resources/i18n');
    }

    public function handle(Request $request): Response
    {
        $response = $this->dispatch($request);
        if ($request->method === 'HEAD') {
            return new Response('', $response->status, $response->headers);
        }

        return $response;
    }

    private function dispatch(Request $request): Response
    {
        try {
            $route = $this->router->match($request);

            return match ($route['route']) {
                'health' => Response::json([...$this->identity->payload(), 'language' => $this->language]),
                'home' => ($this->home)(),
                'setup' => $this->setup->overview($request),
                'prompts' => $this->prompts->newTask($request),
                'commands' => ($this->commands)($request),
                'coordination' => ($this->coordination)(),
                'coordination_decision' => $this->coordination->decision($request),
                'board' => ($this->board)($request),
                'board_new' => $this->board->newCard($request),
                'board_create' => $this->board->createCard($request),
                'map' => $this->map->index($request),
                'map_graph' => $this->map->graph($request),
                'map_symbol' => $this->map->symbol($request),
                'map_context' => $this->map->context($request),
                'map_source' => $this->map->sourceView($request),
                'map_impact' => $this->map->impact($request),
                'search' => ($this->search)($request),
                'knowledge' => $this->knowledge->overview($request),
                'knowledge_dream' => $this->dream->preview(),
                'knowledge_dream_write' => $this->dream->writeCandidates($request),
                'knowledge_finding' => $this->knowledge->finding($route['knowledge_id'] ?? ''),
                'knowledge_proposal' => $this->knowledge->proposal($route['knowledge_id'] ?? ''),
                'knowledge_guidance' => $this->knowledge->guidance($route['knowledge_id'] ?? ''),
                'task' => ($this->task)($route['task_id'] ?? ''),
                'task_progress' => ($this->progress)($route['task_id'] ?? ''),
                'task_progress_json' => $this->progress->json($route['task_id'] ?? ''),
                'task_review_html' => $this->progress->reviewHtml($route['task_id'] ?? ''),
                'task_explanation_html' => $this->progress->explanationHtml($route['task_id'] ?? '', $request->query['digest'] ?? null),
                'task_edit' => $this->task->edit($route['task_id'] ?? ''),
                'task_update' => $this->task->update($route['task_id'] ?? '', $request),
                'task_move' => $this->task->move($route['task_id'] ?? '', $request),
                'task_archive' => $this->task->archive($route['task_id'] ?? '', $request),
                'task_restore' => $this->task->restore($route['task_id'] ?? '', $request),
                'task_claim' => $this->task->claim($route['task_id'] ?? '', $request),
                'task_release' => $this->task->release($route['task_id'] ?? '', $request),
                'task_contract' => $this->task->contractView($route['task_id'] ?? ''),
                'task_contract_propose' => $this->task->contractPropose($route['task_id'] ?? '', $request),
                'task_prompts' => $this->prompts->task($route['task_id'] ?? '', $request),
                'task_learning' => $this->knowledge->task($route['task_id'] ?? ''),
                'context' => ($this->context)($route['task_id'] ?? ''),
                'work' => ($this->work)($route['task_id'] ?? ''),
                'evidence' => ($this->evidence)($route['task_id'] ?? ''),
                'history' => ($this->history)($route['task_id'] ?? ''),
                'handoff' => Response::redirect('/task/' . rawurlencode($route['task_id'] ?? '') . '/prompts?recipe=continue-until-done'),
                'approve', 'reject', 'review_ack', 'learning', 'attention' => ($this->humanDecision)(
                    $route['task_id'] ?? '',
                    $route['route'],
                    $request,
                ),
                'runner_run', 'runner_resume', 'runner_cancel' => ($this->runner)(
                    $route['task_id'] ?? '',
                    $route['route'],
                    $request,
                ),
                'terminal_open', 'terminal_stop' => ($this->terminal)(
                    $route['task_id'] ?? '',
                    $route['route'],
                    $request,
                ),
                'setup_install', 'setup_remove', 'setup_sync_policy', 'setup_sync_git' => $this->setup->mutate(
                    $route['route'],
                    $route['agent'] ?? '',
                    $request,
                ),
            };
        } catch (BoardConfigurationException $exception) {
            // agent-kanban's typed answer that this project has no resolvable
            // board. Its own message says what to configure; the UI only shows it.
            return $this->errorPage(
                503,
                'Board not configured',
                $exception->getMessage(),
                'Reported by agent-kanban for this project. Nothing was changed. Configure the board, or open Setup to see what this project has installed.',
            );
        } catch (BoardConflictException $exception) {
            // The page showed an older revision of the card, or someone else holds it: agent-kanban
            // refuses the write rather than overwrite what changed since. Its message names the card.
            return $this->errorPage(
                409,
                'The card changed',
                $exception->getMessage(),
                'Reported by agent-kanban, which refused this change. Reload the card or the board and repeat it if it still applies.',
            );
        } catch (BoardValidationException $exception) {
            if ($request->method !== 'POST') {
                error_log('agent-ui request failed: ' . $exception->getMessage());

                return $this->errorPage(500, 'Something went wrong', $this->templates->plainText('Operation failed. Inspect the local server log for details.'));
            }

            return $this->errorPage(400, 'Request rejected', $exception->getMessage(), 'Reported by agent-kanban, which refused this change.');
        } catch (LearningValidationException $exception) {
            // agent-learning validates its repository as a whole and refuses to project an invalid
            // one. The UI never writes Learning records, so this is always the repository's state,
            // and its message names the record and the repair. Show it instead of a bare 500.
            return $this->errorPage(
                503,
                'Learning repository is invalid',
                $exception->getMessage(),
                'Reported by agent-learning while reading the Learning repository. Nothing was changed. Durable guidance files such as MEMORY.md are bound to their applied proposals, so edit them through a proposal or repair the record as the message says.',
            );
        } catch (InvalidArgumentException $exception) {
            // agent-ui's own refusal reads in the page's language; any other message stays as given.
            $message = $exception instanceof RequestRejected
                ? $exception->translated($this->templates->plainText(...))
                : $exception->getMessage();

            return $request->method === 'POST'
                ? $this->errorPage(400, 'Request rejected', $message)
                : $this->errorPage(404, 'Page not found', $message);
        } catch (Throwable $exception) {
            error_log('agent-ui request failed: ' . $exception->getMessage());

            return $this->errorPage(500, 'Something went wrong', $this->templates->plainText('Operation failed. Inspect the local server log for details.'));
        }
    }

    /**
     * Errors are pages of this control plane, not a way out of it.
     *
     * A mistyped URL, an expired CSRF token and an owner failure used to drop
     * the operator onto an unstyled stub with no navigation, so the fastest
     * route back into the app was the browser's back button.
     *
     * The heading and note are agent-ui's own English text and read in the page's language.
     * The message is an owner's exception message, which stays as the owner sent it, or
     * agent-ui's own refusal (RequestRejected), which the caller has already translated.
     */
    private function errorPage(int $status, string $heading, string $message, ?string $note = null): Response
    {
        try {
            return Response::html($this->templates->render('error/index', [
                'status' => $status,
                'heading' => $this->templates->plainText($heading),
                'message' => $message,
                'note' => $note === null ? null : $this->templates->plainText($note),
            ]), $status);
        } catch (Throwable) {
            // The layout itself is unavailable; say so rather than rendering nothing.
            return Response::html(
                '<!doctype html><html lang="en"><head><meta charset="utf-8"><title>agent-ui</title></head>'
                . '<body><h1>' . TemplateRenderer::escape($heading) . '</h1><p>'
                . TemplateRenderer::escape($message)
                . '</p><p><a href="/">Overview</a></p></body></html>',
                $status,
            );
        }
    }
}
