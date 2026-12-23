<?php

declare(strict_types=1);

namespace MealPlanner\Tests;

/**
 * Which meals tend to be suggested, and the reasons given. Next week starts on Monday 9 March 2026.
 *
 * Tendencies are counted over many plans, each with its own fixed seed, so a test gives the same result every time.
 * They compare meals by a wide margin, because the weights are meant to be tuned.
 */
final class SuggestionsTest extends AppTestCase
{
    use ReviewsRecipes {
        setUp as private setUpRecipes;
    }
    use PlansWeeks;
    use ChangesWeekDays;

    protected function setUp(): void
    {
        $this->setUpRecipes();
        $this->liveIn('Europe/London');
    }

    public function testMealsPeopleLikeComeUpMoreAndDislikedOnesLess(): void
    {
        $people = [$this->addProfile('Ada'), $this->addProfile('Bo'), $this->addProfile('Cy')];
        $this->addQuickMeals(16);
        $this->rate($this->addQuickMeal('Loved'), $people, ['up', 'up', 'up']);
        $this->rate($this->addQuickMeal('Mixed'), $people, ['up', 'up', 'down']);
        $this->rate($this->addQuickMeal('Hated'), $people, ['down', 'down', 'down']);

        $times = self::times($this->plans(40));
        $unrated = array_sum(array_filter($times, static fn (string $name) => str_starts_with($name, 'Dinner'), ARRAY_FILTER_USE_KEY)) / 16;

        self::assertGreaterThan(1.4 * $unrated, $times['Loved']);
        self::assertLessThan(40, $times['Loved'], 'Not every week.');
        self::assertGreaterThan(0.2 * 40, $unrated, 'Meals without a rating get a fair chance.');
        self::assertLessThan(0.65 * $unrated, $times['Hated']);
        self::assertGreaterThan(0, $times['Hated'], 'It is never banned.');
        // One strong dislike shows, but doesn't decide.
        self::assertLessThan($times['Loved'], $times['Mixed']);
        self::assertGreaterThan($times['Hated'], $times['Mixed']);
    }

    public function testMealsPeopleLoveComeUpMoreThanOnesTheyGiveAThumbsUp(): void
    {
        $people = [$this->addProfile('Ada'), $this->addProfile('Bo')];
        $this->addQuickMeals(30);
        $this->rate($this->addQuickMeal('Loved'), $people, ['love', 'love']);
        $this->rate($this->addQuickMeal('Liked'), $people, ['up', 'up']);

        $plans = $this->plans(40);
        $times = self::times($plans);
        $unrated = array_sum(array_filter($times, static fn (string $name) => str_starts_with($name, 'Dinner'), ARRAY_FILTER_USE_KEY)) / 30;

        self::assertGreaterThan(1.25 * $times['Liked'], $times['Loved']);
        self::assertGreaterThan(1.2 * $unrated, $times['Liked'], 'A thumbs up still counts.');
        self::assertNotEmpty(preg_grep('~veryone loves it~', self::reasonsFor($plans, 'Loved')));
        self::assertNotEmpty(preg_grep('~veryone likes it~', self::reasonsFor($plans, 'Liked')));
    }

    public function testMealsWithLikedIngredientsComeUpMoreAndDislikedOnesLess(): void
    {
        $ada = $this->addProfile('Ada');
        $this->prefer($ada, 'like', 'eggplants');
        $this->prefer($ada, 'dislike', 'Olives');
        // None has a main ingredient that the planner compares, apart from the aubergines.
        for ($i = 1; $i <= 12; $i++) {
            $this->addQuickMeal("Dinner $i", ['Olive oil', 'Artichoke']);
        }
        $this->addQuickMeal('Aubergine one', ['Aubergines']);
        $this->addQuickMeal('Olive one', ['Green olives']);

        $plans = $this->plans(40);
        $times = self::times($plans);
        $plain = array_sum(array_filter($times, static fn (string $name) => str_starts_with($name, 'Dinner'), ARRAY_FILTER_USE_KEY)) / 12;

        self::assertGreaterThan(1.1 * $plain, $times['Aubergine one']);
        self::assertLessThan(0.85 * $plain, $times['Olive one']);
        self::assertGreaterThan(0, $times['Olive one']);
        $reasons = self::reasonsFor($plans, 'Aubergine one');
        self::assertStringContainsString('t has something you like in it: eggplants', $reasons[0]);
        self::assertStringNotContainsString('like', implode(self::reasonsFor($plans, 'Olive one')) . implode(self::reasonsFor($plans, 'Dinner 1')));
    }

    public function testMealsEatenLatelyOrOftenComeUpLess(): void
    {
        $lately = $this->addQuickMeal('Eaten lately');
        $long = $this->addQuickMeal('Eaten once long ago');
        $often = $this->addQuickMeal('Eaten often');
        $this->addQuickMeals(12);

        // Two meals were last eaten in the same week, but one of them five times in three weeks.
        $this->eatWeek('2026-03-04', [$often, null, $often]);
        $this->eatWeek('2026-03-11', [$often, null, $often]);
        $this->eatWeek('2026-03-18', [$often, $long]);
        $this->eatWeek('2026-04-15', [$lately]);
        $this->setClock('2026-04-22 12:00');

        $times = self::times($this->plans(40));
        self::assertLessThan(0.65 * $times['Eaten once long ago'], $times['Eaten lately'] ?? 0);
        self::assertLessThan($times['Eaten once long ago'], $times['Eaten often']);
        self::assertGreaterThan(0, $times['Eaten often']);
    }

    public function testDinnersStillToComeThisWeekAreUnlikelyNextWeek(): void
    {
        $this->addQuickMeals(16);
        $thisWeek = array_values(self::dinners($this->browser->get('/')));
        // On Monday nothing has been eaten yet, and the plan isn't approved.
        $this->setClock('2026-03-09 12:00');

        $plans = $this->plans(40, '2026-03-16');

        $again = array_sum(array_intersect_key(self::times($plans), array_flip($thisWeek)));
        self::assertLessThan(0.25 * 7 * 40, $again, 'By chance alone it would be 7 in 16.');
        $mondays = array_map(static fn (array $plan) => array_values($plan)[0]['meal'], $plans);
        self::assertLessThan(3, count(array_intersect($mondays, array_slice($thisWeek, 4))), "This weekend's dinners on Monday.");
    }

    public function testMealsRerolledAwayComeUpLessUntilItFades(): void
    {
        $this->addQuickMeals(14);
        $day = $this->addQuickMeal('Rerolled on its own');
        $week = $this->addQuickMeal('Rerolled with the week');
        $this->browser->get('/');
        // Two days in a row, as one day counts once.
        foreach (['2026-03-03', '2026-03-04'] as $date) {
            $this->setClock("$date 12:00");
            $this->plans(1);
            $this->put(self::MONDAY, $day);
            $this->rerollDay(self::MONDAY);
            $this->put(self::TUESDAY, $week);
            // Only Tuesday goes: the others are marked.
            foreach ([9, 11, 12, 13, 14, 15] as $other) {
                $this->mark(sprintf('2026-03-%02d', $other), 'empty');
            }
            $this->rerollTheWeek();
        }

        $times = self::times($this->plans(60));
        $others = array_sum(array_diff_key($times, ['Rerolled on its own' => 0, 'Rerolled with the week' => 0])) / 14;
        self::assertLessThan(0.6 * $others, $times['Rerolled on its own']);
        self::assertGreaterThan(0, $times['Rerolled on its own']);
        self::assertLessThan(0.85 * $times['Rerolled with the week'], $times['Rerolled on its own']);

        $this->setClock('2026-07-22 12:00');
        $this->plans(1, '2026-07-27');
        $later = self::times($this->plans(60, '2026-07-27'));
        self::assertGreaterThan(0.75 * array_sum($later) / 16, $later['Rerolled on its own']);
    }

    public function testRerollingManyTimesWhileBrowsingDoesntBuryAMeal(): void
    {
        $this->addQuickMeals(9);
        $browsed = $this->addQuickMeal('Browsed past');
        $this->plans(1);
        for ($i = 0; $i < 10; $i++) {
            $this->put(self::MONDAY, $browsed);
            $this->rerollDay(self::MONDAY);
        }

        self::assertGreaterThan(8, self::times($this->plans(40))['Browsed past']);
    }

    public function testQuickMealsAreFavouredOnWeeknightsOnly(): void
    {
        for ($i = 1; $i <= 6; $i++) {
            $this->recipe("Slow $i", false);
            $this->recipe("Fast $i", true);
        }
        $this->addQuickMeals(6);

        $weeknights = $weekends = [];
        $plans = $this->plans(50);
        foreach ($plans as $plan) {
            foreach ($plan as $day => ['meal' => $meal]) {
                $kind = explode(' ', $meal)[0];
                if (preg_match('~^S(atur|un)day~', $day)) {
                    $weekends[] = $kind;
                } else {
                    $weeknights[] = $kind;
                }
            }
        }
        $share = static fn (string $kind, array $days) => count(array_keys($days, $kind, true)) / count($days);
        self::assertLessThan(0.29, $share('Slow', $weeknights));
        self::assertGreaterThan(0.1, $share('Slow', $weeknights));
        self::assertGreaterThan(0.35, $share('Slow', $weekends));
        self::assertGreaterThan(1.15 * $share('Slow', $weeknights), $share('Fast', $weeknights));
        self::assertGreaterThan(1.15 * $share('Slow', $weeknights), $share('Dinner', $weeknights), 'Quick meals are quick too.');
        self::assertStringNotContainsString('quick', implode(self::reasonsFor($plans, 'Slow 1')));
        self::assertStringContainsString("t's quick to make", implode(self::reasonsFor($plans, 'Fast 1')));
    }

    public function testMainIngredientsVaryAcrossTheWeekPinnedDinnersIncluded(): void
    {
        foreach (['Spaghetti', 'Penne', 'Lasagne sheets', 'Macaroni', 'Fusilli', 'Linguine'] as $i => $pasta) {
            $this->addQuickMeal("P$i", [$pasta, 'Onion', 'Olive oil', 'Salt']);
        }
        foreach (['Lentils', 'Tofu', 'Mushrooms', 'Potatoes', 'Black beans', 'Cauliflower'] as $i => $other) {
            // What nearly every dinner has doesn't make two of them alike.
            $this->addQuickMeal("Q$i", [$other, 'Onion', 'Olive oil', 'Salt']);
        }
        $pinned = $this->addQuickMeal('Pinned bake', ['Penne']);
        $pastas = static fn (array $plan) => count(preg_grep('~^P\d~', array_column($plan, 'meal')));

        // By chance it would be six in thirteen, or 3.2 a week.
        self::assertLessThan(2.4, array_sum(array_map($pastas, $this->plans(40))) / 40);

        $this->chooseFor('2026-03-15', $pinned);
        $counts = [];
        for ($seed = 1; $seed <= 25; $seed++) {
            $this->changeSettings(['seed' => $seed]);
            $this->rerollTheWeek();
            $plan = self::plan($this->browser->get(self::WEEK));
            self::assertSame('Pinned bake', $plan['Sunday 15 March']['meal']);
            $counts[] = $pastas($plan);
        }
        self::assertLessThan(1.8, array_sum($counts) / 25, 'The pinned pasta counts.');
    }

    public function testRatingsStillCountWhenRerollingAWeekWithFewMealsToSpare(): void
    {
        $ada = $this->addProfile('Ada');
        for ($i = 1; $i <= 5; $i++) {
            $this->rate($this->addQuickMeal("Good $i"), [$ada], ['up']);
            $this->rate($this->addQuickMeal("Poor $i"), [$ada], ['down']);
        }
        $this->browser->get('/');
        $good = 0;
        for ($seed = 1; $seed <= 25; $seed++) {
            // Without the memory of the rerolls themselves.
            self::database()->exec('DELETE FROM rerolls');
            $this->changeSettings(['seed' => $seed]);
            $this->rerollTheWeek();
            $dinners = array_column(self::plan($this->browser->get(self::WEEK)), 'meal');
            self::assertCount(7, array_unique($dinners));
            $good += count(preg_grep('~^Good~', $dinners));
        }
        self::assertGreaterThan(4 * 25, $good, 'Evenly it would be 3.5 a week.');
    }

    public function testNothingWithAnAllergenIsSuggestedHoweverMuchItIsLiked(): void
    {
        $ada = $this->addProfile('Ada', 'peanuts');
        $this->prefer($ada, 'like', 'peanut butter');
        $this->addQuickMeals(8);
        $this->rate($this->addQuickMeal('Satay', ['Peanut butter']), [$ada], ['up']);

        self::assertArrayNotHasKey('Satay', self::times($this->plans(20)));
    }

    public function testEachSuggestionSaysWhyFromWhatMattered(): void
    {
        $people = [$this->addProfile('Ada'), $this->addProfile('Bo'), $this->addProfile('Cy'), $this->addProfile('Dee')];
        $stew = $this->addQuickMeal('Stew');
        $this->rate($stew, $people, ['up', 'down', 'up', 'up']);
        $this->rate($this->addQuickMeal('Curry'), $people, ['up', 'up', 'up', 'up']);
        $this->addQuickMeals(7);
        $this->eatWeek('2026-03-04', [$stew]);
        $this->setClock('2026-04-14 12:00'); // five weeks and a day after the stew

        $plans = $this->plans(12);

        $stews = self::reasonsFor($plans, 'Stew');
        self::assertNotEmpty($stews);
        self::assertNotEmpty(preg_grep('~veryone likes it~', self::reasonsFor($plans, 'Curry')));
        foreach ($plans as $plan) {
            foreach ($plan as $day => ['reason' => $reason]) {
                self::assertNotNull($reason, $day);
                self::assertDoesNotMatchRegularExpression('~Ada|Bo\b|Cy|Dee|dislike|thumbs down|hate~', $reason);
                self::assertLessThan(120, strlen($reason));
            }
        }
        self::assertStringNotContainsString('like it', implode(self::reasonsFor($plans, 'Dinner 1')), 'Nobody has rated it.');
    }

    public function testTheReasonSaysHowLongAgoAMealWasEatenOrThatItIsNew(): void
    {
        $people = [$this->addProfile('Ada'), $this->addProfile('Bo'), $this->addProfile('Cy')];
        $stew = $this->recipe('Stew', false);
        $this->rate($stew, $people, ['up', 'okay', 'up']);
        $this->recipe('Newcomer', false);
        $others = array_map(fn (int $i) => $this->addQuickMeal("Dinner $i"), range(1, 10));
        $this->eatWeek('2026-03-04', [$stew]);
        $this->eatWeek('2026-04-01', array_slice($others, 0, 5));
        $this->eatWeek('2026-04-08', array_slice($others, 5));
        $this->setClock('2026-04-14 12:00'); // five weeks and a day after the stew

        $plans = $this->plans(12);
        $stews = self::reasonsFor($plans, 'Stew');
        self::assertNotEmpty(preg_grep("~t's new to your meal history~", self::reasonsFor($plans, 'Newcomer')));

        self::assertNotEmpty($stews);
        foreach ($stews as $reason) {
            self::assertMatchesRegularExpression("~ou haven't had it for 5 weeks~", $reason);
        }
    }

    public function testWithNoRatingsOrHistoryTheReasonPromisesNothing(): void
    {
        for ($i = 1; $i <= 8; $i++) {
            $this->recipe("Bake $i", false);
        }

        $reasons = array_column(self::plan($this->browser->get('/')), 'reason');

        self::assertSame(['A lucky dip: nobody has rated it yet'], array_values(array_unique($reasons)));
    }

    public function testWithTooFewMealsTheReasonSaysSo(): void
    {
        $this->addQuickMeals(3);

        $reasons = array_values(array_column(self::plan($this->browser->get('/')), 'reason'));

        self::assertStringNotContainsString('only a few', implode(array_slice($reasons, 0, 3)));
        self::assertSame(['There are only a few meals to choose from, so some come up more than once'], array_values(array_unique(array_slice($reasons, 3))));
    }

    public function testAReasonMovesWithItsMealAndGoesWhenItIsReplaced(): void
    {
        $chosen = $this->addQuickMeal('Chosen');
        $this->addQuickMeals(8);
        $this->plans(1);
        // One that no other day can have.
        $reason = 'It adds flair';
        self::database()->exec("UPDATE week_plan_dinners SET reason = '$reason' WHERE day = '2026-03-09'");

        $this->move(self::MONDAY, self::TUESDAY);
        $plan = self::plan($this->browser->get(self::WEEK));
        self::assertSame($reason, $plan['Tuesday 10 March']['reason']);
        self::assertNotSame($reason, $plan['Monday 9 March']['reason']);

        $this->rerollDay(self::TUESDAY);
        $plan = self::plan($this->browser->get(self::WEEK));
        self::assertNotNull($plan['Tuesday 10 March']['reason']);
        self::assertNotSame($reason, $plan['Tuesday 10 March']['reason']);

        $this->chooseFor(self::TUESDAY, $chosen);
        self::assertNull(self::plan($this->browser->get(self::WEEK))['Tuesday 10 March']['reason'], 'A person chose it.');
        $this->mark(self::MONDAY, 'empty');
        self::assertStringNotContainsString('class="reason"', self::days($this->browser->get(self::WEEK))['Monday 9 March']);
        $this->mark(self::MONDAY, 'meal');
        self::assertNotNull(self::plan($this->browser->get(self::WEEK))['Monday 9 March']['reason']);
    }

    public function testWhatPeopleTypedIsEscapedInAReason(): void
    {
        $this->prefer($this->addProfile('Ada'), 'like', '<b>Okra</b> & dill');
        $this->addQuickMeal('Tagged', ['<b>Okra</b> & dill']);

        $html = $this->browser->get('/')->html;

        self::assertStringContainsString('t has something you like in it: &lt;b&gt;Okra&lt;/b&gt; &amp; dill', $html);
        self::assertStringNotContainsString('<b>Okra', $html);
    }

    /**
     * Drafts a week, which must be next week, afresh under seeds 1, 2 and so on.
     *
     * @return list<array<string, array{meal: ?string, reason: ?string}>>
     */
    private function plans(int $count, ?string $monday = null): array
    {
        $plans = [];
        for ($seed = 1; $seed <= $count; $seed++) {
            $monday ??= $this->nextMonday();
            self::database()->exec("DELETE FROM week_plan_dinners WHERE monday = '$monday'");
            self::database()->exec("DELETE FROM week_plans WHERE monday = '$monday'");
            $this->changeSettings(['seed' => $seed]);
            $plans[] = self::plan($this->browser->get('/'));
        }
        return $plans;
    }

    private function nextMonday(): string
    {
        preg_match('~action="/weeks/([\d-]+)/reroll"~', $this->browser->get('/')->html, $match) || self::fail('No plan.');
        return $match[1];
    }

    /** @return array<string, array{meal: ?string, reason: ?string}> by day, such as "Monday 9 March" */
    private static function plan(Page $page): array
    {
        $plan = [];
        $dinners = self::dinners($page);
        foreach (self::days($page) as $day => $html) {
            $plan[$day] = [
                'meal' => $dinners[$day],
                'reason' => preg_match('~class="reason">(.*?)</p>~s', $html, $match) ? $match[1] : null,
            ];
        }
        return $plan;
    }

    /** @return array<string, int> how often each meal was planned */
    private static function times(array $plans): array
    {
        return array_count_values(array_merge(...array_map(static fn (array $plan) => array_column($plan, 'meal'), $plans)));
    }

    /** @return list<string> */
    private static function reasonsFor(array $plans, string $meal): array
    {
        $dinners = array_merge(...array_map(array_values(...), $plans));
        return array_values(array_column(array_filter($dinners, static fn (array $dinner) => $dinner['meal'] === $meal), 'reason'));
    }

    /**
     * @param list<string> $people
     * @param list<string> $ratings
     */
    private function rate(string $meal, array $people, array $ratings): void
    {
        foreach ($people as $i => $person) {
            $response = $this->browser->post("$meal/ratings", ['profile' => basename($person), 'rating' => $ratings[$i]]);
            self::assertSame(303, $response->status, $response->body);
        }
    }

    private function prefer(string $person, string $kind, string $foods): void
    {
        self::assertSame(303, $this->browser->post("$person/preferences", ['kind' => $kind, 'ingredients' => $foods])->status);
    }

    /** Puts a meal on a day of the week of 9 March without a pin. */
    private function put(string $day, string $meal): void
    {
        $this->chooseFor($day, $meal);
        $this->browser->post(self::WEEK . "/days/$day/pin", self::hidden($this->browser->get(self::WEEK), self::WEEK . "/days/$day/pin"));
    }

    private function rerollDay(string $day): void
    {
        $path = self::WEEK . "/days/$day/reroll";
        $this->browser->post($path, self::hidden($this->browser->get(self::WEEK), $path));
    }

    /**
     * Plans the week after a date with these meals from Monday on and nothing else, and approves it.
     *
     * @param list<?string> $meals
     */
    private function eatWeek(string $date, array $meals): void
    {
        $this->setClock("$date 12:00");
        $monday = $this->nextMonday();
        $week = "/weeks/$monday";
        foreach (array_pad($meals, 7, null) as $i => $meal) {
            $day = date('Y-m-d', strtotime("$monday +$i days"));
            $meal === null ? $this->mark($day, 'empty', $week) : $this->chooseFor($day, $meal, $week);
        }
        $this->browser->post("$week/approve", self::hidden($this->browser->get($week), "$week/approve"));
    }

    private function recipe(string $name, bool $quick): string
    {
        $this->google->put(str_replace(' ', '-', $name), $name, "2 artichokes\n1 onion");
        $this->browser->post('/recipes/refresh');
        $address = $this->addressOf($name);
        $page = $this->browser->post("$address/review", ['type' => 'main'] + ($quick ? ['quick' => '1'] : []) + $this->form($address));
        self::assertSame(303, $page->status, $page->body);
        return $address;
    }
}
