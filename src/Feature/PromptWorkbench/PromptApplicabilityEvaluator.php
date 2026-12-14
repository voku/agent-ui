<?php

declare(strict_types=1);

namespace voku\AgentUi\Feature\PromptWorkbench;

use voku\AgentLoop\Workflow\WorkflowPromptEnvelope;
use voku\AgentRecallCompiler\OperatingPromptRecipe;
use voku\AgentUi\Http\RequestRejected;
use voku\AgentUi\Integration\AgentRecallCompiler\ContextExplanationSnapshot;

final readonly class PromptApplicabilityEvaluator
{
    /**
     * Why the selected recipe may not become a prompt now, as agent-ui's own
     * refusals: English source text with its arguments, translated where shown.
     * An owner's text (Loop's disagreements, Recall's context problem) is an
     * argument of '%s' and stays as the owner gave it.
     *
     * @return list<RequestRejected>
     */
    public function errors(
        OperatingPromptRecipe $recipe,
        WorkflowPromptEnvelope $workflow,
        ?ContextExplanationSnapshot $context,
    ): array {
        $errors = [];

        if ($recipe->requiresTaskContext() && $workflow->mode !== WorkflowPromptEnvelope::MODE_CONTINUE) {
            $errors[] = new RequestRejected('Recipe %s requires an existing task with current owner state.', [$recipe->id]);
        }

        foreach ($workflow->disagreements as $disagreement) {
            $errors[] = new RequestRejected('%s', [sprintf(
                '%s [%s]: %s',
                $disagreement['owner'],
                $disagreement['code'],
                $disagreement['message'],
            )]);
        }

        if ($recipe->requiresMutationAuthority() && !$workflow->mutationAllowed) {
            $state = $workflow->state;
            $nextAction = $workflow->nextAction !== null && $workflow->nextAction !== '' ? $workflow->nextAction : null;
            $errors[] = match (true) {
                $state !== null && $nextAction !== null => new RequestRejected(
                    'Recipe %s requires current workflow mutation authority; current state is %s. Canonical next action: %s.',
                    [$recipe->id, $state, $nextAction],
                ),
                $state !== null => new RequestRejected(
                    'Recipe %s requires current workflow mutation authority; current state is %s.',
                    [$recipe->id, $state],
                ),
                $nextAction !== null => new RequestRejected(
                    'Recipe %s requires current workflow mutation authority. Canonical next action: %s.',
                    [$recipe->id, $nextAction],
                ),
                default => new RequestRejected('Recipe %s requires current workflow mutation authority.', [$recipe->id]),
            };
        }

        if ($context !== null) {
            if ($context->status === ContextExplanationSnapshot::INVALID) {
                $errors[] = $context->problem !== null
                    ? new RequestRejected('%s', [$context->problem])
                    : new RequestRejected('Persisted Recall context is invalid.');
            }

            $explanation = $context->explanation;
            if ($explanation !== null) {
                if (
                    $workflow->recallCompilationId !== null
                    && $explanation->compilationId !== null
                    && !hash_equals($workflow->recallCompilationId, $explanation->compilationId)
                ) {
                    $errors[] = new RequestRejected('Recall context compilation does not match the current workflow envelope.');
                }
                if (
                    $workflow->recallBundleSha256 !== null
                    && !hash_equals($workflow->recallBundleSha256, $explanation->bundleSha256)
                ) {
                    $errors[] = new RequestRejected('Recall context bundle does not match the current workflow envelope.');
                }
            }
        }

        return self::unique($errors);
    }

    /**
     * The refusals once each, by the English text they show; the first of equal ones is kept.
     *
     * @param list<RequestRejected> $errors
     *
     * @return list<RequestRejected>
     */
    public static function unique(array $errors): array
    {
        $unique = [];
        foreach ($errors as $error) {
            $unique[$error->getMessage()] ??= $error;
        }

        return array_values($unique);
    }
}
