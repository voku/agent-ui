<?php

declare(strict_types=1);

namespace voku\AgentUi\Tests\Unit;

use PHPUnit\Framework\TestCase;
use voku\AgentUi\Http\Request;
use voku\AgentUi\Http\RequestRejected;

final class RequestFieldsTest extends TestCase
{
    public function testFormLimitsCountTrimmedBytes(): void
    {
        $request = new Request('POST', '/', body: ['title' => ' ü ', 'blank' => " \t"]);
        self::assertNull($request->optionalString('blank'));
        self::assertNull($request->optionalString('missing'));
        self::assertSame('ü', $request->requiredString('title', 2));
        $this->expectException(RequestRejected::class);
        $request->requiredString('title', 1);
    }

    public function testOptionalTextAllowsLineBreaksButRejectsEmbeddedControls(): void
    {
        $request = new Request('POST', '/', body: ['text' => "a\nb", 'invalid' => "a\x01b"]);
        self::assertSame("a\nb", $request->optionalString('text'));
        $this->expectException(RequestRejected::class);
        $request->optionalString('invalid');
    }
}
