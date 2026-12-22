<?php

declare(strict_types=1);

namespace voku\AgentUi\Feature\HumanDecision;

use voku\AgentUi\Http\FlashNotice;
use voku\AgentUi\Http\Request;
use voku\AgentUi\Http\RequestRejected;
use voku\AgentUi\Http\Response;
use voku\AgentUi\Integration\AgentLoop\HumanDecisionGateway;
use voku\AgentUi\Security\CsrfTokenManager;

final readonly class HumanDecisionAction
{
    public function __construct(
        private HumanDecisionGateway $decisions,
        private CsrfTokenManager $csrf,
        private FlashNotice $notice = new FlashNotice(),
    ) {
    }

    /** @param 'approve'|'reject'|'review_ack'|'learning'|'attention' $route */
    public function __invoke(string $taskId, string $route, Request $request): Response
    {
        $this->csrf->assertValid($request->body['_csrf'] ?? null);
        $returnPath = $this->returnPath($taskId, $request);
        $actor = $request->requiredString('actor', 200);

        match ($route) {
            'approve' => $this->approve($taskId, $actor, $request),
            'reject' => $this->reject($taskId, $actor, $request),
            'review_ack' => $this->acknowledgeReview($taskId, $actor, $request),
            'learning' => $this->learning($taskId, $actor, $request),
            'attention' => $this->attention($taskId, $actor, $request),
        };

        return Response::redirect($returnPath);
    }

    private function approve(string $taskId, string $actor, Request $request): void
    {
        $revision = $this->revision($request, 'approve');
        $this->decisions->approve($taskId, $actor, $revision, $this->reviewedHead($request), $request->body['explanation_digest'] ?? null, $this->reviewedContent($request));

        $this->notice->record('agent-loop recorded the Contract approval for %s by %s.', $taskId, $actor);
    }

    private function reject(string $taskId, string $actor, Request $request): void
    {
        $revision = $this->revision($request, 'reject');
        $reason = $request->requiredString('reason', 4000);
        $kind = $request->body['kind'] ?? 'rejection';
        if ($kind === 'change_request') {
            $this->decisions->requestChanges($taskId, $actor, $revision, $reason, $this->reviewedHead($request), $request->body['explanation_digest'] ?? null);

            $this->notice->record('agent-loop recorded a change request on Contract revision %d for %s by %s. It stays unapproved until a revised revision is approved.', $revision, $taskId, $actor);

            return;
        }
        if ($kind !== 'rejection') {
            throw new RequestRejected('The decision kind must be change_request or rejection.');
        }
        $this->decisions->reject($taskId, $actor, $revision, $reason, $this->reviewedHead($request), $request->body['explanation_digest'] ?? null);

        $this->notice->record('agent-loop recorded the rejection of Contract revision %d for %s by %s. The task stays blocked until a human decides to re-plan it.', $revision, $taskId, $actor);
    }

    private function revision(Request $request, string $verb): int
    {
        $reviewed = $request->body['revision'] ?? null;
        $revision = is_string($reviewed) && preg_match('/^[1-9][0-9]*$/D', $reviewed) === 1
            ? filter_var($reviewed, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]])
            : false;
        if (!is_int($revision)) {
            throw match ($verb) {
                'approve' => new RequestRejected('A positive Contract revision is required to approve this task.'),
                'reject' => new RequestRejected('A positive Contract revision is required to reject this task.'),
                default => new RequestRejected('A positive Contract revision is required to resolve Attention for this task.'),
            };
        }

        return $revision;
    }

    /** The HEAD the human reviewed; agent-loop refuses the decision when it moved. */
    /** The content digest agent-loop gave the rendered Contract; agent-loop checks it, the UI only carries it. */
    private function reviewedContent(Request $request): ?string
    {
        $digest = trim($request->body['contract_sha256'] ?? '');

        return $digest === '' ? null : $digest;
    }

    private function reviewedHead(Request $request): ?string
    {
        $head = trim($request->body['head_commit'] ?? '');
        if ($head === '') {
            return null;
        }
        if (preg_match('/^[a-f0-9]{40,64}$/D', $head) !== 1) {
            throw new RequestRejected('The reviewed repository HEAD is malformed; reload the page.');
        }

        return $head;
    }

    private function acknowledgeReview(string $taskId, string $actor, Request $request): void
    {
        $digest = $request->requiredString('report_sha256', 80);
        $this->decisions->acknowledgeReview($taskId, $digest, $actor);

        $this->notice->record('agent-loop recorded the review acknowledgement by %s for report %s.', $actor, $digest);
    }

    private function learning(string $taskId, string $actor, Request $request): void
    {
        $decision = $request->requiredString('decision', 40);
        if (!in_array($decision, ['no_durable_learning', 'follow_up_required'], true)) {
            throw new RequestRejected('Unsupported Learning decision for this UI form.');
        }

        $followUpRef = null;
        if ($decision === 'follow_up_required') {
            $followUpRef = $request->requiredString('follow_up_ref', 500);
        }

        $this->decisions->recordLearning(
            $taskId,
            $decision,
            $actor,
            $request->requiredString('reason', 2000),
            $followUpRef,
        );

        $this->notice->record('agent-learning recorded the "%s" decision for %s.', str_replace('_', ' ', $decision), $taskId);
    }

    private function attention(string $taskId, string $actor, Request $request): void
    {
        $attentionId = $request->requiredString('attention_id', 120);
        $responseValue = trim($request->body['response'] ?? '');
        $response = $responseValue === '' ? null : $request->requiredString('response', 4000);
        $revision = $this->revision($request, 'resolve Attention for');
        $attempt = filter_var($request->body['attempt'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        if (!is_int($attempt)) {
            throw new RequestRejected('The reviewed execution attempt is missing; reload the page.');
        }
        // A null HEAD (no Git checkout) is part of the reviewed identity too;
        // agent-loop compares it with the current HEAD under its own lock.
        $head = $this->reviewedHead($request);

        $this->decisions->resolveAttention($taskId, $attentionId, $actor, $response, [
            'contract_revision' => $revision,
            'execution_plan_digest' => $request->requiredString('execution_plan_digest', 80),
            'attempt' => $attempt,
            'candidate_revision' => $request->requiredString('candidate_revision', 200),
            'head_commit' => $head,
        ]);

        if ($response === null) {
            $this->notice->record('agent-loop recorded the Attention resolution for %s (%s) by %s.', $taskId, $attentionId, $actor);
        } else {
            $this->notice->record('agent-loop recorded the Attention resolution for %s (%s) by %s with a response for the resumed stage.', $taskId, $attentionId, $actor);
        }
    }

    private function returnPath(string $taskId, Request $request): string
    {
        $returnTo = trim($request->body['return_to'] ?? '');
        if ($returnTo === '') {
            return '/task/' . rawurlencode($taskId);
        }
        // The board, with the board, text and filter it showed.
        if (preg_match('#^/(\?[\w=&%.+-]*)?$#D', $returnTo) === 1) {
            return $returnTo;
        }
        if ($returnTo === 'progress') {
            return '/task/' . rawurlencode($taskId) . '/progress';
        }

        throw new RequestRejected('Unsupported human-decision return target.');
    }
}
