<?php

declare(strict_types=1);

namespace voku\AgentUi\Feature\PromptWorkbench;

use InvalidArgumentException;
use voku\AgentRecallCompiler\OperatingPromptArgument;
use voku\AgentRecallCompiler\OperatingPromptRecipe;
use voku\AgentRecallCompiler\OperatingPromptRequest;
use voku\AgentUi\Feature\Task\TaskContextComposer;
use voku\AgentUi\Http\Request;
use voku\AgentUi\Http\RequestRejected;
use voku\AgentUi\Http\Response;
use voku\AgentUi\Integration\AgentKanban\BoardProjectionGateway;
use voku\AgentUi\Integration\AgentKanban\CardSnapshot;
use voku\AgentUi\Integration\AgentLoop\WorkflowPromptGateway;
use voku\AgentUi\Integration\AgentRecallCompiler\ContextExplanationGateway;
use voku\AgentUi\Integration\AgentRecallCompiler\OperatingPromptCatalogGateway;
use voku\AgentUi\View\TemplateRenderer;

final readonly class PromptWorkbenchAction
{
    public function __construct(
        private BoardProjectionGateway $board,
        private WorkflowPromptGateway $workflow,
        private OperatingPromptCatalogGateway $catalog,
        private ContextExplanationGateway $context,
        private PromptApplicabilityEvaluator $applicability,
        private PromptComposer $composer,
        private TaskContextComposer $taskContext,
        private TemplateRenderer $templates,
    ) {
    }

    public function newTask(Request $request): Response
    {
        return $this->render(null, $request);
    }

    public function task(string $taskId, Request $request): Response
    {
        return $this->render($this->board->card($taskId), $request);
    }

    private function render(?CardSnapshot $card, Request $request): Response
    {
        $recipes = $this->catalog->recipes();
        $taskAware = $card !== null;
        $taskId = $card->id ?? strtoupper(trim($request->body['task_id'] ?? ''));
        $goal = trim($request->body['goal'] ?? '');
        $additionalInstruction = trim($request->body['additional_instruction'] ?? '');
        $selectedRecipeId = trim($request->body['recipe'] ?? $request->query['recipe'] ?? '');
        if ($selectedRecipeId === '' && $taskAware) {
            foreach ($recipes as $candidate) {
                if ($candidate->id === 'continue-until-done') {
                    $selectedRecipeId = 'continue-until-done';
                    break;
                }
            }
        }
        $argumentValues = $this->argumentValues($request->body !== [] ? $request->body : $request->query);
        if ($selectedRecipeId === 'continue-until-done' && (!isset($argumentValues['done_condition']) || $argumentValues['done_condition'] === '')) {
            $argumentValues['done_condition'] = 'All approved acceptance criteria and validation pass without errors.';
        }
        $context = $card === null ? null : $this->context->task($card->id);
        $errors = [];
        $composition = null;

        if ($request->method === 'POST') {
            $action = $request->body['action'] ?? '';
            if ($action === 'select') {
                if ($selectedRecipeId === '') {
                    $errors[] = new RequestRejected('Choose an operating-prompt recipe explicitly.');
                } else {
                    try {
                        $this->catalog->recipe($selectedRecipeId);
                    } catch (InvalidArgumentException $exception) {
                        $errors[] = self::rejection($exception);
                    }
                }
            } elseif ($action === 'generate') {
                if ($taskId === '') {
                    $errors[] = new RequestRejected('Task ID is required.');
                }
                if (!$taskAware && $goal === '') {
                    $errors[] = new RequestRejected('Goal is required for a new task prompt.');
                }
                if ($selectedRecipeId === '') {
                    $errors[] = new RequestRejected('Choose an operating-prompt recipe explicitly.');
                }

                if ($errors === []) {
                    try {
                        $recipe = $this->catalog->recipe($selectedRecipeId);
                        if ($additionalInstruction !== '' && !$recipe->allowsAdditionalInstruction()) {
                            $errors[] = new RequestRejected('Selected recipe does not allow additional developer instructions.');
                        }

                        $arguments = $this->normalizeArguments($request->body, $recipe);
                        $preview = $this->catalog->preview(new OperatingPromptRequest($recipe->id, $arguments));
                        if (!$preview->validation->valid) {
                            // Recall's validation errors stay as Recall gives them.
                            foreach ($preview->validation->errors as $validationError) {
                                $errors[] = new RequestRejected('%s', [$validationError]);
                            }
                        }

                        if ($errors === []) {
                            $envelope = $taskAware
                                ? $this->workflow->continue($taskId)
                                : $this->workflow->start($taskId);
                            $errors = $this->applicability->errors($recipe, $envelope, $context);

                            if ($errors === []) {
                                $composition = $this->composer->compose(
                                    workflow: $envelope,
                                    recipe: $recipe,
                                    preview: $preview,
                                    arguments: $arguments,
                                    goal: $goal,
                                    additionalInstruction: $additionalInstruction,
                                    card: $card,
                                    context: $context,
                                );
                            }
                        }
                    } catch (InvalidArgumentException $exception) {
                        $errors[] = self::rejection($exception);
                    }
                }
            } else {
                $errors[] = new RequestRejected('Unknown prompt workbench action.');
            }
        }

        $workbench = new PromptWorkbenchViewModel(
            taskAware: $taskAware,
            taskId: $taskId === '' ? null : $taskId,
            taskTitle: $card?->title,
            recipes: $recipes,
            selectedRecipeId: $selectedRecipeId,
            argumentValues: $argumentValues,
            goal: $goal,
            additionalInstruction: $additionalInstruction,
            context: $context,
            composition: $composition,
            errors: PromptApplicabilityEvaluator::unique($errors),
        );
        $status = $errors === [] ? 200 : 400;

        // The live preview asks for the result region only. It is the same
        // POST, the same owner calls and the same partial the full page
        // renders, so a preview can never disagree with Generate.
        if ($request->method === 'POST' && ($request->body['_fragment'] ?? '') === 'result') {
            return Response::html($this->templates->render('prompts/_result', ['workbench' => $workbench]), $status);
        }

        // The task workspace embeds the same form in its Prompts panel. It asks
        // for the form region only; recipes, fields and results are still the
        // owner-driven markup of this page.
        if ($request->method === 'GET' && $card !== null && ($request->query['_fragment'] ?? '') === 'form') {
            return Response::html($this->templates->render('prompts/_form', ['workbench' => $workbench]), $status);
        }

        return Response::html($this->templates->render('prompts/index', [
            'workbench' => $workbench,
            'task_context' => $card === null ? null : $this->taskContext->forCard($card),
        ]), $status);
    }

    /**
     * @param array<string, string> $data
     * @return array<string, string>
     */
    private function argumentValues(array $data): array
    {
        $values = [];
        foreach ($data as $name => $value) {
            if (!str_starts_with($name, 'arg_')) {
                continue;
            }
            $argumentName = substr($name, 4);
            if ($argumentName !== '') {
                $values[$argumentName] = $value;
            }
        }
        ksort($values, SORT_STRING);

        return $values;
    }

    /**
     * @param array<string, string> $body
     * @return array<string, bool|int|string>
     */
    private function normalizeArguments(array $body, OperatingPromptRecipe $recipe): array
    {
        $known = [];
        foreach ($recipe->arguments as $argument) {
            $known[$argument->name] = $argument;
        }

        $arguments = [];
        foreach ($this->argumentValues($body) as $name => $rawValue) {
            $rawValue = trim($rawValue);
            if ($rawValue === '') {
                continue;
            }

            $argument = $known[$name] ?? null;
            if ($argument === null) {
                $arguments[$name] = $rawValue;
                continue;
            }

            $arguments[$name] = $this->normalizeArgumentValue($rawValue, $argument);
        }
        ksort($arguments, SORT_STRING);

        return $arguments;
    }

    private function normalizeArgumentValue(string $rawValue, OperatingPromptArgument $argument): bool|int|string
    {
        if ($argument->type === OperatingPromptArgument::TYPE_BOOLEAN) {
            return match ($rawValue) {
                'true' => true,
                'false' => false,
                default => $rawValue,
            };
        }
        if ($argument->type === OperatingPromptArgument::TYPE_INTEGER) {
            $integer = filter_var($rawValue, FILTER_VALIDATE_INT);

            return is_int($integer) ? $integer : $rawValue;
        }

        return $rawValue;
    }

    /** agent-ui's own refusal as it is; any other message (an owner's) as an argument, as given. */
    private static function rejection(InvalidArgumentException $exception): RequestRejected
    {
        return $exception instanceof RequestRejected ? $exception : new RequestRejected('%s', [$exception->getMessage()]);
    }
}
