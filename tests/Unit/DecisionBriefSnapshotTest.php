<?php

declare(strict_types=1);

namespace voku\AgentUi\Tests\Unit;

use PHPUnit\Framework\TestCase;
use voku\AgentUi\Integration\AgentLoop\DecisionBriefSnapshot;

final class DecisionBriefSnapshotTest extends TestCase
{
    public function testOnlyMatchingChoicesLanguageAndSupportedFormatSurvive(): void
    {
        $choices = [['id' => 'pause', 'label' => 'Pause', 'effect' => 'Wait', 'command' => null]];
        $brief = [
            'language' => 'en',
            'choices' => $choices,
            'render' => ['format' => 'gfm', 'allowed' => ['fenced_code', 'table']],
            'markdown' => "~~~\nQuestion\n~~~",
        ];
        self::assertSame($choices, DecisionBriefSnapshot::read($brief, 'en', $choices)?->choices);
        foreach ([
            ['render' => ['format' => 'html']],
            ['choices' => []],
            ['language' => 'de'],
            ['markdown' => null],
        ] as $invalid) {
            self::assertNull(DecisionBriefSnapshot::read($invalid + $brief, 'en', $choices));
        }
    }
}
