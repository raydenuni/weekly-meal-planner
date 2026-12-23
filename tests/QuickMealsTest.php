<?php

declare(strict_types=1);

namespace MealPlanner\Tests;

final class QuickMealsTest extends AppTestCase
{
    private Browser $browser;

    protected function setUp(): void
    {
        parent::setUp();
        $this->browser = $this->openAppSignedIn();
    }

    public function testAQuickMealIsAddedWithIngredientsAndEditedLater(): void
    {
        self::assertStringContainsString('href="/quick-meals"', $this->browser->get('/')->body);

        $meal = $this->addMeal('Tacos', [['Corn tortillas', '8'], ['Black beans', '1 tin'], ['Cheddar', '']]);

        self::assertStringContainsString('<h1>Tacos</h1>', $this->browser->get($meal)->body);
        self::assertSame(
            [['Corn tortillas', '8'], ['Black beans', '1 tin'], ['Cheddar', '']],
            $this->ingredients($meal),
        );

        $page = $this->browser->post($meal, $this->fields('Taco night', [['Corn tortillas', '12'], ['Lettuce', 'half a head']]));
        self::assertSame($meal, $page->redirectsTo());
        self::assertStringContainsString('<h1>Taco night</h1>', $this->browser->get($meal)->body);
        self::assertSame([['Corn tortillas', '12'], ['Lettuce', 'half a head']], $this->ingredients($meal));
        self::assertStringContainsString("href=\"$meal\"", $this->browser->get('/quick-meals')->body);
    }

    public function testAmountsAreKeptExactlyAsTyped(): void
    {
        $ingredients = [
            ['Parsley', 'a big handful'],
            ['Red lentils', '1/2 cup'],
            ['Tinned tomatoes', '2 or 3'],
            ['Chilli flakes', 'to taste'],
            ['Stock cube', '0.5'],
            ['Spinach', '  200 g  '],
        ];
        $meal = $this->addMeal('Pantry dal', $ingredients);

        self::assertSame($ingredients, $this->ingredients($meal));
    }

    public function testAQuickMealNeedsANameAndAtLeastOneNamedIngredient(): void
    {
        $refused = [
            [$this->fields('   ', [['Rice', '1 cup']]), 'Enter a name for the quick meal.'],
            [$this->fields('Rice bowl', []), 'Add at least one ingredient.'],
            [$this->fields('Rice bowl', [['', '1 cup']]), 'Enter a name for each ingredient that has an amount.'],
        ];

        foreach ($refused as [$fields, $problem]) {
            $page = $this->browser->post('/quick-meals', $fields);
            self::assertSame(422, $page->status);
            self::assertStringContainsString($problem, $page->body);
        }
        $this->assertNoMealsSaved();
    }

    public function testARefusedFormKeepsWhatWasTyped(): void
    {
        $page = $this->browser->post('/quick-meals', $this->fields('Soup', [['Lentils', '1 cup'], ['lentils', 'two']]));

        self::assertSame(422, $page->status);
        self::assertStringContainsString('The ingredient lentils is listed twice.', $page->body);
        foreach (['value="Soup"', 'value="Lentils"', 'value="1 cup"', 'value="lentils"', 'value="two"'] as $typed) {
            self::assertStringContainsString($typed, $page->body);
        }
        $this->assertNoMealsSaved();
    }

    public function testARefusedEditSavesNothingAndKeepsWhatWasTyped(): void
    {
        $meal = $this->addMeal('Tacos', [['Corn tortillas', '8']]);

        $page = $this->browser->post($meal, $this->fields('', [['Corn tortillas', '10'], ['Salsa', 'a jar']]));

        self::assertSame(422, $page->status);
        self::assertStringContainsString('value="10"', $page->body);
        self::assertStringContainsString('value="a jar"', $page->body);
        self::assertSame([['Corn tortillas', '8']], $this->ingredients($meal));
        self::assertStringContainsString('<h1>Tacos</h1>', $this->browser->get($meal)->body);
    }

    public function testAddingMoreIngredientRowsKeepsWhatWasTypedAndSavesNothing(): void
    {
        $page = $this->browser->post('/quick-meals', ['more' => '1'] + $this->fields('Pizza', [['Frozen pizza', 'one']]));

        self::assertSame(200, $page->status);
        self::assertSame(4, preg_match_all('~name="ingredient_name\[\]"~', $page->body), 'One typed row and three spares.');
        foreach (['value="Pizza"', 'value="Frozen pizza"', 'value="one"'] as $typed) {
            self::assertStringContainsString($typed, $page->body);
        }
        $this->assertNoMealsSaved();
    }

    public function testARetiredQuickMealLeavesTheListButCanBeBroughtBack(): void
    {
        $meal = $this->addMeal('Frozen pizza', [['Pizza base', '1'], ['Mozzarella', '']]);

        self::assertSame('/quick-meals', $this->browser->post("$meal/retire")->redirectsTo());
        [$active, $retired] = $this->lists();
        self::assertStringNotContainsString("href=\"$meal\"", $active);
        self::assertStringContainsString("href=\"$meal\"", $retired);

        $page = $this->browser->get($meal);
        self::assertSame(200, $page->status);
        self::assertStringContainsString('Bring back', $page->body);
        self::assertSame([['Pizza base', '1'], ['Mozzarella', '']], $this->ingredients($meal));

        self::assertSame('/quick-meals', $this->browser->post("$meal/restore")->redirectsTo());
        [$active, $retired] = $this->lists();
        self::assertStringContainsString("href=\"$meal\"", $active);
        self::assertStringNotContainsString("href=\"$meal\"", $retired);
    }

    public function testARetiredNameIsNotUsedAgainAndAnActiveNameIsNotDuplicated(): void
    {
        $tacos = $this->addMeal('Tacos', [['Tortillas', '8']]);
        $this->addMeal('Beans', [['Black beans', '1 tin']]);
        $this->browser->post("$tacos/retire");

        $page = $this->browser->post('/quick-meals', $this->fields('tacos', [['Tortillas', '6']]));
        self::assertSame(422, $page->status);
        self::assertStringContainsString('already a retired quick meal called tacos', $page->body);

        $page = $this->browser->post('/quick-meals', $this->fields('beans', [['Kidney beans', '1 tin']]));
        self::assertSame(422, $page->status);
        self::assertStringContainsString('already a quick meal called beans', $page->body);

        $page = $this->browser->post($tacos, $this->fields('Beans', [['Tortillas', '8']]));
        self::assertSame(422, $page->status);
        self::assertStringContainsString('already a quick meal called Beans', $page->body);
    }

    public function testUnusableQuickMealsAreRefused(): void
    {
        $refused = [
            [$this->fields(str_repeat('x', 101), [['Rice', '']]), 'at most 100 characters for the name'],
            [$this->fields('Rice', [[str_repeat('x', 101), '']]), 'at most 100 characters for each ingredient name'],
            [$this->fields('Rice', [['Rice', str_repeat('x', 101)]]), 'at most 100 characters for each amount'],
            [$this->fields('Rice', array_fill(0, 31, ['Rice', ''])), 'at most 30 ingredients'],
            [$this->fields("\xff", [['Rice', '']]), 'Enter a name for the quick meal.'],
        ];

        foreach ($refused as [$fields, $problem]) {
            $page = $this->browser->post('/quick-meals', $fields);
            self::assertSame(422, $page->status);
            self::assertStringContainsString($problem, $page->body);
        }
        $this->assertNoMealsSaved();
    }

    public function testAnUnknownQuickMealIsNotFound(): void
    {
        self::assertSame(404, $this->browser->get('/quick-meals/999')->status);
        self::assertSame(404, $this->browser->post('/quick-meals/999', $this->fields('Soup', [['Lentils', '']]))->status);
        self::assertSame(404, $this->browser->post('/quick-meals/999/retire')->status);
        self::assertSame(404, $this->browser->post('/quick-meals/999/restore')->status);
    }

    public function testNamesAndIngredientsAreShownAsPlainText(): void
    {
        $meal = $this->addMeal('<b>Soup</b>', [['<i>Lentils</i>', '<u>1 cup</u>']]);
        $this->browser->post("$meal/retire");

        foreach (['/quick-meals', $meal, '/quick-meals/new'] as $path) {
            $html = $this->browser->get($path)->html;
            self::assertStringNotContainsString('<b>Soup', $html);
            self::assertStringNotContainsString('<i>Lentils', $html);
            self::assertStringNotContainsString('<u>1 cup', $html);
        }
    }

    private function assertNoMealsSaved(): void
    {
        self::assertStringContainsString('Add meals you can make without a recipe', $this->browser->get('/quick-meals')->body);
    }

    /**
     * @param list<array{string, string}> $ingredients name and amount pairs
     * @return array<string, mixed>
     */
    private function fields(string $name, array $ingredients): array
    {
        return [
            'name' => $name,
            'ingredient_name' => array_column($ingredients, 0),
            'ingredient_amount' => array_column($ingredients, 1),
        ];
    }

    /** @param list<array{string, string}> $ingredients */
    private function addMeal(string $name, array $ingredients): string
    {
        $path = $this->browser->post('/quick-meals', $this->fields($name, $ingredients))->redirectsTo() ?? '';
        self::assertMatchesRegularExpression('~^/quick-meals/\d+$~', $path);
        return $path;
    }

    /** @return list<array{string, string}> the name and amount of each ingredient on the meal's form */
    private function ingredients(string $path): array
    {
        $body = $this->browser->get($path)->body;
        preg_match_all('~name="ingredient_name\[\]" value="([^"]*)"~', $body, $names);
        preg_match_all('~name="ingredient_amount\[\]" value="([^"]*)"~', $body, $amounts);
        $rows = array_map(null, $names[1], $amounts[1]);
        return array_values(array_filter($rows, static fn (array $row) => $row[0] !== ''));
    }

    /** @return array{0: string, 1: string} the active meals on the list page, then the retired ones */
    private function lists(): array
    {
        $parts = explode('<h2>Retired</h2>', $this->browser->get('/quick-meals')->body);
        return [$parts[0], $parts[1] ?? ''];
    }
}
