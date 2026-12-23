<?php

declare(strict_types=1);

namespace MealPlanner;

/**
 * The maintained list of what an allergy covers, used by Allergies. A missed allergen is much worse than a false
 * alarm, so when unsure whether a food contains something, add it.
 *
 * Words are separated by "|" and are parts of patterns, matched as whole words in lower case without accents or
 * apostrophes, with hyphens as spaces. Plurals in "s", "es" and "ies" are recognised. "Cheese\p{L}*" also matches
 * longer words, such as "cheeseburger".
 */
final class AllergyWords
{
    /**
     * Each group has:
     *
     * - whole: words that mean everything in the group, as an allergy and as an ingredient. An allergy to "nuts"
     *   covers cashews, and an ingredient that only says "nuts" could be cashews.
     * - kinds: separate foods in the group. An allergy to one doesn't cover the others.
     * - mixed: foods that contain, or could contain, something from the group. An allergy to one of these is
     *   only about that food.
     * - also: foods that an allergy to the whole group covers, but that are too different to count as a kind.
     * - within: a larger group that this one belongs to.
     * - free: words that, before "free", mean that a food has nothing from the group. "Lactose free" isn't enough
     *   for milk, nor "gluten free" for wheat.
     * - vegan: whether "vegan" means the same.
     */
    public const GROUPS = [
        'gluten' => [
            'whole' => 'gluten|coeliac|celiac',
            'kinds' => 'barley|rye|triticale',
            'mixed' => 'malt\p{L}*|beer|lager|ale|stout|marmite|vegemite|miso|granola|muesli|porridge|cereal|stock cube',
            'free' => 'gluten',
        ],
        'oats' => ['whole' => 'oat|oat(?:meal|cake|milk|flour|bran)', 'mixed' => 'granola|muesli|flapjack|cereal', 'within' => 'gluten', 'free' => 'oat'],
        'wheat' => [
            'whole' => '(?!buckwheat)\p{L}*wheat\p{L}*|flour|bread|pasta',
            'kinds' => 'spelt|durum|semolina|bulgh?ur|couscous|farro|freekeh|einkorn|emmer|kamut|seitan|farina|graham|wholemeal|granary',
            'mixed' => '(?!sweetbread)\p{L}+bread|breadcrumb|breadstick|breaded|panko|crumb|crouton|loaf|loaves|toast|baguette|ciabatta|focaccia|sourdough'
                . '|bloomer|roll|bun|bap|bagel|muffin|crumpet|brioche|croissant|pitt?a|naan|chapatt?i|roti|paratha|flatbread|tortilla|wrap|burrito|quesadilla'
                . '|enchilada|fajita|taco|sandwich|panini|burger|pizza|calzone|spaghetti|macaroni|mac|penne|fusilli|lasagn[ae]|tagliatelle|linguine|fettuccine'
                . '|orzo|ravioli|tortellini|cannelloni|rigatoni|farfalle|conchiglie|pappardelle|vermicelli|gnocchi|noodle|ramen|udon|soba|somen|mein'
                . '|pastry|pastries|filo|phyllo|pie|tartlet|quiche|strudel|samosa|dumpling|gyoza|wonton|empanada|cracker|crispbread|pretzel|matzoh?|biscuit'
                . '|cookie|cake|brownie|scone|pancake|waffle|crepe|crumble|pudding|doughnut|donut|gingernut|churro|dough|batter|tempura|breading|schnitzel|stuffing|falafel'
                . '|soya? sauce|shoyu|tamari|teriyaki|hoisin|gravy|roux|bechamel|white sauce|cheese sauce|sausage|meatball|nugget|fake meat|mock duck',
            'within' => 'gluten',
            'free' => 'wheat',
        ],
        'milk' => [
            'whole' => 'dairy|milk|lactose|casein|caseinate|whey|cheese\p{L}*|butter|cream|yogh?urt',
            'kinds' => 'buttermilk|buttercream|ghee|creme|fromage|quark|skyr|kefir|lassi|raita|tzatziki|paneer|curd|cheddar|mozz?arella|parmesan|parmigiano'
                . '|reggiano|grana padano|pecorino|romano|feta|halloumi|ricotta|mascarpone|gruyere|gouda|edam|brie|camembert|emmenth?al|gorgonzola|stilton'
                . '|roquefort|manchego|provolone|burrata|bocconcini|havarti|monterey jack|pepper jack|leicester|wensleydale|cotija|queso|cheesy|boursin|philadelphia'
                . '|taleggio|asiago|fontina|raclette|comte|jarlsberg|labneh?|chevre|custard|gelato|milkshake|dulce de leche',
            'mixed' => 'margarine|marge|chocolate|choc|nutella|pizza|lasagn[ae]|macaroni|mac|alfredo|carbonara|pesto|ranch|bechamel|white sauce|gratin'
                . '|dauphinoise|quiche|korma|tikka masala|makhani|naan|mash|mashed potato|creamed spinach|caramel|toffee|fudge|butterscotch|nougat|puff pastry|pastry|pie|croissant'
                . '|brioche|cake|cookie|biscuit|scone|shortbread|muffin|brownie|pancake|waffle|crepe|doughnut|donut|pudding|crumble|tiramisu|panna cotta'
                . '|creamer|latte|cappuccino|quesadilla|enchilada|burrito|calzone|ravioli|tortellini|cannelloni|caesar|moussaka|quorn|batter',
            'free' => 'dairy|milk',
            'vegan' => true,
        ],
        'egg' => [
            'whole' => 'egg(?!plant)\p{L}*|\p{L}+egg|mayo|mayonnaise|albumen|albumin',
            'kinds' => 'yolk|omelett?e|frittata|quiche|meringue|aioli|pavlova',
            'mixed' => 'hollandaise|bearnaise|tartare? sauce|remoulade|caesar|ranch|thousand island|coleslaw|slaw|custard|carbonara|noodle|ramen|tagliatelle'
                . '|pappardelle|fresh pasta|gnocchi|ravioli|tortellini|pancake|waffle|crepe|yorkshire pudding|brioche|challah|cake|muffin|cookie|brownie|doughnut|donut'
                . '|macaron|macaroon|marshmallow|nougat|tiramisu|mousse|batter|tempura|breaded|schnitzel|quorn|sausage|burger|meatball|nugget|falafel|fried rice|pad thai|surimi',
            'free' => 'egg',
            'vegan' => true,
        ],
        'nuts' => [
            'whole' => 'nut|nut(?:meal|meat|milk|butter|loaf)',
            'kinds' => '(?!(?:coco|butter|dough|do|tiger|ginger|waterchest)nut)\p{L}+nut|cashew|almond\p{L}*|pecan|pistachio|macadamia|filbert|cobnut|pine kernel|pinon|pignoli',
            'mixed' => 'marzipan|frangipane|amarett[io]|praline|gianduja|nougat|nutella|chocolate spread|pesto|romesco|dukkah|duqqa|granola|muesli|trail mix|baklava'
                . '|macaron|macaroon|bakewell|satay|korma|pad thai|massaman|kung pao|gado gado|cereal bar|plantmilk|plantcheese|plantcream|plantbutter|plantyogurt',
            'free' => 'nut',
        ],
        'peanut' => [
            'whole' => 'peanut\p{L}*|groundnut|monkeynut|arachis|goober',
            'mixed' => 'satay|pad thai|massaman|kung pao|gado gado|dukkah|granola|trail mix',
            'within' => 'nuts',
            'free' => 'peanut|nut',
        ],
        'soy' => [
            'whole' => 'soy\p{L}*|tofu|edamame',
            'kinds' => 'shoyu|tamari|tempeh|miso|natto|okara|tvp|textured vegetable protein',
            'mixed' => 'teriyaki|hoisin|ponzu|kecap manis|gochujang|doenjang|black bean sauce|oyster sauce|stir fry sauce|worcestershire|vegetable protein'
                . '|lecithin|mince|sausage|burger|meatball|nugget|fake meat|mock duck|plantmilk|plantcheese|plantcream|plantbutter|plantyogurt|margarine|chocolate',
            'free' => 'soya?',
        ],
        'sesame' => [
            'whole' => 'sesame|tahini|tahina',
            'kinds' => 'gomas[ih]i?o|halvah?|benne|gingelly',
            'mixed' => 'hummus|houmous|humous|hommus|baba gh?anoush|baba gan?noujh?|zaatar|zatar|za atar|furikake|dukkah|duqqa|falafel|bagel|burger bun|breadstick|grissini'
                . '|teriyaki|stir fry sauce|gochujang|bibimbap|granola|seeded \p{L}+',
            'within' => 'seeds',
            'free' => 'sesame',
        ],
        'seeds' => [
            'whole' => 'seed',
            'kinds' => '\p{L}+seed|poppy|chia|flax|hemp|mustard|sunflower|pepita',
            'mixed' => 'granola|muesli|seeded|trail mix|bagel|dukkah|duqqa',
            'free' => 'seed',
        ],
        'seafood' => ['whole' => 'seafood', 'free' => 'seafood', 'vegan' => true],
        'fish' => [
            'whole' => 'fish',
            'kinds' => '(?!(?:shell|cray|craw|cuttle)fish)\p{L}+fish|anchov(?:y|ies)|salmon|tuna|cod|haddock|hake|pollock|coley|plaice|sole|halibut|turbot|trout|mackerel|sardine'
                . '|pilchard|herring|kipper|sprat|whitebait|whiting|eel|bass|bream|snapper|grouper|tilapia|mahi mahi|marlin|carp|perch|barramundi|roe|caviar',
            'mixed' => 'worcestershire|worcester sauce|caesar|kimchi|dashi|bonito|katsuobushi|furikake|surimi|crab ?stick|nam pla|nuoc mam|nuoc cham|garum'
                . '|thai curry paste|red curry paste|green curry paste|pad thai|tapenade|puttanesca|taramasalata|tarama|sushi|xo sauce',
            'within' => 'seafood',
            'free' => 'fish',
            'vegan' => true,
        ],
        'shellfish' => [
            'whole' => 'shellfish',
            'mixed' => 'kimchi|xo sauce|belacan|belachan|terasi|trassi|bagoong|surimi|crab ?stick|laksa|paella|bouillabaisse|fish sauce'
                . '|thai curry paste|red curry paste|green curry paste|pad thai|sushi',
            'within' => 'seafood',
            'free' => 'shellfish',
            'vegan' => true,
        ],
        'crustaceans' => [
            'whole' => 'crustacean|shrimp|prawn|crab\p{L}*|lobster|crayfish|crawfish|langoustine|scampi|krill',
            'within' => 'shellfish',
            'free' => 'shellfish',
            'vegan' => true,
        ],
        'molluscs' => [
            'whole' => 'mollus[ck]',
            'kinds' => 'mussel|clam|oyster|scallop|cockle|whelk|winkle|squid|calamari|octopus|cuttlefish|abalone|conch|snail|escargot',
            'within' => 'shellfish',
            'free' => 'shellfish',
            'vegan' => true,
        ],
        'celery' => [
            'whole' => 'celery\p{L}*|celeriac',
            'mixed' => 'stock\p{L}*|bouillon|broth|soup|mirepoix|soffritto|gravy|waldorf|vegetable juice',
            'free' => 'celery',
        ],
        'mustard' => [
            'whole' => 'mustard\p{L}*',
            'mixed' => 'mayo|mayonnaise|vinaigrette|dressing|piccalilli|curry powder|coleslaw|slaw|remoulade|hollandaise|cheese sauce|bbq sauce|barbecue sauce',
            'free' => 'mustard',
        ],
        'sulphites' => [
            'whole' => 'sul(?:ph|f)ites?|sul(?:ph|f)ur dioxide|metabisul(?:ph|f)ite',
            'mixed' => 'wine|cider|dried (?:fruit|apricot|apple|mango|cranberry)|raisin|sultana|currant|vinegar|balsamic|molasses|instant mash|sauerkraut|maraschino|lemon juice|lime juice',
            'free' => 'sul(?:ph|f)ite',
        ],
        'alcohol' => [
            'whole' => 'alcohol',
            'kinds' => 'wine|beer|lager|ale|stout|cider|sherry|brandy|rum|vodka|whisky|whiskey|bourbon|gin|port|marsala|mirin|sake|liqueur|amaretto|kirsch',
            'mixed' => 'vanilla extract|tiramisu|trifle',
            'free' => 'alcohol',
        ],
        'corn' => [
            'whole' => 'corn|maize|sweetcorn',
            'kinds' => 'corn(?!ichon|ish)\p{L}+|popcorn|polenta|grits|hominy|masa|nacho',
            'mixed' => 'tortilla|taco|tostada|dextrose|maltodextrin|glucose syrup|custard powder|baking powder|cereal|mixed vegetable',
            'free' => 'corn',
        ],
        'legumes' => [
            'whole' => 'legume|pulse|bean',
            'kinds' => '\p{L}+bean|beansprout|lentil|dh?aa?l|chickpea|garbanzo|pea|petit pois|mangetout|besan|gram|lupin|lupine|lupini',
            'also' => 'soy\p{L}*|tofu|tempeh|edamame|miso|peanut|groundnut|hummus|houmous|humous|hommus|falafel|minestrone|mince|burger|sausage',
            'free' => 'legume|bean',
        ],
        'citrus' => [
            'whole' => 'citrus',
            'kinds' => 'lemon|lime|orange|grapefruit|tangerine|clementine|satsuma|mandarin|yuzu|pomelo|kumquat|bergamot',
            'mixed' => 'marmalade|ponzu|mixed peel|candied peel|guacamole',
            'within' => 'fruit',
        ],
        'berries' => [
            'whole' => 'berry',
            'kinds' => '\p{L}+berry',
            'within' => 'fruit',
        ],
        'fruit' => [
            'whole' => 'fruit',
            'kinds' => '\p{L}+fruit|apple|applesauce|pear|peach|nectarine|plum|prune|apricot|cherry|mango(?:e?s)?|pineapple|banana|kiwi|\p{L}*melon|grape|fig|date|papaya'
                . '|guava|lychee|pomegranate|persimmon|raisin|sultana|currant|coconut',
            'mixed' => 'smoothie|jam|chutney|mincemeat',
        ],
        'mushrooms' => ['whole' => 'mushroom|fungus|fungi|shiitake|portobello|portabella|porcini|cremini|enoki|chanterelle|truffle', 'mixed' => 'quorn|mycoprotein|duxelles'],
        'rice' => ['whole' => 'rice', 'mixed' => 'risotto|paella|pilaf|pilau|biryani|sushi|arborio|basmati|congee|mirin|sake'],
        'peppers' => [
            'whole' => 'pepper|capsicum',
            'kinds' => 'peppercorn|paprika|pimento|pimiento|pepperoncini',
            'mixed' => 'harissa|sriracha|tabasco|hot sauce|curry\p{L}*|salsa|fajita|ratatouille|ajvar|romesco|mixed vegetable',
        ],
        'chillies' => [
            'whole' => 'chill?i|chile|jalapeno|cayenne|habanero|chipotle|serrano',
            'mixed' => 'harissa|sriracha|tabasco|hot sauce|curry\p{L}*|salsa|kimchi|gochujang',
            'within' => 'peppers',
        ],
        'tomatoes' => [
            'whole' => 'tomato(?:e?s)?|passata',
            'mixed' => 'ketchup|marinara|arrabbiata|puttanesca|salsa|pizza|bolognese|baked bean|harissa|minestrone|gazpacho|shakshuka|ratatouille|barbecue sauce|bbq sauce|pasta sauce|tikka masala|curry sauce',
        ],
        'alliums' => [
            'whole' => 'allium',
            'kinds' => 'garlic|onion|shallot|leek|chives?|scallion',
            'mixed' => 'stock\p{L}*|bouillon|broth|soup|gravy|curry paste|aioli|pesto|hummus|houmous|salsa',
        ],
        'nightshades' => [
            'whole' => 'nightshade',
            // "Peppers" but not "pepper", which is usually the black kind and isn't a nightshade.
            'also' => 'tomato(?:e?s)?|passata|ketchup|marinara|arrabbiata|salsa|pizza|(?<!sweet )potato|gnocchi|crisps|fries|hash brown|aubergine|eggplant|brinjal|baba gh?anoush'
                . '|moussaka|ratatouille|peppers|(?:bell|sweet|red|green|yellow|orange|romano) pepper|capsicum|pimento|pimiento|paprika|chill?i|chile|jalapeno|cayenne|habanero'
                . '|chipotle|serrano|harissa|sriracha|tabasco|hot sauce|curry\p{L}*|gochujang|tomatillo|goji',
        ],
        'garlic' => ['whole' => 'garlic', 'mixed' => 'aioli|pesto|hummus|houmous|curry paste|harissa|tzatziki|stock\p{L}*|bouillon'],
        'onions' => ['whole' => 'onion|scallion|shallot', 'mixed' => 'stock\p{L}*|bouillon|broth|soup|gravy|curry paste|salsa'],
        // Two nuts that are close relatives: an allergy to one usually covers the other.
        'cashews' => ['whole' => 'cashew|pistachio'],
        'walnuts' => ['whole' => 'walnut|pecan'],
        'almonds' => ['whole' => 'almond\p{L}*', 'mixed' => 'marzipan|frangipane|amarett[io]'],
        'hazelnuts' => ['whole' => 'hazelnut|filbert|cobnut', 'mixed' => 'nutella|gianduja|praline'],
        // Different names for one food.
        'aubergine' => ['whole' => 'aubergine|eggplant|brinjal', 'mixed' => 'baba gh?anoush|baba gan?noujh?|moussaka|ratatouille'],
        'courgette' => ['whole' => 'courgette|zucchini', 'mixed' => 'ratatouille'],
        'coriander' => ['whole' => 'coriander\p{L}*|cilantro'],
        'rocket' => ['whole' => 'rocket|arugula|rucola'],
        'lentils' => ['whole' => 'lentil|dh?aa?l'],
        'chickpeas' => ['whole' => 'chickpea|garbanzo|besan|gram', 'mixed' => 'hummus|houmous|humous|hommus|falafel'],
        'beetroot' => ['whole' => 'beet|beetroot'],
        'swede' => ['whole' => 'swede|rutabaga'],
        'broad beans' => ['whole' => 'broadbean|favabean'],
        'peas' => ['whole' => 'pea|mangetout|petit pois'],
        'chocolate' => ['whole' => 'chocolate|choc|cocoa|cacao', 'mixed' => 'nutella|brownie'],
        'flax' => ['whole' => 'flax|linseed'],
        'avocado' => ['whole' => 'avocado', 'mixed' => 'guacamole'],
        'honey' => ['whole' => 'honey', 'mixed' => 'baklava|granola|halva'],
    ];

    /**
     * Phrases rewritten before anything is compared, in both allergies and ingredients, so that a word inside them
     * isn't mistaken for another food. "Plantmilk" and the like are only names this list and GROUPS share.
     */
    private const REWRITES = [
        '\p{L}+ sized?' => '',
        '(gluten|dairy|nut|egg|milk|wheat|soya?|lactose)free' => '$1 free',
        '(egg|nut|dairy|milk|wheat|gluten)less' => '$1 free',
        'half (?:and|&) half' => 'cream',
        'tree ?nuts?' => 'nut',
        'chick peas?' => 'chickpea',
        'kiwi ?fruits?' => 'kiwi',
        'butter ?milk' => 'buttermilk',
        'egg plants?' => 'eggplant',
        'coco(?:a )?nuts?|coco nuts?' => 'coconut',
        'butter ?nuts?(?: squash(?:es)?)?' => 'butternut',
        'pea nuts?' => 'peanut',
        'pb' => 'peanut',
        'sea food' => 'seafood',
        'shell fish' => 'shellfish',
        'monkey nuts?' => 'monkeynut',
        '(?:chestnut|oyster|lobster) (?:mushroom|shroom)s?' => 'mushroom',
        '(?:horse|water) chestnuts?' => 'waterchestnut',
        'tiger nuts?' => 'tigernut',
        '(cashew|almond|pecan|pistachio|macadamia) nuts?' => '$1',
        'pine (?:nut|kernel)s?' => 'pinenut',
        'brazil nuts?' => 'brazilnut',
        // Not "coconut cream cheese" or "almond milk chocolate", which may have milk in them.
        '(coconut|oat|almond|soya?|rice|cashew|hazelnut|peanut|nut|hemp|pea|macadamia|pistachio|walnut) milks?(?! choc)' => '$1',
        '(coconut|oat|almond|soya?|cashew|nut) (?:creams?(?! cheese)|yogh?urts?)' => '$1',
        '(coconut|almond|soya?|cashew|nut) cheeses?' => '$1',
        // These don't say what they're made from, which is often soy or nuts.
        '(plant|vegan|dairy free|plant based) milks?(?! choc)' => '$1 plantmilk',
        '(plant|vegan|dairy free|plant based) creams?(?! cheese)' => '$1 plantcream',
        '(plant|vegan|dairy free|plant based) yogh?urts?' => '$1 plantyogurt',
        '(plant|vegan|dairy free|plant based) cheeses?' => '$1 plantcheese',
        '(plant|vegan|dairy free|plant based) butters?' => '$1 plantbutter',
        '(coconut|almond|soya?|cashew|hazelnut|peanut|nut|seed|apple|pistachio|walnut|pecan|macadamia|cocoa|cacao|shea|body) butters?' => '$1',
        'butter ?beans?' => 'butterbean',
        'butter(?:head)? lettuces?' => 'lettuce',
        'rice paper(?: rolls?)?' => 'rice',
        'cream of tartar' => 'tartar',
        'cream crackers?' => 'cracker',
        'bean ?curds?' => 'tofu',
        '(flax|chia|vegan) eggs?' => '$1',
        '(corn|rice|almond|coconut|chickpea|gram|potato|tapioca|cassava|buckwheat|oat|soya?|lentil|quinoa|sorghum|millet|maize|teff|hazelnut|chestnut|banana) flours?' => '$1',
        '(rice|glass|cellophane|bean thread|mung bean|sweet potato|shirataki|konjac|kelp|corn|lentil|chickpea|courgette|zucchini) (?:noodle|pasta|spaghetti|vermicelli)s?' => '$1',
        '(corn) (?:tortilla|taco)s?' => '$1',
        '(rice|corn) ?(?:cake|cracker)s?' => '$1',
        '(soya?) ?beans?(?! sprout)' => '$1',
        '(vanilla|coffee|cocoa|cacao|espresso) (?:bean|pod)s?' => '$1',
        '(black|kidney|pinto|haricot|cannellini|borlotti|green|runner|french|string|broad|fava|navy|mung|aduki|adzuki|lima|white|cranberry|black eyed) beans?(?! sauce)' => '$1bean',
        'black eyed peas?' => 'blackeyedbean',
        '(sesame|poppy|chia|flax|hemp|mustard|sunflower) ?seeds?' => '$1',
        '(pumpkin|melon|cumin|coriander|fennel|caraway|nigella|celery|cardamom|fenugreek|dill|onion|pomegranate) seeds?' => '$1seed',
        '(?:cherry|plum|grape|beef|beefsteak) tomato(?:es)?' => 'tomato',
        'orange (?:bell |sweet )?peppers?' => 'pepper',
        'orange lentils?' => 'lentil',
        'crab ?apples?' => 'apple',
        'lemon ?grass' => 'lemongrass',
        '(passion|dragon|star|jack|bread|grape) fruits?' => '$1fruit',
        '(?:meat|fish) (?:substitute|replacement|alternative)s?' => 'fake meat',
    ];

    /** Longer words that begin or end with another food's name but are something else. */
    private const UNRELATED = 'pineapples?|pearl\p{L}*|plump\p{L}*|sausages?|lemongrass|grapefruits?|rosemary|mangosteens?';

    /** Words in an allergy that don't say which food it is. */
    private const FILLER = 'an?|the|all|any|and|or|of|in|on|to|with|no|not|but|except|some|most|other|every|kinds?|types?|sorts?|raw|fresh|cooked|uncooked'
        . '|dried|frozen|tinned|canned|whole|ground|chopped|red|green|yellow|white|black|brown|dark|products?|based|contact|severe|mild|allerg\p{L}*|intoleran\p{L}*'
        . '|free|sensitiv\p{L}*|especially|including|traces?|contain\p{L}*|anything|everything|stuff|foods?|eg|ie|etc|tree|organic|plain|sweet|baby|wild|hot|spicy'
        . '|smoked|roasted|toasted|cows?|goats?|sheeps?|made|from|has|have|only|very|s|t';
    /** Words that say which food it is only together with another. "Fish sauce" is about the fish. */
    private const VAGUE = 'sauces?|oils?|juices?|powders?|lea(?:f|ves)|roots?|zest|skins?|peels?|pastes?|spices?|herbs?|extracts?|vinegars?|syrups?|starch|salt|sprouts?|sticks?|squash|colou?rings?';

    /** The text as it's compared. */
    public static function plain(string $text): string
    {
        static $patterns;
        $patterns ??= array_map(static fn (string $phrase) => "~\b(?:$phrase)\b~u", array_keys(self::REWRITES));
        $text = preg_replace('~(?<=\d)(?=\p{L})~u', ' ', MeatWords::plain($text));
        return Text::tidy(preg_replace($patterns, array_values(self::REWRITES), $text));
    }

    /** A pattern for any of the words, including their plurals. */
    public static function pattern(string $words): string
    {
        // Split only between words, not inside brackets.
        $words = preg_split('~\|(?![^(]*\))~', $words);
        return '~\b(?:' . implode('|', array_map(static fn (string $word) => str_ends_with($word, 'y')
            ? substr($word, 0, -1) . '(?:y|ys|ies)'
            : "(?:$word)(?:s|es)?", $words)) . ')\b~u';
    }

    /**
     * The words of an allergy that say which food it is.
     *
     * @return array{words: list<string>, needsAll: bool} needsAll means that one of the words alone says too little
     */
    public static function foodsIn(string $plainAllergy): array
    {
        preg_match_all('~[\p{L}\p{N}]+~u', $plainAllergy, $match);
        $words = array_values(array_unique($match[0]));
        $foods = array_values(preg_grep('~^(?:' . self::FILLER . ')$~u', $words, PREG_GREP_INVERT)) ?: $words;
        $clear = array_values(preg_grep('~^(?:' . self::VAGUE . ')$~u', $foods, PREG_GREP_INVERT));
        return ['words' => $clear ?: $foods, 'needsAll' => !$clear];
    }

    /** A pattern for one word that a person typed, in singular or plural, also inside longer words. */
    public static function wordPattern(string $word): string
    {
        $singulars = [$word];
        foreach (['ies' => ['y', 'ie'], 'ves' => ['f', 'fe', 've'], 'es' => ['', 'e'], 's' => ['']] as $ending => $replacements) {
            if (mb_strlen($word) > strlen($ending) + 2 && str_ends_with($word, $ending) && !str_ends_with($word, 'ss')) {
                foreach ($replacements as $replacement) {
                    $singulars[] = substr($word, 0, -strlen($ending)) . $replacement;
                }
            }
        }
        $forms = [];
        foreach (array_unique($singulars) as $singular) {
            $forms[] = "$singular(?:s|es)?";
            if (str_ends_with($singular, 'y')) {
                $forms[] = substr($singular, 0, -1) . 'ies';
            }
            if (preg_match('~fe?$~', $singular)) {
                $forms[] = preg_replace('~fe?$~', 'ves', $singular);
            }
        }
        $exact = '\b(?:' . implode('|', $forms) . ')\b';
        // Not the plural itself: "oats" would be found in "goats".
        $long = array_filter(count($singulars) > 1 ? array_slice($singulars, 1) : $singulars, static fn (string $singular) => mb_strlen($singular) >= 4);
        if (!$long) {
            return "~$exact~u";
        }
        $long = implode('|', $long);
        return "~$exact|\b(?!(?:" . self::UNRELATED . ")\b)(?:(?:$long)\p{L}+|\p{L}+(?:$long)(?:s|es)?)\b~u";
    }
}
