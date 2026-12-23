<?php

declare(strict_types=1);

namespace MealPlanner\Tests;

/**
 * Pinning, rerolling, choosing and moving dinners. The app's clock starts at noon UTC on Wednesday 4 March 2026,
 * so next week starts on Monday 9 March.
 */
final class WeekChangesTest extends AppTestCase
{
    use PlansWeeks;

    private const WEEK = '/weeks/2026-03-09';
    private const MONDAY = '2026-03-09';
    private const TUESDAY = '2026-03-10';
    private const WEDNESDAY = '2026-03-11';

    private Browser $browser;

    protected function setUp(): void
    {
        parent::setUp();
        $this->browser = $this->openAppSignedIn();
        $this->liveIn('Europe/London');
    }

    public function testADinnerCanBePinnedAndUnpinned(): void
    {
        $this->addQuickMeals(10);
        $before = $this->browser->get('/');
        self::assertStringContainsString("aria-label=\"Pin Monday's dinner\"", $before->body);
        self::assertSame([], self::pinned($before));

        $response = $this->act($before, self::MONDAY, 'pin', ['pinned' => '1']);

        self::assertSame(self::WEEK . '#day-2026-03-09', $response->redirectsTo());
        $page = $this->browser->get('/');
        self::assertSame(['Monday 9 March'], self::pinned($page));
        self::assertSame(self::dinners($before), self::dinners($page));
        self::assertNull(self::form($page, self::MONDAY, 'reroll'), 'A pinned day offers no reroll.');
        self::assertStringContainsString("aria-label=\"Unpin Monday's dinner\"", $page->body);

        $this->act($page, self::MONDAY, 'pin', ['pinned' => '0']);
        $page = $this->browser->get('/');
        self::assertSame([], self::pinned($page));
        self::assertNotNull(self::form($page, self::MONDAY, 'reroll'));
    }

    public function testRerollingADayGivesADifferentMeal(): void
    {
        $this->addQuickMeals(8);
        $page = $this->browser->get('/');
        for ($i = 0; $i < 6; $i++) {
            $before = self::dinners($page);
            $response = $this->act($page, self::MONDAY, 'reroll');
            self::assertSame(self::WEEK . '#day-2026-03-09', $response->redirectsTo());
            $page = $this->browser->get('/');
            $after = self::dinners($page);

            self::assertNotSame($before['Monday 9 March'], $after['Monday 9 March']);
            self::assertSame(array_slice($before, 1), array_slice($after, 1), 'Other days stay.');
            self::assertCount(7, array_unique($after), 'The one unused meal is chosen.');
        }
    }

    public function testADifferentMealIsChosenEvenIfItIsAlreadyInTheWeek(): void
    {
        $this->addQuickMeals(2);
        $page = $this->browser->get('/');
        for ($i = 0; $i < 3; $i++) {
            $before = self::dinners($page)['Tuesday 10 March'];
            $this->act($page, self::TUESDAY, 'reroll');
            $page = $this->browser->get('/');
            self::assertNotSame($before, self::dinners($page)['Tuesday 10 March']);
        }
    }

    public function testRerollingWithoutAnotherMealSaysSo(): void
    {
        $this->addQuickMeal('Beans on rice');
        $page = $this->browser->get('/');

        $response = $this->act($page, self::MONDAY, 'reroll');

        self::assertStringContainsString('#day-2026-03-09', $response->redirectsTo());
        $after = $this->browser->get(self::path($response));
        self::assertStringContainsString('There\'s no other meal to suggest', self::days($after)['Monday 9 March']);
        self::assertStringNotContainsString('There\'s no other meal', self::days($after)['Tuesday 10 March']);
        self::assertSame(self::dinners($page), self::dinners($after));
        self::assertSame([], $this->rerolls());

        $response = $this->actOnWeek($after);
        $after = $this->browser->get(self::path($response));
        self::assertStringContainsString('Nothing changed', $after->body);
        self::assertSame([], $this->rerolls());
    }

    public function testRerollingTheWeekChangesEveryUnpinnedDayAndKeepsPins(): void
    {
        $this->addQuickMeals(14);
        $page = $this->browser->get('/');
        $this->act($page, self::MONDAY, 'pin', ['pinned' => '1']);
        $page = $this->browser->get('/');
        $this->act($page, self::WEDNESDAY, 'pin', ['pinned' => '1']);
        $page = $this->browser->get('/');

        for ($i = 0; $i < 5; $i++) {
            $before = self::dinners($page);
            $response = $this->actOnWeek($page);
            self::assertSame(self::WEEK . '#plan', $response->redirectsTo());
            $page = $this->browser->get('/');
            $after = self::dinners($page);

            foreach ($after as $day => $dinner) {
                in_array($day, ['Monday 9 March', 'Wednesday 11 March'], true)
                    ? self::assertSame($before[$day], $dinner)
                    : self::assertNotSame($before[$day], $dinner);
            }
            self::assertCount(7, array_unique($after));
            self::assertSame(['Monday 9 March', 'Wednesday 11 March'], self::pinned($page));
        }
    }

    public function testRerollingAWeekWithJustEnoughMealsChangesEveryDayWithoutRepeats(): void
    {
        $this->addQuickMeals(7);
        $page = $this->browser->get('/');
        for ($i = 0; $i < 8; $i++) {
            $before = self::dinners($page);
            $this->actOnWeek($page);
            $page = $this->browser->get('/');
            $after = self::dinners($page);

            self::assertCount(7, array_unique($after));
            foreach ($after as $day => $dinner) {
                self::assertNotSame($before[$day], $dinner);
            }
        }
    }

    public function testRerollsNeverSuggestAnAllergenAndReplaceOne(): void
    {
        $this->addProfile('Robin', 'peanuts');
        $this->addQuickMeals(3);
        $satay = $this->addQuickMeal('Satay', ['Peanut butter']);
        $page = $this->browser->get('/');
        $this->choose($page, self::MONDAY, $satay);
        $page = $this->browser->get('/');
        $this->act($page, self::MONDAY, 'pin', ['pinned' => '0']);
        $page = $this->browser->get('/');

        $this->act($page, self::MONDAY, 'reroll');
        $page = $this->browser->get('/');
        self::assertNotContains('Satay', self::dinners($page));

        for ($i = 0; $i < 5; $i++) {
            $this->actOnWeek($page);
            $page = $this->browser->get('/');
            self::assertNotContains('Satay', self::dinners($page));
        }
    }

    public function testAnyAvailableMealCanBeChosenAndIsThenPinned(): void
    {
        $this->addQuickMeals(8);
        $page = $this->browser->get('/');
        $tuesday = self::dinners($page)['Tuesday 10 March'];

        $day = $this->dayPage(self::MONDAY);
        self::assertStringContainsString('<h1>Monday 9 March</h1>', $day->body);
        foreach (range(1, 8) as $i) {
            self::assertStringContainsString("Dinner $i<", $day->body);
        }
        // One that is already in the week.
        $response = $this->choose($page, self::MONDAY, $this->mealPath($day, $tuesday));

        self::assertSame(self::WEEK . '#day-2026-03-09', $response->redirectsTo());
        $page = $this->browser->get('/');
        self::assertSame($tuesday, self::dinners($page)['Monday 9 March']);
        self::assertSame($tuesday, self::dinners($page)['Tuesday 10 March']);
        self::assertSame(['Monday 9 March'], self::pinned($page));
        self::assertSame([], $this->rerolls(), 'Choosing isn\'t a reroll.');
    }

    public function testMealsWithAnAllergenAreMarkedBeforeTheyAreChosen(): void
    {
        $this->addProfile('Robin <3', 'peanuts');
        $this->addQuickMeal('Tacos');
        $satay = $this->addQuickMeal('Satay <b>', ['Peanut butter']);
        $old = $this->addQuickMeal('Old pizza');
        $this->browser->post("$old/retire");
        $page = $this->browser->get('/');

        $day = $this->dayPage(self::MONDAY);

        $choices = self::choices($day);
        self::assertStringContainsString('May not be safe for Robin <3: allergic to peanuts. Check Satay <b>, Peanut butter.', $choices['Satay <b>']);
        self::assertStringNotContainsString('May not be safe', $choices['Tacos']);
        self::assertArrayNotHasKey('Old pizza', $choices);
        self::assertStringContainsString('Satay &lt;b&gt;', $day->html);
        self::assertStringContainsString('Robin &lt;3', $day->html);

        $this->choose($page, self::MONDAY, $satay);
        $page = $this->browser->get('/');
        self::assertStringContainsString('May not be safe for Robin <3', self::days($page)['Monday 9 March']);

        // A retired meal can't be chosen, even from an old page.
        $response = $this->choose($page, self::TUESDAY, $old);
        self::assertStringContainsString("can't be chosen any more", $this->browser->get(self::path($response))->body);
        self::assertSame(self::dinners($page), self::dinners($this->browser->get('/')));
    }

    public function testMovingADinnerSwapsTheTwoDaysAndTheirPins(): void
    {
        $this->addQuickMeals(10);
        $page = $this->browser->get('/');
        $this->act($page, self::MONDAY, 'pin', ['pinned' => '1']);
        $before = self::dinners($this->browser->get('/'));

        $response = $this->move($this->browser->get('/'), self::MONDAY, self::WEDNESDAY);

        self::assertSame(self::WEEK . '#day-2026-03-11', $response->redirectsTo());
        $page = $this->browser->get('/');
        $after = self::dinners($page);
        self::assertSame($before['Monday 9 March'], $after['Wednesday 11 March']);
        self::assertSame($before['Wednesday 11 March'], $after['Monday 9 March']);
        self::assertSame(['Wednesday 11 March'], self::pinned($page));
        self::assertSame([], $this->rerolls(), 'Moving isn\'t a reroll.');

        // Only within the week.
        self::assertSame(404, $this->move($page, self::MONDAY, '2026-03-16')->status);
        self::assertSame(404, $this->move($page, self::MONDAY, '2026-03-02')->status);
    }

    public function testADinnerCanBeMovedToAnEmptyDay(): void
    {
        $this->browser->get('/');
        $this->setClock('2026-03-10 12:00'); // It's now the current week, which isn't filled by itself.
        $this->addQuickMeal('Tacos');
        $page = $this->browser->get(self::WEEK);
        $this->choose($page, self::TUESDAY, '/quick-meals/1');

        $this->move($this->browser->get(self::WEEK), self::TUESDAY, self::WEDNESDAY);

        $page = $this->browser->get(self::WEEK);
        self::assertSame('Tacos', self::dinners($page)['Wednesday 11 March']);
        self::assertNull(self::dinners($page)['Tuesday 10 March']);
        self::assertSame(['Wednesday 11 March'], self::pinned($page));
    }

    public function testEachRerolledMealIsRecorded(): void
    {
        $this->addQuickMeals(14);
        $page = $this->browser->get('/');
        $this->setClock('2026-03-05 08:30');
        $monday = self::dinners($page)['Monday 9 March'];

        $this->act($page, self::MONDAY, 'reroll');

        self::assertSame([[self::MONDAY, $monday, 'day', '2026-03-05 08:30:00']], $this->rerolls());
        $page = $this->browser->get('/');
        $before = self::dinners($page);
        $this->act($page, self::MONDAY, 'pin', ['pinned' => '1']);
        $this->actOnWeek($this->browser->get('/'));

        $week = array_slice($this->rerolls(), 1);
        self::assertSame(array_values(array_slice($before, 1)), array_column($week, 1));
        self::assertSame(['week'], array_values(array_unique(array_column($week, 2))));
        self::assertNotContains(self::MONDAY, array_column($week, 0));
    }

    public function testAnOldPageDoesntOverwriteSomeoneElsesChange(): void
    {
        $this->addQuickMeals(10);
        $old = $this->browser->get('/');
        $dayBefore = self::dinners($old);

        $this->act($old, self::MONDAY, 'reroll');
        $now = self::dinners($this->browser->get('/'));
        foreach (['reroll' => [], 'pin' => ['pinned' => '1']] as $action => $fields) {
            $this->assertRefused($this->act($old, self::MONDAY, $action, $fields), $now);
        }
        $this->assertRefused($this->choose($old, self::MONDAY, '/quick-meals/1'), $now);
        $this->assertRefused($this->move($old, self::TUESDAY, self::MONDAY), $now);
        $this->assertRefused($this->actOnWeek($old), $now);
        self::assertSame([], self::pinned($this->browser->get('/')));
        self::assertCount(1, $this->rerolls());
        self::assertNotSame($dayBefore, $now);

        // Another day hasn't changed, so it can still be changed from the old page.
        $this->act($old, self::TUESDAY, 'reroll');
        self::assertNotSame($now['Tuesday 10 March'], self::dinners($this->browser->get('/'))['Tuesday 10 March']);
    }

    public function testADayPinnedMeanwhileIsntRerolledOrReplaced(): void
    {
        $this->addQuickMeals(10);
        $old = $this->browser->get('/');
        $this->act($old, self::MONDAY, 'pin', ['pinned' => '1']);
        $now = self::dinners($old);

        $this->assertRefused($this->act($old, self::MONDAY, 'reroll'), $now);
        $this->assertRefused($this->choose($old, self::MONDAY, '/quick-meals/1'), $now);
        $this->assertRefused($this->actOnWeek($old), $now);

        // Even with what the pinned page holds, the server won't reroll it.
        $seen = self::form($this->browser->get('/'), self::MONDAY, 'pin')['seen'];
        $response = $this->browser->post(self::WEEK . '/days/' . self::MONDAY . '/reroll', ['seen' => $seen]);
        self::assertStringContainsString('pinned, so it wasn\'t rerolled', $this->browser->get(self::path($response))->body);
        self::assertSame($now, self::dinners($this->browser->get('/')));
        self::assertSame([], $this->rerolls());
    }

    public function testTheCurrentWeekCanBeChanged(): void
    {
        $this->addQuickMeals(12);
        $this->browser->get('/');
        $this->setClock('2026-03-11 12:00'); // Wednesday of that week.
        $page = $this->browser->get(self::WEEK);
        $before = self::dinners($page);

        $this->actOnWeek($page);
        $page = $this->browser->get(self::WEEK);
        $after = self::dinners($page);

        // Days that have gone by are left as they were.
        self::assertSame(array_slice($before, 0, 2), array_slice($after, 0, 2));
        foreach (array_slice($after, 2) as $day => $dinner) {
            self::assertNotSame($before[$day], $dinner);
        }
        // But each can still be changed on its own.
        $this->act($page, self::MONDAY, 'reroll');
        self::assertNotSame($after['Monday 9 March'], self::dinners($this->browser->get(self::WEEK))['Monday 9 March']);
    }

    public function testPastWeeksCantBeChanged(): void
    {
        $this->addQuickMeals(10);
        $old = $this->browser->get('/');
        $this->setClock('2026-03-17 12:00');

        $page = $this->browser->get(self::WEEK);
        self::assertStringNotContainsString('<form method="post" action="/weeks/', $page->html);
        self::assertStringNotContainsString('/days/', $page->html);
        self::assertSame(404, $this->dayPage(self::MONDAY)->status);
        self::assertSame(403, $this->act($old, self::MONDAY, 'pin', ['pinned' => '1'])->status);
        self::assertSame(403, $this->act($old, self::MONDAY, 'reroll')->status);
        self::assertSame(403, $this->choose($old, self::MONDAY, '/quick-meals/1')->status);
        self::assertSame(403, $this->move($old, self::MONDAY, self::TUESDAY)->status);
        self::assertSame(403, $this->actOnWeek($old)->status);
        self::assertSame(self::dinners($old), self::dinners($this->browser->get(self::WEEK)));
        self::assertSame([], self::pinned($this->browser->get(self::WEEK)));
    }

    public function testAddressesThatArentThereAreRefused(): void
    {
        $this->addQuickMeals(8);
        $this->browser->get('/');

        foreach (['/weeks/2026-03-10/days/2026-03-10', self::WEEK . '/days/2026-03-16', '/weeks/2026-03-02/days/2026-03-02'] as $path) {
            self::assertSame(404, $this->browser->get($path)->status, $path);
            self::assertSame(404, $this->browser->post("$path/reroll")->status, $path);
        }
        self::assertSame(404, $this->browser->post('/weeks/2026-03-02/reroll')->status);
    }

    public function testPeopleRerollingAtTheSameMomentChangeTheDayOnce(): void
    {
        $this->addQuickMeals(10);
        $page = $this->browser->get('/');
        $addresses = [$this->browser->address];
        for ($i = 0; $i < 3; $i++) {
            $addresses[] = $this->startApp($this->config);
        }
        $cookies = http_build_query($this->browser->cookies, arg_separator: '; ');
        $all = curl_multi_init();
        foreach ($addresses as $address) {
            $request = curl_init($address . self::WEEK . '/days/' . self::MONDAY . '/reroll');
            curl_setopt_array($request, [
                CURLOPT_RETURNTRANSFER => true,
                CURLOPT_COOKIE => $cookies,
                CURLOPT_POSTFIELDS => http_build_query(self::form($page, self::MONDAY, 'reroll')),
                CURLOPT_HTTPHEADER => ['Sec-Fetch-Site: same-origin'],
            ]);
            curl_multi_add_handle($all, $request);
        }
        do {
            curl_multi_exec($all, $running);
            curl_multi_select($all, 0.1);
        } while ($running);

        self::assertCount(1, $this->rerolls());
    }

    /** @param array<string, string> $fields sent besides what the page's form holds */
    private function act(Page $page, string $day, string $action, array $fields = []): Page
    {
        // A page from before may lack the form, for example a reroll of a day that is pinned now.
        $hidden = self::form($page, $day, $action) ?? self::fail("No $action form for $day.");
        return $this->browser->post(self::WEEK . "/days/$day/$action", $fields + $hidden);
    }

    private function actOnWeek(Page $page): Page
    {
        preg_match('~<form method="post" action="' . self::WEEK . '/reroll[^"]*"[^>]*>(.*?)</form>~s', $page->html, $match)
            || self::fail('No form to reroll the week.');
        return $this->browser->post(self::WEEK . '/reroll', self::hidden($match[1]));
    }

    /** @param string $meal its address, such as "/quick-meals/3" */
    private function choose(Page $page, string $day, string $meal): Page
    {
        // What the day's own page held when this page was shown.
        $seen = self::form($page, $day, 'pin')['seen'] ?? self::form($page, $day, 'reroll')['seen'];
        [, $list, $id] = explode('/', $meal);
        $key = ($list === 'recipes' ? 'recipe' : 'quick-meal') . "-$id";
        return $this->browser->post(self::WEEK . "/days/$day/choose", ['seen' => $seen, 'meal' => $key]);
    }

    private function move(Page $page, string $from, string $to): Page
    {
        preg_match('~id="plan" data-state="([^"]+)"~', $page->html, $match) || self::fail('No plan.');
        return $this->browser->post(self::WEEK . "/days/$from/move", ['seen' => $match[1], 'to' => $to]);
    }

    private function dayPage(string $day): Page
    {
        return $this->browser->get(self::WEEK . "/days/$day");
    }

    /** The address of a meal listed on a day's page. */
    private function mealPath(Page $day, string $name): string
    {
        preg_match('~value="(quick-meal|recipe)-(\d+)"[^>]*>' . preg_quote($name, '~') . '<~', $day->body, $match)
            || self::fail("$name isn't offered.");
        return ($match[1] === 'recipe' ? '/recipes/' : '/quick-meals/') . $match[2];
    }

    /** @return array<string, string> the part of a day's page for each meal that can be chosen */
    private static function choices(Page $page): array
    {
        preg_match_all('~<li[^>]*>\s*<button[^>]*name="meal"[^>]*>(.*?)</button>(.*?)</li>~s', $page->html, $matches, PREG_SET_ORDER);
        $choices = [];
        foreach ($matches as [, $name, $rest]) {
            $choices[html_entity_decode($name, ENT_QUOTES | ENT_HTML5)] = html_entity_decode($rest, ENT_QUOTES | ENT_HTML5);
        }
        return $choices;
    }

    /** @return ?array<string, string> the hidden fields of a day's form on the week page, or null without that form */
    private static function form(Page $page, string $day, string $action): ?array
    {
        $path = self::WEEK . "/days/$day/$action";
        return preg_match('~<form method="post" action="' . $path . '[^"]*"[^>]*>(.*?)</form>~s', $page->html, $match)
            ? self::hidden($match[1])
            : null;
    }

    /** @return array<string, string> */
    private static function hidden(string $form): array
    {
        preg_match_all('~<input type="hidden" name="(\w+)" value="([^"]*)">~', $form, $matches);
        return array_combine($matches[1], $matches[2]);
    }

    /** @return list<string> the days shown as pinned */
    private static function pinned(Page $page): array
    {
        return array_keys(array_filter(self::days($page), static fn (string $html) => str_contains($html, 'class="pinned"')));
    }

    /** The address a redirect goes to, without the part a browser keeps to itself. */
    private static function path(Page $response): string
    {
        return explode('#', $response->redirectsTo() ?? self::fail("Not redirected: $response->body"))[0];
    }

    /** @param array<string, ?string> $dinners as they should still be */
    private function assertRefused(Page $response, array $dinners): void
    {
        $page = $this->browser->get(self::path($response));
        self::assertStringContainsString('changed since you opened it', $page->body);
        self::assertSame($dinners, self::dinners($page));
    }

    /** @return list<array{string, string, string, string}> the day, the meal replaced, "day" or "week", and when */
    private function rerolls(): array
    {
        // Only later suggestions use these, so no page shows them yet.
        $rows = self::database()->query(
            "SELECT rerolls.day, quick_meals.name, IF(whole_week, 'week', 'day'), rerolled_at
             FROM rerolls JOIN quick_meals ON meal_kind = 'quick-meal' AND quick_meals.id = meal_id
             ORDER BY rerolls.id"
        );
        return $rows->fetchAll(\PDO::FETCH_NUM);
    }
}
