<?php

declare(strict_types=1);

namespace MealPlanner\Tests;

/** Sends the forms that change one day of next week, 9 to 15 March 2026. The class needs a signed-in $browser. */
trait ChangesWeekDays
{
    private const WEEK = '/weeks/2026-03-09';
    private const MONDAY = '2026-03-09';
    private const TUESDAY = '2026-03-10';
    private const WEDNESDAY = '2026-03-11';

    private function dayPage(string $day, string $week = self::WEEK): Page
    {
        return $this->browser->get("$week/days/$day");
    }

    /** @return array<string, string> the hidden fields of the first form on the page that posts to this address */
    private static function hidden(Page $page, string $path): array
    {
        preg_match('~<form method="post" action="' . $path . '"[^>]*>(.*?)</form>~s', $page->html, $match)
            || self::fail("No form for $path.");
        preg_match_all('~<input type="hidden" name="(\w+)" value="([^"]*)">~', $match[1], $fields);
        return array_combine($fields[1], $fields[2]);
    }

    /** Sends one of the forms of a day's page, as that page was when it was opened. */
    private function send(Page $dayPage, string $day, string $action, array $fields, string $week = self::WEEK): Page
    {
        $path = "$week/days/$day/$action";
        return $this->browser->post($path, $fields + self::hidden($dayPage, $path));
    }

    private function mark(string $day, string $kind, string $week = self::WEEK): Page
    {
        return $this->send($this->dayPage($day, $week), $day, 'mark', ['kind' => $kind], $week);
    }

    private function chooseFor(string $day, string $meal, string $week = self::WEEK): Page
    {
        [, $list, $id] = explode('/', $meal);
        $key = ($list === 'recipes' ? 'recipe' : 'quick-meal') . "-$id";
        return $this->send($this->dayPage($day, $week), $day, 'choose', ['meal' => $key], $week);
    }

    private function move(string $from, string $to): Page
    {
        preg_match('~id="plan" data-state="([^"]+)"~', $this->browser->get(self::WEEK)->html, $match) || self::fail('No plan.');
        return $this->browser->post(self::WEEK . "/days/$from/move", ['seen' => $match[1], 'to' => $to]);
    }

    private function rerollTheWeek(): Page
    {
        $page = $this->browser->get(self::WEEK);
        return $this->browser->post(self::WEEK . '/reroll', self::hidden($page, self::WEEK . '/reroll'));
    }

    /** The page a redirect leads to. */
    private function follow(Page $response): Page
    {
        return $this->browser->get(explode('#', $response->redirectsTo() ?? self::fail("Not redirected: $response->body"))[0]);
    }

    /** What the week page says about a day, without the tags. */
    private function dayText(string $day, string $week = self::WEEK): string
    {
        $html = self::days($this->browser->get($week))[$day] ?? self::fail("No $day.");
        return trim(preg_replace('~\s+~', ' ', strip_tags($html)));
    }
}
