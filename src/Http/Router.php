<?php

declare(strict_types=1);

namespace voku\AgentUi\Http;

use InvalidArgumentException;

final readonly class Router
{
    /** @return array{route: 'health'|'home'|'board'|'board_new'|'board_create'|'setup'|'prompts'|'commands'|'coordination'|'coordination_decision'|'knowledge'|'knowledge_dream'|'knowledge_dream_write'|'knowledge_finding'|'knowledge_proposal'|'knowledge_guidance'|'map'|'map_graph'|'map_symbol'|'map_context'|'map_source'|'map_impact'|'search'|'task'|'task_progress'|'task_progress_json'|'task_edit'|'task_update'|'task_move'|'task_archive'|'task_restore'|'task_claim'|'task_release'|'task_contract'|'task_contract_propose'|'task_prompts'|'task_learning'|'context'|'work'|'evidence'|'history'|'handoff'|'task_review_html'|'task_explanation_html'|'approve'|'reject'|'review_ack'|'learning'|'attention'|'runner_run'|'runner_resume'|'runner_cancel'|'terminal_open'|'terminal_stop'|'setup_install'|'setup_remove'|'setup_sync_policy'|'setup_sync_git', task_id?: string, knowledge_id?: string, agent?: string} */
    public function match(Request $request): array
    {
        if ($request->method === 'GET' || $request->method === 'HEAD') {
            if ($request->path === '/__agent-ui/health') {
                return ['route' => 'health'];
            }
            if ($request->path === '/') {
                return ['route' => 'home'];
            }
            if ($request->path === '/setup') {
                return ['route' => 'setup'];
            }
            if ($request->path === '/prompts') {
                return ['route' => 'prompts'];
            }
            if ($request->path === '/commands') {
                return ['route' => 'commands'];
            }
            if ($request->path === '/coordination') {
                return ['route' => 'coordination'];
            }
            if ($request->path === '/coordination/decision') {
                return ['route' => 'coordination_decision'];
            }
            if ($request->path === '/board') {
                return ['route' => 'board'];
            }
            if ($request->path === '/board/new' || $request->path === '/task/new') {
                return ['route' => 'board_new'];
            }
            if ($request->path === '/search') {
                return ['route' => 'search'];
            }
            if ($request->path === '/map') {
                return ['route' => 'map'];
            }
            if ($request->path === '/map/graph') {
                return ['route' => 'map_graph'];
            }
            if ($request->path === '/map/symbol') {
                return ['route' => 'map_symbol'];
            }
            if ($request->path === '/map/context') {
                return ['route' => 'map_context'];
            }
            if ($request->path === '/map/source') {
                return ['route' => 'map_source'];
            }
            if ($request->path === '/map/impact') {
                return ['route' => 'map_impact'];
            }
            if ($request->path === '/knowledge') {
                return ['route' => 'knowledge'];
            }
            if ($request->path === '/knowledge/dream') {
                return ['route' => 'knowledge_dream'];
            }
            foreach ([
                'knowledge_finding' => '#^/knowledge/findings/([A-Za-z0-9._-]+)$#',
                'knowledge_proposal' => '#^/knowledge/proposals/([A-Za-z0-9._-]+)$#',
                'knowledge_guidance' => '#^/knowledge/guidance/([A-Za-z0-9._-]+)$#',
            ] as $route => $pattern) {
                $knowledgeId = $this->knowledgeId($request->path, $pattern);
                if ($knowledgeId !== null) {
                    return ['route' => $route, 'knowledge_id' => $knowledgeId];
                }
            }
            if (($taskId = $this->taskId($request->path, '#^/task/([A-Za-z][A-Za-z0-9]*-[0-9]+)/prompts$#')) !== null) {
                return ['route' => 'task_prompts', 'task_id' => $taskId];
            }
            if (($taskId = $this->taskId($request->path, '#^/task/([A-Za-z][A-Za-z0-9]*-[0-9]+)/edit$#')) !== null) {
                return ['route' => 'task_edit', 'task_id' => $taskId];
            }
            if (($taskId = $this->taskId($request->path, '#^/task/([A-Za-z][A-Za-z0-9]*-[0-9]+)/contract$#')) !== null) {
                return ['route' => 'task_contract', 'task_id' => $taskId];
            }
            if (($taskId = $this->taskId($request->path, '#^/task/([A-Za-z][A-Za-z0-9]*-[0-9]+)/progress$#')) !== null) {
                return ['route' => 'task_progress', 'task_id' => $taskId];
            }
            if (($taskId = $this->taskId($request->path, '#^/task/([A-Za-z][A-Za-z0-9]*-[0-9]+)/progress\.json$#')) !== null) {
                return ['route' => 'task_progress_json', 'task_id' => $taskId];
            }
            if (($taskId = $this->taskId($request->path, '#^/task/([A-Za-z][A-Za-z0-9]*-[0-9]+)/review\.html$#')) !== null) {
                return ['route' => 'task_review_html', 'task_id' => $taskId];
            }
            if (($taskId = $this->taskId($request->path, '#^/task/([A-Za-z][A-Za-z0-9]*-[0-9]+)/explanation\.html$#')) !== null) {
                return ['route' => 'task_explanation_html', 'task_id' => $taskId];
            }
            if (($taskId = $this->taskId($request->path, '#^/task/([A-Za-z][A-Za-z0-9]*-[0-9]+)$#')) !== null) {
                return ['route' => 'task', 'task_id' => $taskId];
            }
            if (($taskId = $this->taskId($request->path, '#^/task/([A-Za-z][A-Za-z0-9]*-[0-9]+)/learning$#')) !== null) {
                return ['route' => 'task_learning', 'task_id' => $taskId];
            }
            if (($taskId = $this->taskId($request->path, '#^/task/([A-Za-z][A-Za-z0-9]*-[0-9]+)/context$#')) !== null) {
                return ['route' => 'context', 'task_id' => $taskId];
            }
            if (($taskId = $this->taskId($request->path, '#^/task/([A-Za-z][A-Za-z0-9]*-[0-9]+)/work$#')) !== null) {
                return ['route' => 'work', 'task_id' => $taskId];
            }
            if (($taskId = $this->taskId($request->path, '#^/task/([A-Za-z][A-Za-z0-9]*-[0-9]+)/evidence$#')) !== null) {
                return ['route' => 'evidence', 'task_id' => $taskId];
            }
            if (($taskId = $this->taskId($request->path, '#^/task/([A-Za-z][A-Za-z0-9]*-[0-9]+)/history$#')) !== null) {
                return ['route' => 'history', 'task_id' => $taskId];
            }
            if (($taskId = $this->taskId($request->path, '#^/task/([A-Za-z][A-Za-z0-9]*-[0-9]+)/handoff$#')) !== null) {
                return ['route' => 'handoff', 'task_id' => $taskId];
            }
        }

        if ($request->method === 'POST') {
            if ($request->path === '/prompts') {
                return ['route' => 'prompts'];
            }
            if ($request->path === '/board/new' || $request->path === '/task/new') {
                return ['route' => 'board_create'];
            }
            if ($request->path === '/setup/sync-git') {
                return ['route' => 'setup_sync_git'];
            }
            if ($request->path === '/knowledge/dream') {
                return ['route' => 'knowledge_dream_write'];
            }
            if (($taskId = $this->taskId($request->path, '#^/task/([A-Za-z][A-Za-z0-9]*-[0-9]+)/prompts$#')) !== null) {
                return ['route' => 'task_prompts', 'task_id' => $taskId];
            }
            foreach ([
                'setup_install' => '#^/setup/([a-z0-9_-]+)/install$#',
                'setup_remove' => '#^/setup/([a-z0-9_-]+)/remove$#',
                'setup_sync_policy' => '#^/setup/([a-z0-9_-]+)/sync-policy$#',
            ] as $route => $pattern) {
                $agent = $this->agent($request->path, $pattern);
                if ($agent !== null) {
                    return ['route' => $route, 'agent' => $agent];
                }
            }
            foreach ([
                'task_update' => '#^/task/([A-Za-z][A-Za-z0-9]*-[0-9]+)/edit$#',
                'task_move' => '#^/task/([A-Za-z][A-Za-z0-9]*-[0-9]+)/move$#',
                'task_archive' => '#^/task/([A-Za-z][A-Za-z0-9]*-[0-9]+)/archive$#',
                'task_restore' => '#^/task/([A-Za-z][A-Za-z0-9]*-[0-9]+)/restore$#',
                'task_claim' => '#^/task/([A-Za-z][A-Za-z0-9]*-[0-9]+)/claim$#',
                'task_release' => '#^/task/([A-Za-z][A-Za-z0-9]*-[0-9]+)/release$#',
                'task_contract_propose' => '#^/task/([A-Za-z][A-Za-z0-9]*-[0-9]+)/contract$#',
                'approve' => '#^/task/([A-Za-z][A-Za-z0-9]*-[0-9]+)/approve$#',
                'reject' => '#^/task/([A-Za-z][A-Za-z0-9]*-[0-9]+)/reject$#',
                'review_ack' => '#^/task/([A-Za-z][A-Za-z0-9]*-[0-9]+)/review-ack$#',
                'learning' => '#^/task/([A-Za-z][A-Za-z0-9]*-[0-9]+)/learning$#',
                'attention' => '#^/task/([A-Za-z][A-Za-z0-9]*-[0-9]+)/attention$#',
                'runner_run' => '#^/task/([A-Za-z][A-Za-z0-9]*-[0-9]+)/runner/run$#',
                'runner_resume' => '#^/task/([A-Za-z][A-Za-z0-9]*-[0-9]+)/runner/resume$#',
                'runner_cancel' => '#^/task/([A-Za-z][A-Za-z0-9]*-[0-9]+)/runner/cancel$#',
                'terminal_open' => '#^/task/([A-Za-z][A-Za-z0-9]*-[0-9]+)/terminal$#',
                'terminal_stop' => '#^/task/([A-Za-z][A-Za-z0-9]*-[0-9]+)/terminal/stop$#',
            ] as $route => $pattern) {
                $taskId = $this->taskId($request->path, $pattern);
                if ($taskId !== null) {
                    return ['route' => $route, 'task_id' => $taskId];
                }
            }
        }

        throw new InvalidArgumentException('Route not found.');
    }

    /**
     * The task page path for an owner task id, or null when the task route would not open that exact id:
     * the route accepts only card-style ids and upper-cases them, so any other id would 404 or open another task.
     */
    public static function taskPath(string $taskId): ?string
    {
        if (preg_match('#^[A-Za-z][A-Za-z0-9]*-[0-9]+$#', $taskId) !== 1 || strtoupper($taskId) !== $taskId) {
            return null;
        }

        return '/task/' . $taskId;
    }

    private function taskId(string $path, string $pattern): ?string
    {
        if (preg_match($pattern, $path, $matches) !== 1) {
            return null;
        }

        return strtoupper($matches[1]);
    }

    private function knowledgeId(string $path, string $pattern): ?string
    {
        if (preg_match($pattern, $path, $matches) !== 1) {
            return null;
        }

        return $matches[1];
    }

    private function agent(string $path, string $pattern): ?string
    {
        if (preg_match($pattern, $path, $matches) !== 1) {
            return null;
        }

        return $matches[1];
    }
}
