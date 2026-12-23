<?php

declare(strict_types=1);

namespace MealPlanner;

/**
 * Kids' lunches: their part of the week page, and the changes to them. As with dinners, next week's are made when
 * someone first opens it, and only the current week and next week can be changed.
 */
final readonly class LunchPages
{
    public function __construct(
        private LunchPlans $lunches,
        private LunchItems $items,
        private WeekPlans $plans,
        private Household $household,
        private Allergies $allergies,
        private Config $config,
    ) {
    }

    /** @return array<string, \Closure(Request, string...): Response> */
    public function routes(): array
    {
        return [
            'GET /weeks/{date}/lunches/{date}' => fn (Request $request, string $monday, string $day) => $this->showDay($monday, $day),
            'POST /weeks/{date}/lunches/reroll' => fn (Request $request, string $monday) => $this->rerollWeek($request, $monday),
            'POST /weeks/{date}/lunches/{date}/pin' => $this->dayChange(fn (Request $request, Week $week, string $day) => $this->lunches->pin(
                $week, $day, $request->field('pinned') === '1', $request->field('seen'),
            )),
            'POST /weeks/{date}/lunches/{date}/reroll' => $this->dayChange(fn (Request $request, Week $week, string $day) => $this->lunches->reroll(
                $week, $day, $request->field('seen'), $this->config->random(),
            )),
            'POST /weeks/{date}/lunches/{date}/choose' => $this->dayChange(fn (Request $request, Week $week, string $day) => $this->lunches->choose(
                $week, $day, (int) $request->field('item'), $request->field('seen'),
            )),
        ];
    }

    /** What a page shows of the week's lunches, sent back when the week is approved. */
    public function weekState(Week $week): string
    {
        return LunchPlans::weekState($week, $this->lunches->saved($week));
    }

    /**
     * What the week page shows of a saved week's lunches, drafting next week's first. Without any items, and with
     * nothing planned, there's nothing to show.
     *
     * @param string $note why the last change did less than asked, about the day in $noteDay or else the week
     * @return array<string, mixed>
     */
    public function onWeekPage(Week $week, Week $current, string $note, string $noteDay): array
    {
        $isNext = $week->is($current->next());
        if ($isNext) {
            $this->lunches->draft($week, $this->config->random());
        }
        $items = $this->items->all();
        $saved = $this->lunches->saved($week);
        $active = array_filter($items, static fn (array $item) => !$item['retired']);
        $planned = array_filter($saved, static fn (array $lunch) => array_filter($lunch['items']) !== []);
        $changeable = ($isNext || $week->is($current)) && $active !== [];
        $message = LunchNote::tryFrom($note)?->message();

        $days = [];
        $unsafe = [];
        foreach ($active || $planned ? LunchPlans::weekdays($week) : [] as $day => $date) {
            $lunch = $saved[$day] ?? null;
            $parts = self::parts($lunch, $items);
            $foods = [];
            foreach (array_filter($parts) as $item) {
                array_push($foods, ...LunchItems::foods($item));
            }
            // Checked now, because an allergy or an item may have changed since the plan was made.
            $allergens = $this->allergies->in($foods);
            if ($allergens) {
                $unsafe[] = $date->format('l');
            }
            $days[$day] = [
                'parts' => $parts,
                'allergens' => $allergens,
                'pinned' => $lunch['pinned'] ?? false,
                'state' => LunchPlans::state($lunch),
                'note' => $day === $noteDay ? $message : null,
            ];
        }
        return [
            'days' => $days,
            'unsafe' => $unsafe,
            'changeable' => $changeable,
            'missing' => $changeable ? $this->missing($active) : [],
            'fillsLater' => $isNext && !$this->lunches->isApproved($week),
            'note' => isset(LunchPlans::weekdays($week)[$noteDay]) ? null : $message,
            'weekState' => LunchPlans::weekState($week, $saved),
            // Without items, the household isn't planning lunches, so none of them is missing anything.
            'incomplete' => $active === [] ? 0 : count(array_filter($days, static fn (array $day) => in_array(null, $day['parts'], true))),
        ];
    }

    /**
     * @param array<int, array<string, mixed>> $active
     * @return list<string> why a group has nothing to suggest, for each that hasn't
     */
    private function missing(array $active): array
    {
        $missing = [];
        foreach (LunchGroup::cases() as $group) {
            $inGroup = array_filter($active, static fn (array $item) => $item['group'] === $group);
            if (!$inGroup) {
                $missing[] = "there are no {$group->many()} on the list";
            } elseif (!array_filter($inGroup, fn (array $item) => !$this->allergies->in(LunchItems::foods($item)))) {
                $missing[] = "every {$group->one()} contains, or could contain, something a person here is allergic to";
            }
        }
        return $missing;
    }

    /**
     * @param ?array{items: array<string, ?int>} $lunch
     * @param array<int, array<string, mixed>> $items
     * @return array<string, ?array<string, mixed>> the item in each group, or null for a part with nothing
     */
    private static function parts(?array $lunch, array $items): array
    {
        $parts = [];
        foreach (LunchGroup::cases() as $group) {
            $id = $lunch['items'][$group->value] ?? null;
            $parts[$group->value] = $id === null ? null : $items[$id];
        }
        return $parts;
    }

    /**
     * @param \Closure(Request, Week, string): ?LunchNote $change
     * @return \Closure(Request, string, string): Response
     */
    private function dayChange(\Closure $change): \Closure
    {
        return function (Request $request, string $monday, string $day) use ($change) {
            $week = $this->changeable($monday, $day);
            return $week === null ? self::tooLate() : self::back($week, $change($request, $week, $day), $day);
        };
    }

    private function rerollWeek(Request $request, string $monday): Response
    {
        $week = $this->changeable($monday);
        if ($week === null) {
            return self::tooLate();
        }
        // Days of this week that have gone by are left alone.
        $today = $this->config->now()->setTimezone($this->household->timeZone())->format('Y-m-d');
        $note = $this->lunches->rerollWeek($week, $request->field('seen'), max($today, $week->key()), $this->config->random());
        return self::back($week, $note);
    }

    private function showDay(string $monday, string $day): Response
    {
        $week = $this->changeable($monday, $day) ?? throw new NotFound("$monday is over.");
        if ($this->plans->days($week) === null) {
            throw new NotFound("No plan for $monday.");
        }
        $items = $this->items->all();
        $saved = $this->lunches->saved($week);

        $planned = [];
        foreach (LunchPlans::weekdays($week) as $other => $date) {
            foreach (array_filter($saved[$other]['items'] ?? []) as $id) {
                $planned[$id][] = $date->format('l');
            }
        }
        $choices = array_fill_keys(array_column(LunchGroup::cases(), 'value'), []);
        foreach ($items as $id => $item) {
            if (!$item['retired']) {
                $choices[$item['group']->value][] = [
                    'item' => $item,
                    'allergens' => $this->allergies->in(LunchItems::foods($item)),
                    'planned' => $planned[$id] ?? [],
                ];
            }
        }
        $lunch = $saved[$day] ?? null;
        $date = LunchPlans::weekdays($week)[$day];
        return Response::page('lunch-day', [
            'title' => 'Lunch on ' . $date->format('l j F'),
            'week' => $week,
            'day' => $day,
            'parts' => self::parts($lunch, $items),
            'state' => LunchPlans::state($lunch),
            'choices' => $choices,
        ]);
    }

    /**
     * The week that starts on $monday, or null if it's over and so can't be changed. $day must be one of its
     * weekdays.
     */
    private function changeable(string $monday, ?string $day = null): ?Week
    {
        $zone = $this->household->timeZone();
        $week = Week::withDate($monday);
        if ($zone === null || $week === null || $week->key() !== $monday
            || ($day !== null && !isset(LunchPlans::weekdays($week)[$day]))) {
            throw new NotFound('No such lunch.');
        }
        $current = Week::at($this->config->now(), $zone);
        if ($week->key() < $current->key()) {
            return null;
        }
        if (!$week->is($current) && !$week->is($current->next())) {
            throw new NotFound("No plan for $monday.");
        }
        return $week;
    }

    private static function tooLate(): Response
    {
        return Response::page('message', [
            'title' => 'That week is over',
            'message' => "Plans for past weeks can't be changed.",
        ], 403);
    }

    /** The week page, at the day that was changed, saying why if it wasn't. */
    private static function back(Week $week, ?LunchNote $note, ?string $day = null): Response
    {
        $query = $note === null ? '' : '?' . http_build_query(['lunch_note' => $note->value] + ($day === null ? [] : ['lunch_day' => $day]));
        return Response::redirect($week->path() . $query . '#' . ($day === null ? 'plan' : "day-$day"));
    }
}
