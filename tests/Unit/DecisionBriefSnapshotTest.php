<?php

declare(strict_types=1);

namespace voku\AgentUi\Tests\Unit;

use PHPUnit\Framework\TestCase;
use voku\AgentUi\Integration\AgentLoop\DecisionBriefSnapshot;

final class DecisionBriefSnapshotTest extends TestCase
{
    private const array CHOICES = [['id' => 'pause', 'label' => 'Pause', 'effect' => 'Wait', 'command' => null]];

    private const array FIELD = ['kind' => 'field', 'label' => 'May change', 'values' => ['src/A.php', 'src/B.php'], 'literal' => true];

    private const array TEXT = ['kind' => 'text', 'label' => null, 'values' => ['What approval authorizes: work only.'], 'literal' => false];

    private const array PROOF = ['kind' => 'proof', 'label' => 'Proof', 'values' => ['passed', 'not_run'], 'literal' => false];

    public function testTheTypedSectionsAreReadInOwnerOrder(): void
    {
        $brief = self::brief([[self::FIELD], [self::PROOF, self::TEXT]]);

        $snapshot = DecisionBriefSnapshot::read($brief, 'en', self::CHOICES);

        self::assertNotNull($snapshot);
        self::assertSame([[self::FIELD], [self::PROOF, self::TEXT]], $snapshot->sections);
        self::assertSame(self::CHOICES, $snapshot->choices);
        self::assertSame(implode("\n", [...self::FIELD['values'], ...self::PROOF['values'], ...self::TEXT['values']]), $snapshot->text());
    }

    public function testAnotherLanguageOrOtherChoicesAreNotThisCardsBrief(): void
    {
        $brief = self::brief([[self::FIELD]]);

        self::assertNull(DecisionBriefSnapshot::read(['language' => 'de'] + $brief, 'en', self::CHOICES));
        self::assertNull(DecisionBriefSnapshot::read(['choices' => []] + $brief, 'en', self::CHOICES));
        self::assertNull(DecisionBriefSnapshot::read('brief', 'en', self::CHOICES));
    }

    /** A brief drawn in part would misstate the decision, so one unknown entry rejects all of it. */
    public function testABriefWithAnEntryThisPageCannotDrawIsRejectedWhole(): void
    {
        $withoutBlocks = self::brief([[self::FIELD]]);
        unset($withoutBlocks['blocks']);
        self::assertNull(DecisionBriefSnapshot::read($withoutBlocks, 'en', self::CHOICES), 'no blocks');

        foreach ([
            'no sections' => [],
            'an empty section' => [[self::FIELD], []],
            'an unknown kind' => [[self::FIELD, ['kind' => 'chart'] + self::FIELD]],
            'a proof with one value' => [[['values' => ['passed']] + self::PROOF]],
            'a field without a label' => [[['label' => null] + self::FIELD]],
            'a field without values' => [[['values' => []] + self::FIELD]],
            'a text entry with a label' => [[['label' => 'Note'] + self::TEXT]],
            'a value that is no string' => [[['values' => ['src/A.php', 7]] + self::FIELD]],
            'no literal flag' => [[['literal' => null] + self::FIELD]],
            'an entry that is no array' => [['Decision: approve?']],
        ] as $case => $blocks) {
            self::assertNull(DecisionBriefSnapshot::read(self::brief($blocks), 'en', self::CHOICES), $case);
        }
    }

    /**
     * @param array<mixed> $blocks
     *
     * @return array<string, mixed>
     */
    private static function brief(array $blocks): array
    {
        return ['language' => 'en', 'choices' => self::CHOICES, 'blocks' => $blocks];
    }
}
