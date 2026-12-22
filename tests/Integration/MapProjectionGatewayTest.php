<?php

declare(strict_types=1);

namespace voku\AgentUi\Tests\Integration;

use PHPUnit\Framework\TestCase;
use voku\AgentMap\Store\CanonicalToonEncoder;
use voku\AgentUi\Integration\AgentMap\MapProjectionGateway;

final class MapProjectionGatewayTest extends TestCase
{
    private string $root;

    protected function setUp(): void
    {
        parent::setUp();
        $this->root = sys_get_temp_dir() . '/agent_ui_map_test_' . bin2hex(random_bytes(6));
        mkdir($this->root . '/.agent-map', 0o775, true);
    }

    protected function tearDown(): void
    {
        $this->removeDir($this->root);
        parent::tearDown();
    }

    public function testWithoutAnIndexNothingIsAnswered(): void
    {
        $map = new MapProjectionGateway($this->root);

        self::assertNull($map->fileImpact('src/Greeter.php'));
        self::assertFalse($map->isStale());
    }

    public function testTheRepositoryLocalIndexWinsOverTheGovernedOne(): void
    {
        $this->writeMap($this->root . '/.agent-map/php-symbols.json', 'src/Local.php');
        $this->writeMap($this->root . '/.agent-loop/map/php-symbols.json', 'src/Governed.php');

        $this->assertAnswersFor('src/Local.php', 'src/Governed.php');
    }

    public function testTheGovernedIndexIsReadWhenNoRepositoryLocalMapDirectoryExists(): void
    {
        rmdir($this->root . '/.agent-map');
        $this->writeMap($this->root . '/.agent-loop/map/php-symbols.json', 'src/Governed.php');

        $this->assertAnswersFor('src/Governed.php', 'src/Local.php');
    }

    public function testARepositoryLocalMapDirectoryWithoutAnIndexDoesNotHideTheGovernedIndex(): void
    {
        file_put_contents($this->root . '/.agent-map/bench.php', '<?php');
        $this->writeMap($this->root . '/.agent-loop/map/php-symbols.json', 'src/Governed.php');

        $this->assertAnswersFor('src/Governed.php', 'src/Local.php');
    }

    public function testAnIndexThatCannotBeParsedIsNoAnswer(): void
    {
        file_put_contents($this->root . '/.agent-map/php-symbols.json', 'not an index');

        self::assertNull((new MapProjectionGateway($this->root))->fileImpact('src/Greeter.php'));
    }

    public function testAToonOnlyCheckoutIsRead(): void
    {
        $this->writeMap($this->root . '/.agent-map/php-symbols.toon', 'src/Local.php');

        // IndexReader falls back to the other decoder, so a JSON fixture under a
        // .toon name would pass this test while never touching TOON decoding.
        // Pin the fixture: these bytes are not JSON.
        $bytes = (string) file_get_contents($this->root . '/.agent-map/php-symbols.toon');
        self::assertNull(json_decode($bytes, true), 'the TOON fixture is JSON, so this test proves nothing about TOON');

        $this->assertAnswersFor('src/Local.php', 'src/Governed.php');
    }

    public function testAChangedSourceFileMakesTheIndexStale(): void
    {
        mkdir($this->root . '/src');
        file_put_contents($this->root . '/src/Local.php', '<?php // indexed');
        $this->writeMap($this->root . '/.agent-map/php-symbols.json', 'src/Local.php', 'sha256:' . hash_file('sha256', $this->root . '/src/Local.php'));
        self::assertFalse((new MapProjectionGateway($this->root))->isStale());

        file_put_contents($this->root . '/src/Local.php', '<?php // edited since');
        self::assertTrue((new MapProjectionGateway($this->root))->isStale());
    }

    public function testAMapBuiltUnderAnotherPathOfTheSameCheckoutIsCurrent(): void
    {
        mkdir($this->root . '/src');
        file_put_contents($this->root . '/src/Local.php', '<?php // indexed');
        $sha256 = 'sha256:' . hash_file('sha256', $this->root . '/src/Local.php');
        $this->writeMap($this->root . '/.agent-map/php-symbols.json', 'src/Local.php', $sha256, '/var/www/html');

        self::assertFalse((new MapProjectionGateway($this->root))->isStale());
        $this->assertAnswersFor('src/Local.php', 'src/Governed.php');
    }

    private function assertAnswersFor(string $indexed, string $notIndexed): void
    {
        $map = new MapProjectionGateway($this->root);

        self::assertNotNull($map->fileImpact($indexed));
        self::assertNull($map->fileImpact($notIndexed));
    }

    /**
     * Smallest index agent-map will decode, written wherever a test needs one.
     *
     * A `.toon` fixture is encoded as TOON with the owner's own encoder. Writing
     * JSON bytes under a `.toon` name happens to work, because `IndexReader`
     * falls back to the other decoder - so the test would pass while exercising
     * the JSON path it claims not to be testing.
     */
    private function writeMap(string $path, string $file, string $sha256 = '', ?string $builtIn = null): void
    {
        $directory = dirname($path);
        if (!is_dir($directory) && !mkdir($directory, 0o775, true) && !is_dir($directory)) {
            self::fail('Unable to create map fixture directory: ' . $directory);
        }

        $payload = [
            'schema_version' => '2.0',
            'root' => $builtIn ?? $this->root,
            'backend' => 'simple-php-code-parser',
            'files' => [['path' => $file, 'sha256' => $sha256, 'namespace' => 'App', 'symbols' => []]],
            'relations' => [],
            'diagnostics' => [],
        ];

        file_put_contents(
            $path,
            str_ends_with(strtolower($path), '.toon')
                ? (new CanonicalToonEncoder())->encode($payload)
                : json_encode($payload, JSON_THROW_ON_ERROR),
        );
    }

    private function removeDir(string $dir): void
    {
        if (!is_dir($dir)) {
            return;
        }

        $items = scandir($dir) ?: [];
        foreach ($items as $item) {
            if ($item === '.' || $item === '..') {
                continue;
            }
            $path = $dir . '/' . $item;
            if (is_dir($path)) {
                $this->removeDir($path);
            } else {
                unlink($path);
            }
        }

        rmdir($dir);
    }
}
