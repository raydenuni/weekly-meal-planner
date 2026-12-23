<?php

declare(strict_types=1);

namespace MealPlanner;

/**
 * The maintained list of words that mark an ingredient as likely not vegetarian, so that a cook decides about it.
 * A missed meat ingredient is worse than a false alarm, which one tick clears: add words freely, and only add to
 * SAFE what can't be meat. Text is compared in lower case without accents or apostrophes, with hyphens as spaces.
 */
final class MeatWords
{
    /** Parts of patterns, matched as whole words. Plurals in "s", "es" and "ies" are recognised too. */
    private const WORDS = [
        // Meat and poultry
        'meat', 'mince', 'mincemeat', 'poultry', 'fowl', 'hen', 'poussin', 'duck', 'duckling', 'goose', 'quail', 'pheasant', 'partridge', 'grouse',
        'pigeon', 'squab', 'guinea fowl', 'beef', 'veal', 'steak', 'sirloin', 'tenderloin', 'ribeye', 'rib', 'rib eye', 'brisket', 'rump', 'loin',
        'shank', 'oxtail', 'venison', 'bison', 'buffalo', 'boar', 'mutton', 'lamb', 'goat', 'rabbit', 'hare', 'kangaroo', 'ostrich', 'elk', 'frog',
        'snail', 'escargot', 'turtle', 'chop', 'cutlet', 'escalope', 'schnitzel', 'fillet', 'breast', 'thigh', 'drumstick', 'wing', 'giblet',
        'liver', 'kidney', 'sweetbread', 'tripe', 'tongue', 'trotter', 'offal', 'brawn', 'marrowbone', 'bone', 'burger', 'hamburger', 'nugget',
        'goujon', 'kebab', 'doner', 'gyro', 'shawarma', 'kofta', 'keema', 'rissole', 'meatball', 'bolognese', 'foie gras', 'pate', 'rillettes',
        'terrine', 'haggis', 'black pudding', 'white pudding',
        // Pork and cured meats
        'pork', 'ham', 'hamhock', 'hock', 'gammon', 'bacon', 'rasher', 'lardon', 'pancetta', 'prosciutto', 'salami', 'salumi', 'pepperoni',
        'pepperami', 'chorizo', 'sausage', 'chipolata', 'saveloy', 'saucisson', 'salsiccia', 'nduja', 'guanciale', 'speck', 'coppa', 'capicola',
        'capocollo', 'bresaola', 'mortadella', 'pastrami', 'jamon', 'kabanos', 'cabanos', 'kielbasa', 'bratwurst', 'knockwurst', 'liverwurst',
        'wurst', 'frankfurter', 'wiener', 'hot dog', 'hotdog', 'bologna', 'andouille', 'andouillette', 'boudin', 'morcilla', 'sobrasada',
        'lap cheong', 'char siu', 'jerky', 'biltong', 'spam', 'charcuterie', 'cold cuts', 'scratchings', 'crackling', 'carbonara',
        'carnitas', 'barbacoa', 'al pastor', 'chicharron', 'carne asada', 'souvlaki',
        // Fish
        'fish', 'salmon', 'tuna', 'cod', 'codfish', 'haddock', 'hake', 'pollock', 'coley', 'plaice', 'sole', 'halibut', 'turbot', 'brill', 'trout',
        'mackerel', 'sardine', 'pilchard', 'anchovy', 'anchovies', 'herring', 'kipper', 'sprat', 'whitebait', 'whiting', 'eel', 'bass', 'bream',
        'snapper', 'grouper', 'tilapia', 'mahi mahi', 'marlin', 'carp', 'perch', 'pike', 'skate', 'pomfret', 'barramundi', 'roe', 'caviar',
        'taramasalata', 'tarama', 'surimi', 'crabstick', 'crab stick', 'bonito', 'katsuobushi', 'furikake', 'dashi', 'lox', 'unagi', 'tobiko', 'ikura', 'masago',
        // Shellfish
        'seafood', 'sea food', 'shellfish', 'shrimp', 'prawn', 'crab', 'lobster', 'crayfish', 'crawfish', 'langoustine', 'langouste', 'scampi',
        'krill', 'mussel', 'clam', 'oyster', 'scallop', 'cockle', 'whelk', 'winkle', 'squid', 'calamari', 'octopus', 'cuttlefish', 'abalone',
        'conch', 'urchin',
        // Cheeses that are traditionally, and often by law, made with animal rennet. The household asked for these.
        'parmesan', 'parmigiano', 'reggiano', 'grana padano', 'pecorino', 'romano cheese', 'gorgonzola', 'manchego', 'gruyere', 'emmental',
        'emmentaler', 'emmenthal', 'roquefort', 'comte', 'asiago', 'fontina', 'taleggio', 'raclette', 'reblochon', 'vacherin', 'piave',
        // Easy to miss
        'gelatin', 'gelatine', 'jello', 'jelly cube', 'jelly crystals', 'gummy', 'gummies', 'wine gum', 'marshmallow', 'lard', 'suet', 'dripping',
        'tallow', 'schmaltz', 'animal fat', 'stock', 'stockpot', 'stockcube', 'broth', 'bouillon', 'consomme', 'gravy', 'aspic', 'demi glace',
        'demiglace', 'rennet', 'isinglass', 'cochineal', 'carmine', 'worcestershire', 'worcester sauce', 'caesar dressing', 'caesar sauce',
        'xo sauce', 'nam pla', 'nuoc mam', 'nuoc cham', 'patis', 'garum', 'colatura', 'belacan', 'belachan', 'terasi', 'trassi', 'bagoong',
        'kimchi', 'thai curry paste', 'red curry paste', 'green curry paste', 'pad thai sauce',
    ];

    /** Also matched at the start of a longer word, such as "chickenstock" or "beefburgers". */
    private const STARTS = 'chicken|beef|pork|bacon|turkey|sausage|meat|fish|shrimp|prawn|anchov|gelatin|marshmallow';
    /** Also matched at the end of a longer word, such as "swordfish", "crabmeat" or "cheeseburger". */
    private const ENDS = 'fish|meat|burger';

    /** Phrases that hold one of the words but can't be meat. */
    private const SAFE = [
        '(?:king )?oyster (?:mushroom|shroom)s?',
        '(?:coconut|nut|walnut) meats?',
        'nutmeats?',
        // Only at the end, so that "ground beef tomato sauce" stays flagged.
        '(?<!ground )(?<!minced )beef(?:steak)? tomato(?:es)?$',
        'kidney beans?',
        'crab apples?',
        'pigeon peas?',
        'turtle beans?',
        'goats? (?:cheese|milk|yogh?urt|butter|curd)s?',
        'lambs? lettuce',
        'buffalo (?:mozzarella|milk|sauce|hot sauce|cauliflower)',
        '(?:duck|goose|quail|hen|chicken)s? eggs?$',
        '(?:chicken|hen) of the woods',
        '(?:meat|fish) (?:substitute|replacement|alternative)s?',
        '(?:meat|fish|chicken|beef|pork)less',
        '(?:ham)?burger (?:bun|roll)s?',
        '(?:cauliflower|celeriac|aubergine|eggplant|cabbage|tofu|seitan|tempeh|porta?bello|mushroom) steaks?',
        '(?:celery ribs?|ribs? of celery)',
        '(?:vegetable|veg|bean|lentil|soya?|tofu|tempeh|seitan|mushroom|halloumi|paneer|chickpea) (?:burger|sausage|mince|meatball|kofta|fillet)s?',
        'soya? chorizo',
        '(?:coconut|tempeh) bacon',
        'kombu dashi',
    ];

    /** Words that say the whole of what follows is vegetarian. */
    private const VEGETARIAN = 'vegan|vegetarian|veggie|plant based|meat free|meatfree|meatless|quorn';
    /** What a vegetable or mushroom version of is vegetarian. "Vegetable beef soup" still has beef in it. */
    private const FROM_VEGETABLES = '(?:stocks?|stockpots?|stock ?cubes?|broths?|bouillons?)';
    private const FROM_VEGETABLES_ONLY = '(?:suet|gelatine?|gravy|rennet)';

    private const ACCENTS = [
        'à' => 'a', 'á' => 'a', 'â' => 'a', 'ã' => 'a', 'ä' => 'a', 'å' => 'a', 'ā' => 'a', 'æ' => 'ae', 'ç' => 'c', 'è' => 'e', 'é' => 'e',
        'ê' => 'e', 'ë' => 'e', 'ē' => 'e', 'ì' => 'i', 'í' => 'i', 'î' => 'i', 'ï' => 'i', 'ī' => 'i', 'ñ' => 'n', 'ò' => 'o', 'ó' => 'o',
        'ô' => 'o', 'õ' => 'o', 'ö' => 'o', 'ø' => 'o', 'ō' => 'o', 'œ' => 'oe', 'ù' => 'u', 'ú' => 'u', 'û' => 'u', 'ü' => 'u', 'ū' => 'u',
        'ý' => 'y', 'ÿ' => 'y', 'ß' => 'ss',
    ];

    /** @return list<string> the words or parts of the text that suggest meat or fish, as compared */
    public static function in(string $text): array
    {
        static $words;
        $words ??= '~\b(?:' . implode('|', array_map(
            static fn (string $word) => str_ends_with($word, 'y') ? substr($word, 0, -1) . '(?:y|ys|ies)' : "$word(?:s|es)?",
            self::WORDS,
        )) . '|(?:' . self::STARTS . ')\p{L}*|\p{L}+(?:' . self::ENDS . ')(?:s|es)?)\b~u';

        $found = [];
        // Each part of "chicken or vegetable stock" is judged by itself.
        $text = preg_replace('~(?<=\d)(?=\p{L})~u', ' ', self::plain($text));
        // "(not vegan)" doesn't make anything vegetarian, and "sausages (vegan)" are.
        $text = preg_replace('~\b(?:non|not) (?=vegan|vegetarian|veggie)~u', 'non', $text);
        $text = preg_replace('~([^(),;]*?) ?\( ?(vegan|vegetarian|veggie|vegetable|veg) ?\)~u', ' $2 $1', $text);
        foreach (preg_split('~[^\p{L} ]+|\b(?:or|and|with|plus)\b~u', $text) as $part) {
            $part = trim(preg_replace('~ +~', ' ', $part));
            foreach (self::SAFE as $safe) {
                $part = preg_replace("~\b$safe(?!\p{L})~u", '/', $part);
            }
            // "Sausages vegan" first, then whatever follows "vegan".
            $part = preg_replace('~\p{L}+ (?:vegan|vegetarian|veggie)$~u', '', $part);
            $part = preg_replace('~\b(?:' . self::VEGETARIAN . ')\b.*~u', '', $part);
            if (preg_match('~\b(?:vegetable|veg|mushroom)\b~u', $part, $match, PREG_OFFSET_CAPTURE)) {
                $plain = self::FROM_VEGETABLES . ($match[0][0] === 'mushroom' ? '' : '|' . self::FROM_VEGETABLES_ONLY);
                $from = $match[0][1];
                $part = substr($part, 0, $from) . preg_replace("~\b(?:$plain)\b~u", '', substr($part, $from));
            }
            preg_match_all($words, $part, $matches);
            array_push($found, ...$matches[0]);
        }
        return array_values(array_unique($found));
    }

    /** The text as it is compared: two names that give the same result are the same ingredient. */
    public static function plain(string $text): string
    {
        // Invisible characters and separate accent marks would otherwise split a word.
        $text = preg_replace('~[\p{Cf}\p{Mn}]~u', '', mb_strtolower(mb_scrub($text, 'UTF-8')));
        $text = strtr($text, self::ACCENTS);
        $text = preg_replace("~['’‘ʼ`´]~u", '', $text);
        $text = preg_replace('~(?<=\p{L})[\p{Pd}](?=\p{L})~u', ' ', $text);
        return Text::tidy($text);
    }
}
