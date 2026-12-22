<?php

declare(strict_types=1);

namespace voku\AgentUi\Feature\Knowledge;

use Throwable;
use voku\AgentLearning\Catalog\FindingProjection;
use voku\AgentLearning\Catalog\ProposalProjection;
use voku\AgentUi\Feature\Task\TaskContextComposer;
use voku\AgentUi\Http\Request;
use voku\AgentUi\Http\RequestRejected;
use voku\AgentUi\Http\Response;
use voku\AgentUi\Integration\AgentKanban\BoardProjectionGateway;
use voku\AgentUi\Integration\AgentLearning\LearningCatalogGateway;
use voku\AgentUi\View\TemplateRenderer;

final readonly class KnowledgeAction
{
    public function __construct(
        private LearningCatalogGateway $learning,
        private TaskContextComposer $taskContext,
        private DeliveredPrecedentComposer $delivered,
        private TemplateRenderer $templates,
        private ?BoardProjectionGateway $board = null,
    ) {
    }

    public function overview(?Request $request = null): Response
    {
        // One page, one moment: every query below reads the same Learning validation.
        $learning = $this->learning->snapshot();
        $overview = $learning->overview();
        $tab = $request?->query['tab'] ?? 'overview';
        $status = $request?->query['status'] ?? null;

        // Read only what the selected tab shows (voku/agent-ui#256, item 5). Each list re-reads the corpus from
        // agent-learning, and on a large corpus the analytics and the promotion readiness of every open Finding
        // cost a third of the page. The navigation's counts come from the overview, the Durable Rules and the
        // archived tasks, so those are read on every tab. Any other tab value shows the overview.
        $isOverview = !in_array($tab, ['rules', 'findings', 'proposals', 'archived', 'analytics'], true);

        $findings = [];
        $proposals = [];
        if ($isOverview) {
            foreach ($overview->recentFindingIds as $findingId) {
                $finding = $learning->finding($findingId);
                if ($finding instanceof FindingProjection) {
                    $findings[] = $finding;
                }
            }
            foreach ($overview->recentProposalIds as $proposalId) {
                $proposal = $learning->proposal($proposalId);
                if ($proposal instanceof ProposalProjection) {
                    $proposals[] = $proposal;
                }
            }
        }

        return Response::html($this->templates->render('knowledge/index', [
            'overview' => $overview,
            'recent_findings' => $findings,
            'recent_proposals' => $proposals,
            'all_findings' => $tab === 'findings' ? $learning->findings($status) : [],
            'all_proposals' => $tab === 'proposals' ? $learning->proposals($status) : [],
            'memory_rules' => $learning->memoryRules(),
            'archived_tasks' => $learning->archivedTasks(),
            'current_tab' => $tab,
            'current_status' => $status,
            'promotion_candidates' => $isOverview ? $learning->promotionCandidates() : null,
            'corpus_analytics' => $isOverview || $tab === 'analytics' ? $learning->corpusAnalytics() : null,
            'project_label' => $this->projectPrefix(),
        ]));
    }

    public function finding(string $findingId): Response
    {
        $finding = $this->learning->finding($findingId);
        if ($finding === null) {
            throw new RequestRejected('Learning finding not found.');
        }

        return Response::html($this->templates->render('knowledge/finding', [
            'finding' => $finding,
            'promotion' => $this->learning->promotionReadiness($findingId),
            'derived_notes' => $this->delivered->findingLineage($findingId),
            'project_label' => $this->projectPrefix(),
        ]));
    }

    public function proposal(string $proposalId): Response
    {
        $proposal = $this->learning->proposal($proposalId);
        if ($proposal === null) {
            throw new RequestRejected('Learning proposal not found.');
        }

        return Response::html($this->templates->render('knowledge/proposal', [
            'proposal' => $proposal,
            'project_label' => $this->projectPrefix(),
        ]));
    }

    public function guidance(string $guidanceId): Response
    {
        $guidance = $this->learning->guidance($guidanceId);
        if ($guidance === null) {
            throw new RequestRejected('Durable guidance not found.');
        }

        return Response::html($this->templates->render('knowledge/guidance', [
            'guidance' => $guidance,
            'project_label' => $this->projectPrefix(),
        ]));
    }

    /** What a task taught us outlives its card, and Knowledge links here for every task a record names. */
    public function task(string $taskId): Response
    {
        $taskContext = $this->taskContext->forTaskWithCard($taskId);
        $taskId = $taskContext->taskId ?? $taskId;

        return Response::html($this->templates->render('knowledge/task', [
            'learning' => $this->learning->task($taskId),
            'precedents' => $this->learning->taskPrecedents($taskId),
            'delivered' => $this->delivered->forTask($taskId, $this->templates->plainText(...)),
            'downstream_deliveries' => $this->delivered->downstreamDeliveries(),
            'task_context' => $taskContext,
            'project_label' => $this->projectPrefix(),
        ]));
    }

    private function projectPrefix(): ?string
    {
        try {
            return $this->board?->board()->projectPrefix;
        } catch (Throwable) {
            return null;
        }
    }
}
