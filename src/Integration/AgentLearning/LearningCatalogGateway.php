<?php

declare(strict_types=1);

namespace voku\AgentUi\Integration\AgentLearning;

use Throwable;
use voku\AgentLearning\Catalog\FindingProjection;
use voku\AgentLearning\Catalog\GuidanceProjection;
use voku\AgentLearning\Catalog\LearningOverview;
use voku\AgentLearning\Catalog\ProposalProjection;
use voku\AgentLearning\Catalog\TaskLearningProjection;
use voku\AgentLearning\CorpusAnalysisResult;
use voku\AgentLearning\LearningCatalog;
use voku\AgentLearning\LearningLineageProjectionUnavailable;
use voku\AgentLearning\LearningLineageService;
use voku\AgentLearning\LearningNoteService;
use voku\AgentLoop\ProjectLayout;

/**
 * Thin UI integration over Learning's typed, read-only catalog.
 *
 * The Learning root is resolved by agent-loop's ProjectLayout owner. The UI
 * never discovers Learning state by scanning directories or parsing records.
 */
final readonly class LearningCatalogGateway
{
    private LearningCatalog $catalog;

    private string $learningRoot;

    private LearningNoteService $notes;

    public function __construct(private string $projectRoot, ?LearningCatalog $catalog = null, ?string $learningRoot = null)
    {
        $this->learningRoot = $learningRoot ?? (new ProjectLayout($projectRoot))->learningRoot();
        $this->catalog = $catalog ?? new LearningCatalog($this->learningRoot);
        $this->notes = new LearningNoteService();
    }

    /**
     * A gateway whose catalog queries all read one validation of the Learning root.
     *
     * The live catalog re-validates the whole repository for every query; a page
     * that lists records and opens several of them asks dozens of questions about
     * the same moment. The snapshot is the owner's (LearningCatalog::snapshot());
     * take one per rendered page, never keep it across requests.
     */
    public function snapshot(): self
    {
        return new self($this->projectRoot, $this->catalog->snapshot(), $this->learningRoot);
    }

    /**
     * Whether this project has a Learning root at all.
     *
     * The catalog answers an absent root with empty lists, which is the same
     * thing it says about a root that holds nothing. A reader that must tell
     * "Learning is not set up" from "Learning has no such record" - search does -
     * asks here first rather than guessing from an empty list.
     */
    public function isAvailable(): bool
    {
        return is_dir($this->learningRoot);
    }

    /**
     * Whether agent-learning would let this Finding become a LearningNote.
     *
     * The verdict is the owner's; a Finding it cannot see is reported as
     * unavailable rather than assumed promotable or assumed blocked.
     */
    public function promotionReadiness(string $findingId): ?FindingPromotionSnapshot
    {
        if (!is_dir($this->learningRoot)) {
            return null;
        }

        try {
            $readiness = $this->notes->promotionReadiness($this->learningRoot, $findingId);
        } catch (Throwable) {
            return null;
        }

        return FindingPromotionSnapshot::fromOwner($readiness);
    }

    /**
     * Readiness for every Finding still eligible to become a note.
     *
     * `null` is a project with no readable Learning at all, which is a
     * different fact from a project whose Learning holds no eligible Finding.
     * Collapsing them would let an unconfigured repository read as a tidy one.
     *
     * @return list<FindingPromotionSnapshot>|null
     */
    public function promotionCandidates(): ?array
    {
        if (!is_dir($this->learningRoot)) {
            return null;
        }

        try {
            $candidates = $this->notes->candidatePromotionReadiness($this->learningRoot);
        } catch (Throwable) {
            return null;
        }

        return array_map(FindingPromotionSnapshot::fromOwner(...), $candidates);
    }

    public function overview(): LearningOverview
    {
        return $this->catalog->overview();
    }

    /**
     * @return list<FindingProjection>
     */
    public function findings(?string $status = null): array
    {
        return $this->catalog->findings($status);
    }

    /**
     * @return list<ProposalProjection>
     */
    public function proposals(?string $status = null): array
    {
        return $this->catalog->proposals($status);
    }

    /**
     * @return list<array{subject: string, rule: string, canonicalHome: string}>
     */
    public function memoryRules(): array
    {
        return MemoryReader::parse($this->projectRoot)['rules'];
    }

    /**
     * @return list<array{archivedOn: string, task: string, summary: string, reason: string, candidate: string, promotedTo: string}>
     */
    public function archivedTasks(): array
    {
        return MemoryReader::parse($this->projectRoot)['archivedTasks'];
    }

    public function finding(string $findingId): ?FindingProjection
    {
        return $this->catalog->finding($findingId);
    }

    public function proposal(string $proposalId): ?ProposalProjection
    {
        return $this->catalog->proposal($proposalId);
    }

    public function guidance(string $guidanceId): ?GuidanceProjection
    {
        return $this->catalog->guidance($guidanceId);
    }

    public function task(string $taskId): TaskLearningProjection
    {
        return $this->catalog->forTask($taskId);
    }

    /**
     * The notes this task's lineage taught, without ever repairing Learning's cache.
     *
     * A page view is a GET and changes nothing, so the lineage projection is read
     * in Learning's observing mode: absent or stale is reported as such rather
     * than rebuilt under the reader. Anything else Learning refuses is `invalid`,
     * logged once for the operator and never echoed to the browser.
     */
    public function taskPrecedents(string $taskId): TaskPrecedentSnapshot
    {
        if (!is_dir($this->learningRoot)) {
            return TaskPrecedentSnapshot::noLearning();
        }

        try {
            return TaskPrecedentSnapshot::available(
                (new LearningLineageService())->precedentsForTask(
                    $this->learningRoot,
                    $taskId,
                    $this->projectRoot,
                    repairProjection: false,
                ),
            );
        } catch (LearningLineageProjectionUnavailable) {
            return TaskPrecedentSnapshot::projectionUnavailable();
        } catch (Throwable $exception) {
            error_log('agent-ui task precedent read failed: ' . $exception->getMessage());

            return TaskPrecedentSnapshot::invalid();
        }
    }

    public function corpusAnalytics(): ?CorpusAnalysisResult
    {
        if (!is_dir($this->learningRoot)) {
            return null;
        }

        try {
            return $this->catalog->corpusAnalytics();
        } catch (Throwable) {
            return null;
        }
    }
}
