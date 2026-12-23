<?php

declare(strict_types=1);

namespace MealPlanner\Tests;

/** Sets up a household and reads its week plan. The class needs a signed-in $browser. */
trait PlansWeeks
{
    private function liveIn(string $timeZone): void
    {
        self::assertSame('/', $this->browser->post('/time-zone', ['time_zone' => $timeZone])->redirectsTo());
    }

    /** @param list<string> $ingredients */
    private function addQuickMeal(string $name, array $ingredients = ['Rice']): string
    {
        $page = $this->browser->post('/quick-meals', ['ingredient_name' => $ingredients, 'name' => $name]);
        return $page->redirectsTo() ?? self::fail("$name wasn't added: $page->body");
    }

    /** Adds quick meals called Dinner 1, Dinner 2 and so on. */
    private function addQuickMeals(int $count): void
    {
        for ($i = 1; $i <= $count; $i++) {
            $this->addQuickMeal("Dinner $i");
        }
    }

    private function addProfile(string $name, string $allergies = ''): string
    {
        $profile = $this->browser->post('/profiles', ['name' => $name])->redirectsTo() ?? self::fail("$name wasn't added.");
        if ($allergies !== '') {
            $this->addAllergy($profile, $allergies);
        }
        return $profile;
    }

    private function addAllergy(string $profile, string $allergies): void
    {
        $this->browser->post("$profile/preferences", ['kind' => 'allergy', 'ingredients' => $allergies]);
        self::assertStringContainsString(trim(explode(',', $allergies)[0]), $this->browser->get($profile)->body);
    }

    /** @return array<string, ?string> the dinner for each day, such as "Monday 9 March", or null for an empty day */
    private static function dinners(Page $page): array
    {
        $dinners = [];
        foreach (self::days($page) as $day => $html) {
            $dinners[$day] = preg_match('~class="dinner"><a [^>]*>(.*?)</a>~s', $html, $match) ? $match[1] : null;
        }
        return $dinners;
    }

    /** @return array<string, string> the part of the page for each day */
    private static function days(Page $page): array
    {
        preg_match_all('~<h2>(\w+) <span class="date">([^<]+)</span></h2>(.*?)</li>~s', $page->body, $matches, PREG_SET_ORDER);
        $days = [];
        foreach ($matches as [, $name, $date, $html]) {
            $days["$name $date"] = $html;
        }
        return $days;
    }
}
