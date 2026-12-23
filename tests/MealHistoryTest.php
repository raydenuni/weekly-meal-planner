<?php

declare(strict_types=1);

namespace MealPlanner\Tests;

/**
 * Approving plans, recording what was eaten and looking back. The app's clock starts at noon UTC on Wednesday
 * 4 March 2026, so next week starts on Monday 9 March.
 */
final class MealHistoryTest extends AppTestCase
{
    use PlansWeeks;
    use ChangesWeekDays;

    private Browser $browser;

    protected function setUp(): void
    {
        parent::setUp();
        $this->browser = $this->openAppSignedIn();
        $this->liveIn('Europe/London');
    }

    public function testAPlanStartsAsADraftAndCanBeApproved(): void
    {
        $this->addQuickMeals(10);
        $page = $this->browser->get('/');
        self::assertStringContainsString('Draft: not approved yet', $page->body);
        self::assertStringContainsString(">Approve next week's plan</button>", $page->body);

        $response = $this->approve();

        self::assertSame(self::WEEK . '#plan', $response->redirectsTo());
        $after = $this->browser->get('/');
        self::assertStringContainsString('Approved', $after->body);
        self::assertStringNotContainsString('Draft:', $after->body);
        self::assertStringNotContainsString(self::WEEK . '/approve', $after->html);
        self::assertSame(self::dinners($page), self::dinners($after));
    }

    public function testAnApprovedPlanCanStillBeChangedAndStaysApproved(): void
    {
        $this->addQuickMeals(10);
        $spare = $this->addQuickMeal('Lentil soup');
        $this->browser->get('/');
        $this->approve();

        $this->chooseFor(self::MONDAY, $spare);
        $this->mark(self::TUESDAY, 'eating-out');
        $this->move(self::MONDAY, self::WEDNESDAY);
        $this->rerollTheWeek();

        $page = $this->browser->get('/');
        self::assertSame('Lentil soup', self::dinners($page)['Wednesday 11 March']);
        self::assertStringContainsString('Approved', $page->body);
        self::assertStringNotContainsString('Draft:', $page->body);
    }

    public function testApprovingAPageFromBeforeAChangeIsRefused(): void
    {
        $this->addQuickMeals(10);
        $old = $this->browser->get('/');
        $this->mark(self::MONDAY, 'eating-out');

        $response = $this->browser->post(self::WEEK . '/approve', self::hidden($old, self::WEEK . '/approve'));

        self::assertStringContainsString('has changed since you opened it', $this->follow($response)->body);
        self::assertStringContainsString('Draft:', $this->browser->get('/')->body);
    }

    public function testANextWeekWithNothingInItIsNotOfferedForApproval(): void
    {
        $empty = $this->browser->get('/');

        self::assertStringContainsString('Some days are empty', $empty->body);
        self::assertStringNotContainsString('/approve"', $empty->html);

        $this->addQuickMeals(10);
        self::assertStringContainsString('/approve"', $this->browser->get('/')->html);
    }

    public function testAWeekWithEmptyDaysCanBeApprovedAndIsNotFilledAfterwards(): void
    {
        $this->browser->get('/');
        $this->mark(self::MONDAY, 'eating-out');
        self::assertStringContainsString('6 days have no dinner', $this->browser->get('/')->body);
        $this->approve();
        $this->addQuickMeals(10);

        $page = $this->browser->get('/');

        self::assertSame(array_fill(0, 7, null), array_values(self::dinners($page)));
        self::assertStringContainsString('Approved', $page->body);
        self::assertStringNotContainsString('open this page again', $page->body);
    }

    public function testMealsEatenLongestAgoComeFirstWhenThereAreTooFew(): void
    {
        [$soup, $pie, $curry] = [$this->addQuickMeal('Soup'), $this->addQuickMeal('Pie'), $this->addQuickMeal('Curry')];
        $this->browser->get('/');
        $this->planWeek([$soup, $pie, $curry, null, null, null, null]);
        $this->approve();

        // Monday 16 March: all of the week of 9 March has been eaten, curry latest.
        $this->setClock('2026-03-16 12:00');
        $first = array_values(self::dinners($this->browser->get('/')));

        self::assertSame(['Soup', 'Pie', 'Curry', 'Soup', 'Pie', 'Curry', 'Soup'], $first);
    }

    public function testDraftsNeverCountAsEaten(): void
    {
        $this->threeMealsEaten(approve: false);
        $this->setClock('2026-03-23 12:00');

        // With no history the order is random, so many weeks don't all start with the oldest planned.
        self::assertGreaterThan(1, count($this->firstDinnersOverSeeds('2026-03-30')));
    }

    public function testADayCountsOnceItHasPassedInTheHouseholdsTimeZone(): void
    {
        $soup = $this->addQuickMeal('Soup');
        $pie = $this->addQuickMeal('Pie');
        $this->browser->get('/');
        $this->planWeek([$soup, null, null, null, null, null, $pie]);
        $this->approve();
        $this->liveIn('Pacific/Auckland');

        // 11:30 UTC on Sunday 15 March is already Monday in Auckland, so Sunday's pie has been eaten, after the soup.
        $this->setClock('2026-03-15 11:30');
        self::assertSame('Soup', array_values(self::dinners($this->browser->get('/')))[0]);

        // In London it's still Sunday, so the pie hasn't been eaten and comes before the soup.
        $this->liveIn('Europe/London');
        self::assertSame('Pie', array_values(self::dinners($this->browser->get('/')))[0]);
    }

    public function testTodayDoesNotCountYet(): void
    {
        $soup = $this->addQuickMeal('Soup');
        $pie = $this->addQuickMeal('Pie');
        $this->browser->get('/');
        // Pie on Monday, soup on Tuesday.
        $this->planWeek([$pie, $soup, null, null, null, null, null]);
        $this->approve();
        $this->setClock('2026-03-09 12:00');
        // On Monday nothing has been eaten, so next week is drawn at random.
        self::assertCount(2, $this->firstDinnersOverSeeds('2026-03-16'));

        // On Tuesday pie has been eaten and soup, today's, hasn't.
        $this->setClock('2026-03-10 12:00');
        self::assertSame(['Soup'], $this->firstDinnersOverSeeds('2026-03-16'));
    }

    public function testADinnerCanBeSkippedAndTheSkipUndone(): void
    {
        $this->addQuickMeals(10);
        $this->browser->get('/');
        $this->approve();
        $this->setClock('2026-03-10 12:00');
        $planned = self::dinners($this->browser->get(self::WEEK))['Monday 9 March'];

        $page = $this->eatenPage(self::MONDAY);
        self::assertStringContainsString(">Monday's dinner was skipped</button>", $page->body);
        $response = $this->record($page, self::MONDAY, ['what' => 'skipped']);

        self::assertSame(self::WEEK . '#day-2026-03-09', $response->redirectsTo());
        self::assertStringContainsString('Skipped: not eaten', $this->dayText('Monday 9 March'));
        self::assertSame($planned, self::dinners($this->browser->get(self::WEEK))['Monday 9 March'], 'The plan stays.');

        $this->record($this->eatenPage(self::MONDAY), self::MONDAY, ['what' => 'planned']);
        self::assertStringNotContainsString('Skipped', $this->dayText('Monday 9 March'));
    }

    public function testADinnerCanBeReplacedWithAMealOrANote(): void
    {
        $this->addQuickMeals(10);
        $spare = $this->addQuickMeal('Lentil soup');
        $this->browser->get('/');
        $this->approve();
        $this->setClock('2026-03-10 12:00');
        $planned = self::dinners($this->browser->get(self::WEEK))['Monday 9 March'];

        $this->record($this->eatenPage(self::MONDAY), self::MONDAY, ['what' => 'meal', 'meal' => self::key($spare)]);
        self::assertStringContainsString('Ate instead: Lentil soup', $this->dayText('Monday 9 March'));
        self::assertSame($planned, self::dinners($this->browser->get(self::WEEK))['Monday 9 March']);

        $this->record($this->eatenPage(self::MONDAY), self::MONDAY, ['what' => 'note', 'note' => '  Toast <b>& beans  ']);
        $page = $this->browser->get(self::WEEK);
        self::assertStringContainsString('Ate instead: Toast <b>& beans', $page->body);
        self::assertStringNotContainsString('<b>', $page->html);
        self::assertStringNotContainsString('Ate instead: Lentil soup', $page->body);

        $this->record($this->eatenPage(self::MONDAY), self::MONDAY, ['what' => 'planned']);
        self::assertStringNotContainsString('Ate instead', $this->dayText('Monday 9 March'));
    }

    public function testWhatWasEatenOnADayWithoutADinnerCanBeRecorded(): void
    {
        $this->addQuickMeals(10);
        $this->browser->get('/');
        $this->mark(self::MONDAY, 'eating-out');
        $this->approve();
        $this->setClock('2026-03-10 12:00');

        $page = $this->eatenPage(self::MONDAY);
        self::assertStringNotContainsString('was skipped</button>', $page->body);
        $this->record($page, self::MONDAY, ['what' => 'note', 'note' => 'Sandwiches at home']);

        self::assertStringContainsString('Eating out', $this->dayText('Monday 9 March'));
        self::assertStringContainsString('Ate instead: Sandwiches at home', $this->dayText('Monday 9 March'));
    }

    public function testSkippedMealsDoNotCountAndReplacementsDo(): void
    {
        [$soup, $pie, $curry] = $this->threeMealsEaten(approve: true);
        // Soup was planned on Monday 9, pie on Tuesday 10, curry on Wednesday 11.
        $this->record($this->eatenPage(self::MONDAY), self::MONDAY, ['what' => 'meal', 'meal' => self::key($curry)]);
        $this->record($this->eatenPage(self::WEDNESDAY), self::WEDNESDAY, ['what' => 'skipped']);
        $this->setClock('2026-03-23 12:00');

        // Soup was never eaten, curry was on the 9th and pie on the 10th.
        self::assertSame(['Soup', 'Curry', 'Pie'], array_slice(array_values(self::dinners($this->browser->get('/'))), 0, 3));
    }

    public function testOnlyTodayAndDaysGoneByCanBeRecorded(): void
    {
        $this->addQuickMeals(10);
        $this->browser->get('/');
        $this->approve();
        self::assertStringNotContainsString('/eaten', $this->browser->get('/')->html);
        self::assertSame(403, $this->eatenPage(self::MONDAY)->status);
        self::assertSame(403, $this->browser->post(self::WEEK . '/days/' . self::MONDAY . '/eaten', ['what' => 'skipped'])->status);

        $this->setClock('2026-03-10 12:00');
        $html = $this->browser->get(self::WEEK)->html;
        self::assertStringContainsString(self::MONDAY . '/eaten', $html);
        self::assertStringContainsString(self::TUESDAY . '/eaten', $html);
        self::assertStringNotContainsString(self::WEDNESDAY . '/eaten', $html);
        self::assertStringContainsString("aria-label=\"Record what we ate on Monday\"", $html);
    }

    public function testRecordingFromAPageFromBeforeAChangeIsRefused(): void
    {
        $this->addQuickMeals(10);
        $this->browser->get('/');
        $this->approve();
        $this->setClock('2026-03-09 12:00');

        $old = $this->eatenPage(self::MONDAY);
        $this->mark(self::MONDAY, 'eating-out');
        $response = $this->record($old, self::MONDAY, ['what' => 'skipped']);
        self::assertStringContainsString('has changed since you opened it', $this->follow($response)->body);
        self::assertStringNotContainsString('Skipped', $this->dayText('Monday 9 March'));

        $old = $this->eatenPage(self::MONDAY);
        $this->record($this->eatenPage(self::MONDAY), self::MONDAY, ['what' => 'note', 'note' => 'Toast']);
        $response = $this->record($old, self::MONDAY, ['what' => 'note', 'note' => 'Porridge']);
        self::assertStringContainsString('has changed since you opened it', $this->follow($response)->body);
        self::assertStringContainsString('Toast', $this->dayText('Monday 9 March'));
    }

    public function testRerollingTheWeekLeavesRecordedDaysAlone(): void
    {
        $this->addQuickMeals(14);
        $this->browser->get('/');
        $this->setClock('2026-03-09 12:00');
        $before = self::dinners($this->browser->get(self::WEEK));
        $this->record($this->eatenPage(self::MONDAY), self::MONDAY, ['what' => 'skipped']);

        $this->rerollTheWeek();

        $after = self::dinners($this->browser->get(self::WEEK));
        self::assertSame($before['Monday 9 March'], $after['Monday 9 March']);
        self::assertNotSame($before['Tuesday 10 March'], $after['Tuesday 10 March']);
    }

    public function testASkippedOrReplacedDinnerDoesNotBecomeLeftovers(): void
    {
        $this->addQuickMeals(10);
        $spare = $this->addQuickMeal('Lentil soup');
        $this->browser->get('/');
        $planned = self::dinners($this->browser->get('/'))['Monday 9 March'];
        $this->mark(self::TUESDAY, 'leftovers');
        $this->setClock('2026-03-09 12:00');
        self::assertStringContainsString("$planned again, from Monday", $this->dayText('Tuesday 10 March'));

        $this->record($this->eatenPage(self::MONDAY), self::MONDAY, ['what' => 'skipped']);
        self::assertStringContainsString('its dinner was skipped', $this->dayText('Tuesday 10 March'));

        $this->record($this->eatenPage(self::MONDAY), self::MONDAY, ['what' => 'note', 'note' => 'Toast']);
        self::assertStringContainsString('something else was eaten', $this->dayText('Tuesday 10 March'));

        $this->record($this->eatenPage(self::MONDAY), self::MONDAY, ['what' => 'meal', 'meal' => self::key($spare)]);
        self::assertStringContainsString('Lentil soup again, from Monday', $this->dayText('Tuesday 10 March'));
    }

    public function testPastWeeksCanBeBrowsedNewestFirstWithMealsSinceRetired(): void
    {
        $meal = $this->addQuickMeal('Lentil soup');
        $this->browser->get('/');
        $this->approve();
        $this->setClock('2026-03-11 12:00');
        $this->browser->get('/');
        self::assertStringContainsString('href="/weeks"', $this->browser->get('/')->html);
        $this->setClock('2026-03-25 12:00');
        $this->browser->post("$meal/retire");

        $list = $this->browser->get('/weeks');

        self::assertSame(200, $list->status);
        self::assertMatchesRegularExpression('~16 to 22 March 2026.*9 to 15 March 2026~s', $list->body);
        self::assertStringContainsString('Never approved', $list->body);
        $week = $this->browser->get(self::WEEK);
        self::assertSame(array_fill(0, 7, 'Lentil soup'), array_values(self::dinners($week)));
        self::assertStringContainsString('Retired since it was planned', $week->body);
    }

    public function testAPastWeekCanBeApprovedLateAndThenRecorded(): void
    {
        $this->addQuickMeals(10);
        $this->browser->get('/');
        $this->setClock('2026-03-18 12:00');
        $page = $this->browser->get(self::WEEK);
        self::assertStringContainsString('never approved', $page->body);
        self::assertSame(403, $this->eatenPage(self::MONDAY)->status);
        self::assertStringNotContainsString('/eaten', $page->html);

        self::assertStringContainsString('href="' . self::WEEK . '/approve"', $page->html);
        $confirm = $this->browser->get(self::WEEK . '/approve');
        self::assertStringContainsString("can't be turned back into a draft", $confirm->body);
        $this->browser->post(self::WEEK . '/approve', self::hidden($confirm, self::WEEK . '/approve'));

        $page = $this->browser->get(self::WEEK);
        self::assertStringContainsString('Approved', $page->body);
        $this->record($this->eatenPage(self::MONDAY), self::MONDAY, ['what' => 'skipped']);
        self::assertStringContainsString('Skipped', $this->dayText('Monday 9 March'));
        // Its plan still can't be changed.
        self::assertSame(403, $this->browser->post(self::WEEK . '/days/' . self::MONDAY . '/mark', ['kind' => 'empty'])->status);
    }

    private function approve(string $week = self::WEEK): Page
    {
        return $this->browser->post("$week/approve", self::hidden($this->browser->get($week), "$week/approve"));
    }

    /**
     * Puts meals, or nothing, on Monday to Sunday of next week.
     *
     * @param list<?string> $meals
     */
    private function planWeek(array $meals): void
    {
        foreach ($meals as $i => $meal) {
            $day = sprintf('2026-03-%02d', 9 + $i);
            $meal === null ? $this->mark($day, 'empty') : $this->chooseFor($day, $meal);
        }
    }

    /**
     * Plans soup, pie and curry for Monday to Wednesday of 9 March, then moves to the Friday of that week.
     *
     * @return list<string>
     */
    private function threeMealsEaten(bool $approve): array
    {
        $meals = [$this->addQuickMeal('Soup'), $this->addQuickMeal('Pie'), $this->addQuickMeal('Curry')];
        $this->browser->get('/');
        $this->planWeek([...$meals, null, null, null, null]);
        if ($approve) {
            $this->approve();
        }
        $this->setClock('2026-03-13 12:00');
        return $meals;
    }

    /**
     * Drafts the week of $monday afresh under several seeds.
     *
     * @return list<string> the different dinners that its Monday got
     */
    private function firstDinnersOverSeeds(string $monday): array
    {
        $firsts = [];
        for ($seed = 1; $seed <= 12; $seed++) {
            self::database()->exec("DELETE FROM week_plan_dinners WHERE monday = '$monday'");
            self::database()->exec("DELETE FROM week_plans WHERE monday = '$monday'");
            $this->changeSettings(['seed' => $seed]);
            $firsts[array_values(self::dinners($this->browser->get('/')))[0]] = true;
        }
        $firsts = array_keys($firsts);
        sort($firsts);
        return $firsts;
    }

    private function eatenPage(string $day, string $week = self::WEEK): Page
    {
        return $this->browser->get("$week/days/$day/eaten");
    }

    /** @param array<string, string> $fields */
    private function record(Page $eatenPage, string $day, array $fields): Page
    {
        return $this->send($eatenPage, $day, 'eaten', $fields);
    }

    private static function key(string $meal): string
    {
        [, , $id] = explode('/', $meal);
        return "quick-meal-$id";
    }
}
