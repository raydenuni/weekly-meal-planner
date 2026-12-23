<?php

declare(strict_types=1);

namespace MealPlanner\Tests;

/**
 * The shopping list of an approved plan. The app's clock starts at noon UTC on Wednesday 4 March 2026, so next week
 * starts on Monday 9 March.
 */
final class ShoppingListTest extends AppTestCase
{
    use ReviewsRecipes {
        setUp as private setUpRecipes;
    }
    use PlansWeeks;
    use PlansLunches;
    use ChangesWeekDays;
    use ReadsShoppingLists;

    private const THURSDAY = '2026-03-12';

    protected function setUp(): void
    {
        $this->setUpRecipes();
        $this->liveIn('Europe/London');
    }

    public function testADraftHasNoListAndThePageSaysWhy(): void
    {
        $this->plan([$this->quickMeal('Tacos', ['Tortillas' => '8'])]);

        self::assertStringNotContainsString('shopping-list', $this->browser->get(self::WEEK)->html);
        $page = $this->browser->get(self::LIST);
        self::assertSame(200, $page->status);
        self::assertStringContainsString("There's no shopping list yet, because this plan is still a draft", $page->body);
        self::assertStringNotContainsString('Tortillas', $page->body);
        self::assertStringNotContainsString('copy-text', $page->html);
    }

    public function testApprovingAPlanGivesAListReachedFromTheWeekPage(): void
    {
        $this->plan([$this->quickMeal('Tacos', ['Tortillas' => '8'])]);
        $this->approve();

        self::assertStringContainsString('href="' . self::LIST . '"', $this->browser->get(self::WEEK)->html);
        self::assertSame(['Tortillas'], array_keys($this->items()));
        self::assertSame(['Monday dinner: Tacos'], $this->items()['Tortillas']['uses']);
    }

    public function testTheCurrentWeekHasAListTooAndSoDoPastWeeks(): void
    {
        $this->plan([$this->quickMeal('Tacos', ['Tortillas' => '8'])]);
        $this->approve();

        $this->setClock('2026-03-11 12:00');
        self::assertStringContainsString('href="' . self::LIST . '"', $this->browser->get(self::WEEK)->html);
        self::assertSame(['Tortillas'], array_keys($this->items()));

        $this->setClock('2026-03-18 12:00');
        self::assertStringContainsString('href="' . self::LIST . '"', $this->browser->get(self::WEEK)->html);
        self::assertSame(['Tortillas'], array_keys($this->items()));
    }

    public function testThereIsNoListForAWeekWithoutAPlanAndOneAddressForEachList(): void
    {
        self::assertSame(404, $this->browser->get('/weeks/2026-02-02/shopping-list')->status);
        self::assertSame(self::LIST, $this->browser->get('/weeks/2026-03-11/shopping-list')->redirectsTo());
        self::assertSame(404, $this->browser->get('/weeks/2026-13-45/shopping-list')->status);
        $this->browser->cookies = [];
        self::assertSame('/sign-in', $this->browser->get(self::LIST)->redirectsTo());
    }

    public function testEverythingThatIsBoughtForTheWeekIsOnTheList(): void
    {
        $main = $this->recipe('Bean stew', 'main', "2 tins beans\n1 onion");
        $side = $this->recipe('Green salad', 'side', "1 lettuce");
        $tacos = $this->quickMeal('Tacos', ['Tortillas' => '8']);
        $pizza = $this->quickMeal('Pizza night', ['Frozen pizza' => '2']);
        $this->addLunchItem('main', 'Cheese sandwich', ['Bread' => '4 slices', 'Cheddar' => null]);
        $this->addLunchItem('fruit-veg', 'Satsuma');
        $this->addLunchItem('snack', 'Oatcakes');
        $this->eatsLeftovers($this->addProfile('Alex'));
        $this->plan([$main, $tacos]);
        $this->send($this->dayPage(self::MONDAY), self::MONDAY, 'side', ['side' => basename($side)]);
        $this->chooseLunch(self::THURSDAY, 'meal', $pizza);
        $this->approve();

        $items = $this->items();

        self::assertSame(
            ['beans', 'Bread', 'Cheddar', 'Frozen pizza', 'lettuce', 'Oatcakes', 'onion', 'Satsuma', 'Tortillas'],
            array_keys($items),
        );
        self::assertSame(['Monday dinner: Bean stew'], $items['beans']['uses']);
        self::assertSame(['Monday side: Green salad'], $items['lettuce']['uses']);
        self::assertSame(['Tuesday dinner: Tacos'], $items['Tortillas']['uses']);
        self::assertSame(['Thursday lunch for Alex: Pizza night'], $items['Frozen pizza']['uses']);
        self::assertSame(
            array_map(static fn (string $day) => "$day kids' lunch: Cheese sandwich", ['Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday']),
            $items['Bread']['uses'],
        );
        self::assertSame("Monday kids' lunch: Satsuma", $items['Satsuma']['uses'][0]);
    }

    public function testLeftoversEatingOutEmptyDaysAndNotesAddNothing(): void
    {
        $tacos = $this->quickMeal('Tacos', ['Tortillas' => '8']);
        $alex = $this->addProfile('Alex');
        $this->eatsLeftovers($alex);
        $this->plan([$tacos]);
        $this->mark(self::TUESDAY, 'leftovers');
        $this->mark(self::WEDNESDAY, 'eating-out');
        $this->chooseLunch(self::THURSDAY, 'note', 'Soup from the cafe');
        $this->approve();

        $items = $this->items();

        self::assertSame(['Tortillas'], array_keys($items));
        self::assertSame('8', $items['Tortillas']['amounts']);
        self::assertSame(['Monday dinner: Tacos'], $items['Tortillas']['uses']);
    }

    public function testAChosenLunchCountsOnceForEachPersonAndOnlyWhileTheyEatLeftovers(): void
    {
        $pizza = $this->quickMeal('Pizza night', ['Frozen pizza' => '1']);
        $alex = $this->addProfile('Alex');
        $sam = $this->addProfile('Sam');
        $this->eatsLeftovers($alex);
        $this->eatsLeftovers($sam);
        $this->plan([]);
        $this->chooseLunch(self::THURSDAY, 'meal', $pizza, 'Alex');
        $this->chooseLunch(self::THURSDAY, 'meal', $pizza, 'Sam');
        $this->approve();

        $item = $this->items()['Frozen pizza'];
        self::assertSame('1; 1', $item['amounts']);
        self::assertSame(['Thursday lunch for Alex: Pizza night', 'Thursday lunch for Sam: Pizza night'], $item['uses']);

        $this->eatsLeftovers($sam, false);
        self::assertSame(['Thursday lunch for Alex: Pizza night'], $this->items()['Frozen pizza']['uses']);

        // Once the week is over, what was chosen stays as it was.
        $this->setClock('2026-03-18 12:00');
        self::assertCount(2, $this->items()['Frozen pizza']['uses']);
    }

    public function testSwapsReplaceTheOriginalAndRemovedIngredientsAreLeftOut(): void
    {
        $this->google->put('Pie', 'Pie', "500g beef mince\n1 onion\n2 carrots");
        $this->browser->post('/recipes/refresh');
        $pie = $this->addressOf('Pie');
        $form = ['type' => 'main'] + $this->form($pie);
        $form['ingredient_swap'][0] = 'Green lentils';
        $form['ingredient_remove'] = ['1'];
        self::assertSame($pie, $this->browser->post("$pie/review", $form)->redirectsTo());
        $this->plan([$pie]);
        $this->approve();

        $items = $this->items();

        self::assertSame(['carrots', 'Green lentils'], array_keys($items));
        self::assertSame('500g', $items['Green lentils']['amounts']);
        self::assertSame(['Monday dinner: Pie (instead of beef mince)'], $items['Green lentils']['uses']);
    }

    public function testTheSameIngredientIsOneItemWhateverItsCaseAccentsOrNumber(): void
    {
        $this->plan([
            $this->quickMeal('One', ['Tomatoes' => '2', 'Jalapeño' => '1', 'Peach' => null, 'Bay leaf' => '1', 'Potatoes' => '3', 'Chilli' => null, 'Cherry' => null, 'Quiche' => null]),
            $this->quickMeal('Two', ['tomato' => '3', 'jalapenos' => '2', 'peaches' => null, 'bay leaves' => '2', 'potato' => '1', 'chillies' => null, 'cherries' => null, 'quiches' => null]),
        ]);
        $this->approve();

        $items = $this->items();

        self::assertSame(['Bay leaf', 'Cherry', 'Chilli', 'Jalapeño', 'Peach', 'Potatoes', 'Quiche', 'Tomatoes'], array_keys($items));
        self::assertSame('2; 3', $items['Tomatoes']['amounts']);
        self::assertSame(['Monday dinner: One', 'Tuesday dinner: Two'], $items['Tomatoes']['uses']);
    }

    public function testThingsAShopperWouldTellApartStayApart(): void
    {
        $names = ['Milk', 'Coconut milk', 'Potato', 'Sweet potato', 'Tomatoes', 'Tinned tomatoes', 'Tomato purée', 'Red onion', 'Onion', 'Pepper', 'Peppercorns', 'Chips', 'Chives', 'Oil', 'Olive oil'];
        $this->plan([$this->quickMeal('Everything', array_fill_keys($names, null))]);
        $this->approve();

        self::assertEqualsCanonicalizing($names, array_keys($this->items()));
    }

    public function testAmountsAreShownSideBySideAsWrittenAndMissingOnesAreSaid(): void
    {
        $soup = $this->quickMeal('Soup', ['Stock' => '1½ pints (hot)', 'Rice' => null, 'Salt' => null]);
        $risotto = $this->quickMeal('Risotto', ['stock' => '500 ml', 'rice' => 'a mug, or so', 'salt' => null]);
        $this->plan([$soup, $risotto, $soup]);
        $this->approve();

        $items = $this->items();

        self::assertSame('1½ pints (hot); 500 ml; 1½ pints (hot)', $items['Stock']['amounts']);
        self::assertSame('a mug, or so; plus 2 with no amount given', $items['Rice']['amounts']);
        self::assertSame('', $items['Salt']['amounts']);
        self::assertSame(
            ['Rice (a mug, or so; plus 2 with no amount given)', 'Salt', 'Stock (1½ pints (hot); 500 ml; 1½ pints (hot))'],
            $this->copied(),
        );
    }

    public function testCopyingGivesOneLineForEachItemWhateverTheNamesAndAmountsHold(): void
    {
        $this->plan([$this->quickMeal('Odd', [
            "Brown\u{00A0}\u{00A0}sugar" => "2\r\n\ttbsp\u{2028}heaped",
            "Oat\nmilk" => " \u{00A0} ",
            "Zero\u{200B}width" => "1\u{000B}tin",
        ])]);
        $this->approve();

        self::assertSame(['Brown sugar (2 tbsp heaped)', 'Oat milk', 'Zerowidth (1 tin)'], $this->copied());
    }

    public function testWhatPeopleTypedIsShownAsText(): void
    {
        $this->plan([$this->quickMeal('<i>Stew</i>', ['</textarea><script>x</script>' => '<b>1</b> & "2"'])]);
        $this->approve();

        $page = $this->browser->get(self::LIST);

        self::assertStringNotContainsString('<script>x', $page->html);
        self::assertStringNotContainsString('<b>1', $page->html);
        self::assertStringNotContainsString('<i>Stew', $page->html);
        self::assertSame(['</textarea><script>x</script> (<b>1</b> & "2")'], $this->copied());
    }

    public function testTheListFollowsLaterChangesToTheApprovedPlan(): void
    {
        $tacos = $this->quickMeal('Tacos', ['Tortillas' => '8']);
        $soup = $this->quickMeal('Soup', ['Leeks' => '2']);
        $this->plan([$tacos]);
        $this->approve();

        $this->chooseFor(self::MONDAY, $soup);
        self::assertSame(['Leeks'], array_keys($this->items()));

        $this->chooseFor(self::TUESDAY, $tacos);
        self::assertSame(['Leeks', 'Tortillas'], array_keys($this->items()));

        $this->mark(self::MONDAY, 'eating-out');
        self::assertSame(['Tortillas'], array_keys($this->items()));

        $this->mark(self::TUESDAY, 'empty');
        self::assertSame([], $this->items());
        self::assertStringContainsString('Nothing to buy', $this->browser->get(self::LIST)->body);
    }

    public function testRecordingWhatWasEatenLeavesTheListAsPlanned(): void
    {
        $this->plan([$this->quickMeal('Tacos', ['Tortillas' => '8']), $this->quickMeal('Soup', ['Leeks' => '2'])]);
        $this->approve();
        $this->setClock('2026-03-10 12:00');
        self::assertStringNotContainsString("doesn't change this list", $this->browser->get(self::LIST)->body);

        $path = self::WEEK . '/days/' . self::MONDAY . '/eaten';
        $this->browser->post($path, ['what' => 'skipped'] + self::hidden($this->browser->get($path), $path));

        self::assertSame(['Leeks', 'Tortillas'], array_keys($this->items()));
        self::assertStringContainsString("doesn't change this list", $this->browser->get(self::LIST)->body);
    }

    public function testARecipeThatNeedsReviewAgainStaysOnTheListWithANote(): void
    {
        $stew = $this->recipe('Bean stew', 'main', "2 tins beans\n1 onion");
        $this->plan([$stew, $this->quickMeal('Soup', ['Onion' => '1'])]);
        $this->approve();
        self::assertStringNotContainsString('out of date', $this->browser->get(self::LIST)->body);

        $this->google->put('Bean-stew', 'Bean stew', "2 tins beans\n1 onion\n2 leeks");
        $this->browser->post('/recipes/refresh');

        $items = $this->items();
        self::assertSame(['beans', 'onion'], array_keys($items));
        self::assertSame(['Monday dinner: Bean stew (needs review, may be out of date)', 'Tuesday dinner: Soup'], $items['onion']['uses']);
        $page = $this->browser->get(self::LIST);
        self::assertStringContainsString("These ingredients may be out of date", $page->body);
        self::assertStringContainsString('href="' . $stew . '"', $page->html);
    }

    public function testARecipeWithAnUndecidedMeatFlagStaysOnTheListWithANote(): void
    {
        $stew = $this->recipe('Bean stew', 'main', "2 tins beans\n1 onion");
        $this->plan([$stew]);
        $this->approve();

        // As if a word had been added to the list of meat since the review.
        self::database()->exec("UPDATE recipe_ingredients SET name = 'Gelatin' WHERE name = 'onion'");

        self::assertStringContainsString('may be out of date', $this->items()['Gelatin']['uses'][0]);
    }

    private function recipe(string $name, string $type, string $text): string
    {
        $this->google->put(str_replace(' ', '-', $name), $name, $text);
        $this->browser->post('/recipes/refresh');
        $address = $this->addressOf($name);
        $page = $this->browser->post("$address/review", ['type' => $type] + $this->form($address));
        self::assertSame(303, $page->status, $page->body);
        return $address;
    }

    private function eatsLeftovers(string $profile, bool $eats = true): void
    {
        $response = $this->browser->post("$profile/leftover-lunches", $eats ? ['eats' => '1'] : []);
        self::assertSame("$profile#lunch", $response->redirectsTo());
    }

    /** @param string $value the meal's address, or the note */
    private function chooseLunch(string $day, string $what, string $value, string $person = 'Alex'): void
    {
        $page = $this->browser->get(self::WEEK . "/adult-lunches/$day");
        preg_match('~<section id="person-(\d+)">\s*<h2>' . $person . '</h2>~', $page->html, $section) || self::fail("No $person.");
        $path = self::WEEK . "/adult-lunches/$day/$section[1]";
        if ($what === 'meal') {
            [, $list, $id] = explode('/', $value);
            $value = ($list === 'recipes' ? 'recipe' : 'quick-meal') . "-$id";
        }
        $response = $this->browser->post($path, ['what' => $what, $what => $value] + self::hidden($page, $path));
        self::assertSame(self::WEEK . "#day-$day", $response->redirectsTo());
    }
}
