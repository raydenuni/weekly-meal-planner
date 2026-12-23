<?php

declare(strict_types=1);

namespace MealPlanner\Tests;

/** A side with the main of a day. Next week starts on Monday 9 March 2026. */
final class SidesTest extends AppTestCase
{
    use ReviewsRecipes {
        setUp as private setUpRecipes;
    }
    use PlansWeeks;
    use ChangesWeekDays;

    private string $main;
    private string $salad;
    private string $bread;

    protected function setUp(): void
    {
        $this->setUpRecipes();
        $this->liveIn('Europe/London');
        $this->main = $this->recipe('Bean stew', 'main', "2 tins beans\n1 onion");
        $this->salad = $this->recipe('Green salad', 'side', "1 lettuce\n1 cucumber");
        $this->bread = $this->recipe('Garlic bread', 'side', "1 baguette\n2 cloves garlic");
        $this->browser->get('/');
    }

    public function testASideCanBeAddedChangedAndRemoved(): void
    {
        $response = $this->side(self::MONDAY, $this->salad);

        self::assertSame(self::WEEK . '#day-2026-03-09', $response->redirectsTo());
        self::assertStringContainsString('With Green salad', $this->dayText('Monday 9 March'));
        self::assertStringNotContainsString('Green salad', $this->dayText('Tuesday 10 March'));

        $this->side(self::MONDAY, $this->bread);
        self::assertStringContainsString('With Garlic bread', $this->dayText('Monday 9 March'));
        self::assertStringNotContainsString('Green salad', $this->dayText('Monday 9 March'));

        self::assertStringContainsString("Remove Monday's side", $this->dayPage(self::MONDAY)->body);
        $this->side(self::MONDAY, '');
        self::assertStringNotContainsString('With ', $this->dayText('Monday 9 March'));
    }

    public function testPlansStartWithoutSides(): void
    {
        self::assertStringNotContainsString('With ', $this->dayText('Monday 9 March'));
    }

    public function testOnlyReviewedSidesThatArentRemovedAreOffered(): void
    {
        $unreviewed = $this->load('Apple sauce', 'apple-sauce');
        $this->google->remove('Garlic-bread');
        $this->browser->post('/recipes/refresh');

        $offered = self::offered($this->dayPage(self::MONDAY));

        self::assertSame(['Green salad'], $offered);
        foreach ([$unreviewed, $this->bread, $this->main] as $recipe) {
            $response = $this->side(self::MONDAY, $recipe);
            self::assertStringContainsString("That side can't be added", $this->follow($response)->body);
        }
        self::assertStringNotContainsString('With ', $this->dayText('Monday 9 March'));
    }

    public function testSidesWithAHouseholdAllergenAreLeftOutAndRefused(): void
    {
        $old = $this->dayPage(self::MONDAY);
        $this->addProfile('Robin', 'garlic');

        $page = $this->dayPage(self::MONDAY);

        self::assertSame(['Green salad'], self::offered($page));
        self::assertStringContainsString('Some sides are left out', $page->body);
        $response = $this->send($old, self::MONDAY, 'side', ['side' => self::id($this->bread)]);
        self::assertStringContainsString("That side can't be added", $this->follow($response)->body);
        self::assertStringNotContainsString('With ', $this->dayText('Monday 9 March'));
    }

    public function testAQuickMealTakesNoSide(): void
    {
        $this->addQuickMeal('Tacos');
        $this->chooseFor(self::MONDAY, '/quick-meals/1');

        $page = $this->dayPage(self::MONDAY);
        self::assertStringNotContainsString('/side"', $page->html);
        $seen = self::hidden($page, self::WEEK . '/days/' . self::MONDAY . '/choose');
        $response = $this->browser->post(self::WEEK . '/days/' . self::MONDAY . '/side', ['side' => self::id($this->salad)] + $seen);

        self::assertStringContainsString('Only a main recipe can have a side', $this->follow($response)->body);
        self::assertStringNotContainsString('With ', $this->dayText('Monday 9 March'));
    }

    public function testASideStaysWithItsMainWhenMoved(): void
    {
        $this->side(self::MONDAY, $this->salad);

        $this->move(self::MONDAY, self::WEDNESDAY);

        self::assertStringContainsString('With Green salad', $this->dayText('Wednesday 11 March'));
        self::assertStringNotContainsString('With ', $this->dayText('Monday 9 March'));
    }

    public function testASideStaysWhenItsMainIsPinnedOrChosenAgain(): void
    {
        $this->side(self::MONDAY, $this->salad);

        $this->chooseFor(self::MONDAY, $this->main);

        self::assertStringContainsString('With Green salad', $this->dayText('Monday 9 March'));
        self::assertStringContainsString('Pinned', $this->dayText('Monday 9 March'));
    }

    public function testASideIsDroppedWhenTheMainIsReplaced(): void
    {
        $this->addQuickMeal('Tacos');

        // By a reroll of the day, of the week, by a choice, and by marking the day.
        $replacements = [
            fn () => $this->send($this->browser->get(self::WEEK), self::MONDAY, 'reroll', []),
            fn () => $this->rerollTheWeek(),
            fn () => $this->chooseFor(self::MONDAY, '/quick-meals/1'),
            fn () => $this->mark(self::MONDAY, 'eating-out'),
        ];
        foreach ($replacements as $replace) {
            $this->chooseFor(self::MONDAY, $this->main);
            $this->send($this->browser->get(self::WEEK), self::MONDAY, 'pin', ['pinned' => '0']);
            $this->side(self::MONDAY, $this->salad);
            self::assertStringContainsString('With Green salad', $this->dayText('Monday 9 March'));

            $replace();
            self::assertStringNotContainsString('With Green salad', $this->dayText('Monday 9 March'));

            // And it doesn't come back with the same main.
            $this->chooseFor(self::MONDAY, $this->main);
            self::assertStringNotContainsString('With Green salad', $this->dayText('Monday 9 March'));
        }
    }

    public function testASavedSideIsCheckedEveryTimeItIsShown(): void
    {
        $this->side(self::MONDAY, $this->bread);
        $this->addProfile('Robin', 'garlic');

        $page = $this->browser->get('/');
        self::assertStringContainsString('Allergy warning for Monday', $page->body);
        self::assertStringContainsString('May not be safe for Robin: allergic to garlic.', $this->dayText('Monday 9 March'));
        self::assertStringContainsString("Remove Monday's side", $this->dayPage(self::MONDAY)->body);

        $this->google->put('Garlic-bread', 'Garlic bread', "1 baguette\n3 cloves garlic\nbutter");
        $this->browser->post('/recipes/refresh');
        self::assertStringContainsString('side needs review again', $this->dayText('Monday 9 March'));

        $this->google->remove('Garlic-bread');
        $this->browser->post('/recipes/refresh');
        self::assertStringContainsString('side is no longer in the recipe folder', $this->dayText('Monday 9 March'));
    }

    public function testLeftoversIncludeTheSide(): void
    {
        $this->side(self::MONDAY, $this->salad);
        $this->mark(self::TUESDAY, 'leftovers');

        self::assertStringContainsString('Bean stew with Green salad again, from Monday', $this->dayText('Tuesday 10 March'));
    }

    public function testAnOldPageDoesntOverwriteSomeoneElsesSide(): void
    {
        $old = $this->dayPage(self::MONDAY);
        $this->side(self::MONDAY, $this->salad);

        foreach ([['side', ['side' => self::id($this->bread)]], ['mark', ['kind' => 'empty']], ['choose', ['meal' => 'recipe-' . self::id($this->main)]]] as [$action, $fields]) {
            $response = $this->send($old, self::MONDAY, $action, $fields);
            self::assertStringContainsString('changed since you opened it', $this->follow($response)->body);
        }
        self::assertStringContainsString('With Green salad', $this->dayText('Monday 9 March'));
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

    /** @param string $recipe its address, or "" to remove the side */
    private function side(string $day, string $recipe): Page
    {
        return $this->send($this->dayPage($day), $day, 'side', ['side' => $recipe === '' ? '' : self::id($recipe)]);
    }

    private static function id(string $address): string
    {
        return basename($address);
    }

    /** @return list<string> the sides that a day's page offers */
    private static function offered(Page $page): array
    {
        preg_match('~<select id="side"[^>]*>(.*?)</select>~s', $page->body, $select);
        preg_match_all('~<option value="\d+"[^>]*>([^<]+)</option>~', $select[1] ?? '', $options);
        return $options[1];
    }
}
