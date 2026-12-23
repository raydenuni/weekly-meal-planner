<?php

declare(strict_types=1);

namespace MealPlanner\Tests;

/**
 * Unticking what's at home and adding extras to a shopping list. The app's clock starts at noon UTC on Wednesday
 * 4 March 2026, so next week starts on Monday 9 March.
 */
final class EditShoppingListTest extends AppTestCase
{
    use PlansWeeks;
    use ChangesWeekDays;
    use ReadsShoppingLists;

    private Browser $browser;
    private string $tacos;
    private string $soup;

    protected function setUp(): void
    {
        parent::setUp();
        $this->browser = $this->openAppSignedIn();
        $this->liveIn('Europe/London');
        $this->tacos = $this->quickMeal('Tacos', ['Tortillas' => '8', 'Onion' => '1']);
        $this->soup = $this->quickMeal('Soup', ['onions' => '2', 'Leeks' => '3']);
        $this->plan([$this->tacos]);
        $this->approve();
    }

    public function testAnItemCanBeUntickedAndTickedAgain(): void
    {
        self::assertSame(['Onion' => true, 'Tortillas' => true], $this->ticks());

        $response = $this->tick('Onion', false);

        self::assertMatchesRegularExpression('~^' . self::LIST . '#item-[0-9a-f]{64}$~', $response->redirectsTo());
        self::assertSame(['Onion' => false, 'Tortillas' => true], $this->ticks());
        self::assertStringContainsString('Have it already', $this->items()['Onion']['text']);
        self::assertStringNotContainsString('Have it already', $this->items()['Tortillas']['text']);
        self::assertSame(['Tortillas (8)'], $this->copied());

        $this->tick('Onion', true);
        self::assertSame(['Onion' => true, 'Tortillas' => true], $this->ticks());
        self::assertSame(['Onion (1)', 'Tortillas (8)'], $this->copied());
    }

    public function testTwoPeopleTickingFromTheSameOldPageBothCount(): void
    {
        $page = $this->browser->get(self::LIST);
        $other = new Browser($this->browser->address);
        $other->post('/sign-in', ['password' => self::PASSWORD]);

        $this->browser->post(self::LIST . '/tick', self::tickFields($page, 'Onion'));
        $other->post(self::LIST . '/tick', self::tickFields($page, 'Tortillas'));
        // The same tap twice leaves it as that person saw it.
        $other->post(self::LIST . '/tick', self::tickFields($page, 'Onion'));

        self::assertSame(['Onion' => false, 'Tortillas' => false], $this->ticks());
        self::assertSame($this->items(), self::itemsOn($other->get(self::LIST)));
        self::assertSame([], $this->copied());
    }

    public function testAnUntickedItemStaysUntickedWhenThePlanChangesAndItsMealsUpdate(): void
    {
        $this->tick('Onion', false);

        $this->chooseFor(self::TUESDAY, $this->soup);

        $item = $this->items()['Onion'];
        self::assertSame('1; 2', $item['amounts']);
        self::assertSame(['Monday dinner: Tacos', 'Tuesday dinner: Soup'], $item['uses']);
        self::assertSame(['Leeks' => true, 'Onion' => false, 'Tortillas' => true], $this->ticks());

        // Under another spelling, after leaving the list and coming back.
        $this->mark(self::MONDAY, 'empty');
        self::assertFalse($this->ticks()['onions']);
        $this->mark(self::TUESDAY, 'empty');
        self::assertSame([], $this->items());
        $this->chooseFor(self::MONDAY, $this->tacos);
        self::assertFalse($this->ticks()['Onion']);
    }

    public function testTicksBelongToOneWeek(): void
    {
        $this->tick('Onion', false);
        $this->setClock('2026-03-11 12:00');
        $next = '/weeks/2026-03-16';
        $this->browser->get('/');
        $this->chooseFor('2026-03-16', $this->tacos, $next);
        $this->approve($next);

        self::assertTrue($this->ticks($next)['Onion']);
        self::assertFalse($this->ticks()['Onion']);
    }

    public function testExtrasCanBeAddedEditedAndRemovedAndAreCopied(): void
    {
        $response = $this->addExtra("  Washing \u{00A0} up liquid ", '1 big bottle');
        $this->addExtra('Bin bags');

        self::assertMatchesRegularExpression('~^' . self::LIST . '#extra-\d+$~', $response->redirectsTo());
        self::assertSame(['Washing up liquid 1 big bottle', 'Bin bags'], $this->extras());
        self::assertSame(['Onion (1)', 'Tortillas (8)', 'Washing up liquid (1 big bottle)', 'Bin bags'], $this->copied());

        $path = $this->extraPath('Bin bags');
        $form = self::hidden($this->browser->get($path), $path);
        $response = $this->browser->post($path, ['name' => 'Food bags', 'amount' => '2 rolls'] + $form);
        self::assertSame(self::LIST . '#extra-' . basename($path), $response->redirectsTo());
        self::assertSame(['Washing up liquid 1 big bottle', 'Food bags 2 rolls'], $this->extras());

        $remove = $this->browser->post("$path/remove", self::hidden($this->browser->get($path), "$path/remove"));
        self::assertSame(self::LIST . '#extras', $remove->redirectsTo());
        self::assertSame(['Washing up liquid 1 big bottle'], $this->extras());
        self::assertSame(404, $this->browser->get($path)->status);
    }

    public function testExtrasStayWithTheirWeekWhenThePlanChanges(): void
    {
        $this->addExtra('Bin bags');

        $this->chooseFor(self::MONDAY, $this->soup);
        self::assertSame(['Bin bags'], $this->extras());

        $this->mark(self::MONDAY, 'empty');
        self::assertSame(['Bin bags'], $this->extras());
        self::assertSame(['Bin bags'], $this->copied());

        $this->setClock('2026-03-11 12:00');
        $next = '/weeks/2026-03-16';
        $this->browser->get('/');
        $this->approve($next);
        self::assertSame([], $this->extras($next));
    }

    public function testAnExtraNamedLikeAnIngredientIsItsOwnLineAndIsCopiedEvenIfThatIsUnticked(): void
    {
        $this->addExtra('onions', 'a whole net');
        self::assertStringContainsString('Onion is on the list above too', $this->browser->get(self::LIST)->body);
        self::assertSame(['Onion (1)', 'Tortillas (8)', 'onions (a whole net)'], $this->copied());

        $this->tick('Onion', false);

        self::assertStringContainsString('Onion is unticked above, but this extra is still copied', $this->browser->get(self::LIST)->body);
        self::assertSame(['Tortillas (8)', 'onions (a whole net)'], $this->copied());
    }

    public function testAnExtraNeedsANameAndKeepsWhatWasTypedWhenRefused(): void
    {
        $blank = $this->addExtra(' ', '2 packs');
        self::assertSame(422, $blank->status);
        self::assertStringContainsString('Enter a name', $blank->body);
        self::assertStringContainsString('value="2 packs"', $blank->html);

        self::assertSame(422, $this->addExtra(str_repeat('a', 101))->status);
        self::assertSame(422, $this->addExtra('Tea', str_repeat('a', 101))->status);
        self::assertSame([], $this->extras());

        $this->addExtra('Tea');
        $path = $this->extraPath('Tea');
        $form = self::hidden($this->browser->get($path), $path);
        $refused = $this->browser->post($path, ['name' => '', 'amount' => '3'] + $form);
        self::assertSame(422, $refused->status);
        self::assertSame(['Tea'], $this->extras());
    }

    public function testAnExtraSomeoneElseChangedIsNotOverwrittenOrRemoved(): void
    {
        $this->addExtra('Tea');
        $path = $this->extraPath('Tea');
        $old = $this->browser->get($path);
        $this->browser->post($path, ['name' => 'Green tea', 'amount' => ''] + self::hidden($old, $path));

        $edit = $this->browser->post($path, ['name' => 'Black tea', 'amount' => ''] + self::hidden($old, $path));
        $remove = $this->browser->post("$path/remove", self::hidden($old, "$path/remove"));

        self::assertStringContainsString('Someone else changed that extra', $this->follow($edit)->body);
        self::assertStringContainsString('Someone else changed that extra', $this->follow($remove)->body);
        self::assertSame(['Green tea'], $this->extras());

        $now = $this->browser->get($path);
        $this->browser->post("$path/remove", self::hidden($now, "$path/remove"));
        $gone = $this->browser->post($path, ['name' => 'Black tea', 'amount' => ''] + self::hidden($now, $path));
        self::assertStringContainsString('had already been removed', $this->follow($gone)->body);
        self::assertSame([], $this->extras());
    }

    public function testWhatPeopleTypeInAnExtraIsShownAsText(): void
    {
        $this->addExtra('<b>"Jam"</b>', '</textarea><i>');

        foreach ([self::LIST, $this->extraPath('<b>"Jam"</b>')] as $path) {
            $html = $this->browser->get($path)->html;
            self::assertStringNotContainsString('<b>', $html);
            self::assertStringNotContainsString('<i>', $html);
        }
        self::assertContains('<b>"Jam"</b> (</textarea><i>)', $this->copied());
    }

    public function testAPastWeeksListCanBeLookedAtButNotChanged(): void
    {
        $this->tick('Onion', false);
        $this->addExtra('Tea');
        $path = $this->extraPath('Tea');
        $list = $this->browser->get(self::LIST);
        $extra = $this->browser->get($path);
        $this->setClock('2026-03-18 12:00');

        $page = $this->browser->get(self::LIST);
        self::assertStringNotContainsString('<form method="post" action="/weeks', $page->html);
        self::assertStringNotContainsString($path, $page->html);
        self::assertSame(['Tortillas (8)', 'Tea'], $this->copied());
        self::assertStringContainsString('Have it already', $this->items()['Onion']['text']);
        self::assertSame(['Tea'], $this->extras());

        self::assertSame(403, $this->browser->post(self::LIST . '/tick', self::tickFields($list, 'Tortillas'))->status);
        self::assertSame(403, $this->browser->post(self::LIST . '/extras', ['name' => 'Jam'])->status);
        self::assertSame(403, $this->browser->get($path)->status);
        self::assertSame(403, $this->browser->post($path, ['name' => 'Jam'] + self::hidden($extra, $path))->status);
        self::assertSame(403, $this->browser->post("$path/remove", self::hidden($extra, "$path/remove"))->status);
        self::assertSame(['Tortillas (8)', 'Tea'], $this->copied());
    }

    public function testADraftCanNotBeChangedAndOtherSitesCanNotChangeAnything(): void
    {
        $this->setClock('2026-03-11 12:00');
        $next = '/weeks/2026-03-16';
        $this->browser->get('/');

        $response = $this->browser->post("$next/shopping-list/extras", ['name' => 'Jam']);
        self::assertSame("$next/shopping-list", $response->redirectsTo());
        self::assertSame(404, $this->browser->post('/weeks/2026-03-23/shopping-list/extras', ['name' => 'Jam'])->status);
        self::assertSame(403, $this->browser->post(self::LIST . '/extras', ['name' => 'Jam'], [
            'Sec-Fetch-Site' => 'cross-site',
        ])->status);
        $this->approve($next);
        self::assertSame([], $this->extras($next));
        self::assertSame(404, $this->browser->post("$next/shopping-list/tick", ['item' => 'nonsense', 'ticked' => '0'])->status);
    }

    /** @return array<string, bool> whether each item on the list is ticked */
    private function ticks(string $week = self::WEEK): array
    {
        return array_map(
            static fn (array $item) => !str_contains($item['text'], 'Have it already'),
            $this->items($week),
        );
    }

    private function tick(string $name, bool $ticked): Page
    {
        $fields = self::tickFields($this->browser->get(self::LIST), $name);
        self::assertSame($ticked ? '1' : '0', $fields['ticked'], "$name is already like that.");
        return $this->browser->post(self::LIST . '/tick', $fields);
    }

    /** @return array<string, string> what tapping an item sends */
    private static function tickFields(Page $page, string $name): array
    {
        preg_match_all('~<form method="post" action="' . self::LIST . '/tick"[^>]*>(.*?)</form>~s', $page->html, $forms);
        foreach ($forms[1] as $form) {
            if (str_contains(self::plainText($form), $name)) {
                preg_match_all('~<input type="hidden" name="(\w+)" value="([^"]*)">~', $form, $fields);
                return array_combine($fields[1], $fields[2]);
            }
        }
        self::fail("$name can't be ticked.");
    }

    private function addExtra(string $name, string $amount = ''): Page
    {
        return $this->browser->post(self::LIST . '/extras', ['name' => $name, 'amount' => $amount]);
    }

    /** @return list<string> the extras on the list page */
    private function extras(string $week = self::WEEK): array
    {
        preg_match_all('~class="extra-line">(.*?)</p>~s', $this->browser->get("$week/shopping-list")->html, $matches);
        return array_map(self::plainText(...), $matches[1]);
    }

    private function extraPath(string $name): string
    {
        $page = $this->browser->get(self::LIST);
        preg_match_all('~<li class="extra" id="extra-(\d+)">(.*?)</li>~s', $page->html, $matches, PREG_SET_ORDER);
        foreach ($matches as [, $id, $html]) {
            if (str_contains(self::plainText($html), $name) || str_contains($html, htmlspecialchars($name))) {
                return self::LIST . "/extras/$id";
            }
        }
        self::fail("No extra $name.");
    }
}
