<?php

declare(strict_types=1);

namespace voku\AgentUi\Tests\Unit;

use PHPUnit\Framework\TestCase;
use voku\AgentMap\Context\ContextBlindSpot;
use voku\AgentMap\Context\EditContextPlan;
use voku\AgentMap\Context\EditContextPolicy;
use voku\AgentMap\Index\FileEntry;
use voku\AgentMap\Index\MethodEntry;
use voku\AgentMap\Index\ResolvedMethod;
use voku\AgentMap\Index\SymbolEntry;
use voku\AgentUi\View\TemplateRenderer;

final class MapContextRenderTest extends TestCase
{
    public function testBlindSpotWarningRendersEscapedMessage(): void
    {
        $target = 'Cart::total';
        $method = new MethodEntry('total', 'public', 5, 8);
        $owner = new SymbolEntry('class', 'Cart', 'Cart', 3, 9, [$method]);
        $file = new FileEntry('src/Cart.php', str_repeat('a', 64), '', [$owner]);
        $plan = new EditContextPlan(
            $target,
            new ResolvedMethod($target, $file, $owner, $method),
            new EditContextPolicy(),
            [],
            [new ContextBlindSpot('map_conflict', 'Conflict in <Cart> & totals')],
            [],
            str_repeat('b', 64),
            0,
        );

        $html = (new TemplateRenderer(dirname(__DIR__, 2) . '/templates'))->render('map/context', [
            'target' => $target,
            'plan' => $plan,
        ]);

        self::assertStringContainsString('[map_conflict]', $html);
        self::assertStringContainsString('Conflict in &lt;Cart&gt; &amp; totals', $html);
    }
}
