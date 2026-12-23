<?php

declare(strict_types=1);

namespace MealPlanner;

enum RecipeType: string
{
    case Main = 'main';
    case Side = 'side';
    case Breakfast = 'breakfast';
    case Snack = 'snack';

    // The first list with a word in the name wins. "Peanut sauce noodles" is a main, "apple sauce" a side.
    private const NAMES = [
        'breakfast' => 'breakfast|brunch|pancakes?|waffles?|porridge|oatmeal|overnight oats|granola|muesli|french toast|cr[eê]pes?|smoothies?|scrambled?',
        'snack' => 'snacks?|cookies?|biscuits?|brownies?|blondies?|cakes?|cupcakes?|muffins?|flapjacks?|banana bread|energy balls?|bars?|bites'
            . '|dips?|hummus|houmous|guacamole|popcorn|crackers?|ice cream|pudding|crumble|cobbler|apple pie|fudge|treats?|trail mix',
        'main' => 'soups?|stews?|curry|curries|chill?i|pasta|spaghetti|lasagn[ae]|noodles?|ramen|bakes?|casserole|pies?|risotto|pilaf|paella|burgers?'
            . '|tacos?|burritos?|enchiladas?|quesadillas?|fajitas?|pizzas?|stir[ -]?fry|fried rice|bowls?|gnocchi|ravioli|macaroni|dh?aa?l|tagine|wraps?|sandwich(?:es)?',
        'side' => 'sides?|salads?|slaw|coleslaw|sauce|dressing|gravy|chutney|relish|pickles?|pickled|salsa|pesto|marinade|mash|mashed'
            . '|fries|wedges|chips|roast(?:ed)? \p{L}+|(?:garlic|flat|corn)? ?bread|naan|rolls|rice|greens|steamed',
    ];

    private const REMARKS = [
        'side' => '(?:as an?|nice|good|great) side(?: dish)?\b|side dish',
        'breakfast' => 'for breakfast|breakfast dish',
        'snack' => 'as a snack|for snacks|snack time',
    ];

    public function label(): string
    {
        return ucfirst($this->value);
    }

    /** A guess for a person to check. Anything unclear is a main. */
    public static function guess(string $name, string $text): self
    {
        foreach ([[self::NAMES, $name], [self::REMARKS, $text]] as [$lists, $subject]) {
            foreach ($lists as $type => $words) {
                if (preg_match("~\\b(?:$words)\\b~iu", $subject)) {
                    return self::from($type);
                }
            }
        }
        return self::Main;
    }
}
