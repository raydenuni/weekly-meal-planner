<?php

declare(strict_types=1);

namespace MealPlanner\Tests;

/** Keeps a list of lunch items and reads the lunches on the week page. The class needs a signed-in $browser. */
trait PlansLunches
{
    /** @param array<string, string> $ingredients amounts, by ingredient */
    private function addLunchItem(string $group, string $name, array $ingredients = []): void
    {
        $page = $this->browser->post('/lunch-items', [
            'name' => $name,
            'group' => $group,
            'ingredient_name' => array_keys($ingredients),
            'ingredient_amount' => array_values($ingredients),
        ]);
        self::assertSame("/lunch-items#$group", $page->redirectsTo(), "$name wasn't added: $page->body");
    }

    private function itemPath(string $name): string
    {
        $list = $this->browser->get('/lunch-items');
        preg_match('~href="(/lunch-items/\d+)">' . preg_quote($name, '~') . '</a>~', $list->body, $match)
            || self::fail("$name isn't listed.");
        return $match[1];
    }

    /** @return list<string> the active items of a group on the list page */
    private static function listed(Page $page, string $group): array
    {
        preg_match('~<section id="' . $group . '">(.*?)</section>~s', $page->html, $section) || self::fail("No $group.");
        preg_match_all('~<a href="/lunch-items/\d+">([^<]*)</a>~', $section[1], $matches);
        return array_map(static fn (string $name) => html_entity_decode($name, ENT_QUOTES | ENT_HTML5), $matches[1]);
    }

    /**
     * @return array<string, array<string, ?string>> the lunch on each day that shows one, such as "Monday": the item
     *     in each group, or null where the group's part is empty
     */
    private static function lunches(Page $page): array
    {
        preg_match_all('~<li[^>]* id="day-[\d-]+">\s*<h2>(\w+) (.*?)</li>~s', $page->html, $days, PREG_SET_ORDER);
        $lunches = [];
        foreach ($days as [, $day, $html]) {
            preg_match_all('~<dd data-group="([\w-]+)"( class="missing")?>(.*?)</dd>~s', $html, $parts, PREG_SET_ORDER);
            foreach ($parts as [, $group, $missing, $name]) {
                $lunches[$day][$group] = $missing === '' ? html_entity_decode(trim(strip_tags($name)), ENT_QUOTES | ENT_HTML5) : null;
            }
        }
        return $lunches;
    }
}
