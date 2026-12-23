<?php

declare(strict_types=1);

namespace MealPlanner\Tests;

/** The list of items that kids' lunches are built from. */
final class LunchItemsTest extends AppTestCase
{
    use PlansLunches;

    private Browser $browser;

    protected function setUp(): void
    {
        parent::setUp();
        $this->browser = $this->openAppSignedIn();
    }

    public function testItemsCanBeAddedInTheThreeGroups(): void
    {
        self::assertStringContainsString('No main items yet', $this->browser->get('/lunch-items')->body);

        $this->addLunchItem('main', 'Hummus wrap', ['Tortilla' => '1', 'Hummus' => 'a good spoonful']);
        $this->addLunchItem('fruit-veg', '  Apple   slices ');
        $this->addLunchItem('snack', 'Oat bar');

        $list = $this->browser->get('/lunch-items');
        self::assertSame(['Hummus wrap'], self::listed($list, 'main'));
        self::assertSame(['Apple slices'], self::listed($list, 'fruit-veg'));
        self::assertSame(['Oat bar'], self::listed($list, 'snack'));
        self::assertStringContainsString('Tortilla, Hummus', $list->body);
        self::assertStringNotContainsString('No main items yet', $list->body);

        $item = $this->browser->get($this->itemPath('Hummus wrap'));
        self::assertStringContainsString('value="Tortilla"', $item->html);
        self::assertStringContainsString('value="a good spoonful"', $item->html);
    }

    public function testAnItemCanBeEdited(): void
    {
        $this->addLunchItem('main', 'Hummus wrap', ['Tortilla' => '1']);
        $item = $this->itemPath('Hummus wrap');

        $response = $this->browser->post($item, [
            'name' => 'Cheese roll',
            'group' => 'snack',
            'ingredient_name' => ['Bread roll', '', 'Cheese'],
            'ingredient_amount' => [' 1 ', '', ''],
        ]);

        self::assertSame('/lunch-items#snack', $response->redirectsTo());
        $list = $this->browser->get('/lunch-items');
        self::assertSame([], self::listed($list, 'main'));
        self::assertSame(['Cheese roll'], self::listed($list, 'snack'));
        self::assertStringContainsString('Bread roll, Cheese', $list->body);
        self::assertStringContainsString('value=" 1 "', $this->browser->get($item)->html);

        // Its ingredients can all be taken away again.
        $this->browser->post($item, ['name' => 'Cheese roll', 'group' => 'snack', 'ingredient_name' => [''], 'ingredient_amount' => ['']]);
        self::assertStringNotContainsString('Bread roll', $this->browser->get('/lunch-items')->body);
    }

    public function testARetiredItemLeavesTheListAndCanBeBroughtBack(): void
    {
        $this->addLunchItem('snack', 'Oat bar');
        $item = $this->itemPath('Oat bar');

        $this->browser->post("$item/retire");

        $list = $this->browser->get('/lunch-items');
        self::assertSame([], self::listed($list, 'snack'));
        self::assertStringContainsString('<h2>Retired</h2>', $list->html);
        self::assertStringContainsString('Oat bar', $list->body);
        $again = $this->browser->post('/lunch-items', ['name' => 'oat bar', 'group' => 'snack']);
        self::assertSame(422, $again->status);
        self::assertStringContainsString('retired', $again->body);

        $this->browser->post("$item/restore");
        self::assertSame(['Oat bar'], self::listed($this->browser->get('/lunch-items'), 'snack'));
    }

    public function testWhatCantBeUsedIsRefusedAndKeptOnTheForm(): void
    {
        $this->addLunchItem('snack', 'Oat bar');

        foreach ([
            'Enter a name' => ['name' => '  ', 'group' => 'snack'],
            'Choose a group' => ['name' => 'Pear', 'group' => 'pudding'],
            "already an item called" => ['name' => 'OAT BAR', 'group' => 'main'],
            'at most 100' => ['name' => str_repeat('a', 101), 'group' => 'main'],
            'name for each ingredient' => ['name' => 'Pear', 'group' => 'main', 'ingredient_amount' => ['2']],
            'listed twice' => ['name' => 'Pear', 'group' => 'main', 'ingredient_name' => ['Pear', 'pear']],
        ] as $problem => $fields) {
            $response = $this->browser->post('/lunch-items', $fields);
            self::assertSame(422, $response->status, $problem);
            self::assertStringContainsString($problem, $response->body);
        }
        self::assertSame([], self::listed($this->browser->get('/lunch-items'), 'main'));

        $more = $this->browser->post('/lunch-items', ['name' => 'Wrap <b>', 'group' => 'main', 'more' => '1']);
        self::assertSame(200, $more->status);
        self::assertStringContainsString('value="Wrap &lt;b&gt;"', $more->html);
        self::assertSame([], self::listed($this->browser->get('/lunch-items'), 'main'));
    }

    public function testTheListIsReachedFromTheQuickMealsPage(): void
    {
        self::assertStringContainsString('href="/lunch-items"', $this->browser->get('/quick-meals')->html);
        self::assertSame(404, $this->browser->get('/lunch-items/99')->status);
    }
}
