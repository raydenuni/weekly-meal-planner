<?php

declare(strict_types=1);

namespace MealPlanner;

/** Quick meals and recipes seen as one collection of meals. */
final readonly class Meals
{
    public function __construct(private QuickMeals $quickMeals, private Recipes $recipes)
    {
    }

    /** @return list<Meal> every dinner that could be planned, whether or not someone is allergic to it */
    public function available(): array
    {
        $meals = [];
        foreach ($this->quickMeals->all() as $quickMeal) {
            if (!$quickMeal['retired']) {
                $meals[] = self::fromQuickMeal($quickMeal);
            }
        }
        foreach ($this->recipes->all() as $recipe) {
            if ($recipe['type'] === RecipeType::Main && $recipe['reviewed'] && !($recipe['removed'] ?? false)) {
                $meals[] = $this->fromRecipe($recipe);
            }
        }
        return $meals;
    }

    /** Any meal, including one that is no longer available. */
    public function get(MealKind $kind, int $id): Meal
    {
        return match ($kind) {
            MealKind::QuickMeal => self::fromQuickMeal($this->quickMeals->get($id)),
            MealKind::Recipe => $this->fromRecipe($this->recipes->get($id)),
        };
    }

    /** @param array<string, mixed> $quickMeal as QuickMeals gives it */
    private static function fromQuickMeal(array $quickMeal): Meal
    {
        // "Cheese pizza" may only list "frozen pizza", so the name counts too. A recipe's name doesn't, because
        // it can be about an ingredient that was swapped.
        $foods = [['name' => $quickMeal['name'], 'amount' => null], ...$quickMeal['ingredients']];
        return new Meal(MealKind::QuickMeal, $quickMeal['id'], $quickMeal['name'], $foods, gone: $quickMeal['retired']);
    }

    /** @param array<string, mixed> $recipe as Recipes gives it */
    private function fromRecipe(array $recipe): Meal
    {
        return new Meal(
            MealKind::Recipe,
            $recipe['id'],
            $recipe['name'],
            $this->recipes->toBuy($recipe['id']),
            $recipe['reviewed'],
            $recipe['removed'] ?? false,
        );
    }
}
