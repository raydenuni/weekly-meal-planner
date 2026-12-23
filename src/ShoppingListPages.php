<?php

declare(strict_types=1);

namespace MealPlanner;

/**
 * The shopping list of a week. The lists of this week and next week can be changed once their plans are approved;
 * past weeks can only be looked at.
 */
final readonly class ShoppingListPages
{
    public function __construct(
        private ShoppingList $list,
        private ShoppingEdits $edits,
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
            'GET /weeks/{date}/shopping-list' => fn (Request $request, string $date) => $this->atDate($request, $date),
            'POST /weeks/{date}/shopping-list/tick' => $this->change($this->tick(...)),
            'POST /weeks/{date}/shopping-list/extras' => $this->change($this->add(...)),
            'GET /weeks/{date}/shopping-list/extras/{id}' => $this->change($this->showExtra(...)),
            'POST /weeks/{date}/shopping-list/extras/{id}' => $this->change($this->update(...)),
            'POST /weeks/{date}/shopping-list/extras/{id}/remove' => $this->change($this->remove(...)),
        ];
    }

    /**
     * Lets through only what concerns a list that can be changed.
     *
     * @param \Closure(Request, Week, int): Response $page given the extra's id, or 0 if the address names none
     * @return \Closure(Request, string, int=): Response
     */
    private function change(\Closure $page): \Closure
    {
        return function (Request $request, string $date, int $id = 0) use ($page): Response {
            $week = Week::withDate($date);
            $zone = $this->household->timeZone();
            if ($week === null || $week->key() !== $date || $zone === null || $this->plans->days($week) === null) {
                throw new NotFound("No shopping list for $date.");
            }
            if ($week->key() < Week::at($this->config->now(), $zone)->key()) {
                return Response::page('message', [
                    'title' => 'That week is over',
                    'message' => "Shopping lists for past weeks can't be changed.",
                ], 403);
            }
            // The list's own page says why there's nothing to change.
            return $this->plans->isApproved($week)
                ? $page($request, $week, $id)
                : Response::redirect(self::path($week));
        };
    }

    private function tick(Request $request, Week $week): Response
    {
        $key = $request->field('item');
        if (!preg_match('~^[0-9a-f]{64}$~D', $key)) {
            throw new NotFound('No such item.');
        }
        $this->edits->setTicked($week, $key, $request->field('ticked') === '1');
        return Response::redirect(self::path($week) . "#item-$key");
    }

    private function add(Request $request, Week $week): Response
    {
        try {
            $id = $this->edits->add($week, $request->field('name'), $request->field('amount'));
        } catch (InvalidInput $e) {
            return $this->show($week, problem: $e->getMessage(), typed: [
                'name' => $request->field('name'),
                'amount' => $request->field('amount'),
            ], status: 422);
        }
        return Response::redirect(self::path($week) . "#extra-$id");
    }

    private function showExtra(Request $request, Week $week, int $id): Response
    {
        $extra = $this->edits->extra($week, $id) ?? throw new NotFound("No extra $id.");
        return $this->extraForm($week, $extra, $extra);
    }

    private function update(Request $request, Week $week, int $id): Response
    {
        $typed = ['name' => $request->field('name'), 'amount' => $request->field('amount')];
        try {
            $note = $this->edits->update($week, $id, $typed['name'], $typed['amount'], $request->field('seen'));
        } catch (InvalidInput $e) {
            $extra = $this->edits->extra($week, $id) ?? throw new NotFound("No extra $id.");
            return $this->extraForm($week, $extra, $typed, $e->getMessage(), 422);
        }
        return self::back($week, $note, "extra-$id");
    }

    private function remove(Request $request, Week $week, int $id): Response
    {
        return self::back($week, $this->edits->remove($week, $id, $request->field('seen')), 'extras');
    }

    private static function back(Week $week, ?ShoppingNote $note, string $anchor): Response
    {
        return Response::redirect(self::path($week) . ($note === null ? "#$anchor" : "?note=$note->value#extras"));
    }

    /**
     * @param array{id: int, name: string, amount: ?string} $extra as it is saved
     * @param array{name: string, amount: ?string} $typed what the inputs hold
     */
    private function extraForm(Week $week, array $extra, array $typed, ?string $problem = null, int $status = 200): Response
    {
        return Response::page('shopping-extra', [
            'title' => 'Change an extra',
            'week' => $week,
            'path' => self::path($week) . "/extras/{$extra['id']}",
            'typed' => $typed,
            'seen' => ShoppingEdits::state($extra),
            'problem' => $problem,
        ], $status);
    }

    private function atDate(Request $request, string $date): Response
    {
        if ($this->household->timeZone() === null) {
            // The front page asks for it.
            return Response::redirect('/');
        }
        $week = Week::withDate($date) ?? throw new NotFound("No date $date.");
        if ($week->key() !== $date) {
            return Response::redirect(self::path($week));
        }
        if ($this->plans->days($week) === null) {
            throw new NotFound("No plan for $date.");
        }
        return $this->show($week, ShoppingNote::tryFrom($request->query('note'))?->message());
    }

    /** @param array{name: string, amount: string} $typed what to leave in the form that adds an extra */
    private function show(
        Week $week,
        ?string $note = null,
        ?string $problem = null,
        array $typed = ['name' => '', 'amount' => ''],
        int $status = 200,
    ): Response {
        $approved = $this->plans->isApproved($week);
        $over = $week->key() < Week::at($this->config->now(), $this->household->timeZone())->key();
        $items = $approved ? $this->list->items($week, $over) : [];
        $unticked = $approved ? $this->edits->unticked($week) : [];

        $outdated = [];
        $named = [];
        foreach ($items as &$item) {
            $item['ticked'] = !isset($unticked[$item['key']]);
            $named[$item['key']] = $item;
            foreach ($item['uses'] as $use) {
                if ($use['outdated']) {
                    $outdated[$use['path']] = $use['what'];
                }
            }
        }
        unset($item);
        $extras = array_map(static fn (array $extra) => $extra + [
            'line' => ShoppingList::line($extra['name'], ShoppingList::oneLine($extra['amount'] ?? '')),
            // An extra is its own line even so: unticking the plan's item must not drop what a person asked for.
            'same' => $named[ShoppingList::key($extra['name'])] ?? null,
        ], $approved ? $this->edits->extras($week) : []);

        return Response::page('shopping-list', [
            'title' => 'Shopping list',
            'week' => $week,
            'approved' => $approved,
            'over' => $over,
            'items' => $items,
            'extras' => $extras,
            'copy' => [
                ...array_column(array_filter($items, static fn (array $item) => $item['ticked']), 'line'),
                ...array_column($extras, 'line'),
            ],
            'outdated' => $outdated,
            'recorded' => $approved && $this->history->recorded($week) !== [],
            'note' => $note,
            'problem' => $problem,
            'typed' => $typed,
        ], $status);
    }

    private static function path(Week $week): string
    {
        return $week->path() . '/shopping-list';
    }
}
