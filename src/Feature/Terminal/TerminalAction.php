<?php

declare(strict_types=1);

namespace voku\AgentUi\Feature\Terminal;

use RuntimeException;
use voku\AgentUi\Http\FlashNotice;
use voku\AgentUi\Http\Request;
use voku\AgentUi\Http\Response;
use voku\AgentUi\Runtime\TerminalCockpit;
use voku\AgentUi\Security\CsrfTokenManager;

/**
 * Opens or stops a task's terminal cockpit from the task page.
 *
 * Only the local transport is controlled here. The coding host in the terminal
 * continues the agent-loop lifecycle; nothing here starts, advances or closes it.
 */
final readonly class TerminalAction
{
    public function __construct(
        private TerminalCockpit $cockpit,
        private CsrfTokenManager $csrf,
        private FlashNotice $notice = new FlashNotice(),
    ) {
    }

    /** @param 'terminal_open'|'terminal_stop' $route */
    public function __invoke(string $taskId, string $route, Request $request): Response
    {
        $this->csrf->assertValid($request->body['_csrf'] ?? null);
        if (!self::isLoopbackHost($request->host)) {
            // A rebound DNS name reaching this loopback port must never be handed a shell.
            throw new \InvalidArgumentException('The terminal cockpit is only available through a loopback host name.');
        }
        $taskPage = '/task/' . rawurlencode($taskId);

        try {
            if ($route === 'terminal_stop') {
                $this->cockpit->stop($taskId);
                $this->notice->record('Terminal cockpit stopped. The task\'s tmux session and its coding host keep running; reopen the cockpit to reattach.');

                return Response::redirect($taskPage);
            }

            return Response::redirect($this->cockpit->open($taskId, $request->body['host'] ?? 'shell'));
        } catch (RuntimeException $exception) {
            $this->notice->record('Terminal cockpit: ' . $exception->getMessage());

            return Response::redirect($taskPage);
        }
    }

    private static function isLoopbackHost(?string $host): bool
    {
        return is_string($host)
            && preg_match('/\A(?:127\.0\.0\.1|localhost|\[::1\])(?::[0-9]{1,5})?\z/D', strtolower($host)) === 1;
    }
}
