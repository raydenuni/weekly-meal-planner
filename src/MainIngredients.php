<?php

declare(strict_types=1);

namespace MealPlanner;

/**
 * Works out what a meal is mainly made of, and whether it has a food that someone likes or dislikes. Both use plain
 * rules and are only for suggestions. Allergies are matched by Allergies, which errs on the side of a warning;
 * here a false match would push a meal up or down for nothing.
 */
final class MainIngredients
{
    /**
     * The foods a dinner can be built around. A food that isn't here is ignored: add one when a week has too much of
     * it. "whole" is what the food is called and "kinds" are what else counts as it, so someone who likes pasta likes
     * spaghetti, but not the other way round. Words are parts of patterns, and plurals are recognised.
     */
    private const FOODS = [
        'pasta' => ['whole' => 'pasta', 'kinds' => 'spaghetti|macaroni|mac|penne|fusilli|orzo|lasagn[ae]|tagliatelle|linguine|fettuccine|rigatoni|farfalle|pappardelle|ravioli|tortellini|cannelloni|gnocchi'],
        'noodles' => ['whole' => 'noodle', 'kinds' => 'ramen|udon|soba|vermicelli'],
        'rice' => ['whole' => 'rice(?! noodle| paper)', 'kinds' => 'risotto|paella|basmati|arborio|biryani|pila[fu]|sushi'],
        'grains' => ['whole' => 'grain', 'kinds' => 'couscous|quinoa|bulgh?ur|barley|polenta|millet|buckwheat|farro|freekeh'],
        'potatoes' => ['whole' => '(?<!sweet )potato', 'kinds' => 'chips|fries|hash brown'],
        'sweet potatoes' => ['whole' => 'sweet potato|yam'],
        'pizza' => ['whole' => 'pizza', 'kinds' => 'calzone'],
        'tortillas' => ['whole' => 'tortilla|wrap', 'kinds' => 'taco|burrito|fajita|quesadilla|enchilada'],
        'pastry' => ['whole' => 'pastry', 'kinds' => 'pie|quiche|filo|phyllo|samosa'],
        'beans' => ['whole' => '(?<!green )(?<!runner )(?<!french )bean(?! ?sprout)', 'kinds' => 'edamame'],
        'lentils' => ['whole' => 'lentil', 'kinds' => 'dh?aa?l|split pea'],
        'chickpeas' => ['whole' => 'chick ?pea|garbanzo', 'kinds' => 'falafel|hummus|houmous'],
        'tofu' => ['whole' => 'tofu', 'kinds' => 'tempeh|seitan'],
        'mince' => ['whole' => 'mince', 'kinds' => 'sausage|burger|meatball'],
        'mushrooms' => ['whole' => 'mushroom', 'kinds' => 'portobello|shiitake|porcini'],
        'aubergine' => ['whole' => 'aubergine|eggplant|brinjal'],
        'courgette' => ['whole' => 'courgette|zucchini'],
        'peppers' => ['whole' => 'peppers|(?:bell|sweet|red|green|yellow|orange|romano) pepper|capsicum'],
        'squash' => ['whole' => 'squash|pumpkin|butternut'],
        'cauliflower' => ['whole' => 'cauliflower'],
        'broccoli' => ['whole' => 'broccoli'],
        'spinach' => ['whole' => 'spinach', 'kinds' => 'kale|chard'],
        'cabbage' => ['whole' => 'cabbage', 'kinds' => 'sauerkraut|bok choy|pak choi'],
        'leeks' => ['whole' => 'leek'],
        'beetroot' => ['whole' => 'beetroot|beet'],
        'sweetcorn' => ['whole' => 'sweetcorn|corn on the cob'],
        'jackfruit' => ['whole' => 'jackfruit'],
        'asparagus' => ['whole' => 'asparagus'],
        'halloumi' => ['whole' => 'halloumi', 'kinds' => 'paneer'],
        // So common in small amounts that they only count when the meal is named after them, like "Onion tart".
        'cheese' => ['whole' => 'cheese', 'kinds' => 'cheesy|cheddar|mozzarella|feta|brie|ricotta|parmesan|halloumi|paneer', 'named' => true],
        'eggs' => ['whole' => 'egg(?! noodle)', 'kinds' => 'omelett?e|frittata|shakshuka', 'named' => true],
        'tomatoes' => ['whole' => 'tomato', 'kinds' => 'passata', 'named' => true],
        'bread' => ['whole' => 'bread', 'kinds' => 'toast|sandwich|panini|baguette', 'named' => true],
        'onions' => ['whole' => 'onion|shallot', 'named' => true],
        'carrots' => ['whole' => 'carrot', 'named' => true],
        'peas' => ['whole' => '(?<!chick )(?<!split )pea', 'named' => true],
        // The same food under two names, for likes and dislikes. No dinner is made mainly of these.
        'coriander' => ['whole' => 'coriander|cilantro', 'tasteOnly' => true],
        'rocket' => ['whole' => 'rocket|arugula', 'tasteOnly' => true],
        'chilli' => ['whole' => 'chill?i|chile', 'tasteOnly' => true],
    ];

    /** Something made from a food rather than the food itself: "olive oil" isn't olives, nor "rice vinegar" rice. */
    private const STAPLES = 'oils?|vinegars?|flour|cornflour|starch|stock|bouillon|broth|cubes?|powder|syrup|wine|pastes?|puree|sauces?|seasoning|spices?|seeds?|flakes?|crumbs?|breadcrumbs?';
    /** Of those, the ones that still taste of what they're made from, as someone who dislikes it will tell you. */
    private const TASTES_OF_IT = 'powder|pastes?|puree|sauces?|seeds?|flakes?';

    /** @return list<string> such as ["pasta", "mushrooms"], empty when nothing in the meal is recognised */
    public static function of(Meal $meal): array
    {
        $name = MeatWords::plain($meal->name);
        $texts = [$name];
        foreach ($meal->foods as $food) {
            $text = MeatWords::plain($food['name']);
            if (!preg_match('~\b(?:' . self::STAPLES . ')\b~u', $text)) {
                $texts[] = $text;
            }
        }
        $mains = [];
        foreach (self::FOODS as $food => $words) {
            if ($words['tasteOnly'] ?? false) {
                continue;
            }
            if (preg_grep(self::pattern($words), ($words['named'] ?? false) ? [$name] : $texts)) {
                $mains[] = $food;
            }
        }
        return $mains;
    }

    /** Whether the meal has a food that someone typed as a like or dislike. */
    public static function has(Meal $meal, string $typed): bool
    {
        $typed = MeatWords::plain($typed);
        $words = FoodWords::singular($typed);
        if (!$words) {
            return false;
        }
        $pattern = null;
        foreach (self::FOODS as $food) {
            if (preg_match('~^(?:' . self::plurals($food['whole']) . ')$~u', $typed)) {
                $pattern = self::pattern($food);
            }
        }
        foreach ($meal->foods as $food) {
            $text = MeatWords::plain($food['name']);
            // "Rice vinegar" only matters to someone who typed vinegar.
            if (preg_match('~\b(' . self::STAPLES . ')\b~u', $text, $staple)
                && !preg_match('~^(?:' . self::TASTES_OF_IT . ')$~u', $staple[1])
                && !in_array(FoodWords::singular($staple[1])[0], $words, true)) {
                continue;
            }
            // "Pepper" next to salt is a spice, whatever someone thinks of peppers.
            $isPepper = preg_match('~\b(?:black |white |ground )pepper\b|\bsalt\b.*\bpepper\b|^pepper$~u', $text);
            $matches = match (true) {
                $pattern !== null => (bool) preg_match($pattern, $text),
                $isPepper && $words === ['pepper'] => $typed === 'pepper',
                // This one knows that milk isn't coconut milk.
                count($words) === 1 => FoodWords::isSameFood($typed, $text),
                default => !array_diff($words, FoodWords::singular($text)),
            };
            if ($matches) {
                return true;
            }
        }
        return false;
    }

    /** @param array{whole: string, kinds?: string} $food */
    private static function pattern(array $food): string
    {
        return '~\b(?:' . self::plurals($food['whole'] . (isset($food['kinds']) ? "|{$food['kinds']}" : '')) . ')\b~u';
    }

    private static function plurals(string $words): string
    {
        return "(?:$words)(?:s|es)?";
    }
}
