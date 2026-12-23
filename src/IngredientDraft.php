<?php

declare(strict_types=1);

namespace MealPlanner;

/**
 * Drafts a recipe's ingredients from its text with plain rules, for a person to correct.
 *
 * Lines that look like ingredients are taken as they are. Everything else, such as steps and notes, is searched
 * for foods that aren't listed yet. When unsure it lists too much: an extra line is easy to remove, but a missing
 * one could hide something a person is allergic to.
 */
final class IngredientDraft
{
    public const MAX_NAME = 200;
    public const MAX_AMOUNT = 100;

    private const NUMBER = '(?:\d+\s?/\s?\d+|\d+(?:[.,]\d+)?(?:\s+\d+/\d+|\s*[¼½¾⅓⅔⅛⅜⅝⅞])?|[¼½¾⅓⅔⅛⅜⅝⅞]'
        . '|(?:one|two|three|four|five|six|seven|eight|nine|ten|twelve|dozen|half(?:\s+an?(?=\s+' . self::UNIT . '))?|quarter)\b)';
    private const APPROXIMATELY = '(?:(?:about|around|approx(?:imately)?\.?|roughly|maybe|at least|up to|just over|just under|another)\s+|\~\s*)';
    private const SOME = '(?:(?:a\s+)?(?:couple|few|half|quarter|dozen|bit|little|lot)\b|lots\b|plenty\b|loads\b|some\b|several\b|another\b|an?\b)';
    private const SIZE = '(?:large|medium|small|big|giant|huge|tiny|good|generous|heaped|heaping|level|scant|rounded|fat|decent|little)\b';
    private const UNIT = '(?:cups?|tbsps?|tbs|tablespoons?|tsps?|teaspoons?|dessertspoons?|grams?|kg|kilos?|g|ml|cl|litres?|liters?|l|oz|ounces?|lbs?|pounds?|pints?'
        . '|quarts?|gallons?|tins?|cans?|jars?|packs?|packets?|packages?|pkts?|bags?|box(?:es)?|cartons?|tubs?|pots?|bottles?|blocks?|bars?|handfuls?|pinch(?:es)?'
        . '|dash(?:es)?|splash(?:es)?|squeezes?|squirts?|glugs?|drizzles?|sprinkles?|sprinklings?|knobs?|dollops?|cloves?|heads?|bunch(?:es)?|sprigs?|stalks?'
        . '|sticks?|slices?|pieces?|sheets?|cubes?|mugs?|mugfuls?|glass(?:es)?|bowls?|spoons?|spoonfuls?|scoops?|ears?|leaves|ladles?|drops?|grinds?|c|t)\b\.?';
    /** An amount that starts with a number or a word like "some": "2", "1 (14 oz) can", "about a mug and a half". */
    private const AMOUNT = '(?:' . self::APPROXIMATELY . '?(?:x\s?)?'
        . '(?:' . self::NUMBER . '(?:\s*(?:-|–|—|\bto\b|\bor\b)\s*' . self::NUMBER . ')?(?:\s*x?\s*' . self::NUMBER . ')?|' . self::SOME . ')'
        . '(?:ish\b)?(?:\s*\([^)]*\))?(?:[\s-]*' . self::SIZE . ')*(?:[\s-]*' . self::UNIT . '){0,2}(?:\s*/\s*' . self::NUMBER . '\s*' . self::UNIT . ')?(?:\s+and an?\s+(?:half|quarter|bit)\b)?(?:\s*\([^)]*\))?'
        . '(?![\p{L}\p{N}]))';
    /** What may follow an amount before the food itself. */
    private const LINK = '(?:\s+of\b)?(?:\s+(?:the|an?|my|your)\b)?\s+';
    /** Words that start an amount no number can express: "enough to cover", "be generous". */
    private const VAGUE = '(?:to taste|to serve|to cover|to garnish|to finish|as needed|as required|as much|as many|as you|however|whatever|enough|most|all|optional'
        . '|if you|be|not too|not much|not many|just|more|less|double|extra|quite|loads|lots|plenty|for (?:frying|serving|greasing|dusting|brushing|sprinkling|garnish))\b';
    private const PREPARATION = '(?:(?:(?:finely|roughly|thinly|coarsely|lightly|freshly|well|very|and|or|then|if|both)\s+)*(?:chopped|diced|sliced|minced|grated|peeled|crushed'
        . '|drained|rinsed|softened|melted|cubed|shredded|beaten|toasted|halved|quartered|cooked|uncooked|deseeded|seeded|trimmed|washed|torn|juiced|zested|divided'
        . '|soaked|crumbled|mashed|pitted|stoned|whisked|sifted|packed|thawed|defrosted|cored|picked|small|big|fine)[\s,]*)+|(?:cut|at room temp|in (?:chunks|cubes|slices)).*';
    /** Things that are measured or added in steps but aren't food. */
    private const NOT_FOOD = 'water|ice|it|them|everything|rest|remaining|mixture|mix|batter|dough|sauce|dressing|topping|filling|foil|paper|parchment|cling|heat|oven|pan|pot|bowl|lid'
        . '|minutes?|mins?|hours?|seconds?|more|other|others|this|that|these|those|all|some|any|to|the|ingredients?|half|liquid|juices|crowd|time|same|each|bit|extra|another|enough|over'
        . '|together|lots|plenty|things?|stuff|whatever|anything|something|and|or|with|in|into|on|onto|for|if|then|until|till|at|from|per|off|out|up|down|back|a|an|as|of|your|my';

    private const LIST_HEADING = 'ingredients?(?: list)?|amounts?|quantity|quantities|shopping(?: list)?|you(?:\'ll|’ll| will)? need|what you(?:\'ll|’ll| will)? need|need|needs|stuff|what goes in|what\'s in it';
    private const STEPS_HEADING = 'method|directions?|instructions?|steps?|preparation|prep|how to(?: (?:make|prepare)(?: it)?)?|to make|what to do|process|cooking|how';
    private const NOTES_HEADING = '(?:private |publisher\'s |cook\'s )?notes?|tips?|nutrition(?: info)?|source|variations?|storage|storing|to store|next time|ideas';
    private const PART_HEADING = '(?:(?:for|to) (?:the )?)?(?:dressing|sauce|topping|toppings|filling|marinade|base|garnish|crust|dough|batter|glaze|icing|frosting|serve|serving|salad|soup|optional|extras?)';

    private const VERB = '(?:add|arrange|ask|assemble|bake|baste|beat|blend|blitz|boil|break|bring|brown|brush|build|check|chill|chop|chuck|combine|cook|cool|cover|crack|crumble|crush|cube|cut'
        . '|dice|dip|dissolve|divide|drain|drizzle|drop|dump|dust|eat|empty|enjoy|fill|finish|flip|fold|form|freeze|fry|garnish|get|give|grate|grease|grill|halve|heat|keep|knead|layer|leave'
        . '|let|line|make|marinate|mash|measure|melt|microwave|mix|move|open|pat|peel|place|poach|pop|pour|preheat|prepare|press|pulse|put|reduce|refrigerate|remove|repeat|reserve|rest|return'
        . '|rinse|roast|roll|rub|saut[eé]|scatter|scoop|scrape|sear|serve|set|shake|shape|shred|sieve|sift|simmer|skim|slice|slow cook|smash|soak|soften|split|spoon|spread|sprinkle'
        . '|squash|squeeze|stack|steam|steep|stir|store|strain|swirl|take|taste|tear|throw|tip|toast|top|toss|transfer|trim|try|turn|use|wait|warm|wash|whip|whisk|whizz|wilt|wrap'
        . '|(?:butter|cream|flour|juice|oil|season|salt|zest)\s+(?:the|your|both|with|well|to))\b(?!\s*(?:,|:|-\s|–|$))';
    /** Words that start a remark or a joining phrase, not the name of a food. */
    private const REMARK = '(?:i|i\'m|i\'ve|i\'d|we|you|he|she|they|it|it\'s|this|that|these|those|there|here|don\'t|do|does|did|is|was|if|when|once|while|after|before|until|then|next|finally|meanwhile'
        . '|now|first|last|also|or|and|but|so|because|how|why|who|nobody|everyone|everybody|someone|never|always|can|could|should|will|would|must|remember|careful|beware|note|nb|ps|tip'
        . '|good|great|nice|lovely|best|delicious|yum|yummy|perfect|works|freezes|keeps|lasts|goes|tastes|leftovers|serves|servings?|makes|yields?|feeds|takes|ready|prep|total|time|active time'
        . '|oven|from|adapted|source|recipe|kids|mum|dad|mom|very|really|too|low|high|medium|gently|slowly|quickly|carefully|optional|double|needs|see)\b';

    /** @var list<array{name: string, amount: ?string}> */
    private array $items = [];
    /** @var list<string> everything that isn't an ingredient line */
    private array $prose = [];
    private string $title = '';

    private function __construct()
    {
    }

    /** @return list<array{name: string, amount: ?string}> amounts exactly as written */
    public static function from(string $recipeName, string $text): array
    {
        $draft = new self();
        $draft->readLines($recipeName, self::withoutIntroduction($recipeName, mb_scrub($text, 'UTF-8')));
        foreach ($draft->prose as $prose) {
            // "Mince the garlic" and "Seed and dice the tomato" aren't about mince or seeds.
            $prose = preg_replace('~(?:(?<=^|[.!?;:]\s|\d\s)(?:mince|seed)|(?<=finely\s)mince)(?=\s+\p{L})|\bmince(?=\s+finely)~iu', '', $prose);
            $draft->findFoods($prose);
        }
        // "Peanut noodles" may be the only place that says peanut. A chilli isn't always made with chillies.
        $draft->findFoods(preg_replace('~\bchill?i(?:e?s)?\b~iu', '', "$recipeName. $draft->title"));
        return $draft->items;
    }

    /**
     * Leaves out what comes before the ingredients when both they and the steps have a heading, as on recipe websites.
     * It names the writer and suggests extras, such as bacon, that aren't in the recipe.
     */
    private static function withoutIntroduction(string $recipeName, string $text): string
    {
        $isLaidOut = preg_match('~^\h*ingredients\h*:?\h*$~imu', $text, $match, PREG_OFFSET_CAPTURE)
            && preg_match('~^\h*(?:' . self::STEPS_HEADING . ')\h*:?\h*$~imu', $text, offset: $match[0][1]);
        if (!$isLaidOut) {
            return $text;
        }
        $first = preg_split('~\R~u', ltrim($text))[0];
        return (self::isTitle($first, $recipeName) ? "$first\n" : '') . substr($text, $match[0][1]);
    }

    private function readLines(string $recipeName, string $text): void
    {
        $section = '';
        $isFirst = true;
        foreach (preg_split('~\R~u', $text) as $line) {
            $line = str_replace(['’', '‘', '⁄'], ["'", "'", '/'], preg_replace('~https?://\S+~u', '', $line));
            // Drops emoji, invisible characters and formatting marks such as "**".
            $line = Text::tidy(preg_replace('~[*_#]{2,}|[\p{Cf}\x{FE0F}\x{1F000}-\x{1FAFF}]~u', '', $line));
            $bare = preg_replace('~^(?:(?:[*•●○▪◦■‣·✓☐☑□+–—-]|\[[ x]?\])\s*(?=\D|\d))+~iu', '', $line);
            $isBullet = $bare !== $line;
            $line = $bare;
            $bare = preg_replace('~^(?:step\s*\d+\s*[:.)]?|\(?\d{1,2}[.)](?=\s))\s*~iu', '', $line);
            $isNumbered = $bare !== $line;
            $line = $bare;
            if (!preg_match('~[\p{L}\p{N}]~u', $line)) {
                continue;
            }
            $isTitle = $isFirst && !$isBullet && !$isNumbered && self::isTitle($line, $recipeName);
            $isFirst = false;
            if ($isTitle) {
                $this->title = $line;
                continue;
            }

            foreach (['list' => self::LIST_HEADING, 'steps' => self::STEPS_HEADING, 'notes' => self::NOTES_HEADING] as $name => $heading) {
                if (preg_match("~^(?:the )?(?:$heading)\s*(?:\([^)]*\)\s*)?(?:$|[:–—-]\s*(?<rest>.*)$)~iu", $line, $match)) {
                    $line = $match['rest'] ?? '';
                    // "Prep: 10 minutes" doesn't start the steps.
                    $section = preg_match('~^\d+\s*(?:m|h)~i', $line) ? $section : $name;
                    break;
                }
            }
            if ($line === '') {
                continue;
            }
            // "FOR THE TOPPING (OPTIONAL)"
            $isPartHeading = !$isBullet && !$isNumbered && preg_match('~^for (?:the )?[^\d,.:]{3,60}$~iu', $line);
            if ($isPartHeading || preg_match('~:$~', $line) || preg_match('~^' . self::PART_HEADING . '$~iu', $line)) {
                $this->prose[] = $line;
                // Another list may start here, even after some steps.
                $section = $section === 'list' ? 'list' : '';
                continue;
            }
            // "For the topping: feta, mint"
            if (preg_match('~^(?<part>(?:for|to)\s[^:,]{1,40}|' . self::PART_HEADING . '):\s+(?<rest>.+)$~iu', $line, $match)) {
                $this->prose[] = $match['part'];
                $line = $match['rest'];
            }

            if ($this->isIngredientLine($line, $section, $isBullet, $isNumbered)) {
                $this->readIngredients($line);
                // In case a food ended up in an amount or a dropped remark.
                $this->findFoods($line, onlyKnown: true);
                continue;
            }
            $this->prose[] = $line;
            if ($section !== 'notes' && preg_match('~^' . self::VERB . '~iu', $line)) {
                $section = 'steps';
            }
        }
    }

    private static function isTitle(string $line, string $recipeName): bool
    {
        $words = static function (string $text): array {
            preg_match_all('~[\p{L}\p{N}]+~u', mb_strtolower($text), $match);
            return $match[0];
        };
        $line = $words($line);
        $name = $words($recipeName);
        return ($name && !array_diff($name, $line)) || (count($line) > 1 && !array_diff($line, $name));
    }

    private function isIngredientLine(string $line, string $section, bool $isBullet, bool $isNumbered): bool
    {
        if ($section === 'notes' || preg_match('~^(?:' . self::VERB . '|' . self::REMARK . ')~iu', $line)) {
            return false;
        }
        $plain = preg_replace(['~\([^)]*\)~u', '~\b' . self::UNIT . '~iu'], ['', ' x '], $line);
        $words = preg_match_all('~[\p{L}\p{N}/.\']+~u', $plain);
        $amount = self::startingAmount($line);
        if ($amount !== null) {
            $isTimeOrHeat = preg_match('~^(?:min|hour|hr|sec|day|week|month|degree|°|people|person|serving|portion|time)~iu', $amount['rest']);
            return !$isTimeOrHeat && $words <= ($section === 'list' ? 25 : 15) && !($isNumbered && $words > 8);
        }
        if (preg_match('~[.!?]\s+\S|[!?]$~u', $plain) && !($section === 'list' && $words <= 6)) {
            return false;
        }
        if ($section === 'list') {
            // Nothing in a long line may be recognised as food, so it's kept whole then.
            return $words <= 12 || !FoodWords::areIn($line);
        }
        if ($section === 'steps') {
            return !$isNumbered && $words <= 4 && !str_ends_with($line, '.') && ($isBullet || !FoodWords::areIn($line));
        }
        return $words <= ($isBullet ? 12 : 8) && !str_ends_with($line, '.');
    }

    /** Reads a line such as "2 tins of beans, drained" or "salt, pepper and cumin". */
    private function readIngredients(string $line): void
    {
        $line = rtrim($line, " .;,!");
        $parts = preg_split('~(?:(?<!\d),|,(?!\d)|;|\s\+\s|\s[-–—]+\s|:\s)(?![^()]*\))\s*~u', $line, -1, PREG_SPLIT_NO_EMPTY);
        $names = array_filter($parts, static fn (string $part) => !self::isAmount($part) && !self::isPreparation($part));
        $isList = str_contains($line, ' + ')
            || (count($names) > 2 && !array_filter($names, static fn (string $part) => preg_match_all('~\S+~', $part) > 3));

        /** @var list<array{name: string, amount: ?string}> $found */
        $found = [];
        foreach ($parts as $part) {
            $last = count($found) - 1;
            if ($last >= 0) {
                if (self::isAmount($part)) {
                    $found[$last]['amount'] = $found[$last]['amount'] === null ? $part : $found[$last]['amount'] . ", $part";
                    continue;
                }
                if (self::isPreparation($part)) {
                    continue;
                }
                $part = preg_replace('~^(?:and|or|plus|also|with)\s+~iu', '', $part);
                if (!$isList && !FoodWords::areIn($part) && self::startingAmount($part) === null) {
                    $found[$last]['name'] .= ", $part";
                    continue;
                }
            }
            array_push($found, ...self::readPart($part));
        }

        // An amount on a line of its own, such as from a table, belongs to the ingredient above it.
        if (count($found) === 1 && $found[0]['name'] === '') {
            $last = array_key_last($this->items);
            if ($last !== null && $this->items[$last]['amount'] === null) {
                $this->items[$last]['amount'] = $found[0]['amount'];
                return;
            }
        }
        foreach ($found as $item) {
            if ($item['name'] === '') {
                $item = ['name' => (string) $item['amount'], 'amount' => null];
            }
            $this->add($item['name'], $item['amount'], $line);
        }
    }

    /** @return non-empty-list<array{name: string, amount: ?string}> */
    private static function readPart(string $part): array
    {
        $start = self::startingAmount($part);
        $amount = $start['amount'] ?? null;
        $rest = $start['rest'] ?? $part;

        $rest = preg_replace_callback('~\s*\(([^)]*)\)~u', static function (array $match) use (&$amount): string {
            [$whole, $remark] = $match;
            if (self::isAmount($remark)) {
                $amount = $amount === null ? $remark : $amount . $whole;
                return '';
            }
            // A longer remark is dropped, unless it names a food.
            $isShort = preg_match_all('~\S+~', $remark) <= 2;
            return !self::isPreparation($remark) && ($isShort || FoodWords::areIn($remark)) ? $whole : '';
        }, $rest);

        $names = preg_split('~\s+(?:and|&)\s+(?![^()]*\))~iu', $rest);
        if (count($names) < 2 || array_filter($names, static fn (string $name) => !FoodWords::areIn($name))) {
            $names = [$rest];
        }
        $items = [];
        foreach ($names as $i => $name) {
            $itemAmount = $i === 0 ? $amount : null;
            if ($i > 0 && ($start = self::startingAmount($name)) !== null && $start['rest'] !== '') {
                ['amount' => $itemAmount, 'rest' => $name] = $start;
            }
            if ($itemAmount !== null && preg_match('~^(?<name>.*?\p{L})\s+(?<more>or\s+' . self::AMOUNT . '.*)$~iu', $name, $match)) {
                // "2 onions or 1 giant one"
                $name = $match['name'];
                $itemAmount .= " {$match['more']}";
            } elseif (preg_match('~^(?<name>.*?\p{L}.*?)\s+(?<more>' . self::AMOUNT . '|' . self::VAGUE . '.*)$~iu', $name, $match)
                && !preg_match('~^(?:an?|some|or|half)$~iu', $match['more'])
                && !FoodWords::areIn($match['more'])) {
                $name = $match['name'];
                $itemAmount = $itemAmount === null ? $match['more'] : "$itemAmount {$match['more']}";
            }
            $items[] = ['name' => $name, 'amount' => $itemAmount];
        }
        return $items;
    }

    /** @return ?array{amount: string, rest: string} */
    private static function startingAmount(string $text): ?array
    {
        $measure = '(?:' . self::SIZE . '\s+)*' . self::UNIT . '(?=\s+of\b)|(?:pinch|dash|handful|splash|glug|knob|drizzle)\b(?=\s+\p{L})';
        if (!preg_match('~^(?<amount>' . self::AMOUNT . "|$measure)(?<link>" . self::LINK . ')?\s*(?<rest>.*)$~iu', $text, $match)) {
            return null;
        }
        if ($match['rest'] === '' && preg_match('~^(?<amount>\S+)\s+(?<rest>cloves|leaves)$~iu', $text, $spice)) {
            return ['amount' => $spice['amount'], 'rest' => $spice['rest']];
        }
        return ['amount' => trim($match['amount']), 'rest' => $match['rest']];
    }

    private static function isAmount(string $text): bool
    {
        if (preg_match('~^(?:(?:and|or|plus|with)\s+)?' . self::VAGUE . '~iu', $text)) {
            return !FoodWords::areIn($text) || preg_match('~^(?:enough|as|for)\b~iu', $text) === 1;
        }
        $start = self::startingAmount($text);
        return $start !== null
            && preg_match('~^(?:$|(?:ones?|or|if|of them|each|ish|more|at|for|per|depending|to|worth|maybe|total|in|is|was|will|should)\b)~iu', $start['rest']) === 1
            && !FoodWords::areIn($start['rest']);
    }

    private static function isPreparation(string $text): bool
    {
        return preg_match('~^(?:' . self::PREPARATION . ')$~iu', $text) === 1;
    }

    /** Lists the foods named in steps and notes that aren't listed yet. */
    private function findFoods(string $text, bool $onlyKnown = false): void
    {
        $start = '(?<![\p{L}\p{N}/.])';
        $amount = '(?:(?<amount>' . self::AMOUNT . ')' . self::LINK . ')';
        $word = '(?!(?:' . self::NOT_FOOD . '|' . self::VERB . '|' . self::UNIT . ')\b)\p{L}[\p{L}\'-]+';
        $patterns = [
            $start . $amount . '?(?<name>' . FoodWords::pattern() . ')',
            // "2 tbsp gochujang": anything measured is probably food.
            $start . '(?<amount>' . self::APPROXIMATELY . '?(?:' . self::NUMBER . '|' . self::SOME . ')(?:\s*' . self::SIZE . ')*\s*' . self::UNIT . ')'
                . self::LINK . "(?<name>$word(?:\\s+$word){0,2})",
            // "Add the gochujang"
            $start . '(?:add|stir in|mix in|fold in|throw in|toss in|chuck in|whisk in|(?:top|serve|garnish|finish|season|sprinkle) with)\s+'
                . '(?:in\s+|the\s+|your\s+|my\s+)?' . $amount . "?(?<name>$word(?:\\s+$word){0,2})",
        ];
        $found = [];
        foreach ($onlyKnown ? [$patterns[0]] : $patterns as $i => $pattern) {
            preg_match_all("~$pattern~iu", $text, $matches, PREG_SET_ORDER | PREG_OFFSET_CAPTURE | PREG_UNMATCHED_AS_NULL);
            foreach ($matches as $match) {
                if ($i === 0 || !FoodWords::areIn($match['name'][0])) {
                    $found[$match['name'][1]] ??= [$match['name'][0], $match['amount'][0] ?? null];
                }
            }
        }
        ksort($found);
        foreach ($found as [$name, $amount]) {
            foreach ($this->items as $item) {
                if (FoodWords::isSameFood($name, $item['name'])) {
                    continue 2;
                }
            }
            $this->add($name, $amount, $name);
        }
    }

    /** @param string $source kept whole as the name when the amount found in it can't be right */
    private function add(string $name, ?string $amount, string $source): void
    {
        $name = preg_replace('~^(?:of|the)\s+~iu', '', Text::tidy($name));
        $name = preg_replace('~^[\s.,;:!–—-]+|[\s.,;:!–—-]+$~u', '', $name);
        if ($name === '' || mb_strlen($amount ?? '') > self::MAX_AMOUNT) {
            [$name, $amount] = [$source, null];
        }
        $item = ['name' => mb_substr($name, 0, self::MAX_NAME), 'amount' => $amount === null ? null : trim($amount)];
        if (!in_array($item, $this->items, true)) {
            $this->items[] = $item;
        }
    }
}
