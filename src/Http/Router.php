<?php

declare(strict_types=1);

namespace voku\AgentUi\Http;

final readonly class Router
{
    private const TASK_ID = '[A-Za-z][A-Za-z0-9]*-[0-9]+';

    private const TASK_READS = [
        '/prompts' => 'task_prompts',
        '/edit' => 'task_edit',
        '/contract' => 'task_contract',
        '/progress' => 'task_progress',
        '/progress.json' => 'task_progress_json',
        '/review.html' => 'task_review_html',
        '/explanation.html' => 'task_explanation_html',
        '' => 'task',
        '/learning' => 'task_learning',
        '/context' => 'context',
        '/work' => 'work',
        '/evidence' => 'evidence',
        '/history' => 'history',
        '/handoff' => 'handoff',
    ];

    private const TASK_WRITES = [
        '/prompts' => 'task_prompts',
        '/edit' => 'task_update',
        '/move' => 'task_move',
        '/archive' => 'task_archive',
        '/restore' => 'task_restore',
        '/claim' => 'task_claim',
        '/release' => 'task_release',
        '/contract' => 'task_contract_propose',
        '/approve' => 'approve',
        '/reject' => 'reject',
        '/review-ack' => 'review_ack',
        '/learning' => 'learning',
        '/attention' => 'attention',
        '/runner/run' => 'runner_run',
        '/runner/resume' => 'runner_resume',
        '/runner/cancel' => 'runner_cancel',
        '/terminal' => 'terminal_open',
        '/terminal/stop' => 'terminal_stop',
    ];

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
        }

        if (preg_match('#^/task/(' . self::TASK_ID . ')(/.*)?$#', $request->path, $matches) === 1) {
            $suffix = $matches[2] ?? '';
            $route = match ($request->method) {
                'GET', 'HEAD' => self::TASK_READS[$suffix] ?? null,
                'POST' => self::TASK_WRITES[$suffix] ?? null,
                default => null,
            };
            if ($route !== null) {
                return ['route' => $route, 'task_id' => strtoupper($matches[1])];
            }
        }

        throw new RequestRejected('Route not found.');
    }

    /**
     * The task page path for an owner task id, or null when the task route would not open that exact id:
     * the route accepts only card-style ids and upper-cases them, so any other id would 404 or open another task.
     */
    public static function taskPath(string $taskId): ?string
    {
        if (preg_match('#^' . self::TASK_ID . '$#', $taskId) !== 1 || strtoupper($taskId) !== $taskId) {
            return null;
        }

        return '/task/' . $taskId;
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
