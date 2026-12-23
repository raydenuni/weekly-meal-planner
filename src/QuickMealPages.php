<?php

declare(strict_types=1);

namespace MealPlanner;

/** The quick meal pages. What someone typed is shown again when the form is refused or they add more rows. */
final readonly class QuickMealPages
{
    public function __construct(private QuickMeals $meals, private Ratings $ratings)
    {
    }

    /** @return array<string, \Closure(Request, int...): Response> */
    public function routes(): array
    {
        return [
            'GET /quick-meals' => fn () => $this->list(),
            'GET /quick-meals/new' => fn () => $this->form(null, '', IngredientRows::withSpares([])),
            'POST /quick-meals' => $this->add(...),
            'GET /quick-meals/{id}' => fn (Request $request, int $id) => $this->show($id),
            'POST /quick-meals/{id}' => $this->update(...),
            'POST /quick-meals/{id}/retire' => fn (Request $request, int $id) => $this->setRetired($id, true),
            'POST /quick-meals/{id}/restore' => fn (Request $request, int $id) => $this->setRetired($id, false),
        ];
    }

    private function list(): Response
    {
        $meals = $this->meals->all();
        return Response::page('quick-meals', [
            'title' => 'Quick meals',
            'active' => array_values(array_filter($meals, static fn (array $meal) => !$meal['retired'])),
            'retired' => array_values(array_filter($meals, static fn (array $meal) => $meal['retired'])),
        ]);
    }

    private function show(int $id): Response
    {
        $meal = $this->meals->get($id);
        return $this->form($meal, $meal['name'], IngredientRows::withSpares(IngredientRows::of($meal['ingredients'])));
    }

    private function add(Request $request): Response
    {
        $name = $request->field('name');
        $rows = IngredientRows::typed($request);
        if ($request->field('more') !== '') {
            return $this->form(null, $name, [...$rows, ...IngredientRows::blank()]);
        }
        try {
            return Response::redirect('/quick-meals/' . $this->meals->add($name, $rows));
        } catch (InvalidInput $e) {
            return $this->form(null, $name, IngredientRows::withSpares($rows), $e->getMessage(), 422);
        }
    }

    private function update(Request $request, int $id): Response
    {
        $meal = $this->meals->get($id);
        $name = $request->field('name');
        $rows = IngredientRows::typed($request);
        if ($request->field('more') !== '') {
            return $this->form($meal, $name, [...$rows, ...IngredientRows::blank()]);
        }
        try {
            $this->meals->update($id, $name, $rows);
            return Response::redirect("/quick-meals/$id");
        } catch (InvalidInput $e) {
            return $this->form($meal, $name, IngredientRows::withSpares($rows), $e->getMessage(), 422);
        }
    }

    private function setRetired(int $id, bool $retired): Response
    {
        if ($retired) {
            $this->meals->retire($id);
        } else {
            $this->meals->restore($id);
        }
        return Response::redirect('/quick-meals');
    }

    /**
     * @param ?array{id: int, name: string, retired: bool, ingredients: list<array{name: string, amount: ?string}>} $saved
     *     the quick meal as saved, or null for a new one
     * @param list<array{name: string, amount: string}> $rows one pair of inputs each
     */
    private function form(?array $saved, string $name, array $rows, ?string $problem = null, int $status = 200): Response
    {
        return Response::page('quick-meal', [
            'title' => $saved['name'] ?? 'Add a quick meal',
            'saved' => $saved,
            'name' => $name,
            'rows' => $rows,
            'problem' => $problem,
            'mealPath' => $saved ? MealKind::QuickMeal->path($saved['id']) : null,
            'ratings' => $saved ? $this->ratings->forMeal(MealKind::QuickMeal, $saved['id']) : [],
        ], $status);
    }
}
