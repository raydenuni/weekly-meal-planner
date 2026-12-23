<?php

declare(strict_types=1);

namespace MealPlanner;

/** The quick meal pages. What someone typed is shown again when the form is refused or they add more rows. */
final readonly class QuickMealPages
{
    private const SPARE_ROWS = 3;

    public function __construct(private QuickMeals $meals, private Ratings $ratings)
    {
    }

    /** @return array<string, \Closure(Request, int...): Response> */
    public function routes(): array
    {
        return [
            'GET /quick-meals' => fn () => $this->list(),
            'GET /quick-meals/new' => fn () => $this->form(null, '', self::withSpares([])),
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
        return $this->form($meal, $meal['name'], self::withSpares(self::rowsOf($meal['ingredients'])));
    }

    private function add(Request $request): Response
    {
        $name = $request->field('name');
        $rows = self::typedRows($request);
        if ($request->field('more') !== '') {
            return $this->form(null, $name, [...$rows, ...self::blankRows()]);
        }
        try {
            return Response::redirect('/quick-meals/' . $this->meals->add($name, $rows));
        } catch (InvalidInput $e) {
            return $this->form(null, $name, self::withSpares($rows), $e->getMessage(), 422);
        }
    }

    private function update(Request $request, int $id): Response
    {
        $meal = $this->meals->get($id);
        $name = $request->field('name');
        $rows = self::typedRows($request);
        if ($request->field('more') !== '') {
            return $this->form($meal, $name, [...$rows, ...self::blankRows()]);
        }
        try {
            $this->meals->update($id, $name, $rows);
            return Response::redirect("/quick-meals/$id");
        } catch (InvalidInput $e) {
            return $this->form($meal, $name, self::withSpares($rows), $e->getMessage(), 422);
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

    /** @return list<array{name: string, amount: string}> */
    private static function typedRows(Request $request): array
    {
        $names = $request->fields('ingredient_name');
        $amounts = $request->fields('ingredient_amount');
        $rows = [];
        for ($i = 0, $count = max(count($names), count($amounts)); $i < $count; $i++) {
            $rows[] = ['name' => $names[$i] ?? '', 'amount' => $amounts[$i] ?? ''];
        }
        return $rows;
    }

    /**
     * @param list<array{name: string, amount: ?string}> $ingredients
     * @return list<array{name: string, amount: string}>
     */
    private static function rowsOf(array $ingredients): array
    {
        return array_map(static fn (array $ingredient) => [
            'name' => $ingredient['name'],
            'amount' => $ingredient['amount'] ?? '',
        ], $ingredients);
    }

    /** @return list<array{name: string, amount: string}> */
    private static function blankRows(): array
    {
        return array_fill(0, self::SPARE_ROWS, ['name' => '', 'amount' => '']);
    }

    /**
     * Adds blank rows until there are at least SPARE_ROWS at the end, so there is room to type.
     *
     * @param list<array{name: string, amount: string}> $rows
     * @return list<array{name: string, amount: string}>
     */
    private static function withSpares(array $rows): array
    {
        $trailing = 0;
        foreach (array_reverse($rows) as $row) {
            if (trim($row['name'] . $row['amount']) !== '') {
                break;
            }
            $trailing++;
        }
        return [...$rows, ...array_fill(0, max(0, self::SPARE_ROWS - $trailing), ['name' => '', 'amount' => ''])];
    }
}
