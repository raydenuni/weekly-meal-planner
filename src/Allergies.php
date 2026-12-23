<?php

declare(strict_types=1);

namespace MealPlanner;

/**
 * Finds what the household is allergic to in a list of foods, and says whose allergy it is. What an allergy covers
 * is in AllergyWords. It helps with planning and is no guarantee, so pages still tell people to check labels.
 */
final class Allergies
{
    /** @var ?list<array{person: string, allergy: string, checks: list<array{pattern: string, free: ?string}>}> */
    private ?array $allergies = null;
    /** @var array<string, list<string>> text as it is compared, so that each is only prepared once */
    private array $prepared = [];

    /** The profiles are read once, when they are first needed. */
    public function __construct(private readonly Profiles $profiles)
    {
    }

    /**
     * @param list<array{name: string, amount: ?string}> $foods such as the ingredients of a meal
     * @return list<array{person: string, allergy: string, foods: list<string>}> one for each allergy that matters,
     *     with the names of the foods that contain it or could
     */
    public function in(array $foods): array
    {
        $found = [];
        $this->allergies ??= $this->load();
        foreach ($this->allergies as ['person' => $person, 'allergy' => $allergy, 'checks' => $checks]) {
            $names = [];
            foreach ($foods as ['name' => $name, 'amount' => $amount]) {
                // An amount can hold food too, such as "2 tbsp or peanut butter".
                if ($this->matches($checks, $name) || $this->matches($checks, $amount ?? '')) {
                    $names[$name] = $name;
                }
            }
            if ($names) {
                $found[] = ['person' => $person, 'allergy' => $allergy, 'foods' => array_values($names)];
            }
        }
        return $found;
    }

    /** @return list<array{person: string, allergy: string, checks: list<array{pattern: string, free: ?string}>}> */
    private function load(): array
    {
        $allergies = [];
        foreach ($this->profiles->all() as $profile) {
            foreach ($profile['foods'][FoodKind::Allergy->value] as $allergy) {
                $allergies[] = ['person' => $profile['name'], 'allergy' => $allergy, 'checks' => self::checks($allergy)];
            }
        }
        return $allergies;
    }

    /** @param list<array{pattern: string, free: ?string}> $checks */
    private function matches(array $checks, string $text): bool
    {
        foreach ($checks as ['pattern' => $pattern, 'free' => $free]) {
            foreach ($this->parts($text, $free) as $part) {
                if (preg_match($pattern, $part)) {
                    return true;
                }
            }
        }
        return false;
    }

    /** @return list<array{pattern: string, free: ?string}> what to look for, and the words that would rule it out */
    private static function checks(string $allergy): array
    {
        $plain = AllergyWords::plain($allergy);
        ['words' => $words, 'needsAll' => $needsAll] = AllergyWords::foodsIn($plain);
        if (!$words) {
            // Something like an emoji can't be compared. Matching every food makes sure that someone notices.
            return [['pattern' => '~~', 'free' => null]];
        }
        $groups = AllergyWords::GROUPS;
        $ownFree = count($words) === 1 && preg_match('~^\p{L}+$~u', $words[0])
            ? preg_replace('~(?<=[^s])s$~', '', $words[0])
            : null;
        $checks = [];
        $add = static function (string $words, array $group) use (&$checks, $ownFree): void {
            $free = array_filter([$group['free'] ?? null, $ownFree]);
            $markers = $free ? '(?:' . implode('|', $free) . ')s? free(?! range)' : '';
            if ($group['vegan'] ?? false) {
                $markers .= ($markers === '' ? '' : '|') . 'vegans?|plant based';
            }
            $checks[] = ['pattern' => AllergyWords::pattern($words), 'free' => $markers === '' ? null : $markers];
        };

        $inWhole = [];
        foreach ($groups as $name => $group) {
            $isWhole = (bool) preg_match(AllergyWords::pattern($group['whole']), $plain, $match);
            if ($isWhole) {
                array_push($inWhole, ...array_filter(
                    $words,
                    static fn (string $word) => preg_match(AllergyWords::pattern($group['whole']), $word),
                ));
                // Everything in the group, and in the groups within it.
                for ($inside = [$name]; $inside; $inside = array_keys(array_filter(
                    $groups,
                    static fn (array $other) => in_array($other['within'] ?? null, $inside, true),
                ))) {
                    foreach ($inside as $one) {
                        $add(implode('|', array_intersect_key($groups[$one], ['whole' => 0, 'kinds' => 0, 'mixed' => 0, 'also' => 0])), $group);
                    }
                }
            }
            if ($isWhole || (isset($group['kinds']) && preg_match(AllergyWords::pattern($group['kinds']), $plain))) {
                // Foods that don't say what kind they are: "nuts" could be cashews.
                for ($around = $isWhole ? $group['within'] ?? null : $name; $around !== null; $around = $groups[$around]['within'] ?? null) {
                    $add($groups[$around]['whole'] . '|' . ($groups[$around]['mixed'] ?? $groups[$around]['whole']), $groups[$around]);
                }
            }
        }

        // The words that aren't covered by a whole group.
        $own = array_map(AllergyWords::wordPattern(...), $needsAll ? $words : array_values(array_diff($words, $inWhole)));
        if ($needsAll) {
            $own = ['~' . implode('', array_map(static fn (string $pattern) => '(?=.*(?:' . substr($pattern, 1, -2) . '))', $own)) . '~u'];
        }
        foreach ($own as $pattern) {
            $checks[] = ['pattern' => $pattern, 'free' => $ownFree === null ? null : "{$ownFree}s? free(?! range)"];
        }
        return $checks;
    }

    /** @return list<string> the parts of a text, such as each side of "or", without those that $free rules out */
    private function parts(string $text, ?string $free): array
    {
        return $this->prepared["$free\n$text"] ??= self::split($text, $free);
    }

    /** @return list<string> */
    private static function split(string $text, ?string $free): array
    {
        $text = preg_replace('~\b(?:not|non|isnt|arent|never) (?:\p{L}+ free|vegan|plant based)\b~u', '', AllergyWords::plain($text));
        $pieces = preg_split('~([^\p{L}\p{N} ]+|\b(?:or|and|with|plus)\b)~u', $text, flags: PREG_SPLIT_DELIM_CAPTURE);
        $parts = [];
        for ($i = 0; $i < count($pieces); $i += 2) {
            $part = trim($pieces[$i]);
            if ($free !== null && preg_match("~\b(?:$free)\b~u", $part, $match, PREG_OFFSET_CAPTURE)) {
                [$marker, $at] = $match[0];
                if ($part === $marker && $i > 0 && preg_match('~^ ?[(,]$~', $pieces[$i - 1])) {
                    array_pop($parts); // "flour (gluten free)"
                    $parts[] = '';
                }
                // It's about what follows, as in "gluten free flour", or else about all of "flour gluten free".
                $part = $at + strlen($marker) === strlen($part) ? '' : trim(substr($part, 0, $at));
            }
            $parts[] = $part;
        }
        return $parts;
    }
}
