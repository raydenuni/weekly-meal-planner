<?php

declare(strict_types=1);

namespace MealPlanner\Tests;

/**
 * The kids' lunches in the week plan. The app's clock starts at noon UTC on Wednesday 4 March 2026, so next week
 * starts on Monday 9 March.
 */
final class KidsLunchTest extends AppTestCase
{
    use PlansWeeks;
    use PlansLunches;

    private const WEEK = '/weeks/2026-03-09';
    private const MONDAY = '2026-03-09';
    private const TUESDAY = '2026-03-10';
    private const WEEKDAYS = ['Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday'];
    private const GROUPS = ['main', 'fruit-veg', 'snack'];

    private Browser $browser;

    protected function setUp(): void
    {
        parent::setUp();
        $this->browser = $this->openAppSignedIn();
        $this->liveIn('Europe/London');
    }

    public function testEachWeekdayHasOneItemFromEachGroup(): void
    {
        $this->addItems(3, 3, 3);

        $page = $this->browser->get('/');

        $lunches = self::lunches($page);
        self::assertSame(self::WEEKDAYS, array_keys($lunches));
        foreach ($lunches as $lunch) {
            self::assertSame(self::GROUPS, array_keys($lunch));
            self::assertStringStartsWith('Main ', $lunch['main']);
            self::assertStringStartsWith('Fruit ', $lunch['fruit-veg']);
            self::assertStringStartsWith('Snack ', $lunch['snack']);
        }
        self::assertSame($lunches, self::lunches($this->browser->get('/')), 'Everyone sees the same lunches.');
        self::assertSame($lunches, self::lunches($this->browser->get(self::WEEK)));
    }

    public function testLunchesVaryThroughTheWeek(): void
    {
        $this->addItems(5, 3, 2);
        $page = $this->browser->get('/');

        for ($i = 0; $i < 6; $i++) {
            $lunches = self::lunches($page);
            self::assertCount(5, array_unique(array_column($lunches, 'main')));
            self::assertSame([1, 2, 2], self::counts($lunches, 'fruit-veg'));
            self::assertSame([2, 3], self::counts($lunches, 'snack'));
            foreach (self::GROUPS as $group) {
                $column = array_column($lunches, $group);
                for ($day = 1; $day < 5; $day++) {
                    self::assertNotSame($column[$day - 1], $column[$day], "$group on neighbouring days");
                }
            }
            $this->actOnLunches($page);
            $page = $this->browser->get('/');
        }
    }

    public function testTheSameWholeLunchIsNotRepeated(): void
    {
        $this->addItems(3, 3, 1);
        $page = $this->browser->get('/');

        for ($i = 0; $i < 8; $i++) {
            self::assertCount(5, array_unique(array_map(serialize(...), self::lunches($page))));
            $this->actOnLunches($page);
            $page = $this->browser->get('/');
        }
    }

    public function testItemsWithAnAllergenAreNeverSuggested(): void
    {
        $this->addProfile('Robin', 'peanuts');
        $this->addItems(2, 2, 2);
        $this->addLunchItem('snack', 'Peanut crackers');
        $this->addLunchItem('main', 'Satay wrap', ['Peanut butter' => '1 tbsp']);
        $page = $this->browser->get('/');

        for ($i = 0; $i < 8; $i++) {
            $items = array_merge(...array_values(array_map(array_values(...), self::lunches($page))));
            self::assertNotContains('Peanut crackers', $items);
            self::assertNotContains('Satay wrap', $items);
            $this->actOnLunches($page);
            $this->act($this->browser->get('/'), self::MONDAY, 'reroll');
            $page = $this->browser->get('/');
        }
    }

    public function testAnItemWithAnAllergenCanBeChosenAndIsMarked(): void
    {
        $this->addProfile('Robin <3', 'peanuts');
        $this->addItems(2, 2, 2);
        $this->addLunchItem('main', 'Satay <b>', ['Peanut butter' => '']);
        $page = $this->browser->get('/');

        $choices = $this->browser->get(self::WEEK . '/lunches/' . self::MONDAY);
        self::assertStringContainsString('May not be safe for Robin <3: allergic to peanuts. Check Satay <b>, Peanut butter.', $choices->body);
        self::assertStringContainsString('Satay &lt;b&gt;', $choices->html);

        $this->choose($page, self::MONDAY, 'Satay <b>');

        $page = $this->browser->get('/');
        self::assertSame('Satay <b>', self::lunches($page)['Monday']['main']);
        self::assertStringContainsString('May not be safe for Robin <3', self::days($page)['Monday 9 March']);
        self::assertStringNotContainsString('May not be safe', self::days($page)['Tuesday 10 March']);
        self::assertStringContainsString('Allergy warning for lunch on Monday.', $page->body);
        self::assertStringContainsString('Satay &lt;b&gt;', $page->html);
        self::assertStringContainsString('Robin &lt;3', $page->html);
    }

    public function testASavedLunchIsCheckedAgainWhenItsShown(): void
    {
        $robin = $this->addProfile('Robin');
        $this->addItems(1, 1, 1);
        $page = $this->browser->get('/');
        self::assertStringNotContainsString('May not be safe', $page->body);
        $before = self::lunches($page);

        $this->addAllergy($robin, 'snack');

        $page = $this->browser->get('/');
        self::assertSame($before, self::lunches($page));
        self::assertStringContainsString('May not be safe for Robin: allergic to snack. Check Snack 1.', self::days($page)['Friday 13 March']);
    }

    public function testALunchCanBePinnedAndUnpinned(): void
    {
        $this->addItems(6, 6, 6);
        $before = $this->browser->get('/');
        self::assertStringContainsString("aria-label=\"Pin Monday's lunch\"", $before->body);

        $response = $this->act($before, self::MONDAY, 'pin', ['pinned' => '1']);

        self::assertSame(self::WEEK . '#day-2026-03-09', $response->redirectsTo());
        $page = $this->browser->get('/');
        self::assertSame(['Monday 9 March'], self::pinnedLunches($page));
        self::assertNull(self::form($page, self::MONDAY, 'reroll'), 'A pinned lunch offers no reroll.');

        for ($i = 0; $i < 5; $i++) {
            $this->actOnLunches($page);
            $page = $this->browser->get('/');
            self::assertSame(self::lunches($before)['Monday'], self::lunches($page)['Monday']);
        }

        $this->act($page, self::MONDAY, 'pin', ['pinned' => '0']);
        $page = $this->browser->get('/');
        self::assertSame([], self::pinnedLunches($page));
        self::assertNotNull(self::form($page, self::MONDAY, 'reroll'));
    }

    public function testRerollingALunchChangesEveryPartAndNoOtherDay(): void
    {
        $this->addItems(7, 7, 7);
        $page = $this->browser->get('/');
        for ($i = 0; $i < 5; $i++) {
            $before = self::lunches($page);
            $response = $this->act($page, self::MONDAY, 'reroll');
            self::assertSame(self::WEEK . '#day-2026-03-09', $response->redirectsTo());
            $page = $this->browser->get('/');
            $after = self::lunches($page);
            foreach (self::GROUPS as $group) {
                self::assertNotSame($before['Monday'][$group], $after['Monday'][$group]);
                self::assertCount(5, array_unique(array_column($after, $group)));
            }
            self::assertSame(array_slice($before, 1), array_slice($after, 1));
        }
    }

    public function testRerollingWithoutAnotherItemSaysSo(): void
    {
        $this->addItems(1, 1, 1);
        $page = $this->browser->get('/');

        $response = $this->act($page, self::MONDAY, 'reroll');
        $after = $this->browser->get(self::path($response));
        self::assertStringContainsString("There's nothing else", self::days($after)['Monday 9 March']);
        self::assertSame(self::lunches($page), self::lunches($after));

        $after = $this->browser->get(self::path($this->actOnLunches($after)));
        self::assertStringContainsString('No lunch changed', $after->body);
    }

    public function testLunchAndDinnerRerollsLeaveEachOtherAlone(): void
    {
        $this->addQuickMeals(14);
        $this->addItems(6, 6, 6);
        $page = $this->browser->get('/');
        self::assertStringContainsString('>Reroll all unpinned dinners<', $page->html);
        self::assertStringContainsString('>Reroll all unpinned lunches<', $page->html);

        $this->actOnLunches($page);
        $this->act($this->browser->get('/'), self::MONDAY, 'reroll');
        $after = $this->browser->get('/');
        self::assertSame(self::dinners($page), self::dinners($after));
        self::assertNotSame(self::lunches($page), self::lunches($after));
        // Only dinners are recorded.
        self::assertSame(0, (int) self::database()->query('SELECT COUNT(*) FROM rerolls')->fetchColumn());

        preg_match('~action="' . self::WEEK . '/reroll".*?name="seen" value="(\w+)"~s', $after->html, $seen);
        $this->browser->post(self::WEEK . '/reroll', ['seen' => $seen[1]]);
        $later = $this->browser->get('/');
        self::assertNotSame(self::dinners($after), self::dinners($later));
        self::assertSame(self::lunches($after), self::lunches($later));
    }

    public function testOnePartCanBeChangedWithoutTouchingTheOthers(): void
    {
        $this->addItems(6, 6, 6);
        $page = $this->browser->get('/');
        $before = self::lunches($page);
        $new = $before['Monday']['fruit-veg'] === 'Fruit 1' ? 'Fruit 2' : 'Fruit 1';

        $response = $this->choose($page, self::MONDAY, $new);

        self::assertSame(self::WEEK . '#day-2026-03-09', $response->redirectsTo());
        $page = $this->browser->get('/');
        $expected = $before;
        $expected['Monday']['fruit-veg'] = $new;
        self::assertSame($expected, self::lunches($page));
        self::assertSame(['Monday 9 March'], self::pinnedLunches($page), 'What someone chose is pinned.');
    }

    public function testAnEmptyGroupIsSaidAndTheRestIsPlanned(): void
    {
        $this->addLunchItem('main', 'Wrap');
        $this->addLunchItem('fruit-veg', 'Apple');

        $page = $this->browser->get('/');

        self::assertSame(['main' => 'Wrap', 'fruit-veg' => 'Apple', 'snack' => null], self::lunches($page)['Monday']);
        self::assertStringContainsString('No snack', self::days($page)['Monday 9 March']);
        self::assertStringContainsString('there are no snacks on the list', $page->body);
        self::assertStringNotContainsString('there are no main items', $page->body);
    }

    public function testAnEmptyPartIsFilledLaterWithoutChangingTheOthers(): void
    {
        $this->addItems(5, 5, 0);
        $page = $this->browser->get('/');
        $this->act($page, self::MONDAY, 'pin', ['pinned' => '1']);
        $before = self::lunches($this->browser->get('/'));

        $this->addItems(0, 0, 2);
        $page = $this->browser->get('/');

        $after = self::lunches($page);
        foreach (self::WEEKDAYS as $day) {
            self::assertNotNull($after[$day]['snack']);
            self::assertSame($before[$day]['main'], $after[$day]['main']);
            self::assertSame($before[$day]['fruit-veg'], $after[$day]['fruit-veg']);
        }
        self::assertSame(['Monday 9 March'], self::pinnedLunches($page));
    }

    public function testAGroupRuledOutByAllergiesIsSaid(): void
    {
        $this->addProfile('Robin', 'peanuts');
        $this->addLunchItem('main', 'Wrap');
        $this->addLunchItem('snack', 'Peanut bar');

        $page = $this->browser->get('/');

        self::assertSame(['main' => 'Wrap', 'fruit-veg' => null, 'snack' => null], self::lunches($page)['Friday']);
        self::assertStringContainsString('every snack contains, or could contain', $page->body);
        self::assertStringContainsString('there are no fruit or veg on the list', $page->body);
    }

    public function testWithNoItemsTheWeekOnlyLinksToTheList(): void
    {
        $this->addQuickMeals(7);
        $page = $this->browser->get('/');

        self::assertSame([], self::lunches($page));
        self::assertStringContainsString('href="/lunch-items"', $page->html);
        self::assertStringNotContainsString("'s lunch", $page->body);
        self::assertStringNotContainsString('on the list', $page->body);
        self::assertStringNotContainsString('unpinned lunches', $page->body);
    }

    public function testARetiredItemStaysInAPlanButIsNotSuggestedAgain(): void
    {
        $this->addItems(1, 1, 1);
        $page = $this->browser->get('/');
        $this->browser->post($this->itemPath('Snack 1') . '/retire');

        $page = $this->browser->get('/');
        self::assertSame('Snack 1', self::lunches($page)['Monday']['snack']);
        self::assertStringContainsString('Retired since it was planned', self::days($page)['Monday 9 March']);

        $this->addLunchItem('snack', 'Raisins');
        $this->actOnLunches($page);
        self::assertSame(['Raisins'], array_unique(array_column(self::lunches($this->browser->get('/')), 'snack')));
    }

    public function testAnOldPageDoesntOverwriteSomeoneElsesChange(): void
    {
        $this->addItems(7, 7, 7);
        $old = $this->browser->get('/');
        $this->act($old, self::MONDAY, 'reroll');
        $now = self::lunches($this->browser->get('/'));

        foreach ([
            $this->act($old, self::MONDAY, 'reroll'),
            $this->act($old, self::MONDAY, 'pin', ['pinned' => '1']),
            $this->choose($old, self::MONDAY, $now['Tuesday']['main']),
            $this->actOnLunches($old),
        ] as $response) {
            $page = $this->browser->get(self::path($response));
            self::assertStringContainsString('changed since you opened it', $page->body);
            self::assertSame($now, self::lunches($page));
        }
        self::assertSame([], self::pinnedLunches($this->browser->get('/')));

        // Another day hasn't changed, so it can still be changed from the old page.
        $this->act($old, self::TUESDAY, 'reroll');
        self::assertNotSame($now['Tuesday'], self::lunches($this->browser->get('/'))['Tuesday']);
    }

    public function testALunchPinnedMeanwhileIsntRerolled(): void
    {
        $this->addItems(7, 7, 7);
        $old = $this->browser->get('/');
        $this->act($old, self::MONDAY, 'pin', ['pinned' => '1']);
        $seen = self::form($this->browser->get('/'), self::MONDAY, 'pin')['seen'];

        $response = $this->browser->post(self::WEEK . '/lunches/' . self::MONDAY . '/reroll', ['seen' => $seen]);

        self::assertStringContainsString("pinned, so it wasn't rerolled", $this->browser->get(self::path($response))->body);
        self::assertSame(self::lunches($old), self::lunches($this->browser->get('/')));
    }

    public function testPeopleRerollingAtTheSameMomentChangeTheLunchOnce(): void
    {
        $this->addItems(7, 7, 7);
        $page = $this->browser->get('/');

        $locations = $this->atOnce('POST', self::WEEK . '/lunches/' . self::MONDAY . '/reroll', self::form($page, self::MONDAY, 'reroll'));

        self::assertCount(3, array_filter($locations, static fn (string $location) => str_contains($location, 'stale')));
    }

    public function testPeopleOpeningNextWeekAtTheSameMomentGetOnePlan(): void
    {
        $this->addItems(5, 5, 5);

        $this->atOnce('GET', '/', []);

        self::assertSame(5, (int) self::database()->query('SELECT COUNT(*) FROM week_plan_lunches')->fetchColumn());
        self::assertCount(5, self::lunches($this->browser->get('/')));
    }

    public function testTheCurrentWeekCanBeChanged(): void
    {
        $this->addItems(7, 7, 7);
        $this->browser->get('/');
        $this->setClock('2026-03-11 12:00'); // Wednesday of that week.
        $page = $this->browser->get(self::WEEK);
        self::assertStringContainsString('>Reroll unpinned lunches from today<', $page->html);
        $before = self::lunches($page);

        $this->actOnLunches($page);

        $after = self::lunches($this->browser->get(self::WEEK));
        self::assertSame(array_slice($before, 0, 2), array_slice($after, 0, 2));
        foreach (['Wednesday', 'Thursday', 'Friday'] as $day) {
            self::assertNotSame($before[$day], $after[$day]);
        }
    }

    public function testTheCurrentWeekIsNotFilledByItselfButALunchCanBeChosen(): void
    {
        $this->browser->get('/');
        $this->setClock('2026-03-11 12:00');
        $this->addItems(2, 2, 2);

        $page = $this->browser->get(self::WEEK);
        self::assertSame(['main' => null, 'fruit-veg' => null, 'snack' => null], self::lunches($page)['Thursday']);

        $this->choose($page, '2026-03-12', 'Main 2');
        self::assertSame(
            ['main' => 'Main 2', 'fruit-veg' => null, 'snack' => null],
            self::lunches($this->browser->get(self::WEEK))['Thursday'],
        );
    }

    public function testAnApprovedPlanIsNotFilledByItselfButCanStillBeChanged(): void
    {
        $this->addItems(5, 5, 0);
        $page = $this->browser->get('/');
        $this->approve($page);
        $this->addItems(0, 0, 2);

        $page = $this->browser->get('/');
        self::assertStringContainsString('>Approved<', $page->html);
        self::assertSame([null], array_unique(array_column(self::lunches($page), 'snack')));
        self::assertStringNotContainsString('open this page again', $page->body);

        $this->actOnLunches($page);
        $page = $this->browser->get('/');
        self::assertNotContains(null, array_column(self::lunches($page), 'snack'));
        self::assertStringContainsString('>Approved<', $page->html);
    }

    public function testAPageFromBeforeALunchChangedCantApproveTheWeek(): void
    {
        $this->addItems(7, 7, 7);
        $old = $this->browser->get('/');
        $this->act($old, self::MONDAY, 'reroll');

        $page = $this->browser->get(self::path($this->approve($old)));

        self::assertStringContainsString('changed since you opened it', $page->body);
        self::assertStringContainsString('Draft: not approved yet', $page->body);
        $this->approve($page);
        self::assertStringContainsString('>Approved<', $this->browser->get('/')->html);
    }

    public function testAPastWeekCantBeApprovedFromBeforeItsLunchChanged(): void
    {
        $this->addItems(7, 7, 7);
        $old = $this->browser->get('/');
        $this->setClock('2026-03-17 12:00');
        $confirm = $this->browser->get(self::WEEK . '/approve');
        // Stands for a change made just before the week ended.
        self::database()->exec('UPDATE week_plan_lunches SET main_id = NULL');

        $page = $this->browser->get(self::path($this->approve($confirm)));

        self::assertStringContainsString('changed since you opened it', $page->body);
        $this->approve($this->browser->get(self::WEEK . '/approve'));
        self::assertStringContainsString('>Approved<', $this->browser->get(self::WEEK)->html);
        self::assertNotSame(self::lunches($old), self::lunches($this->browser->get(self::WEEK)));
    }

    public function testApprovingSaysThatLunchPartsAreMissing(): void
    {
        $this->addItems(2, 2, 0);

        $page = $this->browser->get('/');

        self::assertStringContainsString('5 lunches have a part missing.', $page->body);
        $this->addItems(0, 0, 1);
        self::assertStringNotContainsString('part missing', $this->browser->get('/')->body);
    }

    public function testAHouseholdWithoutLunchItemsIsntToldAboutLunchesWhenApproving(): void
    {
        $this->addQuickMeals(7);

        self::assertStringNotContainsString('part missing', $this->browser->get('/')->body);
    }

    public function testPastWeeksShowTheirLunchesAndCantBeChanged(): void
    {
        $this->addItems(7, 7, 7);
        $old = $this->browser->get('/');
        $this->setClock('2026-03-17 12:00');

        $page = $this->browser->get(self::WEEK);
        self::assertSame(self::lunches($old), self::lunches($page));
        self::assertStringNotContainsString('/lunches/', $page->html);
        self::assertSame(404, $this->browser->get(self::WEEK . '/lunches/' . self::MONDAY)->status);
        self::assertSame(403, $this->act($old, self::MONDAY, 'pin', ['pinned' => '1'])->status);
        self::assertSame(403, $this->act($old, self::MONDAY, 'reroll')->status);
        self::assertSame(403, $this->choose($old, self::MONDAY, 'Main 1')->status);
        self::assertSame(403, $this->actOnLunches($old)->status);
        self::assertSame(self::lunches($old), self::lunches($this->browser->get(self::WEEK)));
    }

    public function testThereAreNoWeekendLunches(): void
    {
        $this->addItems(3, 3, 3);
        $this->browser->get('/');

        foreach (['2026-03-14', '2026-03-15', '2026-03-16'] as $day) {
            self::assertSame(404, $this->browser->get(self::WEEK . "/lunches/$day")->status);
            self::assertSame(404, $this->browser->post(self::WEEK . "/lunches/$day/reroll")->status);
        }
    }

    private function addItems(int $mains, int $fruit, int $snacks): void
    {
        foreach ([['main', 'Main', $mains], ['fruit-veg', 'Fruit', $fruit], ['snack', 'Snack', $snacks]] as [$group, $word, $count]) {
            for ($i = 1; $i <= $count; $i++) {
                $this->addLunchItem($group, "$word $i");
            }
        }
    }

    /** @param array<string, string> $fields sent besides what the page's form holds */
    private function act(Page $page, string $day, string $action, array $fields = []): Page
    {
        $hidden = self::form($page, $day, $action) ?? self::fail("No $action form for $day.");
        return $this->browser->post(self::WEEK . "/lunches/$day/$action", $fields + $hidden);
    }

    private function actOnLunches(Page $page): Page
    {
        preg_match('~<form method="post" action="' . self::WEEK . '/lunches/reroll"[^>]*>(.*?)</form>~s', $page->html, $match)
            || self::fail('No form to reroll the lunches.');
        return $this->browser->post(self::WEEK . '/lunches/reroll', self::hidden($match[1]));
    }

    /** Sends the approval form of a week page, or of the page that confirms a past week. */
    private function approve(Page $page): Page
    {
        preg_match('~<form method="post" action="' . self::WEEK . '/approve">(.*?)</form>~s', $page->html, $match)
            || self::fail('No form to approve the week.');
        return $this->browser->post(self::WEEK . '/approve', self::hidden($match[1]));
    }

    private function choose(Page $page, string $day, string $name): Page
    {
        $seen = self::form($page, $day, 'pin')['seen']
            ?? self::form($page, $day, 'reroll')['seen']
            // A day with nothing on it has only its own page.
            ?? '..';
        $path = $this->itemPath($name);
        return $this->browser->post(self::WEEK . "/lunches/$day/choose", ['seen' => $seen, 'item' => basename($path)]);
    }

    /** @return ?array<string, string> the hidden fields of a lunch's form on the week page, or null without that form */
    private static function form(Page $page, string $day, string $action): ?array
    {
        $path = self::WEEK . "/lunches/$day/$action";
        return preg_match('~<form method="post" action="' . $path . '"[^>]*>(.*?)</form>~s', $page->html, $match)
            ? self::hidden($match[1])
            : null;
    }

    /** @return array<string, string> */
    private static function hidden(string $form): array
    {
        preg_match_all('~<input type="hidden" name="(\w+)" value="([^"]*)">~', $form, $matches);
        return array_combine($matches[1], $matches[2]);
    }

    /**
     * Sends the same request to four copies of the app at once.
     *
     * @param array<string, string> $fields
     * @return list<string> where each was sent on to
     */
    private function atOnce(string $method, string $path, array $fields): array
    {
        $addresses = [$this->browser->address];
        for ($i = 0; $i < 3; $i++) {
            $addresses[] = $this->startApp($this->config);
        }
        $cookies = http_build_query($this->browser->cookies, arg_separator: '; ');
        $all = curl_multi_init();
        $requests = [];
        foreach ($addresses as $address) {
            $requests[] = $request = curl_init($address . $path);
            curl_setopt_array($request, [
                CURLOPT_RETURNTRANSFER => true,
                CURLOPT_HEADER => true,
                CURLOPT_COOKIE => $cookies,
                CURLOPT_HTTPHEADER => ['Sec-Fetch-Site: same-origin'],
            ] + ($method === 'POST' ? [CURLOPT_POSTFIELDS => http_build_query($fields)] : []));
            curl_multi_add_handle($all, $request);
        }
        do {
            curl_multi_exec($all, $running);
            curl_multi_select($all, 0.1);
        } while ($running);

        return array_map(static function (\CurlHandle $request) use ($method) {
            self::assertSame($method === 'POST' ? 303 : 200, curl_getinfo($request, CURLINFO_RESPONSE_CODE));
            preg_match('~^Location: (\S+)~mi', (string) curl_multi_getcontent($request), $match);
            return $match[1] ?? '';
        }, $requests);
    }

    /**
     * @param array<string, array<string, ?string>> $lunches
     * @return list<int> how often each item in the group is used, lowest first
     */
    private static function counts(array $lunches, string $group): array
    {
        $counts = array_values(array_count_values(array_column($lunches, $group)));
        sort($counts);
        return $counts;
    }

    /** @return list<string> the days whose lunch is shown as pinned */
    private static function pinnedLunches(Page $page): array
    {
        return array_keys(array_filter(self::days($page), static fn (string $html) => str_contains($html, 'class="lunch-pinned"')));
    }

    /** The address a redirect goes to, without the part a browser keeps to itself. */
    private static function path(Page $response): string
    {
        return explode('#', $response->redirectsTo() ?? self::fail("Not redirected: $response->body"))[0];
    }
}
