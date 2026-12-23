<?php

declare(strict_types=1);

namespace MealPlanner\Tests;

/**
 * The lunches of adults who eat leftovers. The app's clock starts at noon UTC on Wednesday 4 March 2026, so next
 * week starts on Monday 9 March.
 */
final class LeftoverLunchTest extends AppTestCase
{
    use PlansWeeks;
    use ChangesWeekDays;

    private const THIS_WEEK = '/weeks/2026-03-02';
    private const SUNDAY_BEFORE = '2026-03-08';
    private const THURSDAY = '2026-03-12';
    private const FRIDAY = '2026-03-13';

    private Browser $browser;

    protected function setUp(): void
    {
        parent::setUp();
        $this->browser = $this->openAppSignedIn();
        $this->liveIn('Europe/London');
    }

    public function testAProfileStartsWithoutLeftoverLunchesAndCanBeMarked(): void
    {
        $alex = $this->addProfile('Alex');
        $this->addQuickMeals(10);
        self::assertStringNotContainsString('leftover-lunch', $this->browser->get('/')->html);
        self::assertStringNotContainsString('Leftover lunch', $this->browser->get('/')->body);
        self::assertStringNotContainsString('checked', $this->browser->get($alex)->html);

        $this->eatsLeftovers($alex);

        self::assertStringContainsString('checked', $this->browser->get($alex)->html);
        self::assertStringContainsString('Leftover lunch', $this->browser->get('/')->body);

        $this->eatsLeftovers($alex, false);
        self::assertStringNotContainsString('Leftover lunch', $this->browser->get('/')->body);
    }

    public function testEachWeekdayLunchIsTheDinnerOfTheNightBefore(): void
    {
        $this->adult('Alex');
        $this->adult('Sam');
        $this->addProfile('Robin');
        $this->addQuickMeals(10);
        $page = $this->browser->get('/');
        $dinners = array_values(self::dinners($page));

        $lunches = self::lunches($page);

        self::assertSame(['Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday'], array_keys($lunches));
        self::assertStringContainsString('Alex and Sam: no cooked dinner on Sunday', $lunches['Monday']);
        self::assertStringContainsString("Alex and Sam: $dinners[0] again, from Monday", $lunches['Tuesday']);
        self::assertStringContainsString("Alex and Sam: $dinners[3] again, from Thursday", $lunches['Friday']);
        self::assertStringNotContainsString('Robin', implode($lunches));
    }

    public function testALunchFollowsChangesToTheDinner(): void
    {
        $this->adult('Alex');
        $this->addQuickMeals(10);
        $soup = $this->addQuickMeal('Soup');
        $this->browser->get('/');

        $this->chooseFor(self::MONDAY, $soup);
        self::assertStringContainsString('Alex: Soup again, from Monday', $this->lunch('Tuesday'));

        $this->mark(self::MONDAY, 'eating-out');
        self::assertStringContainsString("no cooked dinner on Monday: it's eating out", $this->lunch('Tuesday'));
    }

    public function testMondayLooksBackToSundayOfThePreviousWeek(): void
    {
        $this->adult('Alex');
        $soup = $this->addQuickMeal('Soup');
        $this->setClock('2026-02-27 12:00');
        $this->browser->get('/');
        $this->setClock('2026-03-04 12:00');
        $this->chooseFor(self::SUNDAY_BEFORE, $soup, self::THIS_WEEK);
        $this->browser->get('/');

        self::assertStringContainsString('Alex: Soup again, from Sunday', $this->lunch('Monday'));

        $this->mark(self::SUNDAY_BEFORE, 'empty', self::THIS_WEEK);
        self::assertStringContainsString('no cooked dinner on Sunday: no dinner is planned', $this->lunch('Monday'));
    }

    public function testWithoutACookedDinnerItSaysWhyAndOffersAChoice(): void
    {
        $this->adult('Alex');
        $this->addQuickMeals(10);
        $this->browser->get('/');
        $this->mark(self::MONDAY, 'eating-out');
        $this->mark(self::TUESDAY, 'leftovers');
        $this->mark(self::WEDNESDAY, 'empty');

        self::assertStringContainsString("no cooked dinner on Sunday: there's no plan for it", $this->lunch('Monday'));
        self::assertStringContainsString("it's eating out", $this->lunch('Tuesday'));
        self::assertStringContainsString("it's leftovers too", $this->lunch('Wednesday'));
        self::assertStringContainsString('no dinner is planned', $this->lunch('Thursday'));
        self::assertStringContainsString('Choose lunch', $this->lunch('Thursday'));
        self::assertStringContainsString('aria-label="Choose lunch on Thursday for Alex"', $this->browser->get(self::WEEK)->html);
    }

    public function testASkippedOrReplacedDinnerCountsAsWhatReallyHappened(): void
    {
        $this->adult('Alex');
        [$soup, $pie, $curry] = [$this->addQuickMeal('Soup'), $this->addQuickMeal('Pie'), $this->addQuickMeal('Curry')];
        $this->browser->get('/');
        $this->chooseFor(self::MONDAY, $soup);
        $this->chooseFor(self::TUESDAY, $pie);
        $this->chooseFor(self::WEDNESDAY, $soup);
        $this->setClock('2026-03-12 12:00');

        $this->record(self::MONDAY, ['what' => 'skipped']);
        $this->record(self::TUESDAY, ['what' => 'meal', 'meal' => 'quick-meal-' . basename($curry)]);
        $this->record(self::WEDNESDAY, ['what' => 'note', 'note' => 'Chips']);

        self::assertStringContainsString('its dinner was skipped', $this->lunch('Tuesday'));
        self::assertStringContainsString('Curry again, from Tuesday', $this->lunch('Wednesday'));
        self::assertStringContainsString('something else was eaten', $this->lunch('Thursday'));
    }

    public function testADinnerOfLeftoversThatSharesTheLunchSaysToCheckThereIsEnough(): void
    {
        $this->adult('Alex');
        $this->addQuickMeals(10);
        $this->browser->get('/');
        self::assertStringNotContainsString('check there', $this->browser->get(self::WEEK)->body);

        $this->mark(self::TUESDAY, 'leftovers');

        self::assertStringContainsString("Dinner is the same leftovers, so check there's enough.", $this->lunch('Tuesday'));
    }

    public function testAMealOrANoteCanBeChosenAndStaysWhenDinnerChanges(): void
    {
        $this->adult('Alex');
        $this->adult('Sam');
        $soup = $this->addQuickMeal('Soup');
        $pie = $this->addQuickMeal('Pie');
        $toast = $this->addQuickMeal('Toast');
        $this->browser->get('/');
        $this->chooseFor(self::MONDAY, $soup);

        $response = $this->chooseLunch(self::TUESDAY, 'Alex', 'meal', $toast);
        self::assertSame(self::WEEK . '#day-2026-03-10', $response->redirectsTo());
        $this->chooseLunch(self::WEDNESDAY, 'Sam', 'note', ' Out with <friends> ');
        $this->chooseFor(self::MONDAY, $pie);
        $this->mark(self::TUESDAY, 'eating-out');

        $tuesday = $this->lunch('Tuesday');
        self::assertStringContainsString('Sam: Pie again, from Monday', $tuesday);
        self::assertStringContainsString('Alex: Toast (chosen)', $tuesday);
        self::assertStringContainsString('Sam: Out with <friends> (chosen)', $this->lunch('Wednesday'));
        self::assertStringContainsString('Out with &lt;friends&gt;', $this->browser->get(self::WEEK)->html);
        self::assertStringContainsString('Alex: no cooked dinner', $this->lunch('Wednesday'));
    }

    public function testAChoiceCanBeUndoneToGoBackToLeftovers(): void
    {
        $this->adult('Alex');
        $soup = $this->addQuickMeal('Soup');
        $toast = $this->addQuickMeal('Toast');
        $this->browser->get('/');
        $this->chooseFor(self::MONDAY, $soup);
        $this->chooseLunch(self::TUESDAY, 'Alex', 'meal', $toast);

        $page = $this->lunchPage(self::TUESDAY);
        self::assertStringContainsString('Back to leftovers for Alex on Tuesday', $page->body);
        $this->chooseLunch(self::TUESDAY, 'Alex', 'leftovers');

        self::assertStringContainsString('Alex: Soup again, from Monday', $this->lunch('Tuesday'));
    }

    public function testBlankNotesAndUnknownMealsAreRefused(): void
    {
        $this->adult('Alex');
        $this->addQuickMeals(3);
        $this->browser->get('/');

        $blank = $this->follow($this->chooseLunch(self::TUESDAY, 'Alex', 'note', '   '));
        self::assertStringContainsString('200 characters or fewer', $blank->body);
        $unknown = $this->follow($this->chooseLunch(self::TUESDAY, 'Alex', 'meal', '/quick-meals/999'));
        self::assertStringContainsString("That meal can't be chosen", $unknown->body);
        self::assertStringNotContainsString('(chosen)', $this->browser->get(self::WEEK)->body);
    }

    public function testAPageFromBeforeSomeoneElsesChoiceIsRefused(): void
    {
        $this->adult('Alex');
        $this->addQuickMeals(3);
        $this->browser->get('/');
        $old = $this->lunchPage(self::TUESDAY);
        $this->chooseLunch(self::TUESDAY, 'Alex', 'note', 'First');

        $response = $this->chooseLunch(self::TUESDAY, 'Alex', 'note', 'Second', $old);

        self::assertStringContainsString('has changed since you opened it', $this->follow($response)->body);
        self::assertStringContainsString('Alex: First (chosen)', $this->lunch('Tuesday'));
    }

    public function testAllergiesOfThePeopleEatingAreShownForLeftoversAndChoices(): void
    {
        $this->adult('Alex');
        $sam = $this->adult('Sam');
        $this->addProfile('Robin <3', 'rice');
        $satay = $this->addQuickMeal('Satay', ['Peanut butter']);
        $toast = $this->addQuickMeal('Toast', ['Bread']);
        $this->browser->get('/');
        $this->chooseFor(self::MONDAY, $satay);
        self::assertStringNotContainsString('May not be safe', $this->lunch('Tuesday'));

        // Added after the dinner was planned.
        $this->addAllergy($sam, 'peanuts');

        self::assertStringContainsString('May not be safe for Sam: allergic to peanuts.', $this->lunch('Tuesday'));
        self::assertStringContainsString('Allergy warning for leftover lunch on Tuesday', $this->browser->get(self::WEEK)->body);

        $this->chooseLunch(self::TUESDAY, 'Sam', 'meal', $toast);
        self::assertStringNotContainsString('May not be safe', $this->lunch('Tuesday'));
        self::assertStringContainsString('Satay (check: allergic to peanuts)', $this->lunchPage(self::WEDNESDAY)->body);

        $this->chooseLunch(self::WEDNESDAY, 'Sam', 'meal', $satay);
        self::assertStringContainsString('May not be safe for Sam', $this->lunch('Wednesday'));
    }

    public function testLunchesArePartOfWhatApprovalCovers(): void
    {
        $alex = $this->adult('Alex');
        $this->addQuickMeals(10);
        $old = $this->browser->get('/');
        $this->chooseLunch(self::TUESDAY, 'Alex', 'note', 'Soup at work');

        $response = $this->browser->post(self::WEEK . '/approve', self::hidden($old, self::WEEK . '/approve'));
        self::assertStringContainsString('has changed since you opened it', $this->follow($response)->body);

        $old = $this->browser->get('/');
        $this->eatsLeftovers($alex, false);
        $response = $this->browser->post(self::WEEK . '/approve', self::hidden($old, self::WEEK . '/approve'));
        self::assertStringContainsString('has changed since you opened it', $this->follow($response)->body);

        $this->eatsLeftovers($alex);
        $this->approve();
        self::assertStringContainsString('Approved', $this->browser->get('/')->body);

        // An approved plan can still be changed.
        $this->chooseLunch(self::WEDNESDAY, 'Alex', 'note', 'Picnic');
        self::assertStringContainsString('Picnic', $this->lunch('Wednesday'));
        self::assertStringContainsString('Approved', $this->browser->get('/')->body);
    }

    public function testAPastWeekShowsOnlyWhatWasChosenAndCannotBeChanged(): void
    {
        $alex = $this->adult('Alex');
        $sam = $this->adult('Sam');
        $this->addQuickMeals(10);
        $this->browser->get('/');
        $open = $this->lunchPage(self::TUESDAY);
        $this->chooseLunch(self::TUESDAY, 'Alex', 'note', 'Picnic');
        $this->chooseLunch(self::TUESDAY, 'Sam', 'note', 'Canteen');
        $this->setClock('2026-03-17 12:00');
        $this->eatsLeftovers($alex, false);
        $this->browser->post("$sam/remove");
        $this->adult('Jo');

        $page = $this->browser->get(self::WEEK);

        self::assertSame(['Tuesday'], array_keys(self::lunches($page)));
        self::assertStringContainsString('Alex: Picnic (chosen)', self::lunches($page)['Tuesday']);
        self::assertStringNotContainsString('Sam', self::lunches($page)['Tuesday']);
        self::assertStringNotContainsString('Jo', self::lunches($page)['Tuesday']);
        self::assertStringNotContainsString('/adult-lunches/', $page->html);
        self::assertSame(403, $this->chooseLunch(self::TUESDAY, 'Alex', 'note', 'Late', $open)->status);
        self::assertSame(404, $this->lunchPage(self::TUESDAY)->status);
    }

    public function testApprovingAPastWeekCoversLunches(): void
    {
        $this->adult('Alex');
        $this->addQuickMeals(10);
        $this->browser->get('/');
        $this->setClock('2026-03-17 12:00');

        $confirm = $this->browser->get(self::WEEK . '/approve');
        $this->browser->post(self::WEEK . '/approve', self::hidden($confirm, self::WEEK . '/approve'));

        self::assertStringContainsString('Approved', $this->browser->get(self::WEEK)->body);
    }

    public function testLunchesDoNotCountAsMealsEaten(): void
    {
        $this->adult('Alex');
        [$soup, $pie] = [$this->addQuickMeal('Soup'), $this->addQuickMeal('Pie')];
        $this->browser->get('/');
        foreach (array_keys(self::dinners($this->browser->get('/'))) as $i => $unused) {
            $this->mark('2026-03-' . str_pad((string) (9 + $i), 2, '0', STR_PAD_LEFT), 'empty');
        }
        $this->chooseFor(self::MONDAY, $soup);
        $this->chooseFor(self::TUESDAY, $pie);
        $this->chooseLunch(self::WEDNESDAY, 'Alex', 'meal', $soup);
        $this->approve();
        $this->setClock('2026-03-16 12:00');

        // Soup was eaten before pie, so it comes first; the later soup lunch doesn't change that.
        self::assertSame('Soup', array_values(self::dinners($this->browser->get('/')))[0]);
    }

    private function adult(string $name): string
    {
        $profile = $this->addProfile($name);
        $this->eatsLeftovers($profile);
        return $profile;
    }

    private function eatsLeftovers(string $profile, bool $eats = true): void
    {
        $response = $this->browser->post("$profile/leftover-lunches", $eats ? ['eats' => '1'] : []);
        self::assertSame("$profile#lunch", $response->redirectsTo());
    }

    private function approve(): void
    {
        $page = $this->browser->get(self::WEEK);
        $this->browser->post(self::WEEK . '/approve', self::hidden($page, self::WEEK . '/approve'));
    }

    private function record(string $day, array $fields): void
    {
        $path = self::WEEK . "/days/$day/eaten";
        $this->browser->post($path, $fields + self::hidden($this->browser->get($path), $path));
    }

    private function lunchPage(string $day): Page
    {
        return $this->browser->get(self::WEEK . "/adult-lunches/$day");
    }

    /**
     * Sends one of a person's forms on the page for a day's lunch. $what is "meal", "note" or "leftovers", and $value
     * the meal's address or the note.
     */
    private function chooseLunch(string $day, string $person, string $what, string $value = '', ?Page $page = null): Page
    {
        $page ??= $this->lunchPage($day);
        preg_match('~<section id="person-(\d+)">\s*<h2>' . $person . '</h2>~', $page->html, $section) || self::fail("No $person.");
        $path = self::WEEK . "/adult-lunches/$day/$section[1]";
        if ($what === 'meal') {
            [, $list, $id] = explode('/', $value);
            $value = ($list === 'recipes' ? 'recipe' : 'quick-meal') . "-$id";
        }
        $fields = $what === 'leftovers' ? ['what' => $what] : ['what' => $what, $what => $value];
        return $this->browser->post($path, $fields + self::hidden($page, $path));
    }

    /** What the week page says about a day's leftover lunch. */
    private function lunch(string $day): string
    {
        return self::lunches($this->browser->get(self::WEEK))[$day] ?? self::fail("No lunch on $day.");
    }

    /** @return array<string, string> the text of each day's leftover lunch, by the name of the day */
    private static function lunches(Page $page): array
    {
        // From the page as sent, so that typed angle brackets aren't taken for tags.
        preg_match_all('~<h2>(\w+) <span class="date">[^<]+</span></h2>(.*?)</li>~s', $page->html, $days, PREG_SET_ORDER);
        $lunches = [];
        foreach ($days as [, $day, $html]) {
            if (preg_match('~<div class="leftover-lunch[^"]*">(.*?)</div>~s', $html, $match)) {
                $text = html_entity_decode(strip_tags($match[1]), ENT_QUOTES | ENT_HTML5);
                $lunches[$day] = trim(preg_replace('~\s+~', ' ', $text));
            }
        }
        return $lunches;
    }
}
