<?php

declare(strict_types=1);

namespace MealPlanner\Tests;

final class RecipeReviewTest extends AppTestCase
{
    private Browser $browser;
    private FakeGoogle $google;

    protected function setUp(): void
    {
        parent::setUp();
        $this->browser = $this->openAppSignedIn();
        $this->google = new FakeGoogle($this->workDir);
        $this->changeSettings([
            'google' => ['address' => $this->startGoogle()],
            'drive' => ['folder' => FakeGoogle::FOLDER, 'email' => FakeGoogle::EMAIL, 'key' => FakeGoogle::privateKey()],
        ]);
    }

    public function testANewRecipeWaitsForReviewAndAPersonConfirmsIt(): void
    {
        $recipe = $this->load('Lentil soup', 'lentil-soup');
        self::assertSame([['Lentil soup'], []], $this->lists());
        self::assertStringContainsString('Needs review', $this->browser->get($recipe)->body);

        $form = $this->form($recipe);
        $form['type'] = 'side';
        $form['quick'] = '1';
        self::assertSame($recipe, $this->browser->post("$recipe/review", $form)->redirectsTo());

        self::assertSame([[], ['Lentil soup']], $this->lists());
        self::assertStringContainsString('Side · Quick to make', $this->browser->get('/recipes')->body);
        $page = $this->browser->get($recipe)->body;
        self::assertStringNotContainsString('Needs review', $page);
        self::assertStringContainsString('red lentils', $page);
        self::assertStringContainsString('about a mug and a half', $page);
        self::assertSame(['side', '1'], [$this->form($recipe)['type'], $this->form($recipe)['quick'] ?? null]);
    }

    public function testTheReviewShowsTheRecipesTextBesideItsIngredients(): void
    {
        $recipe = $this->load('Lentil soup', 'lentil-soup');

        self::assertStringContainsString('Fry the onions slowly. Slower than that!!', $this->browser->get("$recipe/review")->body);
    }

    public function testTheTypeIsGuessed(): void
    {
        $guesses = [
            'Lentil soup' => 'main', 'Pasta salad' => 'main', 'Shepherdless pie' => 'main', 'Something odd' => 'main',
            'Noodles with peanut sauce' => 'main', 'Mushroom burgers' => 'main',
            'Apple sauce' => 'side', 'Garlic bread' => 'side', 'Green salad' => 'side', 'Roast potatoes' => 'side',
            'Blueberry pancakes' => 'breakfast', 'Breakfast tacos' => 'breakfast', 'Overnight oats' => 'breakfast',
            'Oat cookies' => 'snack', 'HUMMUS' => 'snack', 'Banana bread' => 'snack',
        ];
        foreach (array_keys($guesses) as $i => $name) {
            $this->google->put("doc-$i", $name, 'Good with pancakes.');
        }
        $this->google->put('said', 'Red cabbage', 'Nice as a side dish at Christmas');
        $this->browser->post('/recipes/refresh');

        foreach ($guesses + ['Red cabbage' => 'side'] as $name => $type) {
            self::assertSame($type, $this->form($this->addressOf($name))['type'], $name);
        }
    }

    public function testAPlainListWithNotesAndVagueAmountsIsDrafted(): void
    {
        self::assertSame([
            ['olive oil', 'a glug'],
            ['onions', '2 or 1 giant one'],
            ['carrots', 'a couple'],
            ['red lentils', 'about a mug and a half'],
            ['veg stock', 'enough to cover'],
            ['cumin', 'be generous'],
            ['lemon', ''],
        ], $this->ingredients($this->load('Lentil soup', 'lentil-soup')));
    }

    public function testABulletedListIsDraftedWithWhatTheStepsAdd(): void
    {
        self::assertSame([
            ['pasta', 'most of a bag'],
            ['tomatoes', 'jar'],
            ['mozzarella', ''],
            ['spinach', 'a few handfuls'],
            ['garlic', ''],
            ['Cheese', ''],
        ], $this->ingredients($this->load('Pasta bake', 'pasta-bake')));
    }

    public function testIngredientsMentionedOnlyInStepsAreDrafted(): void
    {
        self::assertSame(
            [['apples', ''], ['Cinnamon', ''], ['sugar', '']],
            $this->ingredients($this->load('Apple sauce', 'apple-sauce')),
        );
        self::assertSame(
            [['oats', '1/2 cup'], ['milk', ''], ['peanut butter', 'a spoon'], ['honey', 'some'], ['gochugaru', '']],
            $this->ingredients($this->load('Overnight oats', 'overnight-oats')),
        );
    }

    public function testAListWithHeadingsIsDrafted(): void
    {
        self::assertSame([
            ['black beans', '2 tins'],
            ['chopped tomatoes', '1 (14 oz) can'],
            ['veg stock', '1½ cups'],
            ['onions', '2 large'],
            ['salt', ''],
            ['pepper', 'to taste'],
            ['smoked paprika', ''],
            ['feta', '150g'],
            ['coriander', 'A big handful'],
            ['cocoa powder', '1 tbsp'],
            ['lime', 'a squeeze'],
        ], $this->ingredients($this->load('Black bean chilli', 'black-bean-chilli')));
    }

    public function testAmountsAfterNamesAndSeveralIngredientsOnALineAreDrafted(): void
    {
        self::assertSame([
            ['Noodles', '200g'],
            ['tahini', '2 tbsp'],
            ['Cucumber', 'x2'],
            ['butter (vegan)', ''],
            ['fish sauce', ''],
            ['soy sauce', ''],
            ['lime', ''],
            ['sesame oil', ''],
            ['sumac', ''],
            ['egg yolks', ''],
        ], $this->ingredients($this->load('Noodle salad', 'noodle-salad')));
    }

    public function testAnotherFoodWithTheSameWordInItDoesNotHideAnIngredient(): void
    {
        $this->google->put('a', 'Curry', <<<'TEXT'
            Ingredients:
            - 1 tin coconut milk
            - peanut butter, 2 spoons
            - egg noodles
            - rice flour
            Steps:
            - Melt the butter, add the eggs and the milk.
            - Dust with flour. Boil the noodles.
            TEXT);
        $this->browser->post('/recipes/refresh');

        self::assertSame(
            ['coconut milk', 'peanut butter', 'egg noodles', 'rice flour', 'butter', 'eggs', 'milk', 'flour'],
            array_column($this->ingredients($this->addressOf('Curry')), 0),
        );
    }

    public function testOtherLayoutsAreDrafted(): void
    {
        $layouts = [
            'One line' => [
                'Ingredients: 2 eggs, 1 cup milk, pinch of salt, flour, vanilla.
                Method: whisk everything, fry.',
                [['eggs', '2'], ['milk', '1 cup'], ['salt', 'pinch'], ['flour', ''], ['vanilla', '']],
            ],
            'From a table' => [
                "Prep: 10 minutes\nIngredient\nAmount\nPlain flour\n200g\nEggs\n3\nMethod\nBeat well. Bake 180C for 25 mins.",
                [['Plain flour', '200g'], ['Eggs', '3']],
            ],
            'Checklist' => [
                "🥕 Ingredients 🥕\n- [ ] 1 x 400ml tin coconut milk\n- [ ] 1-2 tbsp curry paste (check no shrimp!)\n- [ ] galangal\n\n1) Tip in cashews.",
                [['coconut milk', '1 x 400ml tin'], ['curry paste (check no shrimp!)', '1-2 tbsp'], ['galangal', ''], ['cashews', '']],
            ],
            'Only steps' => [
                "Cook one onion for 10 minutes.\nThrow in 3 cloves of garlic and half a tsp of chilli flakes.\nServe with bread, or without.",
                [['onion', 'one'], ['garlic', '3 cloves'], ['chilli flakes', 'half a tsp'], ['bread', '']],
            ],
        ];
        foreach ($layouts as $name => [$text]) {
            $this->google->put(str_replace(' ', '-', $name), $name, $text);
        }
        $this->browser->post('/recipes/refresh');

        foreach ($layouts as $name => [, $expected]) {
            self::assertSame($expected, $this->ingredients($this->addressOf($name)), $name);
        }
    }

    public function testARecipeWithNoRecognisableIngredientsReachesReviewWithAnEmptyList(): void
    {
        $recipe = $this->load('The family secret', 'family-secret');
        $this->google->put('empty', 'Empty one', '');
        $this->browser->post('/recipes/refresh');

        self::assertSame([['Empty one', 'The family secret'], []], $this->lists());
        foreach ([$recipe, $this->addressOf('Empty one')] as $address) {
            $page = $this->browser->get("$address/review");
            self::assertSame(200, $page->status);
            self::assertSame([], $this->ingredients($address));
            self::assertStringContainsString('No ingredients were recognised', $page->body);
        }

        // Without ingredients there would be nothing to check allergies against.
        $page = $this->browser->post("$recipe/review", $this->form($recipe));
        self::assertSame(422, $page->status);
        self::assertStringContainsString('Add at least one ingredient', $page->body);
        self::assertSame([], $this->lists()[1]);

        $this->browser->post("$recipe/review", $this->withRow($this->form($recipe), 'Semolina', 'loads'));
        self::assertSame([['Semolina', 'loads']], $this->ingredients($recipe));
        self::assertSame(['The family secret'], $this->lists()[1]);
    }

    public function testIngredientsAreAddedEditedAndRemovedAndKeepTheirIdentity(): void
    {
        $recipe = $this->load('Pasta bake', 'pasta-bake');
        $before = $this->form($recipe);
        $form = $this->withRow($before, 'Basil', '  a few leaves ');
        $form['ingredient_name'][2] = 'vegetarian  mozzarella';
        $form['ingredient_amount'][2] = 'double';
        $form['ingredient_remove'] = ['0'];
        $form['ingredient_name'][5] = '';
        $this->browser->post("$recipe/review", $form);

        self::assertSame([
            ['tomatoes', 'jar'],
            ['vegetarian mozzarella', 'double'],
            ['spinach', 'a few handfuls'],
            ['garlic', ''],
            ['Basil', '  a few leaves '],
        ], $this->ingredients($recipe));
        $ids = array_values(array_filter($this->form($recipe)['ingredient_id']));
        self::assertSame(array_slice($before['ingredient_id'], 1, 4), array_slice($ids, 0, 4));
        self::assertCount(5, array_unique($ids));
    }

    public function testAReviewedRecipeCanBeCorrectedLater(): void
    {
        $recipe = $this->load('Pasta bake', 'pasta-bake');
        $this->browser->post("$recipe/review", ['quick' => '1'] + $this->form($recipe));

        $form = $this->form($recipe);
        $form['type'] = 'snack';
        unset($form['quick']);
        $form['ingredient_amount'][0] = '1 bag';
        self::assertSame($recipe, $this->browser->post("$recipe/review", $form)->redirectsTo());

        self::assertSame(['pasta', '1 bag'], $this->ingredients($recipe)[0]);
        self::assertSame('snack', $this->form($recipe)['type']);
        self::assertArrayNotHasKey('quick', $this->form($recipe));
        self::assertSame(['Pasta bake'], $this->lists()[1]);
    }

    public function testARefusedFormSavesNothingAndKeepsWhatWasTyped(): void
    {
        $recipe = $this->load('Pasta bake', 'pasta-bake');
        $good = $this->form($recipe);
        $bad = ['type' => 'side', 'quick' => '1', 'ingredient_remove' => ['1']] + $this->withRow($good, '', 'typed amount');
        $refused = [
            [$bad, 'Enter a name for each ingredient that has an amount.'],
            [['type' => 'dessert'] + $good, 'Choose what kind of recipe this is.'],
            [array_diff_key($good, ['type' => 1]), 'Choose what kind of recipe this is.'],
            [$this->withRow($good, str_repeat('n', 201), ''), 'Use at most 200 characters for each ingredient name.'],
            [$this->withRow($good, 'Basil', str_repeat('a', 101)), 'Use at most 100 characters for each amount.'],
        ];
        foreach ($refused as [$form, $problem]) {
            $page = $this->browser->post("$recipe/review", $form);
            self::assertSame(422, $page->status);
            self::assertStringContainsString($problem, $page->body);
        }
        self::assertEquals($good, $this->form($recipe));
        self::assertSame([], $this->lists()[1]);

        $shown = $this->read($this->browser->post("$recipe/review", $bad));
        self::assertSame(['side', '1', ['1']], [$shown['type'], $shown['quick'], $shown['ingredient_remove']]);
        self::assertContains('typed amount', $shown['ingredient_amount']);
        self::assertSame($good['ingredient_id'][1], $shown['ingredient_id'][1]);
    }

    public function testMoreRowsCanBeAskedForWithoutConfirming(): void
    {
        $recipe = $this->load('Pasta bake', 'pasta-bake');
        $form = $this->withRow($this->form($recipe), 'Basil', '');
        $page = $this->browser->post("$recipe/review", $form + ['more' => '1']);

        self::assertSame(200, $page->status);
        self::assertContains('Basil', $this->read($page)['ingredient_name']);
        self::assertGreaterThan(count($form['ingredient_name']), count($this->read($page)['ingredient_name']));
        self::assertSame([['Pasta bake'], []], $this->lists());
        self::assertNotContains('Basil', array_column($this->ingredients($recipe), 0));
    }

    public function testARefreshNeverReviewsARecipeAndUpdatesAnUnreviewedDraft(): void
    {
        $recipe = $this->load('Soup', 'lentil-soup');
        $before = $this->form($recipe);

        // A new name alone leaves the draft as it was.
        $this->google->put('Soup', 'Old soup', file_get_contents(__DIR__ . '/fixtures/recipes/lentil-soup.txt'));
        $this->browser->post('/recipes/refresh');
        self::assertSame($before, $this->form($recipe));

        $this->google->put('Soup', 'Soup', "2 leeks\n1 potato");
        $this->browser->post('/recipes/refresh');
        self::assertSame([['leeks', '2'], ['potato', '1']], $this->ingredients($recipe));
        self::assertSame([['Soup'], []], $this->lists());
    }

    public function testARefreshKeepsAReviewedRecipesDetails(): void
    {
        $recipe = $this->load('Soup', 'lentil-soup');
        $form = $this->form($recipe);
        $form['ingredient_name'][0] = 'Rapeseed oil';
        $this->browser->post("$recipe/review", $form);
        $saved = $this->ingredients($recipe);

        $this->google->put('Soup', 'Soup', "2 leeks\n1 potato");
        $this->browser->post('/recipes/refresh');

        self::assertSame($saved, $this->ingredients($recipe));
        self::assertSame([[], ['Soup']], $this->lists());
    }

    public function testAReviewOfTextThatHasSinceChangedIsNotSavedWithoutAnotherLook(): void
    {
        $recipe = $this->load('Soup', 'lentil-soup');
        $form = $this->withRow($this->form($recipe), 'Typed basil', '');
        $this->google->put('Soup', 'Soup', "2 leeks\npeanuts");
        $this->browser->post('/recipes/refresh');

        $page = $this->browser->post("$recipe/review", $form);
        self::assertSame(409, $page->status);
        self::assertStringContainsString('changed since you opened this page', $page->body);
        self::assertContains('Typed basil', $this->read($page)['ingredient_name']);
        self::assertContains('peanuts', $this->read($page)['ingredient_name'], 'New ingredients are pointed out.');
        self::assertSame([], $this->lists()[1]);

        self::assertSame($recipe, $this->browser->post("$recipe/review", $this->read($page))->redirectsTo());
        self::assertContains('Typed basil', array_column($this->ingredients($recipe), 0));
        self::assertContains('peanuts', array_column($this->ingredients($recipe), 0));
    }

    public function testTwoPeopleCorrectingARecipeDoNotSilentlyUndoEachOther(): void
    {
        $recipe = $this->load('Soup', 'lentil-soup');
        $this->browser->post("$recipe/review", $this->form($recipe));
        $mine = $this->form($recipe);
        $this->browser->post("$recipe/review", $this->withRow($this->form($recipe), 'Celery', ''));

        $page = $this->browser->post("$recipe/review", $mine);
        self::assertSame(409, $page->status);
        self::assertContains('Celery', array_column($this->ingredients($recipe), 0));

        $shown = array_filter($this->read($page)['ingredient_name']);
        self::assertSame([...array_filter($mine['ingredient_name']), 'Celery'], array_values($shown));
    }

    public function testRecipesLoadedBeforeReviewsExistedGetADraftToo(): void
    {
        self::database()->exec("INSERT INTO recipes (drive_id, drive_version, name, text) VALUES ('old', 1, 'Pancakes', '2 eggs\n1 cup flour')");

        self::assertSame([['Pancakes'], []], $this->lists());
        $recipe = $this->addressOf('Pancakes');
        self::assertSame('breakfast', $this->form($recipe)['type']);
        self::assertSame([['eggs', '2'], ['flour', '1 cup']], $this->ingredients($recipe));
    }

    public function testIngredientsAreShownAsPlainText(): void
    {
        $this->google->put('a', '<b>Soup</b>', '2 <i>leeks</i>');
        $this->browser->post('/recipes/refresh');
        $html = $this->browser->get('/recipes/1/review')->html;
        $form = $this->withRow($this->form('/recipes/1'), '<u>x</u>"', '<u>y</u>"');
        $html .= $this->browser->post('/recipes/1/review', ['type' => ''] + $form)->html;
        $this->browser->post('/recipes/1/review', $form);
        $html .= $this->browser->get('/recipes/1')->html . $this->browser->get('/recipes/1/review')->html . $this->browser->get('/recipes')->html;

        self::assertStringContainsString('&lt;u&gt;x&lt;/u&gt;&quot;', $html);
        self::assertStringNotContainsString('<b>Soup', $html);
        self::assertStringNotContainsString('<i>leeks', $html);
        self::assertStringNotContainsString('<u>', $html);
    }

    public function testUnknownRecipesAndVisitorsAreTurnedAway(): void
    {
        self::assertSame(404, $this->browser->get('/recipes/99/review')->status);
        self::assertSame(404, $this->browser->post('/recipes/99/review')->status);
        $visitor = new Browser($this->browser->address);
        self::assertSame('/sign-in', $visitor->get('/recipes/1/review')->redirectsTo());
        self::assertSame('/sign-in', $visitor->post('/recipes/1/review')->redirectsTo());
    }

    /** Loads one of the invented recipes and returns its address. */
    private function load(string $name, string $fixture): string
    {
        $this->google->putRecipe(str_replace(' ', '-', $name), $name, $fixture);
        $this->browser->post('/recipes/refresh');
        return $this->addressOf($name);
    }

    private function addressOf(string $name): string
    {
        $body = $this->browser->get('/recipes')->body;
        self::assertSame(1, preg_match('~href="(/recipes/\d+)">' . preg_quote($name) . '<~', $body, $match), $name);
        return $match[1];
    }

    /** @return array{list<string>, list<string>} names of the recipes that need review, then of the reviewed ones */
    private function lists(): array
    {
        $body = $this->browser->get('/recipes')->body;
        return array_map(static function (string $heading) use ($body): array {
            preg_match("~<h2>$heading \(.*?</ul>~s", $body, $section);
            preg_match_all('~href="/recipes/\d+">([^<]+)<~', $section[0] ?? '', $match);
            return $match[1];
        }, ['Needs review', 'Reviewed']);
    }

    /** @return list<array{string, string}> the name and amount of each ingredient on the recipe's review form */
    private function ingredients(string $recipe): array
    {
        $form = $this->form($recipe);
        return array_values(array_filter(
            array_map(null, $form['ingredient_name'], $form['ingredient_amount']),
            static fn (array $row) => $row[0] !== '',
        ));
    }

    /** @return array<string, mixed> what the recipe's review form would send if nothing were changed */
    private function form(string $recipe): array
    {
        return $this->read($this->browser->get("$recipe/review"));
    }

    /** @return array<string, mixed> */
    private function read(Page $page): array
    {
        $fields = ['ingredient_id' => [], 'ingredient_name' => [], 'ingredient_amount' => [], 'ingredient_remove' => []];
        $dom = new \DOMDocument();
        @$dom->loadHTML('<?xml encoding="utf-8">' . $page->html);
        foreach ($dom->getElementsByTagName('input') as $input) {
            $name = $input->getAttribute('name');
            if (in_array($input->getAttribute('type'), ['radio', 'checkbox'], true) && !$input->hasAttribute('checked')) {
                continue;
            }
            if (str_ends_with($name, '[]')) {
                $fields[substr($name, 0, -2)][] = $input->getAttribute('value');
            } else {
                $fields[$name] = $input->getAttribute('value');
            }
        }
        return $fields;
    }

    /**
     * @param array<string, mixed> $form
     * @return array<string, mixed> the form with the first empty row filled in
     */
    private function withRow(array $form, string $name, string $amount): array
    {
        foreach ($form['ingredient_name'] as $i => $typed) {
            if ($typed === '' && $form['ingredient_amount'][$i] === '') {
                $form['ingredient_name'][$i] = $name;
                $form['ingredient_amount'][$i] = $amount;
                return $form;
            }
        }
        self::fail('The form has no empty row.');
    }
}
