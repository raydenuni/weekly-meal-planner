<?php

declare(strict_types=1);

namespace MealPlanner;

/**
 * Finds the text in a PDF and where each piece is on its page. DreamHost may have no PDF program, so this is plain PHP.
 *
 * It reads what browsers, word processors and "Print to PDF" write. A file it can't make sense of, such as an
 * encrypted one, simply has no text. Nothing in a file is trusted: sizes, nesting and repetition are all limited.
 *
 * Values are kept as PHP numbers and arrays, or as strings whose first character says what they are:
 * "/" a name, "(" text, "R" a reference to another object, "!" any other word, such as an operator.
 *
 * @phpstan-type Piece array{text: string, x: float, end: float, y: float, size: float}
 */
final class PdfFile
{
    private const MAX_STREAM = 20_000_000;
    private const MAX_PIECES = 100_000;
    private const MAX_PAGES = 50;
    private const MAX_DEPTH = 20;
    private const SPACE = "\\x00\\x09\\x0A\\x0C\\x0D ";
    /** The names some files give to characters instead of saying which letters they are. */
    private const GLYPHS = [
        'space' => ' ', 'fi' => 'fi', 'fl' => 'fl', 'ff' => 'ff', 'ffi' => 'ffi', 'ffl' => 'ffl', 'onehalf' => '½', 'onequarter' => '¼',
        'threequarters' => '¾', 'onethird' => '⅓', 'twothirds' => '⅔', 'fraction' => '⁄', 'quoteright' => '’', 'quoteleft' => '‘',
        'quotedblleft' => '“', 'quotedblright' => '”', 'quotesingle' => "'", 'endash' => '–', 'emdash' => '—', 'hyphen' => '-', 'bullet' => '•',
        'degree' => '°', 'comma' => ',', 'period' => '.', 'colon' => ':', 'semicolon' => ';', 'slash' => '/', 'parenleft' => '(',
        'parenright' => ')', 'ampersand' => '&', 'eacute' => 'é', 'egrave' => 'è', 'ecircumflex' => 'ê', 'ntilde' => 'ñ', 'ccedilla' => 'ç',
        'zero' => '0', 'one' => '1', 'two' => '2', 'three' => '3', 'four' => '4', 'five' => '5', 'six' => '6', 'seven' => '7', 'eight' => '8', 'nine' => '9',
    ];

    /** @var array<int, mixed> a stream is its dictionary with its raw bytes under "stream" */
    private array $objects = [];
    /** @var array<string, array<string, mixed>> */
    private array $fonts = [];
    /** @var list<Piece> */
    private array $pieces = [];
    private string $data;
    private int $at = 0;

    private function __construct()
    {
    }

    /** @return list<list<Piece>> the pieces of text on each page, with y counted upwards */
    public static function pages(string $bytes): array
    {
        $file = new self();
        $file->readObjects($bytes);
        $pages = [];
        foreach ($file->pageList() as $page) {
            $file->pieces = [];
            $contents = $file->get($page['Contents'] ?? null);
            $parts = is_array($contents) && !isset($contents['stream']) ? $contents : [$contents];
            $code = implode("\n", array_map(fn (mixed $part) => $file->decode($file->get($part)), $parts));
            $file->draw($code, $file->dictionary($page['Resources'] ?? null), [1, 0, 0, 1, 0, 0], 0);
            $pages[] = $file->pieces;
        }
        return $pages;
    }

    /** Reads every object in the order written, so a damaged index doesn't matter and later changes win. */
    private function readObjects(string $bytes): void
    {
        $this->data = $bytes;
        $offset = 0;
        $packed = [];
        while (preg_match('~(?<![0-9])(\d{1,9})[' . self::SPACE . ']+\d{1,5}[' . self::SPACE . ']+obj(?![a-z])~', $bytes, $match, PREG_OFFSET_CAPTURE, $offset)) {
            $number = (int) $match[1][0];
            $this->at = $match[0][1] + strlen($match[0][0]);
            $value = $this->value();
            if (is_array($value) && preg_match('~\G[' . self::SPACE . ']*stream(?:\r\n|\n|\r)~', $bytes, $start, 0, $this->at)) {
                $from = $this->at + strlen($start[0]);
                $length = $value['Length'] ?? null;
                if (!is_int($length) || $length < 0 || !preg_match('~\G[' . self::SPACE . ']*endstream~', $bytes, $end, 0, min($from + $length, strlen($bytes)))) {
                    $end = strpos($bytes, 'endstream', $from);
                    $length = ($end === false ? strlen($bytes) : $end) - $from;
                }
                $value['stream'] = substr($bytes, $from, $length);
                $this->at = $from + $length;
                if (($value['Type'] ?? null) === '/ObjStm') {
                    $packed[] = $value;
                }
            }
            $this->objects[$number] = $value;
            $offset = max($this->at, $match[0][1] + 1);
        }
        foreach ($packed as $stream) {
            $this->data = $this->decode($stream);
            $first = $this->get($stream['First'] ?? null);
            if (!is_int($first)) {
                continue;
            }
            preg_match_all('~(\d+)\s+(\d+)~', substr($this->data, 0, $first), $index, PREG_SET_ORDER);
            foreach ($index as [, $number, $position]) {
                $this->at = $first + (int) $position;
                $this->objects[(int) $number] = $this->value();
            }
        }
    }

    /** @return list<array<string, mixed>> */
    private function pageList(): array
    {
        $pages = [];
        $seen = [];
        $visit = function (mixed $reference, array $inherited, int $depth) use (&$visit, &$pages, &$seen): void {
            $node = $this->dictionary($reference);
            if (!$node || $depth > self::MAX_DEPTH || count($pages) >= self::MAX_PAGES || (is_string($reference) && isset($seen[$reference]))) {
                return;
            }
            if (is_string($reference)) {
                $seen[$reference] = true;
            }
            $inherited = array_intersect_key($node, ['Resources' => 1]) + $inherited;
            if (($node['Type'] ?? null) === '/Page' || !isset($node['Kids'])) {
                $pages[] = $node + $inherited;
                return;
            }
            foreach ((array) $this->get($node['Kids']) as $kid) {
                $visit($kid, $inherited, $depth + 1);
            }
        };
        foreach (array_reverse($this->objects, true) as $object) {
            if (is_array($object) && ($object['Type'] ?? null) === '/Catalog') {
                $visit($object['Pages'] ?? null, [], 0);
                break;
            }
        }
        return $pages;
    }

    /** Follows a reference to what it stands for. */
    private function get(mixed $value): mixed
    {
        for ($i = 0; $i < self::MAX_DEPTH && is_string($value) && $value[0] === 'R'; $i++) {
            $value = $this->objects[(int) substr($value, 1)] ?? null;
        }
        return $value;
    }

    /** @return array<string|int, mixed> */
    private function dictionary(mixed $value): array
    {
        $value = $this->get($value);
        return is_array($value) ? $value : [];
    }

    /** A stream's contents, or nothing if they are packed in a way that text isn't, such as a photo. */
    private function decode(mixed $stream): string
    {
        if (!is_array($stream) || !isset($stream['stream'])) {
            return '';
        }
        $data = $stream['stream'];
        $filters = $this->get($stream['Filter'] ?? null);
        foreach (is_array($filters) ? $filters : array_filter([$filters]) as $filter) {
            if ($this->get($filter) !== '/FlateDecode') {
                return '';
            }
            $data = @gzuncompress($data, self::MAX_STREAM);
            if ($data === false) {
                return '';
            }
        }
        return $data;
    }

    /** Reads the next value or word at the current place. Null means there is nothing more. */
    private function value(int $depth = 0): mixed
    {
        $data = $this->data;
        preg_match('~\G(?:[' . self::SPACE . ']+|%[^\r\n]*)*+~', $data, $match, 0, $this->at);
        $this->at += strlen($match[0] ?? '');
        $character = $data[$this->at] ?? null;
        if ($character === null) {
            return null;
        }
        if ($character === '(') {
            return '(' . $this->text();
        }
        $two = substr($data, $this->at, 2);
        if ($two === '<<' || $character === '[') {
            $this->at += $two === '<<' ? 2 : 1;
            $items = [];
            while ($depth < self::MAX_DEPTH && ($item = $this->value($depth + 1)) !== null && $item !== '!>>' && $item !== '!]') {
                $items[] = $item;
            }
            if ($two !== '<<') {
                return $items;
            }
            $dictionary = [];
            for ($i = 0; $i + 1 < count($items); $i += 2) {
                if (is_string($items[$i])) {
                    $dictionary[substr($items[$i], 1)] = $items[$i + 1];
                }
            }
            unset($dictionary['stream']);
            return $dictionary;
        }
        if ($two === '>>' || strpbrk($character, ']{})>') !== false) {
            $word = $two === '>>' ? $two : $character;
            $this->at += strlen($word);
            return "!$word";
        }
        if ($character === '<') {
            $end = strpos($data, '>', $this->at);
            $end = $end === false ? strlen($data) : $end;
            $digits = preg_replace('~[^0-9A-Fa-f]~', '', substr($data, $this->at + 1, $end - $this->at - 1));
            $this->at = $end + 1;
            return '(' . hex2bin(strlen($digits) % 2 ? "{$digits}0" : $digits);
        }
        if (preg_match('~\G(\d+)[' . self::SPACE . ']+\d+[' . self::SPACE . ']+R(?![A-Za-z])~', $data, $match, 0, $this->at)) {
            $this->at += strlen($match[0]);
            return "R$match[1]";
        }
        preg_match('~\G/?[^' . self::SPACE . '()<>\[\]{}/%]*~', $data, $match, 0, $this->at);
        $word = $match[0];
        $this->at += max(1, strlen($word));
        if ($character === '/') {
            return preg_replace_callback('~#([0-9A-Fa-f]{2})~', static fn (array $code) => chr(hexdec($code[1])), $word);
        }
        if (preg_match('~^[+-]?(?:\d+\.?\d*|\.\d+)$~', $word)) {
            return ctype_digit($word) && strlen($word) < 16 ? (int) $word : (float) $word;
        }
        return "!$word";
    }

    /** Reads text in brackets, which can hold more brackets. */
    private function text(): string
    {
        $text = '';
        $open = 1;
        $this->at++;
        while (preg_match('~\G[^()\\\\]*+~', $this->data, $match, 0, $this->at)) {
            $text .= $match[0];
            $this->at += strlen($match[0]);
            $character = $this->data[$this->at++] ?? null;
            if ($character === null || ($character === ')' && --$open === 0)) {
                break;
            }
            if ($character !== '\\') {
                $open += $character === '(' ? 1 : 0;
                $text .= $character;
                continue;
            }
            preg_match('~\G(?:[0-7]{1,3}|\r\n|.|$)~s', $this->data, $match, 0, $this->at);
            $this->at += strlen($match[0]);
            $text .= match (true) {
                preg_match('~^[0-7]~', $match[0]) === 1 => chr(octdec($match[0]) & 255),
                trim($match[0], "\r\n") === '' => '',
                default => strtr($match[0], ['n' => "\n", 'r' => "\r", 't' => "\t", 'b' => "\x08", 'f' => "\f"]),
            };
        }
        return $text;
    }

    /**
     * Follows a page's drawing instructions and notes each piece of text.
     *
     * @param array<string|int, mixed> $resources
     * @param array{float, float, float, float, float, float} $page how this drawing is placed on the page
     */
    private function draw(string $code, array $resources, array $page, int $depth): void
    {
        [$outerData, $outerAt] = [$this->data, $this->at];
        $this->data = $code;
        $this->at = 0;
        $fonts = $this->dictionary($resources['Font'] ?? null);
        $drawings = $this->dictionary($resources['XObject'] ?? null);
        $state = ['page' => $page, 'font' => null, 'size' => 0.0, 'letter' => 0.0, 'word' => 0.0, 'stretch' => 1.0, 'leading' => 0.0, 'rise' => 0.0];
        $saved = [];
        $line = $place = [1, 0, 0, 1, 0, 0];
        $given = [];
        while (($item = $this->value()) !== null && count($this->pieces) < self::MAX_PIECES) {
            if (!is_string($item) || $item[0] !== '!') {
                $given[] = $item;
                if (count($given) > 50) {
                    array_shift($given);
                }
                continue;
            }
            $number = static fn (int $i): float => is_int($given[$i] ?? null) || is_float($given[$i] ?? null) ? (float) $given[$i] : 0.0;
            $moveTo = static function (float $x, float $y) use (&$line, &$place): void {
                $line = $place = self::combine([1, 0, 0, 1, $x, $y], $line);
            };
            switch (substr($item, 1)) {
                case 'q':
                    if (count($saved) < 1000) {
                        $saved[] = $state;
                    }
                    break;
                case 'Q':
                    $state = array_pop($saved) ?? $state;
                    break;
                case 'cm':
                    $state['page'] = self::combine(array_map($number, range(0, 5)), $state['page']);
                    break;
                case 'BT':
                    $line = $place = [1, 0, 0, 1, 0, 0];
                    break;
                case 'Tf':
                    $state['font'] = is_string($given[0] ?? null) ? $this->font($fonts[substr($given[0], 1)] ?? null) : null;
                    $state['size'] = $number(1);
                    break;
                case 'Tm':
                    $line = $place = array_map($number, range(0, 5));
                    break;
                case 'TD':
                    $state['leading'] = -$number(1);
                    // It then moves like Td.
                case 'Td':
                    $moveTo($number(0), $number(1));
                    break;
                case 'T*':
                    $moveTo(0, -$state['leading']);
                    break;
                case 'TL':
                    $state['leading'] = $number(0);
                    break;
                case 'Tc':
                    $state['letter'] = $number(0);
                    break;
                case 'Tw':
                    $state['word'] = $number(0);
                    break;
                case 'Tz':
                    $state['stretch'] = $number(0) / 100;
                    break;
                case 'Ts':
                    $state['rise'] = $number(0);
                    break;
                case '"':
                    $state['word'] = $number(0);
                    $state['letter'] = $number(1);
                    // It then works like the single quote.
                case "'":
                    $moveTo(0, -$state['leading']);
                    // And that shows text like Tj.
                case 'Tj':
                    $this->show([end($given)], $state, $place);
                    break;
                case 'TJ':
                    $this->show(is_array(end($given)) ? end($given) : [], $state, $place);
                    break;
                case 'Do':
                    $drawing = is_string($given[0] ?? null) ? $this->dictionary($drawings[substr($given[0], 1)] ?? null) : [];
                    if (($drawing['Subtype'] ?? null) === '/Form' && $depth < 5) {
                        $matrix = array_values(array_filter($this->dictionary($drawing['Matrix'] ?? null), is_numeric(...)));
                        $this->draw(
                            $this->decode($drawing),
                            $this->dictionary($drawing['Resources'] ?? null) ?: $resources,
                            count($matrix) === 6 ? self::combine($matrix, $state['page']) : $state['page'],
                            $depth + 1,
                        );
                    }
                    break;
                case 'BI':
                    // A small picture inside the instructions.
                    $this->at = preg_match('~\sEI(?=\s|$)~', $code, $match, PREG_OFFSET_CAPTURE, $this->at) ? $match[0][1] + 3 : strlen($code);
                    break;
            }
            $given = [];
        }
        [$this->data, $this->at] = [$outerData, $outerAt];
    }

    /**
     * @param list<mixed> $parts text, and numbers that move the next text back
     * @param array<string, mixed> $state
     * @param array{float, float, float, float, float, float} $place where the text goes, which moves along
     */
    private function show(array $parts, array $state, array &$place): void
    {
        $font = $state['font'];
        if ($font === null) {
            return;
        }
        foreach ($parts as $part) {
            if (is_int($part) || is_float($part)) {
                $place = self::combine([1, 0, 0, 1, -$part / 1000 * $state['size'] * $state['stretch'], 0], $place);
                continue;
            }
            if (!is_string($part) || $part[0] !== '(' || $part === '(') {
                continue;
            }
            foreach (str_split(substr($part, 1), $font['bytes']) as $bytes) {
                $code = $font['bytes'] === 2 ? (ord($bytes[0]) << 8) + ord($bytes[1] ?? "\0") : ord($bytes);
                $width = ($font['widths'][$code] ?? $font['width']) / 1000 * $state['size'];
                $from = self::combine($place, $state['page']);
                $place = self::combine([1, 0, 0, 1, ($width + $state['letter'] + ($bytes === ' ' ? $state['word'] : 0)) * $state['stretch'], 0], $place);
                $text = $font['letters'][$code] ?? '';
                if ($text === '' || count($this->pieces) >= self::MAX_PIECES) {
                    continue;
                }
                $this->pieces[] = [
                    'text' => $text,
                    'x' => $from[4],
                    'end' => $from[4] + $width * $state['stretch'] * hypot($from[0], $from[1]),
                    'y' => $from[5],
                    'size' => abs($state['size']) * hypot($from[2], $from[3]),
                ];
            }
        }
    }

    /**
     * @param array{float, float, float, float, float, float} $first
     * @param array{float, float, float, float, float, float} $then
     * @return array{float, float, float, float, float, float} both moves as one
     */
    private static function combine(array $first, array $then): array
    {
        return [
            $first[0] * $then[0] + $first[1] * $then[2],
            $first[0] * $then[1] + $first[1] * $then[3],
            $first[2] * $then[0] + $first[3] * $then[2],
            $first[2] * $then[1] + $first[3] * $then[3],
            $first[4] * $then[0] + $first[5] * $then[2] + $then[4],
            $first[4] * $then[1] + $first[5] * $then[3] + $then[5],
        ];
    }

    /** @return ?array{bytes: int, letters: array<int, string>, widths: array<int, float|int>, width: float} */
    private function font(mixed $reference): ?array
    {
        $key = is_string($reference) ? $reference : serialize($reference);
        if (isset($this->fonts[$key])) {
            return $this->fonts[$key];
        }
        $font = $this->dictionary($reference);
        if (!$font) {
            return null;
        }
        $letters = $this->letters($this->decode($this->get($font['ToUnicode'] ?? null)));
        $widths = [];
        if (($font['Subtype'] ?? null) === '/Type0') {
            $inner = $this->dictionary($this->dictionary($font['DescendantFonts'] ?? null)[0] ?? null);
            $list = array_values(array_map($this->get(...), $this->dictionary($inner['W'] ?? null)));
            for ($i = 0; $i + 1 < count($list);) {
                if (is_array($list[$i + 1])) {
                    foreach (array_values($list[$i + 1]) as $offset => $width) {
                        $widths[(int) $list[$i] + $offset] = $width;
                    }
                    $i += 2;
                } else {
                    for ($code = (int) $list[$i], $last = min((int) $list[$i + 1], 65535); $code <= $last; $code++) {
                        $widths[$code] = $list[$i + 2] ?? 0;
                    }
                    $i += 3;
                }
            }
            $width = $this->get($inner['DW'] ?? null) ?? 1000;
            $bytes = 2;
        } else {
            $letters += $this->ordinaryLetters($this->get($font['Encoding'] ?? null));
            $first = (int) $this->get($font['FirstChar'] ?? 0);
            foreach (array_values($this->dictionary($font['Widths'] ?? null)) as $i => $width) {
                $widths[$first + $i] = $this->get($width);
            }
            $width = 500;
            $bytes = 1;
        }
        return $this->fonts[$key] = [
            'bytes' => $bytes,
            'letters' => $letters,
            'widths' => array_filter($widths, is_numeric(...)),
            'width' => is_numeric($width) ? (float) $width : 1000.0,
        ];
    }

    /** @return array<int, string> what each code stands for, as the font's own table says */
    private function letters(string $table): array
    {
        $letters = [];
        $text = static fn (string $hex): string => mb_convert_encoding((string) @hex2bin($hex), 'UTF-8', 'UTF-16BE');
        preg_match_all('~beginbf(char|range)(.*?)endbf~s', $table, $sections, PREG_SET_ORDER);
        foreach ($sections as [, $kind, $rows]) {
            $rows = preg_replace('~\s+~', '', $rows);
            if ($kind === 'char') {
                preg_match_all('~<([0-9a-f]+)><([0-9a-f]*)>~i', $rows, $matches, PREG_SET_ORDER);
                foreach ($matches as [, $code, $hex]) {
                    $letters[hexdec($code)] = $text($hex);
                }
                continue;
            }
            preg_match_all('~<([0-9a-f]+)><([0-9a-f]+)>(?:<([0-9a-f]+)>|\[([^\]]*)\])~i', $rows, $matches, PREG_SET_ORDER);
            foreach ($matches as $match) {
                $from = hexdec($match[1]);
                $to = min(hexdec($match[2]), $from + 65535);
                if (isset($match[4])) {
                    preg_match_all('~<([0-9a-f]*)>~i', $match[4], $list);
                    foreach (array_slice($list[1], 0, $to - $from + 1) as $i => $hex) {
                        $letters[$from + $i] = $text($hex);
                    }
                    continue;
                }
                // Only the end of the text counts up.
                $start = substr($match[3], 0, -4);
                $last = hexdec(substr($match[3], -4));
                for ($code = $from; $code <= $to; $code++) {
                    $letters[$code] = $text($start . sprintf('%04x', ($last + $code - $from) & 0xFFFF));
                }
            }
        }
        return $letters;
    }

    /** @return array<int, string> for a font with one byte for each letter */
    private function ordinaryLetters(mixed $encoding): array
    {
        $base = is_array($encoding) ? $this->get($encoding['BaseEncoding'] ?? null) : $encoding;
        $letters = [];
        for ($code = 32; $code < 256; $code++) {
            $letter = $base === '/MacRomanEncoding'
                ? @iconv('MACINTOSH', 'UTF-8', chr($code))
                : @mb_convert_encoding(chr($code), 'UTF-8', 'Windows-1252');
            $letters[$code] = is_string($letter) ? $letter : '';
        }
        $code = 0;
        foreach (is_array($encoding) ? $this->dictionary($encoding['Differences'] ?? null) : [] as $item) {
            if (is_int($item)) {
                $code = $item;
            } elseif (is_string($item) && $item[0] === '/') {
                $name = substr($item, 1);
                $letters[$code++] = self::GLYPHS[$name] ?? (strlen($name) === 1 ? $name : '');
            }
        }
        return $letters;
    }
}
