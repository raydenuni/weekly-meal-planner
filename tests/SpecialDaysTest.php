<?php

declare(strict_types=1);

namespace MealPlanner\Tests;

/**
 * Days marked as eating out, leftovers or empty. The app's clock starts at noon UTC on Wednesday 4 March 2026,
 * so next week starts on Monday 9 March.
 */
final class SpecialDaysTest extends AppTestCase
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

    public function testADayCanBeMarkedAsEachKindOfSpecialDay(): void
    {
        $this->addQuickMeals(10);
        $this->browser->get('/');
        $page = $this->dayPage(self::MONDAY);
        self::assertStringContainsString('>Eating out on Monday</button>', $page->body);
        self::assertStringContainsString('>Leftovers on Monday</button>', $page->body);
        self::assertStringContainsString('>No dinner on Monday</button>', $page->body);

        foreach (['eating-out' => 'Eating out', 'leftovers' => 'Leftovers', 'empty' => 'No dinner planned'] as $kind => $shown) {
            $response = $this->mark(self::MONDAY, $kind);

            self::assertSame(self::WEEK . '#day-2026-03-09', $response->redirectsTo());
            self::assertStringContainsString($shown, $this->dayText('Monday 9 March'));
            self::assertNull(self::dinners($this->browser->get('/'))['Monday 9 March']);
            self::assertStringNotContainsString('No dinner suggested', $this->dayText('Monday 9 March'));
        }
        self::assertStringNotContainsString('Some days are empty', $this->browser->get('/')->body);
    }

    public function testRerollsAndLaterVisitsLeaveMarkedDaysAlone(): void
    {
        $this->addQuickMeals(10);
        $this->browser->get('/');
        $this->mark(self::MONDAY, 'eating-out');
        $this->mark(self::TUESDAY, 'empty');

        $page = $this->browser->get('/');
        self::assertStringNotContainsString(self::WEEK . '/days/' . self::MONDAY . '/reroll', $page->html);
        self::assertStringNotContainsString(self::WEEK . '/days/' . self::MONDAY . '/pin', $page->html);
        $this->rerollTheWeek();

        self::assertStringContainsString('Eating out', $this->dayText('Monday 9 March'));
        self::assertStringContainsString('No dinner planned', $this->dayText('Tuesday 10 March'));
        self::assertNotNull(self::dinners($this->browser->get('/'))['Wednesday 11 March']);
    }

    public function testTheServerWontRerollAMarkedDay(): void
    {
        $this->addQuickMeals(10);
        $this->browser->get('/');
        $this->mark(self::MONDAY, 'eating-out');
        $seen = self::hidden($this->dayPage(self::MONDAY), self::WEEK . '/days/' . self::MONDAY . '/choose');

        $response = $this->browser->post(self::WEEK . '/days/' . self::MONDAY . '/reroll', $seen);

        self::assertStringContainsString("isn't rerolled", $this->follow($response)->body);
        self::assertStringContainsString('Eating out', $this->dayText('Monday 9 March'));
    }

    public function testAMarkedDayCanBeGivenASuggestionOrAChosenMealAgain(): void
    {
        $this->addQuickMeals(10);
        $this->browser->get('/');
        $this->mark(self::MONDAY, 'eating-out');
        self::assertStringContainsString('>Suggest a dinner for Monday</button>', $this->dayPage(self::MONDAY)->body);

        $this->mark(self::MONDAY, 'meal');

        $dinners = self::dinners($this->browser->get('/'));
        self::assertNotNull($dinners['Monday 9 March']);
        self::assertCount(7, array_unique($dinners), 'The suggestion is one not already in the week.');

        $this->mark(self::MONDAY, 'leftovers');
        $this->chooseFor(self::MONDAY, '/quick-meals/3');
        self::assertSame('Dinner 3', self::dinners($this->browser->get('/'))['Monday 9 March']);
        self::assertStringNotContainsString('Leftovers', $this->dayText('Monday 9 March'));
    }

    public function testAMarkedDayCanBeMoved(): void
    {
        $this->addQuickMeals(10);
        $before = self::dinners($this->browser->get('/'));
        $this->mark(self::MONDAY, 'eating-out');
        self::assertStringContainsString('Tuesday: ', $this->dayPage(self::MONDAY)->body);

        $this->move(self::MONDAY, self::TUESDAY);

        self::assertStringContainsString('Eating out', $this->dayText('Tuesday 10 March'));
        self::assertSame($before['Tuesday 10 March'], self::dinners($this->browser->get('/'))['Monday 9 March']);
    }

    public function testLeftoversSayWhatWasCookedTheNightBefore(): void
    {
        $this->addQuickMeal('Chilli <hot>');
        $this->browser->get('/');
        $this->mark(self::TUESDAY, 'leftovers');

        self::assertStringContainsString('Chilli &lt;hot&gt;</a> again, from Monday', $this->browser->get('/')->html);
        self::assertNull(self::dinners($this->browser->get('/'))['Tuesday 10 March']);

        // It follows changes to that dinner.
        $this->addQuickMeal('Tacos');
        $this->chooseFor(self::MONDAY, '/quick-meals/2');
        self::assertStringContainsString('Tacos again, from Monday', $this->dayText('Tuesday 10 March'));
    }

    public function testLeftoversSayWhenNothingWasCookedTheNightBefore(): void
    {
        $this->addQuickMeals(8);
        $this->browser->get('/');
        $this->mark(self::WEDNESDAY, 'leftovers');

        foreach (['eating-out' => "it's eating out", 'empty' => 'no dinner is planned', 'leftovers' => "it's leftovers too"] as $kind => $why) {
            $this->mark(self::TUESDAY, $kind);
            $text = $this->dayText('Wednesday 11 March');
            self::assertStringContainsString("Nothing is being cooked on Tuesday: $why.", html_entity_decode($text, ENT_QUOTES | ENT_HTML5));
            self::assertStringNotContainsString('again, from', $text);
        }
    }

    public function testMondaysLeftoversComeFromSundayOfTheWeekBefore(): void
    {
        $this->addQuickMeal('Tacos');
        $this->browser->get('/');
        $this->mark(self::MONDAY, 'leftovers');
        self::assertStringContainsString('Nothing is being cooked on Sunday: there\'s no plan for it.', html_entity_decode($this->dayText('Monday 9 March'), ENT_QUOTES | ENT_HTML5));

        $this->setClock('2026-03-11 12:00'); // Next week now starts on Monday 16 March.
        $next = '/weeks/2026-03-16';
        $this->browser->get('/');
        $this->mark('2026-03-16', 'leftovers', $next);

        self::assertStringContainsString('Tacos again, from Sunday', $this->dayText('Monday 16 March', $next));
    }

    public function testLeftoversWarnAboutAnAllergenInWhatIsEatenAgain(): void
    {
        $this->addQuickMeal('Satay', ['Peanut butter']);
        $this->browser->get('/');
        $this->mark(self::TUESDAY, 'leftovers');
        $this->addProfile('Robin', 'peanuts');

        self::assertStringContainsString('May not be safe for Robin', $this->dayText('Tuesday 10 March'));
    }

    public function testAnOldPageDoesntOverwriteSomeoneElsesMark(): void
    {
        $this->addQuickMeals(10);
        $this->browser->get('/');
        $old = $this->dayPage(self::MONDAY);
        $this->mark(self::MONDAY, 'eating-out');

        foreach ([['mark', ['kind' => 'empty']], ['choose', ['meal' => 'quick-meal-1']]] as [$action, $fields]) {
            $response = $this->send($old, self::MONDAY, $action, $fields);
            self::assertStringContainsString('changed since you opened it', $this->follow($response)->body);
        }
        self::assertStringContainsString('Eating out', $this->dayText('Monday 9 March'));
    }

    public function testOnlyKnownKindsOfDayAreAccepted(): void
    {
        $this->addQuickMeals(8);
        $this->browser->get('/');

        self::assertSame(404, $this->mark(self::MONDAY, 'holiday')->status);
        self::assertNotNull(self::dinners($this->browser->get('/'))['Monday 9 March']);
    }
}
