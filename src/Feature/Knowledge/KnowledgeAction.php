<?php

declare(strict_types=1);

namespace voku\AgentUi\Feature\Knowledge;

use InvalidArgumentException;
use Throwable;
use voku\AgentLearning\Catalog\FindingProjection;
use voku\AgentLearning\Catalog\ProposalProjection;
use voku\AgentUi\Feature\Task\TaskContextComposer;
use voku\AgentUi\Http\Request;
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

        $findings = [];
        foreach ($overview->recentFindingIds as $findingId) {
            $finding = $learning->finding($findingId);
            if ($finding instanceof FindingProjection) {
                $findings[] = $finding;
            }
        }
        $proposals = [];
        foreach ($overview->recentProposalIds as $proposalId) {
            $proposal = $learning->proposal($proposalId);
            if ($proposal instanceof ProposalProjection) {
                $proposals[] = $proposal;
            }
        }

        $allFindings = $learning->findings($status);
        $allProposals = $learning->proposals($status);
        $memoryRules = $learning->memoryRules();
        $archivedTasks = $learning->archivedTasks();

        return Response::html($this->templates->render('knowledge/index', [
            'overview' => $overview,
            'recent_findings' => $findings,
            'recent_proposals' => $proposals,
            'all_findings' => $allFindings,
            'all_proposals' => $allProposals,
            'memory_rules' => $memoryRules,
            'archived_tasks' => $archivedTasks,
            'current_tab' => $tab,
            'current_status' => $status,
            'promotion_candidates' => $learning->promotionCandidates(),
            'corpus_analytics' => $learning->corpusAnalytics(),
            'project_label' => $this->projectPrefix(),
        ]));
    }

    public function finding(string $findingId): Response
    {
        $finding = $this->learning->finding($findingId);
        if ($finding === null) {
            throw new InvalidArgumentException('Learning finding not found.');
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
            throw new InvalidArgumentException('Learning proposal not found.');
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
            throw new InvalidArgumentException('Durable guidance not found.');
        }

        return Response::html($this->templates->render('knowledge/guidance', [
            'guidance' => $guidance,
            'project_label' => $this->projectPrefix(),
        ]));
    }

    public function task(string $taskId): Response
    {
        return Response::html($this->templates->render('knowledge/task', [
            'learning' => $this->learning->task($taskId),
            'precedents' => $this->learning->taskPrecedents($taskId),
            'delivered' => $this->delivered->forTask($taskId),
            'downstream_deliveries' => $this->delivered->downstreamDeliveries(),
            'task_context' => $this->taskContext->forTask($taskId),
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
