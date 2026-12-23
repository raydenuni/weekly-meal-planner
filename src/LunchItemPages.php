<?php

declare(strict_types=1);

namespace MealPlanner;

/** The pages for the list of lunch items. */
final readonly class LunchItemPages
{
    public function __construct(private LunchItems $items)
    {
    }

    /** @return array<string, \Closure(Request, int...): Response> */
    public function routes(): array
    {
        return [
            'GET /lunch-items' => fn () => $this->list(),
            'GET /lunch-items/new' => fn (Request $request) => $this->form(
                null, '', $request->query('group'), IngredientRows::withSpares([]),
            ),
            'POST /lunch-items' => fn (Request $request) => $this->save($request, null),
            'GET /lunch-items/{id}' => fn (Request $request, int $id) => $this->show($id),
            'POST /lunch-items/{id}' => fn (Request $request, int $id) => $this->save($request, $this->items->get($id)),
            'POST /lunch-items/{id}/retire' => fn (Request $request, int $id) => $this->setRetired($id, true),
            'POST /lunch-items/{id}/restore' => fn (Request $request, int $id) => $this->setRetired($id, false),
        ];
    }

    private function list(): Response
    {
        $groups = array_fill_keys(array_column(LunchGroup::cases(), 'value'), []);
        $retired = [];
        foreach ($this->items->all() as $item) {
            if ($item['retired']) {
                $retired[] = $item;
            } else {
                $groups[$item['group']->value][] = $item;
            }
        }
        return Response::page('lunch-items', ['title' => 'Lunch items', 'groups' => $groups, 'retired' => $retired]);
    }

    private function show(int $id): Response
    {
        $item = $this->items->get($id);
        return $this->form(
            $item,
            $item['name'],
            $item['group']->value,
            IngredientRows::withSpares(IngredientRows::of($item['ingredients'])),
        );
    }

    /** @param ?array{id: int, name: string, retired: bool} $saved the item being edited, or null for a new one */
    private function save(Request $request, ?array $saved): Response
    {
        $name = $request->field('name');
        $group = $request->field('group');
        $rows = IngredientRows::typed($request);
        if ($request->field('more') !== '') {
            return $this->form($saved, $name, $group, [...$rows, ...IngredientRows::blank()]);
        }
        try {
            $savedIn = $saved === null
                ? $this->items->add($name, $group, $rows)
                : $this->items->update($saved['id'], $name, $group, $rows);
            return Response::redirect("/lunch-items#$savedIn->value");
        } catch (InvalidInput $e) {
            return $this->form($saved, $name, $group, IngredientRows::withSpares($rows), $e->getMessage(), 422);
        }
    }

    private function setRetired(int $id, bool $retired): Response
    {
        $this->items->setRetired($id, $retired);
        return Response::redirect('/lunch-items');
    }

    /**
     * @param ?array{id: int, name: string, retired: bool} $saved
     * @param list<array{name: string, amount: string}> $rows one pair of inputs each
     */
    private function form(?array $saved, string $name, string $group, array $rows, ?string $problem = null, int $status = 200): Response
    {
        return Response::page('lunch-item', [
            'title' => $saved['name'] ?? 'Add a lunch item',
            'saved' => $saved,
            'name' => $name,
            'group' => LunchGroup::tryFrom($group),
            'rows' => $rows,
            'problem' => $problem,
        ], $status);
    }
}
