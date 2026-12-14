<?php

declare(strict_types=1);

namespace voku\AgentUi\Feature\Setup;

use InvalidArgumentException;
use voku\AgentLoop\Init\RepositorySetupOperation;
use voku\AgentUi\Http\FlashNotice;
use voku\AgentUi\Http\Request;
use voku\AgentUi\Http\RequestRejected;
use voku\AgentUi\Http\Response;
use voku\AgentUi\Integration\AgentLoop\RepositorySetupGateway;
use voku\AgentUi\Integration\AgentLoop\ReviewPolicyGateway;
use voku\AgentUi\Security\CsrfTokenManager;
use voku\AgentUi\View\TemplateRenderer;

final readonly class SetupAction
{
    /** @var list<string> */
    private const array HOSTS = ['codex', 'claude', 'opencode', 'copilot', 'gemini', 'antigravity'];

    public function __construct(
        private RepositorySetupGateway $setup,
        private CsrfTokenManager $csrf,
        private TemplateRenderer $templates,
        private FlashNotice $notice = new FlashNotice(),
        private ?ReviewPolicyGateway $reviewPolicy = null,
    ) {
    }

    public function overview(?Request $request = null): Response
    {
        $hosts = [];
        foreach ($this->setup->reviewHosts(self::HOSTS) as $host => $review) {
            $hosts[$host] = $review->projection === null || $review->installPlan === null || $review->uninstallPlan === null
                ? ['error' => $review->error ?? 'The setup owner returned no review for this host.']
                : [
                    'projection' => $review->projection,
                    'legal' => $review->legalOperations,
                    'install' => $review->installPlan,
                    'remove' => $review->uninstallPlan,
                ];
        }

        return Response::html($this->templates->render('setup/index', [
            'hosts' => $hosts,
            'reviewPolicy' => $this->reviewPolicy?->inspect($request->query ?? []),
            'csrf' => $this->csrf->token(),
        ]));
    }

    public function mutate(string $route, string $agent, Request $request): Response
    {
        $this->csrf->assertValid($request->body['_csrf'] ?? null);

        match ($route) {
            'setup_install' => $this->install($agent, $request),
            'setup_remove' => $this->remove($agent, $request),
            'setup_sync_policy' => $this->syncPolicy($agent),
            'setup_sync_git' => $this->syncGit(),
            default => throw new RequestRejected('Unknown setup action.'),
        };

        // English source text with its arguments, so the notice reads in the page's language.
        match ($route) {
            'setup_install' => $this->notice->record('agent-loop applied the install/update plan for %s.', $agent),
            'setup_remove' => $this->notice->record('agent-loop applied the removal plan for %s. Assets it reported as protected were kept.', $agent),
            'setup_sync_policy' => $this->notice->record('agent-loop synchronised the repository policy for %s.', $agent),
            default => $this->notice->record('agent-loop synchronised the declared local Git integration.'),
        };

        return Response::redirect('/setup');
    }

    private function install(string $agent, Request $request): void
    {
        $this->requireLegal($agent, [RepositorySetupOperation::INSTALL_ASSETS, RepositorySetupOperation::UPDATE_ASSETS]);
        $this->setup->install(
            $agent,
            $request->body['plan_id'] ?? '',
            $request->body['expected_state'] ?? '',
            ($request->body['with_hooks'] ?? '') === '1',
        );
    }

    private function remove(string $agent, Request $request): void
    {
        // Removing managed assets is the one setup operation a mis-click cannot
        // undo, so the form states the intent explicitly rather than relying on
        // the button label alone.
        if (($request->body['confirm_remove'] ?? '') !== 'remove') {
            throw new RequestRejected('Removal was not confirmed, so nothing was removed.');
        }

        $this->requireLegal($agent, [RepositorySetupOperation::REMOVE_ASSETS]);
        $this->setup->remove(
            $agent,
            $request->body['plan_id'] ?? '',
            $request->body['expected_state'] ?? '',
            ($request->body['with_hooks'] ?? '') === '1',
        );
    }

    private function syncPolicy(string $agent): void
    {
        $this->requireLegal($agent, [RepositorySetupOperation::SYNC_POLICY]);
        $this->setup->syncPolicy($agent);
    }

    private function syncGit(): void
    {
        $legal = [];
        foreach (self::HOSTS as $host) {
            try {
                $legal = [...$legal, ...$this->setup->legalOperations($host)];
            } catch (InvalidArgumentException) {
            }
        }
        if (!in_array(RepositorySetupOperation::SYNC_GIT_INTEGRATION, $legal, true)) {
            throw new RequestRejected('Git integration sync is not currently a legal owner action.');
        }
        $this->setup->syncGitIntegration();
    }

    /** @param list<RepositorySetupOperation> $accepted */
    private function requireLegal(string $agent, array $accepted): void
    {
        foreach ($this->setup->legalOperations($agent) as $operation) {
            if (in_array($operation, $accepted, true)) {
                return;
            }
        }

        throw new RequestRejected('That setup action is not currently legal for this host.');
    }
}
