<?php

declare(strict_types=1);

namespace MealPlanner;

/**
 * Foods the app can spot inside a recipe's steps, where nothing else marks them as ingredients.
 * Plurals are recognised too. Add a food here when drafts keep missing it.
 */
final class FoodWords
{
    /** Parts of patterns, so "yogh?urt" matches both spellings. */
    private const FOODS = [
        // Vegetables and herbs
        'onion', 'shallot', 'scallion', 'spring onion', 'leek', 'garlic', 'ginger', 'carrot', 'celery', 'celeriac', 'potato', 'sweet potato',
        'tomato', 'passata', 'pepper', 'capsicum', 'chill?i flake', 'chill?i powder', 'chill?i', 'chile', 'jalape[nñ]o', 'spinach', 'kale', 'chard', 'cabbage', 'lettuce', 'rocket',
        'arugula', 'cucumber', 'courgette', 'zucchini', 'aubergine', 'eggplant', 'butternut squash', 'squash', 'pumpkin', 'mushroom', 'broccoli',
        'cauliflower', 'brussels sprout', 'sprout', 'asparagus', 'green bean', 'pea', 'sweetcorn', 'corn', 'beetroot', 'beet', 'radish(?:es)?', 'turnip',
        'parsnip', 'swede', 'fennel', 'artichoke', 'avocado', 'olive', 'okra', 'bok choy', 'pak choi', 'seaweed', 'nori', 'jackfruit', 'yam',
        'basil', 'parsley', 'coriander', 'cilantro', 'mint', 'thyme', 'rosemary', 'sage', 'oregano', 'dill', 'chives?', 'tarragon', 'bay leaf', 'bay leaves',
        'lemongrass', 'herb',
        // Fruit
        'apple', 'banana', 'lemon juice', 'lemon zest', 'lemon', 'lime juice', 'lime', 'orange juice', 'orange', 'pear', 'peach(?:es)?', 'plum', 'mango(?:es)?',
        'pineapple', 'berry', 'berries', 'strawberry', 'blueberry', 'raspberry', 'blackberry', 'cranberry', 'cherry', 'grape', 'raisin', 'sultana',
        'currant', 'date', 'fig', 'apricot', 'rhubarb', 'melon', 'kiwi', 'coconut', 'pomegranate',
        // Beans, grains and starches
        'bean', 'black bean', 'kidney bean', 'butter bean', 'chickpea', 'garbanzo', 'lentil', 'split pea', 'edamame', 'tofu', 'tempeh', 'seitan', 'soya', 'soy',
        'rice', 'quinoa', 'couscous', 'bulgh?ur', 'barley', 'oat', 'oatmeal', 'polenta', 'cornmeal', 'semolina', 'millet', 'buckwheat', 'rye', 'spelt', 'wheat',
        'gluten', 'pasta', 'spaghetti', 'macaroni', 'penne', 'fusilli', 'orzo', 'lasagn[ae] sheet', 'gnocchi', 'noodle', 'egg noodle', 'rice noodle',
        'rice paper', 'bread', 'breadcrumb', 'crouton', 'tortilla', 'pitta', 'pita', 'naan', 'baguette', 'cracker', 'granola', 'cereal', 'chips', 'crisps',
        'flour', 'almond flour', 'rice flour', 'cornflour', 'cornstarch', 'corn flour', 'puff pastry', 'pastry', 'yeast', 'baking powder', 'baking soda',
        'bicarbonate of soda', 'bicarb', 'cream of tartar',
        // Dairy, eggs and their stand-ins
        'milk', 'coconut milk', 'oat milk', 'almond milk', 'soya? milk', 'condensed milk', 'buttermilk', 'butter', 'peanut butter', 'almond butter',
        'nut butter', 'ghee', 'margarine', 'marge', 'cream(?!\s+(?:the|together)\b)', 'sour cream', 'double cream', 'heavy cream', 'coconut cream', 'cr[eè]me fra[iî]che', 'custard',
        'yogh?urt', 'kefir', 'cheese', 'cream cheese', 'cottage cheese', 'goats?\'? cheese', 'blue cheese', 'cheddar', 'mozzarella', 'parmesan', 'feta',
        'halloumi', 'paneer', 'ricotta', 'mascarpone', 'gruy[eè]re', 'parmigiano', 'grana padano', 'pecorino', 'gorgonzola', 'manchego', 'emmenth?al', 'roquefort', 'asiago', 'taleggio', 'gouda', 'brie', 'whey', 'egg', 'egg yolk', 'egg white', 'yolk', 'mayonnaise', 'mayo',
        // Nuts and seeds
        'nut', 'peanut', 'almond', 'cashew', 'walnut', 'pecan', 'hazelnut', 'pistachio', 'macadamia', 'brazil nut', 'pine nut', 'chestnut', 'praline',
        'marzipan', 'seed', 'sesame seed', 'sesame oil', 'sesame', 'tahini', 'sunflower seed', 'pumpkin seed', 'poppy seed', 'chia seed', 'chia', 'flaxseed',
        'linseed',
        // Oils, sauces and seasoning
        'oil', 'olive oil', 'vegetable oil', 'sunflower oil', 'rapeseed oil', 'canola oil', 'coconut oil', 'vinegar', 'balsamic vinegar', 'balsamic',
        'rice vinegar', 'soya? sauce', 'tamari', 'fish sauce', 'oyster sauce', 'hoisin sauce', 'hoisin', 'worcestershire sauce', 'worcestershire',
        'hot sauce', 'tabasco', 'sriracha', 'tomato pur[eé]e', 'tomato paste', 'tomato sauce', 'ketchup', 'mustard seed', 'mustard', 'pesto', 'miso', 'harissa',
        'curry paste', 'curry powder', 'marmite', 'nutritional yeast', 'stock cube', 'veg(?:etable)? stock', 'chicken stock', 'beef stock', 'stock', 'bouillon',
        'broth', 'salt', 'peppercorn', 'cumin seed', 'cumin', 'paprika', 'turmeric', 'cinnamon', 'nutmeg', 'cardamom', '(?<!\d\s)(?<!garlic\s)clove', 'cayenne', 'garam masala',
        'saffron', 'sumac', 'za\'?atar', 'allspice', 'star anise', 'caraway', 'fenugreek', 'five spice', 'spice', 'seasoning', 'garlic powder', 'onion powder',
        'capers?', 'gherkin', 'pickle', 'sauerkraut', 'kimchi', 'wine', 'beer', 'sherry', 'brandy', 'rum',
        // Sweet things
        'sugar', 'icing sugar', 'honey', 'maple syrup', 'golden syrup', 'syrup', 'agave', 'molasses', 'treacle', 'jam', 'marmalade', 'chocolate',
        'chocolate chip', 'cocoa powder', 'cocoa', 'cacao', 'vanilla extract', 'vanilla', 'coffee', 'marshmallow', 'sprinkles', 'caramel', 'nutella',
        // Meat and fish, which the household would need to swap
        'meat', 'mince', 'chicken', 'beef', 'pork', 'bacon', 'ham', 'sausage', 'chorizo', 'pepperoni', 'salami', 'prosciutto', 'pancetta', 'lamb', 'turkey',
        'duck', 'fish', 'salmon', 'tuna', 'cod', 'haddock', 'anchovy', 'sardine', 'mackerel', 'prawn', 'shrimp', 'crab', 'lobster', 'mussel', 'clam', 'squid',
        'oyster', 'shellfish', 'gelatine?', 'lard', 'suet', 'meatball', 'gammon', 'veal', 'venison', 'mutton', 'rabbit', 'lardon', 'nduja',
        'guanciale', 'trout', 'scallop', 'calamari', 'octopus', 'dashi', 'bonito', 'rennet', 'gravy',
    ];

    /** Words before a food that belong to its name. */
    private const KINDS = 'red|green|yellow|white|black|brown|orange|dark|fresh|dried|ground|smoked|toasted|frozen|tinned|canned|vegan|vegetarian|veggie|plain'
        . '|self-raising|caster|sea|extra virgin|wholemeal|wholewheat|cherry|baby|greek|cooking|spring|chopped|grated';

    /** A pattern for one food, longest names first, so that "soy sauce" isn't read as "soy". */
    public static function pattern(): string
    {
        static $pattern;
        if ($pattern === null) {
            $foods = self::FOODS;
            usort($foods, static fn (string $a, string $b) => strlen($b) <=> strlen($a));
            $foods = array_map(static fn (string $food) => match (true) {
                str_ends_with($food, 'y') => substr($food, 0, -1) . '(?:y|ies)',
                str_ends_with($food, 'o') => $food . '(?:e?s)?',
                default => $food . 's?',
            }, $foods);
            $pattern = '(?:(?:' . self::KINDS . ')\s+)*(?:' . implode('|', $foods) . ')(?![\p{L}\p{N}])';
        }
        return $pattern;
    }

    public static function areIn(string $text): bool
    {
        return preg_match('~(?<![\p{L}\p{N}])' . self::pattern() . '~iu', $text) === 1;
    }

    /** Whether something already listed is the food mentioned, so that it needn't be listed again. */
    public static function isSameFood(string $mentioned, string $listed): bool
    {
        $words = self::words($mentioned);
        if (count($words) === 1) {
            // "Milk" isn't covered by coconut milk, nor "eggs" by egg noodles. Someone may be allergic to one and not the other.
            $listed = preg_replace(
                [
                    '~\b(coconut|oat|almond|soya?|rice|cashew|hazelnut|peanut|nut|seed|cocoa|shea|apple|corn|chickpea|gram)\s+(?:milk|butter|cream|flour|yogh?urt|cheese)s?\b~iu',
                    '~\b(?:egg|rice|butter)\s+(noodle|bean|vinegar|wine|paper)~iu',
                    '~\bcream\s+(cheese|of tartar)~iu',
                ],
                '$1',
                $listed,
            );
        }
        return array_diff($words, self::words($listed)) === [];
    }

    /** @return list<string> the words that say which food it is, without plurals */
    private static function words(string $name): array
    {
        $words = preg_grep('~\p{L}~u', self::singular($name));
        // "Garlic cloves" and "egg yolks" are the garlic and the eggs.
        $kinds = [...explode('|', self::KINDS), 'yolk', 'white', 'clove', 'juice', 'zest', 'leaf', 'cube'];
        return array_values(array_unique(array_diff($words, $kinds) ?: $words));
    }

    /** @return list<string> every word and number in the name, in lower case and without plurals */
    public static function singular(string $name): array
    {
        preg_match_all('~\p{L}+|\p{N}+~u', mb_strtolower($name), $match);
        return array_map(static fn (string $word) => match (true) {
            in_array($word, ['veg', 'veggie'], true) => 'vegetable',
            in_array($word, ['chili', 'chilies', 'chillies'], true) => 'chilli',
            $word === 'leaves' => 'leaf',
            strlen($word) > 4 && str_ends_with($word, 'ies') => substr($word, 0, -3) . 'y',
            strlen($word) > 4 && str_ends_with($word, 'oes') => substr($word, 0, -2),
            strlen($word) > 3 && str_ends_with($word, 's') && !str_ends_with($word, 'ss') => substr($word, 0, -1),
            default => $word,
        }, $match[0]);
    }
}
