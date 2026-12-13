<?php

declare(strict_types=1);

namespace voku\AgentUi\Tests\Integration;

use PHPUnit\Framework\TestCase;
use RuntimeException;
use voku\AgentUi\Application\Application;
use voku\AgentUi\Http\Request;
use voku\AgentUi\Integration\AgentLoop\ReviewPolicyGateway;

/**
 * The setup page's review policy panel (agent-ui#243) shows agent-loop's own projection
 * and its proposal for submitted answers, and never writes `.agent-loop/init.json`.
 */
final class ReviewPolicyPageTest extends TestCase
{
    private const string INIT_JSON = "{\n    \"review\": {\n        \"attention_every_changes_required\": 5,\n        \"reviewers\": [\"correctness\", \"security\"]\n    }\n}\n";

    private string $root;
    private Application $app;

    protected function setUp(): void
    {
        $this->root = sys_get_temp_dir() . '/agent-ui-review-policy-' . bin2hex(random_bytes(6));
        if (!mkdir($this->root . '/.agent-loop/todo/cards', 0o775, true)) {
            throw new RuntimeException('Unable to create fixture root.');
        }
        file_put_contents($this->root . '/.agent-loop/todo/board.md', "# Board Metadata\n\n- **Project prefix:** APP\n");
        file_put_contents($this->root . '/.agent-loop/init.json', self::INIT_JSON);
        $this->app = new Application($this->root, dirname(__DIR__, 2) . '/templates');
    }

    protected function tearDown(): void
    {
        exec('rm -rf ' . escapeshellarg($this->root));
    }

    public function testTheSetupPageShowsTheOwnersReviewPolicyAndQuestions(): void
    {
        $html = $this->setupPage([]);

        self::assertStringContainsString('data-review-policy', $html);
        self::assertStringContainsString('data-review-policy-committed', $html);
        self::assertStringContainsString('data-review-policy-working-tree', $html);
        self::assertMatchesRegularExpression('#data-review-policy-working-tree>.*<dt>attention_every_changes_required</dt><dd>5</dd>#s', $html);
        foreach (['review.attention_every_changes_required', 'review.reviewers', 'review.required_reviewers'] as $id) {
            self::assertStringContainsString('<code>' . $id . '</code>', $html);
        }
        self::assertStringContainsString('name="review_reviewers__action"', $html);
        self::assertStringNotContainsString('data-review-policy-change', $html);
        self::assertStringNotContainsString('data-review-policy-refused', $html);
    }

    public function testSubmittedAnswersShowTheOwnersFragmentAndWriteNothing(): void
    {
        $html = $this->setupPage([
            'review_attention_every_changes_required__action' => 'change',
            'review_attention_every_changes_required__value' => '7',
            'review_reviewers__action' => 'change',
            'review_reviewers__value' => 'correctness, blindspot',
        ]);

        self::assertStringContainsString('data-review-policy-proposed', $html);
        self::assertSame(1, substr_count($html, 'data-review-policy-change'), 'one shared section fragment is shown once');
        self::assertStringContainsString('&quot;attention_every_changes_required&quot;: 7', $html);
        self::assertStringContainsString('&quot;blindspot&quot;', $html);
        self::assertStringContainsString('Replace the review section of .agent-loop/init.json with the fragment.', $html);
        self::assertStringContainsString('value="correctness, blindspot"', $html, 'the answer is kept for editing');
        self::assertSame(self::INIT_JSON, file_get_contents($this->root . '/.agent-loop/init.json'));
    }

    public function testAnAnswerTheOwnerRefusesShowsItsMessageAndNoFragment(): void
    {
        $html = $this->setupPage([
            'review_attention_every_changes_required__action' => 'change',
            'review_attention_every_changes_required__value' => '<11>',
        ]);

        self::assertStringContainsString('data-review-policy-refused', $html);
        self::assertStringContainsString('review.attention_every_changes_required is invalid', $html);
        self::assertStringContainsString('value="&lt;11&gt;"', $html);
        self::assertStringNotContainsString('<11>', $html);
        self::assertStringNotContainsString('data-review-policy-change', $html);
        self::assertSame(self::INIT_JSON, file_get_contents($this->root . '/.agent-loop/init.json'));
    }

    public function testAPartialAnswerOnAnInvalidSectionShowsTheOwnersPrerequisite(): void
    {
        $invalid = "{\"review\": {\"attention_every_changes_required\": 99}}\n";
        file_put_contents($this->root . '/.agent-loop/init.json', $invalid);

        $html = $this->setupPage([
            'review_reviewers__action' => 'change',
            'review_reviewers__value' => 'correctness',
        ]);

        self::assertStringContainsString('data-review-policy-prerequisite', $html);
        self::assertStringContainsString('Answer every review question to propose a complete replacement', $html);
        self::assertStringNotContainsString('data-review-policy-change', $html);
        self::assertSame($invalid, file_get_contents($this->root . '/.agent-loop/init.json'));
    }

    public function testAnUnknownFieldOrActionIsNoAnswer(): void
    {
        $html = $this->setupPage([
            'review_unknown__action' => 'change',
            'review_reviewers__action' => 'approve',
            'review_reviewers__value' => 'security',
        ]);

        self::assertStringNotContainsString('data-review-policy-refused', $html);
        self::assertStringNotContainsString('data-review-policy-change', $html);
    }

    public function testEachValueFieldShowsOnlyTheInputHintTheOwnersWizardGivesForItsKind(): void
    {
        $html = $this->setupPage([]);

        self::assertMatchesRegularExpression('#name="review_reviewers__value" value="[^"]*" placeholder="comma-separated, in order, or preset">#', $html);
        self::assertMatchesRegularExpression('#name="review_required_reviewers__value" value="[^"]*" placeholder="comma-separated, or none">#', $html);
        // An integer question gets no reviewer-list hint.
        self::assertMatchesRegularExpression('#name="review_attention_every_changes_required__value" value="[^"]*">#', $html);
    }

    public function testEachSetupHostLeadsWithItsStateAndFoldsItsActionsAndProse(): void
    {
        $html = $this->setupPage([]);

        self::assertSame(1, preg_match_all('#<div class="grid">(.*?)</div>\s*<p class="eyebrow">Review policy#s', $html, $grid));
        $panels = preg_split('#<section class="panel">#', $grid[1][0]) ?: [];
        array_shift($panels);
        self::assertNotSame([], $panels);
        foreach ($panels as $panel) {
            $fold = strpos($panel, '<details data-setup-host-details>');
            self::assertNotFalse($fold, 'each host folds its details');
            self::assertLessThan($fold, strpos($panel, '<dl class="facts">'), 'the state facts stay visible');
            foreach (['Host/user action:', 'Owner next action:', 'action="/setup/'] as $folded) {
                $at = strpos($panel, $folded);
                if ($at !== false) {
                    self::assertGreaterThan($fold, $at, $folded . ' is inside the disclosure');
                }
            }
        }
    }

    public function testEachQuestionOffersOnlyTheActionsTheOwnerAllows(): void
    {
        $html = $this->setupPage([]);

        // Required questions with a current value: no skip. The unset optional one: no keep.
        self::assertSame(['', 'keep', 'recommended', 'change'], $this->offeredOptions($html, 'review_attention_every_changes_required'));
        self::assertSame(['', 'keep', 'recommended', 'change'], $this->offeredOptions($html, 'review_reviewers'));
        self::assertSame(['', 'recommended', 'change', 'skip'], $this->offeredOptions($html, 'review_required_reviewers'));
        self::assertStringNotContainsString('<dt>allowed_actions</dt>', $html, 'the actions are offered, not repeated as an owner fact');
    }

    public function testOfferedActionsFollowTheOwnerAndFallBackToEveryActionWithoutIt(): void
    {
        self::assertSame(['keep', 'recommended', 'skip', 'change'], ReviewPolicyGateway::offeredActions(null), 'an older owner without allowed_actions');
        self::assertSame(['change', 'skip'], ReviewPolicyGateway::offeredActions(['change', 'approve', 7, 'skip', 'change']), 'owner order, unknown ids dropped');
        self::assertSame([], ReviewPolicyGateway::offeredActions([]));
    }

    /** @return list<string> the option values of one question's action select */
    private function offeredOptions(string $html, string $field): array
    {
        self::assertSame(1, preg_match('#<select name="' . $field . '__action">(.*?)</select>#s', $html, $select));
        preg_match_all('#<option value="([^"]*)"#', $select[1], $values);

        return $values[1];
    }

    /** @param array<string, string> $query */
    private function setupPage(array $query): string
    {
        $response = $this->app->handle(new Request('GET', '/setup', $query));
        self::assertSame(200, $response->status);

        return $response->body;
    }
}
