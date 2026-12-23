<?php

declare(strict_types=1);

namespace MealPlanner;

/** The shopping list of a week. */
final readonly class ShoppingListPages
{
    public function __construct(
        private ShoppingList $list,
        private WeekPlans $plans,
        private MealHistory $history,
        private Household $household,
        private Config $config,
    ) {
    }

    /** @return array<string, \Closure(Request, int|string...): Response> */
    public function routes(): array
    {
        return [
            'GET /weeks/{date}/shopping-list' => fn (Request $request, string $date) => $this->show($date),
        ];
    }

    private function show(string $date): Response
    {
        $zone = $this->household->timeZone();
        if ($zone === null) {
            // The front page asks for it.
            return Response::redirect('/');
        }
        $week = Week::withDate($date) ?? throw new NotFound("No date $date.");
        if ($week->key() !== $date) {
            return Response::redirect($week->path() . '/shopping-list');
        }
        if ($this->plans->days($week) === null) {
            throw new NotFound("No plan for $date.");
        }
        $current = Week::at($this->config->now(), $zone);
        $approved = $this->plans->isApproved($week);
        $over = $week->key() < $current->key();
        $items = $approved ? $this->list->items($week, $over) : [];

        $outdated = [];
        foreach ($items as ['uses' => $uses]) {
            foreach ($uses as $use) {
                if ($use['outdated']) {
                    $outdated[$use['path']] = $use['what'];
                }
            }
        }
        return Response::page('shopping-list', [
            'title' => 'Shopping list',
            'week' => $week,
            'approved' => $approved,
            'over' => $over,
            'items' => $items,
            'outdated' => $outdated,
            'recorded' => $approved && $this->history->recorded($week) !== [],
        ]);
    }
}
