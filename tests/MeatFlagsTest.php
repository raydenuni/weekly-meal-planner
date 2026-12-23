<?php

declare(strict_types=1);

namespace MealPlanner\Tests;

final class MeatFlagsTest extends AppTestCase
{
    use ReviewsRecipes;

    public function testMeatFishAndLessObviousIngredientsAreFlagged(): void
    {
        $names = [
            'chicken', 'Chicken thighs', 'low-sodium chicken broth', 'beef mince', 'minced lamb', 'pork belly', 'smoked bacon', 'streaky rashers',
            'ham', 'chorizo', 'pepperoni', 'sausages', 'sausagemeat', 'meatballs', 'turkey', 'duck legs', 'venison', 'gammon', 'prosciutto', 'pâté',
            'Jalapeño sausage', 'JAMÓN', "'nduja", 'chickenstock', 'beefburgers', 'cheeseburger', 'hot dogs', 'ox liver', 'lamb kidneys',
            'salmon fillets', 'tinned tuna', 'cod', 'anchovies', 'anchovy paste', 'sardines', 'swordfish', 'fishcakes', 'sea bass', 'king prawns',
            'shrimp paste', 'crabmeat', 'mussels', 'clam juice', 'oysters', 'squid', 'calamari', 'scallops', 'lobster tails', 'crayfish', 'seafood mix',
            'gelatine', 'powdered gelatin', 'mini marshmallows', 'lard', 'suet', 'beef dripping', 'fish sauce', 'nam pla', 'oyster sauce',
            'Worcestershire sauce', 'Worcester sauce', 'stock', 'hot stock', 'stock cubes', 'bouillon powder', 'broth', 'bone broth', 'rennet', 'gravy granules', 'grated Parmesan', 'Parmigiano-Reggiano', 'Pecorino Romano', 'Gruyère', 'manchego',
            'dashi', 'bonito flakes', 'Caesar dressing', 'chicken or vegetable stock', 'vegetable or chicken stock', 'veggie sausages or pork sausages',
            'chicken and vegetable soup', 'vegetable beef soup', 'mushroom and beef burger', 'non-vegan sausages', 'stock (not vegetarian)',
            'soy sauce chicken', 'chicken style pieces', 'beef tomato soup', 'ground beef tomatoes', 'oyster and mushroom sauce', 'kidney and steak',
            "goat's meat", 'chicken egg noodles', 'duck, eggs', 'tofu and prawns', "chick\u{AD}en", "chicke\u{301}n", 'chicken-fried seitan',
        ];
        self::assertSame($names, $this->flaggedAmong($names));
    }

    public function testNamesThatOnlyLookLikeMeatAreNotFlagged(): void
    {
        $names = [
            'vegetarian parmesan', 'vegan parmesan', 'cheddar', 'mozzarella', 'Romano peppers', 'vegetable stock', 'veg stock', 'Veg stock cubes', 'low-sodium vegetable broth', 'mushroom stock', 'vegan bouillon', 'stock (vegetable)',
            'vegetarian sausages', 'vegan bacon', 'veggie mince', 'Quorn chicken pieces', 'plant-based chicken', 'meat-free meatballs',
            'sausages (vegan)', 'vegetable suet', 'vegetable gelatine', 'vegan fish sauce', 'fishless fingers', 'meat substitute',
            'oyster mushrooms', 'king oyster mushroom', 'coconut meat', 'beefsteak tomatoes', 'beef tomato', 'kidney beans', 'red kidney beans',
            'chickpeas', 'chick peas', 'chicken of the woods', 'crab apples', 'pigeon peas', 'turtle beans', "goat's cheese", 'goats milk yoghurt',
            "lamb's lettuce", 'buffalo mozzarella', 'duck eggs', 'burger buns', 'cauliflower steaks', 'celery ribs', 'bean burgers', 'soya mince',
            'mushroom burgers', 'graham crackers', 'champagne', 'turkish delight', 'minced garlic', 'codlins', 'soy sauce', 'butternut squash', 'eggs',
        ];
        self::assertSame([], $this->flaggedAmong($names));
    }

    public function testAnAmountThatNamesMeatIsFlaggedToo(): void
    {
        $recipe = $this->load('Soup', 'lentil-soup');
        $page = $this->browser->post("$recipe/review", $this->withRow($this->form($recipe), 'liquid', 'a mug of chicken stock'));

        self::assertSame(422, $page->status);
        self::assertStringContainsString('Still to decide: liquid.', $page->body);
    }

    public function testReviewCannotFinishUntilEveryFlagIsResolvedAndThePageSaysWhichRemain(): void
    {
        $recipe = $this->loadText('Pie', "2 tbsp fish sauce\n1 cup chicken stock\n3 carrots");
        $review = $this->browser->get("$recipe/review")->body;
        self::assertStringContainsString('Flagged as not vegetarian', $review);

        $form = $this->withRow($this->form($recipe), 'gelatine', '1 leaf');
        $form['ingredient_amount'][2] = 'loads';
        $page = $this->browser->post("$recipe/review", $form);
        self::assertSame(422, $page->status);
        self::assertStringContainsString('Still to decide: fish sauce, chicken stock, gelatine.', $page->body);
        self::assertSame([[], ['1 leaf', 'loads']], [$this->lists()[1], [$this->read($page)['ingredient_amount'][3], $this->read($page)['ingredient_amount'][2]]]);

        $form = $this->read($page);
        $form['ingredient_swap'][0] = 'soy sauce';
        $page = $this->browser->post("$recipe/review", $form);
        self::assertStringContainsString('Still to decide: chicken stock, gelatine.', $page->body);
        self::assertSame('soy sauce', $this->read($page)['ingredient_swap'][0]);
        self::assertSame([['Pie'], []], $this->lists());

        $form = $this->read($page);
        $form['ingredient_swap'][1] = ' vegetable   stock ';
        $form = $this->fine($form, 'gelatine');
        self::assertSame($recipe, $this->browser->post("$recipe/review", $form)->redirectsTo());
        self::assertSame([[], ['Pie']], $this->lists());

        self::assertSame(
            ['soy sauce – 2 tbsp (instead of fish sauce)', 'vegetable stock – 1 cup (instead of chicken stock)', 'carrots – loads', 'gelatine – 1 leaf'],
            $this->bought($recipe),
        );
        // The originals are kept beside the swaps.
        self::assertSame(['fish sauce', 'chicken stock', 'carrots', 'gelatine'], array_column($this->ingredients($recipe), 0));
        $saved = $this->form($recipe);
        self::assertSame(['soy sauce', 'vegetable stock', ''], array_slice($saved['ingredient_swap'], 0, 3));
        self::assertSame(['3'], $saved['ingredient_fine']);
        self::assertSame($recipe, $this->browser->post("$recipe/review", $saved)->redirectsTo(), 'Saving again asks nothing new.');
    }

    public function testASwapIsCheckedToo(): void
    {
        $recipe = $this->loadText('Pie', '1 cup chicken stock');
        $form = $this->form($recipe);
        $form['ingredient_swap'][0] = 'beef stock';
        $page = $this->browser->post("$recipe/review", $form);

        self::assertSame(422, $page->status);
        self::assertStringContainsString('Still to decide: chicken stock.', $page->body);
        self::assertStringContainsString('What you’d buy is still flagged', $page->body);
        self::assertSame([], $this->lists()[1]);

        // A swap the word list gets wrong can be marked as fine.
        $form = $this->read($page);
        $form['ingredient_swap'][0] = 'no-chicken stock';
        $page = $this->browser->post("$recipe/review", $form);
        self::assertSame(422, $page->status);
        self::assertSame($recipe, $this->browser->post("$recipe/review", $this->fine($this->read($page), 'chicken stock'))->redirectsTo());
        self::assertSame(['no-chicken stock – 1 cup (instead of chicken stock)'], $this->bought($recipe));
    }

    public function testMarkingAsFineCountsForThatRecipeOnly(): void
    {
        $first = $this->loadText('One', '1 jar mincemeat');
        $second = $this->loadText('Two', '1 jar mincemeat');
        $this->browser->post("$first/review", $this->fine($this->form($first), 'mincemeat'));

        self::assertSame([['Two'], ['One']], $this->lists());
        self::assertSame(422, $this->browser->post("$second/review", $this->form($second))->status);
        self::assertArrayNotHasKey('ingredient_fine', $this->form($second));
    }

    public function testAFineMarkDoesNotCarryOverToANewName(): void
    {
        $recipe = $this->loadText('One', '1 jar mincemeat');
        $this->browser->post("$recipe/review", $this->fine($this->form($recipe), 'mincemeat'));

        $form = $this->form($recipe);
        $form['ingredient_name'][0] = 'beef mincemeat';
        $page = $this->browser->post("$recipe/review", $form);
        self::assertSame(422, $page->status);
        self::assertStringContainsString('Still to decide: beef mincemeat.', $page->body);
        self::assertArrayNotHasKey('ingredient_fine', $this->read($page));
        self::assertSame(['mincemeat'], array_column($this->ingredients($recipe), 0));

        // Capitals and spacing alone don't make it a different ingredient.
        $form = $this->form($recipe);
        $form['ingredient_name'][0] = ' Mincemeat ';
        self::assertSame($recipe, $this->browser->post("$recipe/review", $form)->redirectsTo());
    }

    public function testASwapIsCheckedAgainWhenItsOriginalChanges(): void
    {
        $recipe = $this->loadText('Pie', '1 cup chicken stock');
        $form = $this->form($recipe);
        $form['ingredient_swap'][0] = 'vegetable stock';
        $this->browser->post("$recipe/review", $form);

        $form = $this->form($recipe);
        $form['ingredient_name'][0] = 'white wine';
        $page = $this->browser->post("$recipe/review", $form);
        self::assertSame(422, $page->status);
        self::assertStringContainsString('check that the swap still fits', $page->body);
        self::assertSame(['chicken stock'], array_column($this->ingredients($recipe), 0));

        // Leaving out what the form said it showed doesn't get round it.
        self::assertSame(422, $this->browser->post("$recipe/review", array_diff_key($form, ['ingredient_swap_for' => 1]))->status);

        self::assertSame($recipe, $this->browser->post("$recipe/review", $this->read($page))->redirectsTo(), 'Saving again keeps the swap.');
        self::assertSame(['vegetable stock – 1 cup (instead of white wine)'], $this->bought($recipe));

        $form = $this->form($recipe);
        $form['ingredient_swap'][0] = '';
        $this->browser->post("$recipe/review", $form);
        self::assertSame(['white wine – 1 cup'], $this->bought($recipe));
    }

    public function testAnIngredientAddedOrEditedOnAReviewedRecipeIsChecked(): void
    {
        $recipe = $this->loadText('Pie', "3 carrots\n2 onions");
        $this->browser->post("$recipe/review", $this->form($recipe));

        $added = $this->withRow($this->form($recipe), 'lardons', '');
        $edited = $this->form($recipe);
        $edited['ingredient_name'][1] = 'chicken';
        foreach ([[$added, 'lardons'], [$edited, 'chicken']] as [$form, $name]) {
            $page = $this->browser->post("$recipe/review", $form);
            self::assertSame(422, $page->status);
            self::assertStringContainsString("Still to decide: $name.", $page->body);
        }
        self::assertSame(['carrots', 'onions'], array_column($this->ingredients($recipe), 0));
        self::assertSame([[], ['Pie']], $this->lists());

        $added['ingredient_remove'] = ['2'];
        self::assertSame($recipe, $this->browser->post("$recipe/review", $added)->redirectsTo(), 'A removed row needs no decision.');
        self::assertSame(['carrots – 3', 'onions – 2'], $this->bought($recipe));
    }

    public function testARecipeReviewedBeforeFlagsExistedNeedsReviewAgain(): void
    {
        $recipe = $this->loadText('Pie', "1 cup chicken stock\n3 carrots");
        // As ticket 07 would have saved it: reviewed, corrected, and nothing recorded about the meat.
        $form = $this->form($recipe);
        $form['ingredient_swap'][0] = 'vegetable stock';
        $form['type'] = 'side';
        $form['quick'] = '1';
        $form['ingredient_amount'][1] = 'a few';
        $this->browser->post("$recipe/review", $form);
        self::database()->exec('UPDATE recipe_ingredients SET swap = NULL, fine_for = NULL');

        self::assertSame([['Pie'], []], $this->lists());
        $page = $this->browser->get($recipe)->body;
        self::assertStringContainsString('Needs review', $page);
        self::assertStringContainsString('Still to decide: chicken stock.', $page);
        self::assertStringNotContainsString('Correct these details', $page);
        $form = $this->form($recipe);
        self::assertSame(['side', '1', 'a few'], [$form['type'], $form['quick'], $form['ingredient_amount'][1]]);

        $form['ingredient_swap'][0] = 'vegetable stock';
        self::assertSame($recipe, $this->browser->post("$recipe/review", $form)->redirectsTo());
        self::assertSame([[], ['Pie']], $this->lists());
    }

    public function testFlagsSurviveARefreshOfTheDocument(): void
    {
        $recipe = $this->loadText('Pie', '1 cup chicken stock');
        $form = $this->form($recipe);
        $form['ingredient_swap'][0] = 'vegetable stock';
        $this->browser->post("$recipe/review", $form);

        $this->google->put('Pie', 'Pie', '2 leeks');
        $this->browser->post('/recipes/refresh');

        self::assertSame(['vegetable stock – 1 cup (instead of chicken stock)'], $this->bought($recipe));
    }

    public function testSwapsAreShownAsPlainTextAndKeptWithinLength(): void
    {
        $recipe = $this->loadText('Pie', '1 cup chicken stock');
        $form = $this->form($recipe);
        $form['ingredient_swap'][0] = str_repeat('s', 201);
        self::assertStringContainsString('Use at most 200 characters for each swap.', $this->browser->post("$recipe/review", $form)->body);

        $form['ingredient_swap'][0] = '<u>x</u>"';
        $html = $this->browser->post("$recipe/review", ['type' => ''] + $form)->html;
        $this->browser->post("$recipe/review", $form);
        $html .= $this->browser->get($recipe)->html . $this->browser->get("$recipe/review")->html;
        self::assertStringContainsString('&lt;u&gt;x&lt;/u&gt;&quot;', $html);
        self::assertStringNotContainsString('<u>', $html);
    }

    private function loadText(string $name, string $text): string
    {
        $this->google->put($name, $name, $text);
        $this->browser->post('/recipes/refresh');
        return $this->addressOf($name);
    }

    /**
     * @param list<string> $names typed into an empty recipe, without saving
     * @return list<string> those the page flags
     */
    private function flaggedAmong(array $names): array
    {
        $recipe = $this->loadText('Empty', '');
        $page = $this->browser->post("$recipe/review", [
            'more' => '1',
            'ingredient_name' => $names,
            'ingredient_amount' => array_fill(0, count($names), ''),
        ] + $this->form($recipe));
        $flagged = array_filter($this->read($page)['ingredient_fine_text'], static fn (string $text) => $text !== '');
        return array_values(array_intersect_key($names, $flagged));
    }

    /**
     * @param array<string, mixed> $form
     * @return array<string, mixed> the form with the ingredient of that name ticked as fine
     */
    private function fine(array $form, string $name): array
    {
        $i = array_search($name, $form['ingredient_name'], true);
        self::assertNotFalse($i);
        $form['ingredient_fine'][] = (string) $i;
        return $form;
    }

    /** @return list<string> the lines of the recipe page's ingredient list */
    private function bought(string $recipe): array
    {
        preg_match('~<ul class="ingredients">.*?</ul>~s', $this->browser->get($recipe)->body, $list);
        preg_match_all('~<li>(.*?)</li>~s', $list[0] ?? '', $match);
        return array_map(static function (string $line): string {
            $line = str_replace('<span class="amount">', '– ', $line);
            $line = str_replace('<span class="instead">', '', $line);
            return trim(preg_replace('~\s+~', ' ', strip_tags($line)));
        }, $match[1]);
    }
}
