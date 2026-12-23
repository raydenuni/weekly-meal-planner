<?php

declare(strict_types=1);

namespace MealPlanner\Tests;

/** The app's clock starts at noon UTC on Wednesday 4 March 2026. */
final class WeekPlanTest extends AppTestCase
{
    use PlansWeeks;

    private Browser $browser;

    protected function setUp(): void
    {
        parent::setUp();
        $this->browser = $this->openAppSignedIn();
    }

    public function testTheTimeZoneIsAskedForBeforeAnythingIsPlanned(): void
    {
        $this->addQuickMeals(8);

        foreach (['/', '/weeks/2026-03-09'] as $path) {
            $page = $this->browser->get($path);
            self::assertSame(200, $page->status);
            self::assertStringContainsString('<h1>Your time zone</h1>', $page->body);
            self::assertStringNotContainsString(' selected', $page->body);
            self::assertStringContainsString('<option value="America/New_York">America / New York</option>', $page->body);
        }
        self::assertSame(0, $this->countPlans());

        foreach (['', 'Mars/Olympus_Mons', '+01:00'] as $name) {
            $page = $this->browser->post('/time-zone', ['time_zone' => $name]);
            self::assertSame(422, $page->status);
            self::assertStringContainsString('Choose a time zone from the list.', $page->body);
        }

        $this->liveIn('America/New_York');
        self::assertCount(7, self::dinners($this->browser->get('/')));
        $settings = $this->browser->get('/time-zone')->body;
        self::assertStringContainsString('value="America/New_York" selected', $settings);
        self::assertStringContainsString('Wednesday 4 March, 07:00', $settings);
    }

    public function testNextWeekHasADinnerForEveryDayAndStaysTheSame(): void
    {
        $this->liveIn('Europe/London');
        $this->addQuickMeals(10);

        $page = $this->browser->get('/');
        $dinners = self::dinners($page);

        self::assertStringContainsString('<h1>Next week</h1>', $page->body);
        self::assertStringContainsString('9 to 15 March', $page->body);
        self::assertSame([
            'Monday 9 March', 'Tuesday 10 March', 'Wednesday 11 March', 'Thursday 12 March',
            'Friday 13 March', 'Saturday 14 March', 'Sunday 15 March',
        ], array_keys($dinners));
        self::assertCount(7, array_unique($dinners), 'No meal is planned twice.');
        self::assertStringContainsString('Always check the labels', $page->body);

        $other = new Browser($this->browser->address);
        $other->post('/sign-in', ['password' => self::PASSWORD]);
        $this->addQuickMeal('Dinner 11');
        self::assertSame($dinners, self::dinners($other->get('/')));
        self::assertSame($dinners, self::dinners($this->browser->get('/weeks/2026-03-09')));
    }

    public function testPeopleOpeningTheWeekAtTheSameMomentGetOnePlan(): void
    {
        $this->liveIn('Europe/London');
        $this->addQuickMeals(12);
        // PHP's built-in server answers one request at a time, so each person gets their own.
        $addresses = [$this->browser->address];
        for ($i = 0; $i < 4; $i++) {
            $addresses[] = $this->startApp($this->config);
        }

        foreach (['2026-03-04', '2026-03-11', '2026-03-18', '2026-03-25', '2026-04-01', '2026-04-08'] as $i => $date) {
            $this->setClock("$date 12:00");
            $plans = array_map(self::dinners(...), $this->getAtOnce($addresses, '/'));

            self::assertCount(7, $plans[0]);
            foreach ($plans as $plan) {
                self::assertSame($plans[0], $plan);
            }
            self::assertSame($i + 1, $this->countPlans());
        }
    }

    public function testAPlanIsRandomButASeedRepeatsIt(): void
    {
        $this->liveIn('Europe/London');
        $this->addQuickMeals(12);

        $this->changeSettings(['seed' => 1]);
        $first = $this->freshPlan();
        self::assertSame($first, $this->freshPlan());
        $this->changeSettings(['seed' => 2]);
        self::assertNotSame($first, $this->freshPlan());

        $this->changeSettings(['seed' => null]);
        $plans = [$this->freshPlan(), $this->freshPlan(), $this->freshPlan()];
        self::assertGreaterThan(1, count(array_unique($plans, SORT_REGULAR)));
    }

    public function testAMealRepeatsOnlyWhenThereAreTooFew(): void
    {
        $this->liveIn('Europe/London');
        $this->addQuickMeals(3);

        $dinners = array_values(self::dinners($this->browser->get('/')));

        self::assertCount(7, array_filter($dinners));
        $times = array_count_values($dinners);
        sort($times);
        self::assertSame([2, 2, 3], $times);
        for ($i = 1; $i < 7; $i++) {
            self::assertNotSame($dinners[$i - 1], $dinners[$i], 'Not on two days in a row.');
        }
    }

    public function testASingleMealFillsTheWeek(): void
    {
        $this->liveIn('Europe/London');
        $this->addQuickMeal('Beans on rice');

        self::assertSame(['Beans on rice'], array_values(array_unique(self::dinners($this->browser->get('/')))));
    }

    public function testWithoutMealsTheDaysAreEmptyAndFillOnceThereAreSome(): void
    {
        $this->liveIn('Europe/London');

        $page = $this->browser->get('/');
        self::assertSame([null], array_values(array_unique(self::dinners($page))));
        self::assertCount(7, self::dinners($page));
        self::assertStringContainsString('no meals to suggest yet', $page->body);

        $this->addQuickMeals(7);
        $page = $this->browser->get('/');
        self::assertCount(7, array_unique(array_filter(self::dinners($page))));
        self::assertStringNotContainsString('no meals to suggest', $page->body);
        self::assertSame(self::dinners($page), self::dinners($this->browser->get('/')));
    }

    public function testWhenEveryMealHasAnAllergenTheDaysAreEmptyAndThePageSaysWhy(): void
    {
        $this->liveIn('Europe/London');
        $this->addProfile('Robin', 'peanuts');
        $this->addQuickMeal('Noodle bowl', ['Rice noodles', 'Peanut butter']);

        $page = $this->browser->get('/');

        self::assertSame([null], array_values(array_unique(self::dinners($page))));
        self::assertStringContainsString('something a person here is allergic to', $page->body);
    }

    public function testRetiredQuickMealsArentSuggested(): void
    {
        $this->liveIn('Europe/London');
        $this->addQuickMeal('Tacos');
        $this->browser->post($this->addQuickMeal('Old pizza') . '/retire');

        self::assertSame(['Tacos'], array_values(array_unique(self::dinners($this->browser->get('/')))));
    }

    public function testAMealRetiredLaterStillShowsInThePlan(): void
    {
        $this->liveIn('Europe/London');
        $meal = $this->addQuickMeal("Mac & <b>cheese</b>");
        $this->browser->get('/');
        $this->browser->post("$meal/retire");

        $page = $this->browser->get('/');

        self::assertStringContainsString('Mac &amp; &lt;b&gt;cheese&lt;/b&gt;', $page->html);
        self::assertStringContainsString('Retired since it was planned', $page->body);
    }

    public function testAnAllergyAddedAfterwardsGivesAWarningOnTheDay(): void
    {
        $this->liveIn('Europe/London');
        $this->addQuickMeal('Satay', ['Rice', 'Cashew pieces']);
        for ($i = 1; $i <= 6; $i++) {
            $this->addQuickMeal("Dinner $i");
        }
        $before = $this->browser->get('/');
        self::assertStringNotContainsString('May not be safe', $before->body);

        $this->addProfile('Robin <3', 'Tree nuts');
        $page = $this->browser->get('/');

        self::assertSame(self::dinners($before), self::dinners($page));
        $day = array_search('Satay', self::dinners($page), true);
        foreach (self::days($page) as $name => $html) {
            self::assertSame($name === $day, str_contains($html, 'May not be safe for Robin <3: allergic to Tree nuts. Check Satay, Cashew pieces.'));
        }
        self::assertStringContainsString('Allergy warning for ' . explode(' ', $day)[0] . '.', $page->body);
        self::assertStringContainsString('Robin &lt;3', $page->html);
    }

    public function testAnIngredientAddedAfterwardsGivesAWarning(): void
    {
        $this->liveIn('Europe/London');
        $this->addProfile('Robin', 'sesame');
        $meal = $this->addQuickMeal('Rice bowl');
        self::assertStringNotContainsString('May not be safe', $this->browser->get('/')->body);

        $this->browser->post($meal, ['name' => 'Rice bowl', 'ingredient_name' => ['Rice', 'Tahini']]);

        self::assertStringContainsString('May not be safe for Robin: allergic to sesame. Check Tahini.', $this->browser->get('/')->body);
        // It holds for the plan of the week that has started too.
        $this->setClock('2026-03-11 12:00');
        self::assertStringContainsString('May not be safe for Robin', $this->browser->get('/weeks/2026-03-09')->body);
    }

    public function testTheCurrentWeekShowsThePlanMadeBeforeIt(): void
    {
        $this->liveIn('Europe/London');
        $this->addQuickMeals(12);
        $page = $this->browser->get('/weeks/2026-03-02');
        self::assertSame(200, $page->status);
        self::assertStringContainsString("There's no plan for this week.", $page->body);
        self::assertSame(0, $this->countPlans());

        $dinners = self::dinners($this->browser->get('/'));
        $this->setClock('2026-03-10 12:00');

        $next = $this->browser->get('/');
        self::assertStringContainsString('16 to 22 March', $next->body);
        self::assertStringContainsString('href="/weeks/2026-03-09">This week<', $next->body);
        $current = $this->browser->get('/weeks/2026-03-09');
        self::assertStringContainsString('<h1>This week</h1>', $current->body);
        self::assertSame($dinners, self::dinners($current));

        $this->setClock('2026-03-20 12:00');
        self::assertSame($dinners, self::dinners($this->browser->get('/weeks/2026-03-09')));
    }

    public function testEachWeekHasOneAddress(): void
    {
        $this->liveIn('Europe/London');

        self::assertSame('/weeks/2026-03-09', $this->browser->get('/weeks/2026-03-15')->redirectsTo());
        self::assertSame('/weeks/2026-12-28', $this->browser->get('/weeks/2027-01-01')->redirectsTo());
        foreach (['2026-02-30', '2026-13-01', '0000-00-00', '2026-03-16', '2026-02-23', '20260309', 'next'] as $date) {
            self::assertSame(404, $this->browser->get("/weeks/$date")->status, $date);
        }
        self::assertSame(0, $this->countPlans());
    }

    public function testTheWeekFollowsTheHouseholdsTimeZone(): void
    {
        $cases = [
            // Sunday evening in New York is already Monday in Auckland.
            ['2026-03-08 23:30', 'America/New_York', '9 to 15 March'],
            ['2026-03-08 23:30', 'Pacific/Auckland', '16 to 22 March'],
            // The clocks went forward in London that morning, so 23:30 UTC is half past midnight on Monday.
            ['2026-03-29 22:30', 'Europe/London', '30 March to 5 April'],
            ['2026-03-29 23:30', 'Europe/London', '6 to 12 April'],
            // They go back in New York on Sunday 1 November: Monday starts at 05:00 UTC instead of 04:00.
            ['2026-11-02 04:30', 'America/New_York', '2 to 8 November'],
            ['2026-11-02 05:30', 'America/New_York', '9 to 15 November'],
            ['2026-12-27 12:00', 'Europe/London', '28 December to 3 January'],
        ];
        foreach ($cases as [$now, $zone, $dates]) {
            $this->setClock($now);
            $this->browser->post('/sign-in', ['password' => self::PASSWORD]); // months pass between some of these
            $this->liveIn($zone);
            $page = $this->browser->get('/');
            self::assertStringContainsString($dates, $page->body, "$now $zone");
            self::assertCount(7, self::days($page));
        }
    }

    /** Next week's dinners, planned as if nobody had opened it before. @return array<string, ?string> */
    private function freshPlan(): array
    {
        self::database()->exec('DELETE FROM week_plan_dinners');
        self::database()->exec('DELETE FROM week_plans');
        return self::dinners($this->browser->get('/'));
    }

    private function countPlans(): int
    {
        return (int) self::database()->query('SELECT COUNT(*) FROM week_plans')->fetchColumn();
    }

    /**
     * @param list<string> $addresses
     * @return list<Page>
     */
    private function getAtOnce(array $addresses, string $path): array
    {
        $cookies = http_build_query($this->browser->cookies, arg_separator: '; ');
        $all = curl_multi_init();
        $requests = array_map(static function (string $address) use ($path, $cookies, $all) {
            $request = curl_init($address . $path);
            curl_setopt_array($request, [CURLOPT_RETURNTRANSFER => true, CURLOPT_COOKIE => $cookies]);
            curl_multi_add_handle($all, $request);
            return $request;
        }, $addresses);
        do {
            curl_multi_exec($all, $running);
            curl_multi_select($all, 0.1);
        } while ($running);
        return array_map(static function ($request) {
            self::assertSame(200, curl_getinfo($request, CURLINFO_RESPONSE_CODE));
            return new Page(['HTTP/1.1 200 OK'], curl_multi_getcontent($request));
        }, $requests);
    }
}
