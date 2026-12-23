<?php

declare(strict_types=1);

namespace MealPlanner\Tests;

/** What a refresh does to recipes people have reviewed, when their documents change, leave or come back. */
final class ChangedRecipesTest extends AppTestCase
{
    use ReviewsRecipes;

    public function testANewNameOrVersionWithTheSameTextLeavesTheReviewAlone(): void
    {
        $recipe = $this->reviewed('Soup', "2 leeks\n1 potato");
        $before = $this->form($recipe);

        $this->put('Soup', "2 leeks\n1 potato");
        self::assertSame([[], ['Soup']], $this->lists());

        $this->google->put('Soup', 'Peanut soup', "2 leeks\n1 potato");
        $this->refresh();
        self::assertSame([[], ['Peanut soup']], $this->lists());
        self::assertSame($before, $this->form($recipe));
        self::assertSame([], $this->marks($recipe));
    }

    public function testChangedTextNeedsAnotherReviewWithEveryCorrectionKept(): void
    {
        $recipe = $this->put('Pie', "1 cup chicken stock\n2 leeks\n1 marshmallow\n1 potato\n3 carrots");
        $form = $this->withRow($this->form($recipe), 'Bay leaves', 'two');
        $form['type'] = 'side';
        $form['quick'] = '1';
        $form['ingredient_swap'][0] = 'vegetable stock';
        $form['ingredient_name'][1] = 'spring onions';
        $form['ingredient_amount'][1] = 'a bunch';
        $form['ingredient_fine'] = ['2'];
        $form['ingredient_remove'] = ['3'];
        $this->confirm($recipe, $form);
        $before = $this->form($recipe);

        $this->put('Pie', "1 cup chicken stock\n2 leeks\n1 marshmallow\n1 potato\n3 carrots\nBake it for longer.");

        self::assertSame([['Pie'], []], $this->lists());
        self::assertStringContainsString('Needs review again: the document changed', $this->browser->get('/recipes')->body);
        $page = $this->browser->get($recipe)->body;
        self::assertStringContainsString('Needs review', $page);
        self::assertStringContainsString('changed since', $page);
        self::assertStringContainsString('Bake it for longer.', $page);

        $after = $this->form($recipe);
        self::assertSame(['side', '1'], [$after['type'], $after['quick']]);
        self::assertSame([
            ['chicken stock', '1 cup'], ['spring onions', 'a bunch'], ['marshmallow', '1'], ['carrots', '3'], ['Bay leaves', 'two'],
        ], $this->ingredients($recipe));
        foreach (['ingredient_id', 'ingredient_swap', 'ingredient_fine'] as $field) {
            self::assertSame($before[$field], $after[$field], $field);
        }
        self::assertSame([], $this->marks($recipe));

        $this->confirm($recipe, $after);
        self::assertSame([[], ['Pie']], $this->lists());
        self::assertSame(array_diff_key($before, ['revision' => 0]), array_diff_key($this->form($recipe), ['revision' => 0]));
    }

    public function testNewIngredientsAreOfferedMarkedAndCheckedForMeat(): void
    {
        $recipe = $this->reviewed('Soup', "2 leeks\n1 potato");
        $this->put('Soup', "2 leeks\n1 potato\n1 cup beef stock\n1 onion");

        self::assertSame([['leeks', '2'], ['potato', '1'], ['beef stock', '1 cup'], ['onion', '1']], $this->ingredients($recipe));
        self::assertSame(['beef stock' => 'New in the recipe.', 'onion' => 'New in the recipe.'], $this->marks($recipe));
        self::assertStringContainsString('New in the recipe: beef stock, onion.', strip_tags($this->browser->get("$recipe/review")->body));
        self::assertStringNotContainsString('beef stock', implode($this->bought($recipe)), 'Nothing is confirmed yet.');

        $page = $this->browser->post("$recipe/review", $this->form($recipe));
        self::assertSame(422, $page->status);
        self::assertStringContainsString('Still to decide: beef stock.', $page->body);
        self::assertSame(['beef stock', 'onion'], array_keys($this->marksOn($page)), 'The marks stay when a form is refused.');

        $form = $this->read($page);
        $form['ingredient_swap'][2] = 'vegetable stock';
        $form['ingredient_name'][3] = 'red onion';
        $this->confirm($recipe, $form);
        self::assertSame([[], ['Soup']], $this->lists());
        self::assertContains('vegetable stock – 1 cup (instead of beef stock)', $this->bought($recipe));

        // What was offered is now known by what was drafted, not by its new name.
        $this->put('Soup', "2 leeks\n1 potato\n1 cup beef stock\n1 onion\nStir.");
        self::assertSame([], $this->marks($recipe));
        self::assertContains(['red onion', '1'], $this->ingredients($recipe));
    }

    public function testRemovedDraftsStayRemoved(): void
    {
        $recipe = $this->put('Soup', "2 leeks\n1 potato");
        $this->confirm($recipe, ['ingredient_remove' => ['1']] + $this->form($recipe));

        $this->put('Soup', "2 leeks\n1 potato\n1 onion");
        self::assertSame(['leeks', 'onion'], array_column($this->ingredients($recipe), 0));
        self::assertStringContainsString('You removed these before, and the recipe still has them: potato.', strip_tags($this->browser->get("$recipe/review")->body));

        // Turning down a new ingredient counts too, whether by the tick or by emptying the row.
        $this->confirm($recipe, ['ingredient_remove' => ['1']] + $this->form($recipe));
        $this->put('Soup', "2 leeks\n1 potato\n1 onion\n1 lime");
        $form = $this->form($recipe);
        self::assertSame(['leeks', 'lime'], array_slice($form['ingredient_name'], 0, 2));
        $form['ingredient_name'][1] = $form['ingredient_amount'][1] = '';
        $this->confirm($recipe, $form);
        $this->put('Soup', "2 leeks\n1 potato\n1 onion\n1 lime\nStir.");
        self::assertSame(['leeks'], array_column($this->ingredients($recipe), 0));
    }

    public function testARemovedDraftWithANewAmountIsShownButStillTickedAsRemoved(): void
    {
        $recipe = $this->put('Lunch', "200g noodles\n1 tsp peanuts");
        $this->confirm($recipe, ['ingredient_remove' => ['1']] + $this->form($recipe));

        $this->put('Lunch', "200g noodles\n100g peanuts");
        $form = $this->form($recipe);
        self::assertSame([['noodles', '200g'], ['peanuts', '100g']], $this->ingredients($recipe));
        self::assertSame(['1'], $form['ingredient_remove']);
        self::assertStringContainsString('You removed this before', $this->marks($recipe)['peanuts']);

        $kept = $form;
        $this->confirm($recipe, $form);
        self::assertSame([['noodles', '200g']], $this->ingredients($recipe));

        $this->put('Lunch', "200g noodles\n150g peanuts");
        $form = $this->form($recipe);
        $form['ingredient_remove'] = [];
        $this->confirm($recipe, $form);
        self::assertSame([['noodles', '200g'], ['peanuts', '150g']], $this->ingredients($recipe));
        self::assertSame($kept['ingredient_id'][0], $this->form($recipe)['ingredient_id'][0]);
    }

    public function testAnIngredientGoneFromTheTextIsKeptUntilAPersonDecides(): void
    {
        $recipe = $this->put('Soup', "2 leeks\n1 potato\n3 carrots");
        $form = $this->form($recipe);
        $form['ingredient_name'][1] = 'sweet potato';
        $this->confirm($recipe, $form);

        $this->put('Soup', '2 leeks');
        self::assertSame([['leeks', '2'], ['sweet potato', '1'], ['carrots', '3']], $this->ingredients($recipe));
        self::assertSame(['sweet potato', 'carrots'], array_keys($this->marks($recipe)));
        self::assertStringContainsString('No longer in the recipe: sweet potato, carrots.', strip_tags($this->browser->get("$recipe/review")->body));
        $this->confirm($recipe, ['ingredient_remove' => ['2']] + $this->form($recipe));
        self::assertSame([['leeks', '2'], ['sweet potato', '1']], $this->ingredients($recipe));

        // The kept one isn't asked about again. The removed one is offered again if its line returns.
        $this->put('Soup', "2 leeks\nStir.");
        self::assertSame([], $this->marks($recipe));
        $this->put('Soup', "2 leeks\n1 potato\n3 carrots");
        self::assertSame(['carrots' => 'New in the recipe.'], $this->marks($recipe));
    }

    public function testANewAmountInTheTextIsOfferedWithoutLosingACorrectedOne(): void
    {
        $recipe = $this->put('Soup', "2 leeks\n1 potato\n3 carrots");
        $form = $this->form($recipe);
        $form['ingredient_amount'][1] = 'a sackful';
        $this->confirm($recipe, $form);

        $this->put('Soup', "5 leeks\n4 potatoes\n3 carrots");
        self::assertSame([['leeks', '5'], ['potato', 'a sackful'], ['carrots', '3']], $this->ingredients($recipe));
        self::assertSame([
            'leeks' => 'The amount in the recipe changed from “2” to “5”.',
            'potato' => 'The amount in the recipe changed from “1” to “4”.',
        ], $this->marks($recipe));
        self::assertContains('leeks – 2', $this->bought($recipe), 'Nothing is confirmed yet.');

        $this->confirm($recipe, $this->form($recipe));
        $this->put('Soup', "5 leeks\n4 potatoes\n3 carrots\nStir.");
        self::assertSame([], $this->marks($recipe));
        self::assertSame([['leeks', '5'], ['potato', 'a sackful'], ['carrots', '3']], $this->ingredients($recipe));
    }

    public function testASwapStaysWithItsOwnIngredient(): void
    {
        $recipe = $this->put('Pie', "1 cup chicken stock\n2 leeks");
        $form = $this->form($recipe);
        $form['ingredient_swap'][0] = 'vegetable stock';
        $this->confirm($recipe, $form);

        $this->put('Pie', "1 cup fish sauce\n2 leeks");
        $form = $this->form($recipe);
        self::assertSame(['chicken stock', 'leeks', 'fish sauce'], array_slice($form['ingredient_name'], 0, 3));
        self::assertSame(['vegetable stock', '', ''], array_slice($form['ingredient_swap'], 0, 3));
        self::assertStringContainsString('Still to decide: fish sauce.', $this->browser->post("$recipe/review", $form)->body);
    }

    public function testAnIngredientAPersonAddedIsNotOfferedAgainWhenTheTextGainsIt(): void
    {
        $recipe = $this->put('Soup', '2 leeks');
        $this->confirm($recipe, $this->withRow($this->form($recipe), 'Basil', 'lots'));

        $this->put('Soup', "2 leeks\n5 g basil");
        self::assertSame([['leeks', '2'], ['Basil', 'lots']], $this->ingredients($recipe));
        self::assertSame(['Basil' => 'The recipe now says “5 g”.'], $this->marks($recipe));
    }

    public function testTheSameIngredientTwiceIsMatchedOneByOne(): void
    {
        $recipe = $this->reviewed('Cake', "100g butter\n1 tbsp butter");
        $ids = $this->form($recipe)['ingredient_id'];

        $this->put('Cake', "2 tbsp butter\n100g butter\n3 cups butter");
        self::assertSame([['butter', '100g'], ['butter', '2 tbsp'], ['butter', '3 cups']], $this->ingredients($recipe));
        self::assertSame(array_slice($ids, 0, 2), array_slice($this->form($recipe)['ingredient_id'], 0, 2));
    }

    public function testATextCanChangeAgainBeforeItsReviewOrChangeBack(): void
    {
        $recipe = $this->reviewed('Soup', "2 leeks\n1 potato");
        $this->put('Soup', "2 leeks\n1 potato\n1 onion");
        $this->put('Soup', "2 leeks\n1 potato\n1 lime");
        self::assertSame(['leeks', 'potato', 'lime'], array_column($this->ingredients($recipe), 0));

        $this->put('Soup', "2 leeks\n1 potato");
        self::assertSame([[], ['Soup']], $this->lists(), 'This is the text that was reviewed.');
        self::assertSame(['leeks', 'potato'], array_column($this->ingredients($recipe), 0));
    }

    public function testATextThatChangesWhileItsReviewIsOpenIsNotConfirmedUnseen(): void
    {
        $recipe = $this->reviewed('Soup', '2 leeks');
        $this->put('Soup', "2 leeks\n1 onion\n1 lime");
        $form = $this->form($recipe);
        $form['ingredient_name'][1] = 'red onion';
        $this->put('Soup', "2 leeks\n1 onion\n100g peanuts");

        $page = $this->browser->post("$recipe/review", $form);
        self::assertSame(409, $page->status);
        $shown = $this->read($page);
        self::assertSame(['leeks', 'red onion', 'lime', 'peanuts'], array_values(array_filter($shown['ingredient_name'])));
        $marks = $this->marksOn($page);
        self::assertSame('New in the recipe.', $marks['red onion']);
        self::assertStringContainsString('No longer in the recipe', $marks['lime']);
        self::assertSame('New in the recipe.', $marks['peanuts']);

        $this->confirm($recipe, $shown);
        self::assertSame(['leeks', 'red onion', 'lime', 'peanuts'], array_column($this->ingredients($recipe), 0));
        $this->put('Soup', "2 leeks\n1 onion\n100g peanuts\nStir.");
        self::assertSame([], $this->marks($recipe));
    }

    public function testANewNameThatBringsAnIngredientIsNotConfirmedUnseen(): void
    {
        $recipe = $this->reviewed('Soup', '2 leeks');
        $this->put('Soup', "2 leeks\n1 onion");
        $form = $this->form($recipe);
        $this->google->put('Soup', 'Peanut soup', "2 leeks\n1 onion");
        $this->refresh();

        $page = $this->browser->post("$recipe/review", $form);
        self::assertSame(409, $page->status);
        self::assertSame(['leeks', 'onion', 'Peanut'], array_values(array_filter($this->read($page)['ingredient_name'])));
        $this->confirm($recipe, $this->read($page));
        self::assertSame([[], ['Peanut soup']], $this->lists());
    }

    public function testTwoPeopleReviewingTheSameChangeDoNotDoubleItsIngredients(): void
    {
        $recipe = $this->reviewed('Soup', '2 leeks');
        $this->put('Soup', "2 leeks\n1 onion");
        $mine = $theirs = $this->form($recipe);
        $theirs['ingredient_name'][1] = 'red onion';
        $this->confirm($recipe, $theirs);

        $page = $this->browser->post("$recipe/review", $mine);
        self::assertSame(409, $page->status);
        self::assertSame(['leeks', 'onion'], array_values(array_filter($this->read($page)['ingredient_name'])));
        $this->confirm($recipe, $this->read($page));
        self::assertSame(['leeks', 'onion'], array_column($this->ingredients($recipe), 0));
    }

    public function testAMissingDocumentsRecipeIsMarkedRemovedAndKeepsEverything(): void
    {
        $this->browser->post('/profiles', ['name' => 'Robin']);
        $soup = $this->reviewed('Soup', "2 leeks\n1 potato");
        $this->put('Stew', '3 carrots');
        $this->browser->post("$soup/ratings", ['profile' => '1', 'rating' => 'up']);
        $rated = substr_count($this->browser->get($soup)->html, 'aria-pressed="true"');
        self::assertSame(1, $rated);

        $this->google->remove('Soup');
        $this->refresh();

        self::assertSame([['Stew'], []], $this->lists());
        self::assertSame(['Soup'], $this->removed());
        $page = $this->browser->get($soup);
        self::assertSame(200, $page->status);
        self::assertStringContainsString('Removed from Drive', $page->body);
        self::assertStringContainsString("isn't in the recipe folder any more, so this recipe can't be suggested", $page->body);
        self::assertStringContainsString('1 potato', $page->body);
        self::assertSame(['leeks – 2', 'potato – 1'], $this->bought($soup));
        self::assertSame($rated, substr_count($page->html, 'aria-pressed="true"'));
        self::assertStringNotContainsString("$soup/review", $page->html);
    }

    public function testOnlyACompleteRefreshMarksRecipesRemoved(): void
    {
        foreach (['Soup', 'Stew', 'Curry'] as $name) {
            $this->google->put($name, $name, "2 leeks for $name");
        }
        $this->refresh();
        $this->google->remove('Soup');
        $files = 'Stew';

        $this->google->set('incompleteSearch', true);
        $this->refresh();
        self::assertSame([], $this->removed());
        $this->google->set('incompleteSearch', false);

        $this->google->set('pageSize', 1);
        $this->google->set('laterPagesFail', true);
        $this->refresh();
        self::assertSame([], $this->removed());
        $this->google->set('laterPagesFail', false);

        $this->google->set('down', [500, 'backendError']);
        $this->refresh();
        self::assertSame([], $this->removed());
        $this->google->set('down', null);

        $this->google->put($files, $files, '', ['problem' => [403, 'exportSizeLimitExceeded']]);
        $this->refresh();
        self::assertSame([], $this->removed(), "One document couldn't be read, so the refresh wasn't complete.");

        $this->put($files, '3 carrots');
        self::assertSame(['Soup'], $this->removed());
    }

    public function testAnEmptyFolderRemovesNothingAndSaysSo(): void
    {
        $this->reviewed('Soup', '2 leeks');
        $this->google->remove('Soup');
        $this->setClock('2026-03-04 15:00');
        $page = $this->refresh();

        self::assertStringContainsString("There are no recipes in the Google Drive folder", $page->body);
        self::assertStringContainsString('Last complete refresh: 3 hours ago', $page->body);
        self::assertSame([[], ['Soup']], $this->lists());
        self::assertSame([], $this->removed());
    }

    public function testADocumentThatComesBackKeepsItsRecipe(): void
    {
        $this->put('Stew', '3 carrots');
        $soup = $this->put('Soup', "2 leeks\n1 potato");
        $form = $this->form($soup);
        $form['ingredient_name'][0] = 'spring onions';
        $this->confirm($soup, $form);
        $file = "2 leeks\n1 potato";

        $this->google->remove('Soup');
        $this->refresh();
        $this->google->put('Soup', 'Soup', $file);
        $this->refresh();
        self::assertSame([], $this->removed(), 'The same version is recognised too.');
        self::assertSame([['Stew'], ['Soup']], $this->lists());

        $this->google->remove('Soup');
        $this->refresh();
        $this->google->put('Soup', 'Winter soup', "$file\n1 onion", ['version' => 9]);
        $this->refresh();
        self::assertSame([], $this->removed());
        self::assertSame($soup, $this->addressOf('Winter soup'));
        self::assertSame([['Stew', 'Winter soup'], []], $this->lists());
        self::assertSame(['spring onions', 'potato', 'onion'], array_column($this->ingredients($soup), 0));
    }

    public function testARecipeWhoseDocumentIsRemovedBeforeItsReviewIsNotOfferedForReview(): void
    {
        $this->put('Stew', '3 carrots');
        $soup = $this->put('Soup', '2 leeks');
        $this->google->remove('Soup');
        $this->refresh();

        self::assertSame([['Stew'], []], $this->lists());
        self::assertStringNotContainsString('Review this recipe', $this->browser->get($soup)->body);
    }

    public function testChangedTextIsShownAsPlainText(): void
    {
        $this->put('Stew', '3 carrots');
        $soup = $this->reviewed('Soup', "2 <i>leeks</i>\n1 <i>potato</i>\n1 <i>kale</i>");
        $this->confirm($soup, ['ingredient_remove' => ['2']] + $this->form($soup));
        $this->put('Soup', "<i>7</i> cups milk\n9 <i>potato</i>\n1 <u>onion</u>\n1 <i>kale</i>");
        $html = $this->browser->get("$soup/review")->html . $this->browser->get($soup)->html . $this->browser->get('/recipes')->html;
        $this->google->put('Soup', '<b>Soup</b>', 'x');
        $this->refresh();
        $this->google->remove('Soup');
        $html .= $this->refresh()->html . $this->browser->get($soup)->html;

        self::assertStringContainsString('&lt;u&gt;onion', $html);
        foreach (['<i>', '<u>', '<b>'] as $tag) {
            self::assertStringNotContainsString($tag, $html);
        }
    }

    /** Adds or changes a document, refreshes, and returns the recipe's address. */
    private function put(string $name, string $text): string
    {
        $this->google->put($name, $name, $text);
        $this->refresh();
        return $this->addressOf($name);
    }

    private function reviewed(string $name, string $text): string
    {
        $recipe = $this->put($name, $text);
        $this->confirm($recipe, $this->form($recipe));
        return $recipe;
    }

    /** @param array<string, mixed> $form */
    private function confirm(string $recipe, array $form): void
    {
        $page = $this->browser->post("$recipe/review", $form);
        self::assertSame($recipe, $page->redirectsTo(), $page->body);
    }

    private function refresh(): Page
    {
        $this->browser->post('/recipes/refresh');
        return $this->browser->get('/recipes');
    }

    /** @return list<string> the names listed as removed */
    private function removed(): array
    {
        preg_match('~<h2>Removed from Drive \(.*?</ul>~s', $this->browser->get('/recipes')->body, $section);
        preg_match_all('~href="/recipes/\d+">([^<]+)<~', $section[0] ?? '', $match);
        return $match[1];
    }

    /** @return array<string, string> what the review says about ingredients the change affects, by name */
    private function marks(string $recipe): array
    {
        return $this->marksOn($this->browser->get("$recipe/review"));
    }

    /** @return array<string, string> */
    private function marksOn(Page $page): array
    {
        $dom = new \DOMDocument();
        @$dom->loadHTML('<?xml encoding="utf-8">' . $page->html);
        $xpath = new \DOMXPath($dom);
        $marks = [];
        foreach ($xpath->query('//p[@class="mark"]') as $mark) {
            $name = $xpath->evaluate('string(..//input[@name="ingredient_name[]"]/@value)', $mark);
            $marks[$name] = trim($mark->textContent);
        }
        return $marks;
    }

    /** @return list<string> the details shown on the recipe's page */
    private function bought(string $recipe): array
    {
        preg_match('~<ul class="ingredients">(.*?)</ul>~s', $this->browser->get($recipe)->html, $list);
        preg_match_all('~<li>(.*?)</li>~s', $list[1] ?? '', $match);
        return array_map(static fn (string $item) => trim(html_entity_decode(strip_tags(
            str_replace('<span class="amount">', '– ', $item),
        ))), $match[1]);
    }
}
