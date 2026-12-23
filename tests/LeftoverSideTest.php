<?php

declare(strict_types=1);

namespace MealPlanner\Tests;

/** The side of the night before is part of a leftover lunch. Next week starts on Monday 9 March 2026. */
final class LeftoverSideTest extends AppTestCase
{
    use ReviewsRecipes {
        setUp as private setUpRecipes;
    }
    use PlansWeeks;
    use ChangesWeekDays;

    public function testTheSideIsLeftOverTooAndCheckedForAllergies(): void
    {
        $this->setUpRecipes();
        $this->liveIn('Europe/London');
        $main = $this->recipe('Bean stew', 'main', "2 tins beans\n1 onion");
        $bread = $this->recipe('Garlic bread', 'side', "1 baguette\n2 cloves garlic");
        $sam = $this->addProfile('Sam');
        $this->browser->post("$sam/leftover-lunches", ['eats' => '1']);
        $this->browser->get('/');
        $this->chooseFor(self::MONDAY, $main);
        $this->send($this->dayPage(self::MONDAY), self::MONDAY, 'side', ['side' => basename($bread)]);
        $this->addAllergy($sam, 'garlic');

        $lunch = $this->dayText('Tuesday 10 March');

        self::assertStringContainsString('Sam: Bean stew with Garlic bread again, from Monday', $lunch);
        self::assertStringContainsString('May not be safe for Sam: allergic to garlic.', $lunch);
    }

    private function recipe(string $name, string $type, string $text): string
    {
        $this->google->put(str_replace(' ', '-', $name), $name, $text);
        $this->browser->post('/recipes/refresh');
        $address = $this->addressOf($name);
        $page = $this->browser->post("$address/review", ['type' => $type] + $this->form($address));
        self::assertSame(303, $page->status, $page->body);
        return $address;
    }
}
