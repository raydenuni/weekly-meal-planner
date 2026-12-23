<?php

declare(strict_types=1);

namespace MealPlanner;

/**
 * Turns a PDF into plain text in the order a person would read it.
 *
 * Recipes are often printed with the ingredients in a column beside the steps. Each column is read from top to bottom,
 * across pages, and a line that only continues the one above is joined to it, so that each ingredient is on one line.
 *
 * @phpstan-import-type Piece from PdfFile
 */
final class PdfText
{
    /** Text smaller than this isn't meant to be read. Some recipe sites hide labels in it. */
    private const MIN_SIZE = 4;
    /** How many lines each column needs. With fewer, it's more likely a line with a gap in it. */
    private const MIN_COLUMN = 3;
    /** A page with more scattered text than this isn't a recipe, and looking for columns in it would take too long. */
    private const MAX_SEGMENTS = 600;
    private const MAX_GUTTERS = 30;
    /** What recipe sites print around a recipe. */
    private const FURNITURE = '~^(?:Print Recipe|Private Notes|Leave a Private Comment on this recipe.*|Page \d+(?: of \d+)?)$~i';
    private const LETTERS = ['ﬁ' => 'fi', 'ﬂ' => 'fl', 'ﬀ' => 'ff', 'ﬃ' => 'ffi', 'ﬄ' => 'ffl', 'ʼ' => '’', "\u{AD}" => '', "\u{A0}" => ' '];

    /** @return string empty if there's no text to read, such as in a scan */
    public static function from(string $bytes): string
    {
        $blocks = [];
        $gutter = null;
        foreach (PdfFile::pages($bytes) as $pieces) {
            [$pageBlocks, $gutter] = self::blocks(self::segments($pieces), $gutter);
            foreach ($pageBlocks as $block) {
                $last = array_key_last($blocks);
                if ($block['continues'] && $last !== null) {
                    $blocks[$last]['left'] = [...$blocks[$last]['left'], ...$block['left']];
                    $blocks[$last]['right'] = [...$blocks[$last]['right'], ...$block['right']];
                } else {
                    $blocks[] = $block;
                }
            }
        }
        $lines = [];
        foreach ($blocks as $block) {
            array_push($lines, ...self::join($block['left'], $block['gutter']), ...self::join($block['right']));
        }
        return trim(strtr(mb_scrub(implode("\n", $lines), 'UTF-8'), self::LETTERS));
    }

    /**
     * Puts letters together into stretches of text without a wide gap.
     *
     * @param list<Piece> $pieces
     * @return list<Piece> from the top of the page down, with y counted downwards
     */
    private static function segments(array $pieces): array
    {
        $rows = [];
        foreach ($pieces as $piece) {
            if ($piece['size'] >= self::MIN_SIZE) {
                $rows[(string) round($piece['y'])][] = $piece;
            }
        }
        krsort($rows, SORT_NUMERIC);
        // Rounding can split a line in two.
        $merged = [];
        foreach ($rows as $row) {
            $last = array_key_last($merged);
            if ($last !== null && abs($merged[$last][0]['y'] - $row[0]['y']) < 0.25 * $row[0]['size']) {
                array_push($merged[$last], ...$row);
            } else {
                $merged[] = $row;
            }
        }

        $segments = [];
        foreach ($merged as $row) {
            usort($row, static fn (array $a, array $b) => $a['x'] <=> $b['x']);
            $current = null;
            $hasSpace = false;
            foreach ($row as $piece) {
                $isSpace = trim($piece['text'], " \t\u{A0}") === '';
                if ($current !== null && !$isSpace) {
                    $gap = $piece['x'] - $current['end'];
                    if ($gap > 1.4 * $piece['size']) {
                        $segments[] = $current;
                        $current = null;
                    } elseif ($hasSpace || $gap > 0.15 * $piece['size']) {
                        $current['text'] .= ' ';
                    }
                }
                $hasSpace = $isSpace;
                if ($isSpace) {
                    continue;
                }
                if ($current === null) {
                    $current = ['y' => -$piece['y']] + $piece;
                    continue;
                }
                $current['text'] .= $piece['text'];
                $current['end'] = max($current['end'], $piece['end']);
                $current['size'] = max($current['size'], $piece['size']);
            }
            if ($current !== null) {
                $segments[] = $current;
            }
        }
        return array_values(array_filter($segments, static fn (array $segment) => !preg_match(self::FURNITURE, trim($segment['text']))));
    }

    /**
     * Splits a page into stretches with one column and stretches with two.
     *
     * @param list<Piece> $segments
     * @param ?float $open where the second column starts, if the page before ended in two columns
     * @return array{list<array{left: list<Piece>, right: list<Piece>, continues: bool, gutter: ?float}>, ?float} and the same for the next page
     */
    private static function blocks(array $segments, ?float $open): array
    {
        $blocks = [];
        $count = count($segments);
        for ($i = 0; $i < $count;) {
            $last = array_key_last($blocks);
            if ($last !== null && !$blocks[$last]['right'] && self::endsParagraph($blocks[$last]['left'], $segments, $i)) {
                $blocks[$last]['left'][] = $segments[$i++];
                continue;
            }
            $gutter = $i === 0 ? $open : null;
            $continues = $gutter !== null;
            $end = $gutter === null ? $i : self::endOfColumns($segments, $i, $gutter);
            if ($end === $i) {
                $continues = false;
                $gutter = self::gutter($segments, $i);
                $end = $gutter === null ? $i : self::endOfColumns($segments, $i, $gutter);
            }
            if ($gutter !== null && $end > $i) {
                $columns = array_slice($segments, $i, $end - $i);
                $isLeft = static fn (array $segment): bool => $segment['x'] < $gutter - 2;
                $blocks[] = [
                    'left' => array_values(array_filter($columns, $isLeft)),
                    'right' => array_values(array_filter($columns, static fn (array $segment) => !$isLeft($segment))),
                    'continues' => $continues,
                    'gutter' => $gutter,
                ];
                $i = $end;
                $open = $gutter;
                continue;
            }
            // Pieces on one line, such as "Total time" and "20 minutes", belong together.
            $row = [$segments[$i++]];
            while ($i < $count && abs($segments[$i]['y'] - $row[0]['y']) < 1 && self::gutter($segments, $i) === null) {
                $row[] = $segments[$i++];
            }
            $line = ['text' => implode(' ', array_column($row, 'text')), 'end' => end($row)['end']] + $row[0];
            $last = array_key_last($blocks);
            if ($last !== null && !$blocks[$last]['right'] && !$blocks[$last]['continues']) {
                $blocks[$last]['left'][] = $line;
            } else {
                $blocks[] = ['left' => [$line], 'right' => [], 'continues' => false, 'gutter' => null];
            }
            $open = null;
        }
        return [$blocks, $count === 0 ? null : $open];
    }

    /**
     * Whether a segment is the last line of the paragraph above. It's often short, and would fit in a column below.
     *
     * @param list<Piece> $above
     * @param list<Piece> $segments
     */
    private static function endsParagraph(array $above, array $segments, int $i): bool
    {
        if (count($above) < 2) {
            return false;
        }
        [$first, $second] = array_slice($above, -2);
        $segment = $segments[$i];
        return mb_strlen($second['text']) > 50
            && abs($segment['x'] - $second['x']) < 2
            && self::isSameSize($segment, $second)
            && $segment['y'] - $second['y'] < 1.15 * ($second['y'] - $first['y'])
            && $segment['y'] - $second['y'] < 1.8 * $segment['size']
            && (!isset($segments[$i + 1]) || abs($segments[$i + 1]['y'] - $segment['y']) > 1);
    }

    /**
     * Where a second column starts, if there are two columns from this segment on.
     *
     * @param list<Piece> $segments
     */
    private static function gutter(array $segments, int $from): ?float
    {
        if (count($segments) > self::MAX_SEGMENTS) {
            return null;
        }
        $starts = [];
        for ($i = $from; $i < count($segments); $i++) {
            $starts[] = $segments[$i]['x'];
        }
        sort($starts);
        $tried = [];
        foreach ($starts as $i => $x) {
            // Steps may be indented a little further than their heading.
            if (($starts[$i + self::MIN_COLUMN - 1] ?? INF) > $x + 30 || isset($tried[(string) round($x)])) {
                continue;
            }
            if (count($tried) >= self::MAX_GUTTERS) {
                break;
            }
            $tried[(string) round($x)] = true;
            $end = self::endOfColumns($segments, $from, $x);
            $columns = array_slice($segments, $from, $end - $from);
            $left = array_filter($columns, static fn (array $segment) => $segment['x'] < $x - 2);
            $right = array_filter($columns, static fn (array $segment) => $segment['x'] >= $x - 2);
            if (count($left) < self::MIN_COLUMN || count($right) < self::MIN_COLUMN) {
                continue;
            }
            // Short text beside each line is a table, such as names and amounts, and is read across.
            $lengths = array_map(static fn (array $segment) => mb_strlen($segment['text']), $right);
            if (array_sum($lengths) / count($lengths) >= 15) {
                return $x;
            }
        }
        return null;
    }

    /** @param list<Piece> $segments */
    private static function endOfColumns(array $segments, int $from, float $gutter): int
    {
        for ($i = $from; $i < count($segments); $i++) {
            if ($segments[$i]['x'] < $gutter - 2 && $segments[$i]['end'] > $gutter - 2) {
                // Whatever is beside this line isn't in the columns either.
                while ($i > $from && abs($segments[$i - 1]['y'] - $segments[$i]['y']) < 1) {
                    $i--;
                }
                return $i;
            }
        }
        return count($segments);
    }

    /**
     * Joins each line that continues the one above to it.
     *
     * @param list<Piece> $lines of one column
     * @param ?float $gutter where the next column starts, if there is one
     * @return list<string>
     */
    private static function join(array $lines, ?float $gutter = null): array
    {
        if (!$lines) {
            return [];
        }
        // How far a line can go. In a short list, that may be further than any of them does.
        $right = max(array_column($lines, 'end'));
        $right = $gutter === null ? $right : max($right, $gutter - 2 * $lines[0]['size']);
        // For each size of text, how far apart lines are.
        $steps = [];
        foreach ($lines as $i => $line) {
            $step = $i === 0 ? 0 : $line['y'] - $lines[$i - 1]['y'];
            if ($step > 0 && $step < 3 * $line['size'] && self::isSameSize($line, $lines[$i - 1])) {
                $steps[(string) round($line['size'])][] = $step;
            }
        }
        $texts = [];
        foreach ($lines as $i => $line) {
            $previous = $lines[$i - 1] ?? null;
            if ($previous !== null && self::isSameSize($line, $previous)
                && self::continues($previous, $line, $steps[(string) round($line['size'])] ?? [], $right)) {
                $texts[array_key_last($texts)] .= " {$line['text']}";
            } else {
                $texts[] = $line['text'];
            }
        }
        return $texts;
    }

    /**
     * @param Piece $line
     * @param Piece $next
     * @param list<float> $steps
     */
    private static function continues(array $line, array $next, array $steps, float $right): bool
    {
        if (preg_match('~^(?:\d{1,2}[.)]\s|[•●○▪◦■‣·*–—-]\s?)~u', $next['text'])) {
            return false;
        }
        $step = $next['y'] - $line['y'];
        $startsMidway = preg_match('~^[\p{Ll}(,]~u', $next['text']) === 1;
        $isOpen = substr_count($line['text'], '(') > substr_count($line['text'], ')');
        if ($step <= 0) {
            // The line above is at the end of the page before.
            return $isOpen || ($startsMidway && !preg_match('~[.:!?]$~', $line['text']));
        }
        if (!preg_match('~\p{Ll}|^\P{L}*$~u', "{$line['text']}\n{$next['text']}")) {
            // A heading in capitals.
            return $step < 1.6 * $next['size'];
        }
        $closest = $steps ? min($steps) : $step;
        // Lines that are only a little further apart are separate ones. Much further apart, they're under a heading.
        $isSpaced = count(array_filter($steps, static fn (float $other) => $other > 1.1 * $closest && $other < 1.5 * $closest)) >= 2;
        if ($isSpaced) {
            return $step <= 1.1 * $closest && $line['end'] - $line['x'] > 0.4 * ($right - $line['x']);
        }
        // Every line is equally far apart. A line continues only if its first word didn't fit on the one above.
        $word = preg_split('~\s~u', $next['text'])[0];
        $letter = ($next['end'] - $next['x']) / max(1, mb_strlen($next['text']));
        $isSentence = mb_strlen($line['text']) > 50;
        $didNotFit = $line['end'] + $letter * (mb_strlen($word) + ($isSentence ? 4 : 1)) > $right;
        return $step < 3 * $next['size'] && $step <= 1.3 * $closest && ($isOpen || ($didNotFit && ($startsMidway || $isSentence)));
    }

    /**
     * @param Piece $a
     * @param Piece $b
     */
    private static function isSameSize(array $a, array $b): bool
    {
        return abs($a['size'] - $b['size']) < 0.6;
    }
}
