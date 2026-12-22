<?php

declare(strict_types=1);

namespace voku\AgentUi\Integration\AgentMap;

use Throwable;
use voku\AgentLoop\ProjectLayout;
use voku\AgentMap\Discovery\ImpactAnalyzer;
use voku\AgentMap\Index\AgentMapIndex;
use voku\AgentMap\Index\IndexReader;
use voku\AgentMap\MapArtifactPaths;

/**
 * What the Contract page asks agent-map: who depends on a declared path, and is
 * the index still current.
 *
 * The index is read once per request: a Contract asks about many paths, and
 * each answer comes from the same index.
 */
final class MapProjectionGateway
{
    private ?AgentMapIndex $index = null;

    private bool $read = false;

    public function __construct(private readonly string $projectRoot)
    {
    }

    /** True when agent-map says that the working tree has moved on since it indexed it. */
    public function isStale(): bool
    {
        $index = $this->index();

        return $index !== null && $index->staleEntries() !== [];
    }

    /**
     * agent-map's reverse-dependency traversal seeded from every declaration in
     * one indexed file.
     *
     * A Contract declares scope as paths, not as symbols. Picking one symbol out
     * of a path would answer a narrower question, and unioning several symbol
     * traversals here would put the owner's shared bound and uncertainty rules in
     * a presentation layer, so the union is asked for as one owner call.
     */
    public function fileImpact(string $path): ?MapFileImpactSnapshot
    {
        $index = $this->index();
        if ($index === null) {
            return null;
        }

        try {
            $report = (new ImpactAnalyzer())->forFile($index, $path, 2, 60);
        } catch (Throwable) {
            // A path agent-map does not index is reported as unknown by the
            // caller rather than approximated from a similar name.
            return null;
        }

        $files = [];
        $uncertain = false;
        foreach ($report->impacts as $impact) {
            $files[$impact->node->file] = true;
            $uncertain = $uncertain || $impact->uncertain;
        }

        return new MapFileImpactSnapshot(count($report->seeds), array_keys($files), $uncertain, $report->truncated);
    }

    /**
     * A repository-local `.agent-map/` index wins over the governed one, but only
     * when it can be read: a directory with scratch files must not hide the index
     * the project maintains. No readable index is "no map", never half an answer.
     */
    private function index(): ?AgentMapIndex
    {
        if ($this->read) {
            return $this->index;
        }
        $this->read = true;

        foreach (['.agent-map', (new ProjectLayout($this->projectRoot))->mapRoot()] as $mapRoot) {
            $paths = MapArtifactPaths::forProject($this->projectRoot, $mapRoot);
            foreach ([$paths->indexJson(), $paths->indexToon()] as $file) {
                if (!is_file($file)) {
                    continue;
                }

                try {
                    return $this->index = (new IndexReader())->readForRoot($file, $this->projectRoot);
                } catch (Throwable) {
                    continue;
                }
            }
        }

        return null;
    }
}
