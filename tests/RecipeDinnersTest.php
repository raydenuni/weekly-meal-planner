<?php

declare(strict_types=1);

namespace MealPlanner\Tests;

/** Recipes in the week plan. */
final class RecipeDinnersTest extends AppTestCase
{
    use ReviewsRecipes {
        setUp as private setUpRecipes;
    }
    use PlansWeeks;

    protected function setUp(): void
    {
        $this->setUpRecipes();
        $this->liveIn('Europe/London');
    }

    public function testOnlyReviewedMainsAreSuggested(): void
    {
        $this->review($this->load('Black bean chilli', 'black-bean-chilli'), 'main');
        $this->review($this->load('Apple sauce', 'apple-sauce'), 'side');
        $this->review($this->load('Overnight oats', 'overnight-oats'), 'breakfast');
        $this->load('Lentil soup', 'lentil-soup');

        self::assertSame(['Black bean chilli'], $this->planned());
    }

    public function testAllergiesAreCheckedAgainstTheConfirmedIngredients(): void
    {
        $this->addProfile('Robin', 'sunflower');
        $this->addQuickMeal('Tacos');
        $recipe = $this->load('Pasta bake', 'pasta-bake');
        $this->review($recipe, 'main', [['Sunflower seeds', '']]);

        self::assertSame(['Tacos'], $this->planned());
    }

    public function testASwapCountsInsteadOfWhatTheRecipeSays(): void
    {
        $this->addProfile('Robin', 'soy');
        $this->addProfile('Sam', 'beef');
        foreach (['Pie one' => 'Tofu', 'Pie two' => 'Lentils'] as $name => $swap) {
            $recipe = $this->load($name, 'pasta-bake');
            $this->review($recipe, 'main', [['Beef', '']], ['Beef' => $swap]);
        }

        self::assertSame(['Pie two'], $this->planned());
    }

    public function testARecipeThatNeedsReviewAgainStaysInThePlanWithAWarning(): void
    {
        $recipe = $this->load('Pasta bake', 'pasta-bake');
        $this->review($recipe, 'main');
        self::assertSame(['Pasta bake'], $this->planned());
        self::assertStringNotContainsString('needs review again', $this->browser->get('/')->body);

        // As if a word had been added to the list of meat since the review.
        self::database()->exec("UPDATE recipe_ingredients SET name = 'Gelatin' WHERE name LIKE '%pasta%'");

        self::assertSame(['Pasta bake'], $this->planned());
        self::assertStringContainsString('needs review again', $this->browser->get('/')->body);
    }

    public function testAnAllergenInARecipesNewTextGivesAWarningBeforeItIsReviewed(): void
    {
        $this->addProfile('Robin', 'nuts');
        $this->google->put('Soup', 'Leek soup', "2 leeks\n1 potato");
        $this->browser->post('/recipes/refresh');
        $this->review($this->addressOf('Leek soup'), 'main');
        self::assertSame(['Leek soup'], $this->planned());
        self::assertStringNotContainsString('May not be safe', $this->browser->get('/')->body);

        $this->google->put('Soup', 'Leek soup', "2 leeks\n1 potato\n100g cashews");
        $this->browser->post('/recipes/refresh');

        $page = $this->browser->get('/')->body;
        self::assertStringContainsString('May not be safe for Robin: allergic to nuts. Check cashews.', $page);
        self::assertStringContainsString('needs review again', $page);
    }

    public function testARemovedRecipeIsntSuggestedButStaysInAnEarlierPlan(): void
    {
        $this->review($this->load('Pasta bake', 'pasta-bake'), 'main');
        self::assertSame(['Pasta bake'], $this->planned());

        $this->google->remove('Pasta-bake');
        $this->google->putRecipe('Other', 'Lentil soup', 'lentil-soup');
        $this->browser->post('/recipes/refresh');

        $page = $this->browser->get('/');
        self::assertSame(['Pasta bake'], array_values(array_unique(self::dinners($page))));
        self::assertStringContainsString('No longer in the recipe folder since it was planned', $page->body);

        $this->setClock('2026-03-11 12:00');
        self::assertSame([null], $this->planned());
    }

    /**
     * Confirms a recipe with only these ingredients, or with those it was drafted with.
     *
     * @param list<array{string, string}> $ingredients
     * @param array<string, string> $swaps by ingredient
     */
    private function review(string $recipe, string $type, array $ingredients = [], array $swaps = []): void
    {
        $form = ['type' => $type] + $this->form($recipe);
        if ($ingredients) {
            $count = count($ingredients);
            $form['ingredient_id'] = array_fill(0, $count, '0');
            $form['ingredient_name'] = array_column($ingredients, 0);
            $form['ingredient_amount'] = array_column($ingredients, 1);
            $form['ingredient_swap'] = array_map(static fn (array $row) => $swaps[$row[0]] ?? '', $ingredients);
            $form['ingredient_swap_for'] = array_fill(0, $count, '');
        }
        $page = $this->browser->post("$recipe/review", $form);
        self::assertSame(303, $page->status, $page->body);
    }

    /** @return list<string> the different meals planned for next week */
    private function planned(): array
    {
        return array_values(array_unique(self::dinners($this->browser->get('/'))));
    }
}
