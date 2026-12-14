<?php

declare(strict_types=1);

namespace voku\AgentUi\Tests\Integration;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use voku\AgentLoop\Init\ManagedAssetDriftProjection;
use voku\AgentLoop\Init\ManagedAssetKind;
use voku\AgentLoop\Init\RepositorySetupService;

/**
 * Every managed asset set this repository commits must match the owner sources of
 * the agent-loop version it requires, so a dependency bump cannot leave one host's
 * skills or subagents behind.
 */
final class ManagedSkillProjectionTest extends TestCase
{
    /** @return iterable<string, array{string, ManagedAssetKind}> */
    public static function committedAssetSets(): iterable
    {
        foreach (['claude', 'codex'] as $host) {
            foreach ([ManagedAssetKind::SKILLS, ManagedAssetKind::SUBAGENTS] as $kind) {
                yield $host . ' ' . $kind->value => [$host, $kind];
            }
        }
    }

    #[DataProvider('committedAssetSets')]
    public function testCheckedInManagedAssetsMatchTheInstalledOwnerSources(string $host, ManagedAssetKind $kind): void
    {
        $root = dirname(__DIR__, 2);
        $projections = array_values(array_filter(
            (new RepositorySetupService($root))->managedAssetDrift(),
            static fn(ManagedAssetDriftProjection $projection): bool => $projection->target->host === $host
                && $projection->target->kind === $kind,
        ));

        self::assertCount(1, $projections, sprintf('Expected exactly one %s %s projection.', $host, $kind->value));

        $projection = $projections[0];
        self::assertSame(ManagedAssetDriftProjection::MANIFEST_PRESENT, $projection->manifestState, $projection->failure ?? '');

        $desired = $projection->target->desiredEntries();
        self::assertNotNull($desired, sprintf('The owner could not resolve the desired %s %s set.', $host, $kind->value));
        sort($desired, SORT_STRING);

        self::assertSame(
            [
                'current' => $desired,
                'locally_modified' => [],
                'stale' => [],
                'incompatible' => [],
                'project_owned' => [],
                'unverifiable' => [],
            ],
            $projection->buckets(),
            sprintf(
                'Committed %1$s %2$s differ from the installed owner sources. Run `vendor/bin/agent-loop setup install-assets --agent=%1$s --skip-git-config` against the dependencies this run resolved, then review and commit its diff. When only the lowest-supported job fails, raise the floor of the owner that changed (composer.json require or conflict) instead. Renovate PRs for voku/agent-loop, voku/agent-learning and voku/agent-recall-compiler get this commit from the managed-assets-sync workflow.',
                $host,
                $kind->value,
            ),
        );
    }
}
