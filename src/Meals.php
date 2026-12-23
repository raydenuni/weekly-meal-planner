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
            if ($recipe['type'] === RecipeType::Main && $recipe['reviewed'] && !$recipe['removed']) {
                $meals[] = $this->fromRecipe($recipe);
            }
        }
        return $meals;
    }

    /** @return list<Meal> every side that could be added to a main, whether or not someone is allergic to it */
    public function sides(): array
    {
        $sides = [];
        foreach ($this->recipes->all() as $recipe) {
            if ($recipe['type'] === RecipeType::Side && $recipe['reviewed'] && !$recipe['removed']) {
                $sides[] = $this->fromRecipe($recipe);
            }
        }
        usort($sides, static fn (Meal $a, Meal $b) => strnatcasecmp($a->name, $b->name));
        return $sides;
    }

    /** @return list<int> the recipes that are mains, including those that can't be suggested now */
    public function mainIds(): array
    {
        return array_column(array_filter($this->recipes->all(), static fn (array $recipe) => $recipe['type'] === RecipeType::Main), 'id');
    }

    /** Any meal or side, including one that is no longer available. */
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
        return new Meal(MealKind::QuickMeal, $quickMeal['id'], $quickMeal['name'], $foods, gone: $quickMeal['retired'], quick: true);
    }

    /** @param array<string, mixed> $recipe as Recipes gives it */
    private function fromRecipe(array $recipe): Meal
    {
        $foods = $this->recipes->toBuy($recipe['id']);
        // What new text adds isn't confirmed, but a planned meal must not hide a new allergen until it is.
        foreach ($recipe['changes']->offers ?? [] as $offer) {
            $foods[] = ['name' => $offer['name'], 'amount' => $offer['amount']];
        }
        return new Meal(
            MealKind::Recipe,
            $recipe['id'],
            $recipe['name'],
            $foods,
            $recipe['reviewed'],
            $recipe['removed'],
            $recipe['quick'],
        );
    }
}
