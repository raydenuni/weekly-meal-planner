<?php

declare(strict_types=1);

namespace MealPlanner\Tests;

/** Approves next week's plan and reads its shopping list. Use with PlansWeeks and ChangesWeekDays. */
trait ReadsShoppingLists
{
    private const LIST = self::WEEK . '/shopping-list';

    /** @param array<string, ?string> $ingredients amounts, or null for none, by ingredient name */
    private function quickMeal(string $name, array $ingredients): string
    {
        $page = $this->browser->post('/quick-meals', [
            'name' => $name,
            'ingredient_name' => array_keys($ingredients),
            'ingredient_amount' => array_map(strval(...), array_values($ingredients)),
        ]);
        return $page->redirectsTo() ?? self::fail("$name wasn't added: $page->body");
    }

    /**
     * Plans next week with these dinners from Monday on, and leaves the other days empty.
     *
     * @param list<string> $meals addresses of meals
     */
    private function plan(array $meals): void
    {
        $this->browser->get('/');
        for ($i = 0; $i < 7; $i++) {
            $day = sprintf('2026-03-%02d', 9 + $i);
            isset($meals[$i]) ? $this->chooseFor($day, $meals[$i]) : $this->mark($day, 'empty');
        }
    }

    private function approve(string $week = self::WEEK): void
    {
        $response = $this->browser->post("$week/approve", self::hidden($this->browser->get($week), "$week/approve"));
        self::assertSame("$week#plan", $response->redirectsTo(), $response->body);
    }

    /**
     * @return array<string, array{amounts: string, uses: list<string>, text: string}> the items on the list page by
     *     name, in the page's order, with their tags removed
     */
    private function items(string $week = self::WEEK): array
    {
        return self::itemsOn($this->browser->get("$week/shopping-list"));
    }

    /** @return array<string, array{amounts: string, uses: list<string>, text: string}> */
    private static function itemsOn(Page $page): array
    {
        self::assertSame(200, $page->status, $page->body);
        preg_match_all('~<li class="item[^"]*" id="item-\w+">(.*?</ul>)~s', $page->html, $matches);
        $items = [];
        foreach ($matches[1] as $html) {
            preg_match('~class="item-name">(.*?)</(?:span|p)>~s', $html, $name) || self::fail("No name: $html");
            preg_match('~class="item-amounts">(.*?)</(?:span|p)>~s', $html, $amounts);
            preg_match_all('~<li>(.*?)</li>~s', $html, $uses);
            $items[self::plainText($name[1])] = [
                'amounts' => self::plainText($amounts[1] ?? ''),
                'uses' => array_map(self::plainText(...), $uses[1]),
                'text' => self::plainText($html),
            ];
        }
        return $items;
    }

    /** @return list<string> the lines that copying gives */
    private function copied(string $week = self::WEEK): array
    {
        $page = $this->browser->get("$week/shopping-list");
        preg_match('~<textarea id="copy-text"[^>]*>(.*?)</textarea>~s', $page->html, $match) || self::fail('Nothing to copy.');
        $text = html_entity_decode($match[1], ENT_QUOTES | ENT_HTML5);
        return $text === '' ? [] : explode("\n", $text);
    }

    private static function plainText(string $html): string
    {
        return trim(preg_replace('~\s+~', ' ', html_entity_decode(strip_tags($html), ENT_QUOTES | ENT_HTML5)));
    }
}
