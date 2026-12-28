<?php

declare(strict_types=1);

namespace voku\AgentUi\View;

use Closure;
use voku\AgentUi\Integration\AgentLoop\WorkflowGraphSnapshot;

/**
 * Draws a WorkflowGraphSnapshot as one inline SVG: the stages from left to right in plan order, the reviews of a round
 * below each other in one frame, every route the plan allows as one line. A route the Run took is solid, one it could
 * take is dashed. A route back runs below the stages.
 *
 * Only the position of a shape is decided here. Every stage and every line comes from the snapshot, once; the same
 * snapshot gives the same bytes. Colours are classes of app.css. The drawing is complete without a script; client.js
 * finds its parts by data-wf-node and data-wf-route.
 */
final readonly class WorkflowGraphSvg
{
    private const int NODE_HEIGHT = 50;
    private const int ROW_GAP = 34;
    private const int LANE_GAP = 26;
    private const int MARGIN = 16;
    private const int FRAME = 12;
    private const string END = '';

    /**
     * @param Closure(?string): string $stateLabel the label of an owner token, as plain text
     * @param array{title: string, round: string, end: string, human: string, attempt: string} $texts plain text; `attempt` holds one %d
     */
    public function __construct(private Closure $stateLabel, private array $texts)
    {
    }

    public function draw(WorkflowGraphSnapshot $graph): string
    {
        $nodeWidth = 132;
        foreach ($graph->stages as $stage) {
            $nodeWidth = max($nodeWidth, self::textWidth($stage['id']) + 20, self::textWidth($this->status($stage)) + 20);
        }
        $columns = $this->columns($graph);
        $columnOf = [];
        foreach ($columns as $column => $ids) {
            $columnOf += array_fill_keys($ids, $column);
        }
        $gap = 64;
        foreach ($graph->routes as $route) {
            // Only a line to the next column has its label in the gap; the others have it on their lane.
            if ($columnOf[$route['to'] ?? self::END] === $columnOf[$route['from']] + 1) {
                $gap = max($gap, self::textWidth($this->routeLabel($route) . ' ×9') + 16);
            }
        }
        $rows = max(1, ...array_map(count(...), $columns));
        $top = self::MARGIN + self::FRAME + 18;
        $middle = $top + intdiv($rows * self::NODE_HEIGHT + ($rows - 1) * self::ROW_GAP, 2);
        $boxes = [];
        $x = self::MARGIN;
        foreach ($columns as $column => $ids) {
            $width = $ids === [self::END] ? max(64, self::textWidth($this->texts['end']) + 20) : $nodeWidth;
            $y = $middle - intdiv(count($ids) * self::NODE_HEIGHT + (count($ids) - 1) * self::ROW_GAP, 2);
            foreach ($ids as $row => $id) {
                $boxes[$id] = ['x' => $x, 'y' => $y, 'w' => $width, 'column' => $column, 'last' => $row === count($ids) - 1];
                $y += self::NODE_HEIGHT + self::ROW_GAP;
            }
            $x += $width + $gap;
        }
        $width = $x - $gap + self::MARGIN;
        $bottom = $top + $rows * self::NODE_HEIGHT + ($rows - 1) * self::ROW_GAP;

        [$lanes, $entries] = $this->lanes($graph, $boxes);
        $height = $bottom + self::FRAME + (count($lanes) + 1) * self::LANE_GAP;

        $counts = $graph->takenCounts();
        $lines = '';
        foreach ($graph->routes as $number => $route) {
            $from = $boxes[$route['from']];
            $to = $boxes[$route['to'] ?? self::END];
            [$path, $head, $label, $anchor] = isset($lanes[$number])
                ? $this->laneLine($from, $to, $gap, $bottom + self::FRAME + ($lanes[$number] + 1) * self::LANE_GAP, $entries[$number], $lanes[$number])
                : $this->straightLine($from, $to);
            $count = $counts[$number] ?? 0;
            $back = $to['column'] < $from['column'];
            $lines .= sprintf(
                '<g class="wf-route wf-route--%s%s%s" data-wf-route="%d" data-wf-from="%s" data-wf-to="%s"><path d="%s" fill="none"/><path class="wf-route__head" d="%s"/><text x="%d" y="%d" text-anchor="%s">%s%s</text></g>',
                $count > 0 ? 'taken' : 'possible',
                $route['human_only'] ? ' wf-route--human' : '',
                $back ? ' wf-route--back' : '',
                $number,
                self::escape($route['from']),
                self::escape($route['to'] ?? self::END),
                $path,
                $head,
                $label[0],
                $label[1],
                $anchor,
                self::escape($this->routeLabel($route)),
                $count > 1 ? '<tspan class="wf-count"> ×' . $count . '</tspan>' : '',
            );
        }

        return sprintf(
            '<svg class="wf-graph" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 %1$d %2$d" width="%1$d" height="%2$d" style="min-width:%7$dpx" aria-label="%3$s">%4$s%5$s%6$s</svg>',
            $width,
            $height,
            self::escape($this->texts['title']),
            $this->frame($graph, $boxes),
            $lines,
            $this->nodes($graph, $boxes),
            // It shrinks a little to fit its card; below that size it scrolls, so its text stays readable.
            (int) ceil($width * 0.82),
        );
    }

    /**
     * The stages by column, in plan order: neighbours of one review round share a column, and the end of the plan has
     * its own when a route leads there.
     *
     * @return list<non-empty-list<string>>
     */
    private function columns(WorkflowGraphSnapshot $graph): array
    {
        $columns = [];
        $roundColumn = null;
        foreach ($graph->stages as $stage) {
            if ($stage['round'] && $roundColumn !== null) {
                $columns[$roundColumn][] = $stage['id'];

                continue;
            }
            $roundColumn = $stage['round'] ? count($columns) : null;
            $columns[] = [$stage['id']];
        }
        if (in_array(null, array_column($graph->routes, 'to'), true)) {
            $columns[] = [self::END];
        }

        return $columns;
    }

    /**
     * The routes that cannot run straight into the next column, each with its own lane below the stages, and how far
     * from the left each of them enters its target. A shorter way back is nearer to the stages, so lanes nest.
     *
     * @param array<string, array{x: int, y: int, w: int, column: int, last: bool}> $boxes
     *
     * @return array{array<int, int>, array<int, float>} by route number: the lane and the share of the target's width
     */
    private function lanes(WorkflowGraphSnapshot $graph, array $boxes): array
    {
        $order = [];
        foreach ($graph->routes as $number => $route) {
            $distance = $boxes[$route['to'] ?? self::END]['column'] - $boxes[$route['from']]['column'];
            if ($distance !== 1) {
                $order[$number] = [abs($distance), $boxes[$route['from']]['last'] ? 0 : 1, $number];
            }
        }
        asort($order);
        $lanes = array_flip(array_keys($order));

        $perTarget = [];
        foreach (array_keys($order) as $number) {
            $perTarget[$graph->routes[$number]['to'] ?? self::END][] = $number;
        }
        $entries = [];
        foreach ($perTarget as $numbers) {
            foreach ($numbers as $place => $number) {
                $entries[$number] = 0.7 * (count($numbers) - $place) / count($numbers);
            }
        }

        return [$lanes, $entries];
    }

    /**
     * @param array{x: int, y: int, w: int, column: int, last: bool} $from
     * @param array{x: int, y: int, w: int, column: int, last: bool} $to
     *
     * @return array{string, string, array{int, int}, string}
     */
    private function straightLine(array $from, array $to): array
    {
        $x1 = $from['x'] + $from['w'];
        $y1 = $from['y'] + intdiv(self::NODE_HEIGHT, 2);
        $x2 = $to['x'];
        $y2 = $to['y'] + intdiv(self::NODE_HEIGHT, 2);
        $half = intdiv($x2 - $x1, 2);

        return [
            sprintf('M %d %d C %d %d %d %d %d %d', $x1, $y1, $x1 + $half, $y1, $x2 - $half, $y2, $x2 - 8, $y2),
            sprintf('M %d %d l -9 -5 v 10 z', $x2, $y2),
            [$x1 + $half, intdiv($y1 + $y2, 2) - 7],
            'middle',
        ];
    }

    /**
     * @param array{x: int, y: int, w: int, column: int, last: bool} $from
     * @param array{x: int, y: int, w: int, column: int, last: bool} $to
     *
     * @return array{string, string, array{int, int}, string}
     */
    private function laneLine(array $from, array $to, int $gap, int $lane, float $entry, int $index): array
    {
        if ($from['last']) {
            $x1 = $from['x'] + (int) round($from['w'] * 0.88);
            $start = sprintf('M %d %d', $x1, $from['y'] + self::NODE_HEIGHT);
        } else {
            // Another review stands below: leave to the right and go down beside it.
            $x1 = $from['x'] + $from['w'] + min(self::FRAME + 4 + 4 * $index, intdiv($gap, 2));
            $start = sprintf('M %d %d H %d', $from['x'] + $from['w'], $from['y'] + self::NODE_HEIGHT - 10, $x1);
        }
        $x2 = $to['x'] + (int) round($to['w'] * $entry);
        $y2 = $to['y'] + self::NODE_HEIGHT;
        $enter = '';
        $head = sprintf('M %d %d l -5 9 h 10 z', $x2, $y2);
        if (!$to['last']) {
            $x2 = $to['x'] - min(self::FRAME + 4 + 4 * $index, intdiv($gap, 2));
            $y2 -= 10;
            $enter = sprintf(' H %d', $to['x'] - 8);
            $head = sprintf('M %d %d l -9 -5 v 10 z', $to['x'], $y2);
        }

        return [
            sprintf('%s V %d H %d V %d%s', $start, $lane, $x2, $enter === '' ? $y2 + 8 : $y2, $enter),
            $head,
            [$x1 + ($x2 < $x1 ? -8 : 8), $lane - 5],
            $x2 < $x1 ? 'end' : 'start',
        ];
    }

    /** @param array<string, array{x: int, y: int, w: int, column: int, last: bool}> $boxes */
    private function frame(WorkflowGraphSnapshot $graph, array $boxes): string
    {
        $round = array_values(array_filter($graph->stages, static fn(array $stage): bool => $stage['round']));
        if (count($round) < 2) {
            return '';
        }
        $first = $boxes[$round[0]['id']];
        $last = $boxes[$round[count($round) - 1]['id']];

        return sprintf(
            '<g class="wf-round" data-wf-round><rect x="%d" y="%d" width="%d" height="%d" rx="10"/><text x="%d" y="%d" text-anchor="middle">%s</text></g>',
            $first['x'] - self::FRAME,
            $first['y'] - self::FRAME,
            $first['w'] + 2 * self::FRAME,
            $last['y'] + self::NODE_HEIGHT - $first['y'] + 2 * self::FRAME,
            $first['x'] + intdiv($first['w'], 2),
            $first['y'] - self::FRAME - 6,
            self::escape($this->texts['round']),
        );
    }

    /** @param array<string, array{x: int, y: int, w: int, column: int, last: bool}> $boxes */
    private function nodes(WorkflowGraphSnapshot $graph, array $boxes): string
    {
        $nodes = '';
        foreach ($graph->stages as $stage) {
            $box = $boxes[$stage['id']];
            $center = $box['x'] + intdiv($box['w'], 2);
            $nodes .= sprintf(
                '<g class="wf-node wf-node--%1$s" data-wf-node="%2$s" data-wf-status="%3$s"><rect x="%4$d" y="%5$d" width="%6$d" height="%7$d" rx="8"/><text class="wf-node__label" x="%8$d" y="%9$d" text-anchor="middle">%2$s</text><text class="wf-node__status" x="%8$d" y="%10$d" text-anchor="middle">%11$s</text></g>',
                // A state agent-ui does not know keeps the neutral look.
                in_array($stage['status'], ['done', 'current', 'waiting', 'pending'], true) ? $stage['status'] : 'neutral',
                self::escape($stage['id']),
                self::escape($stage['status']),
                $box['x'],
                $box['y'],
                $box['w'],
                self::NODE_HEIGHT,
                $center,
                $box['y'] + 21,
                $box['y'] + 38,
                self::escape($this->status($stage)),
            );
        }
        if (isset($boxes[self::END])) {
            $box = $boxes[self::END];
            $nodes .= sprintf(
                '<g class="wf-node wf-node--end wf-node--%1$s" data-wf-node=""><rect x="%2$d" y="%3$d" width="%4$d" height="%5$d" rx="%6$d"/><text class="wf-node__label" x="%7$d" y="%8$d" text-anchor="middle">%9$s</text></g>',
                $graph->complete ? 'done' : 'pending',
                $box['x'],
                $box['y'],
                $box['w'],
                self::NODE_HEIGHT,
                intdiv(self::NODE_HEIGHT, 2),
                $box['x'] + intdiv($box['w'], 2),
                $box['y'] + 29,
                self::escape($this->texts['end']),
            );
        }

        return $nodes;
    }

    /** @param array{id: string, kind: string, role: string|null, round: bool, status: string, attempt: int|null} $stage */
    private function status(array $stage): string
    {
        return ($this->stateLabel)($stage['status'])
            . ($stage['attempt'] === null ? '' : ' · ' . sprintf($this->texts['attempt'], $stage['attempt']));
    }

    /** @param array{from: string, to: string|null, outcome: string, human_only: bool} $route */
    private function routeLabel(array $route): string
    {
        return ($this->stateLabel)($route['outcome'])
            . ($route['human_only'] ? ' · ' . $this->texts['human'] : '');
    }

    /** The drawing has no font metrics: a little more than the average width of a 12px sans-serif character. */
    private static function textWidth(string $text): int
    {
        return (int) ceil(mb_strwidth($text, 'UTF-8') * 6.2);
    }

    private static function escape(string $value): string
    {
        return TemplateRenderer::escape($value);
    }
}
