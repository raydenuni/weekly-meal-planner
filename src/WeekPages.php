<?php

declare(strict_types=1);

namespace MealPlanner;

/**
 * The week plan. Next week's is made when someone first opens it; every other week only shows what was saved.
 * The current week and next week can be changed.
 */
final readonly class WeekPages
{
    public function __construct(
        private Household $household,
        private WeekPlans $plans,
        private Meals $meals,
        private Allergies $allergies,
        private Config $config,
        private LunchPages $lunches,
    ) {
    }

    /** @return array<string, \Closure(Request, int|string...): Response> */
    public function routes(): array
    {
        return [
            'GET /' => fn () => $this->inTimeZone(fn (Week $current) => $this->show($current->next(), $current)),
            'GET /weeks/{date}' => fn (Request $request, string $date) => $this->inTimeZone(fn (Week $current) => $this->atDate($request, $date, $current)),
            'GET /weeks/{date}/days/{date}' => fn (Request $request, string $monday, string $day) => $this->inTimeZone(fn (Week $current) => $this->showDay($monday, $day, $current)),
            'POST /weeks/{date}/reroll' => fn (Request $request, string $monday) => $this->inTimeZone(fn (Week $current) => $this->rerollWeek($request, $monday, $current)),
            'POST /weeks/{date}/days/{date}/pin' => $this->dayChange(fn (Request $request, Week $week, string $day) => $this->plans->pin(
                $week, $day, $request->field('pinned') === '1', $request->field('seen'),
            )),
            'POST /weeks/{date}/days/{date}/reroll' => $this->dayChange(fn (Request $request, Week $week, string $day) => $this->plans->reroll(
                $week, $day, $request->field('seen'), $this->config->random(), $this->config->now(),
            )),
            'POST /weeks/{date}/days/{date}/choose' => $this->dayChange(fn (Request $request, Week $week, string $day) => $this->plans->choose(
                $week, $day, $request->field('meal'), $request->field('seen'),
            )),
            'POST /weeks/{date}/days/{date}/move' => fn (Request $request, string $monday, string $day) => $this->inTimeZone(fn (Week $current) => $this->move($request, $monday, $day, $current)),
            'GET /time-zone' => fn () => $this->timeZoneForm($this->household->timeZone()?->getName()),
            'POST /time-zone' => $this->setTimeZone(...),
        ];
    }

    /**
     * @param \Closure(Request, Week, string): ?PlanNote $change
     * @return \Closure(Request, string, string): Response
     */
    private function dayChange(\Closure $change): \Closure
    {
        return fn (Request $request, string $monday, string $day) => $this->inTimeZone(function (Week $current) use ($request, $monday, $day, $change) {
            $week = $this->changeable($monday, $current, $day);
            return $week === null ? self::tooLate() : self::back($week, $change($request, $week, $day), $day);
        });
    }

    private function rerollWeek(Request $request, string $monday, Week $current): Response
    {
        $week = $this->changeable($monday, $current);
        if ($week === null) {
            return self::tooLate();
        }
        // Days of this week that have gone by are left alone.
        $from = $week->is($current) ? $this->today() : $week->key();
        $note = $this->plans->rerollWeek($week, $request->field('seen'), $from, $this->config->random(), $this->config->now());
        return self::back($week, $note);
    }

    private function move(Request $request, string $monday, string $day, Week $current): Response
    {
        $week = $this->changeable($monday, $current, $day);
        if ($week === null) {
            return self::tooLate();
        }
        $to = $request->field('to');
        if (!isset($week->days()[$to]) || $to === $day) {
            throw new NotFound('Not another day of that week.');
        }
        $note = $this->plans->move($week, $day, $to, $request->field('seen'));
        // To where the meal went, or back to where it still is.
        return self::back($week, $note, $note === null ? $to : $day);
    }

    /**
     * The week that starts on $monday, or null if it's over and so can't be changed. $day must be one of its days.
     */
    private function changeable(string $monday, Week $current, ?string $day = null): ?Week
    {
        $week = Week::withDate($monday);
        if ($week === null || $week->key() !== $monday || ($day !== null && !isset($week->days()[$day]))) {
            throw new NotFound('No such day.');
        }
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
            'title' => "That week is over",
            'message' => "Plans for past weeks can't be changed.",
        ], 403);
    }

    /** The week page, at the day that was changed, saying why if it wasn't. */
    private static function back(Week $week, ?PlanNote $note, ?string $day = null): Response
    {
        $query = $note === null ? '' : '?' . http_build_query(['note' => $note->value] + ($day === null ? [] : ['day' => $day]));
        return Response::redirect($week->path() . $query . '#' . ($day === null ? 'plan' : "day-$day"));
    }

    private function today(): string
    {
        return $this->config->now()->setTimezone($this->household->timeZone())->format('Y-m-d');
    }

    private function showDay(string $monday, string $day, Week $current): Response
    {
        $week = $this->changeable($monday, $current, $day) ?? throw new NotFound("$monday is over.");
        $days = $this->plans->days($week) ?? throw new NotFound("No plan for $monday.");
        $date = $week->days()[$day];
        ['meal' => $meal, 'pinned' => $pinned] = $days[$day] ?? ['meal' => null, 'pinned' => false];

        $planned = [];
        $others = [];
        $states = [];
        foreach ($week->days() as $key => $other) {
            $there = $days[$key]['meal'] ?? null;
            $states[] = WeekPlans::dayState($there?->key(), $days[$key]['pinned'] ?? false);
            if ($there !== null) {
                $planned[$there->key()][] = $other->format('l');
            }
            if ($key !== $day) {
                $others[$key] = ['name' => $other->format('l'), 'meal' => $there];
            }
        }
        $choices = array_map(fn (Meal $choice) => [
            'meal' => $choice,
            'allergens' => $this->allergies->in($choice->foods),
            'planned' => $planned[$choice->key()] ?? [],
        ], $this->meals->available());
        usort($choices, static fn (array $a, array $b) => strnatcasecmp($a['meal']->name, $b['meal']->name));

        return Response::page('day', [
            'title' => $date->format('l j F'),
            'week' => $week,
            'day' => $day,
            'dayName' => $date->format('l'),
            'meal' => $meal,
            'allergens' => $meal === null ? [] : $this->allergies->in($meal->foods),
            'pinned' => $pinned,
            'others' => $others,
            'choices' => $choices,
            'dayState' => WeekPlans::dayState($meal?->key(), $pinned),
            'weekState' => WeekPlans::weekState($states),
        ]);
    }

    private function atDate(Request $request, string $date, Week $current): Response
    {
        $week = Week::withDate($date) ?? throw new NotFound("No date $date.");
        // One address for each week.
        if ($week->key() !== $date) {
            return Response::redirect($week->path());
        }
        return $this->show(
            $week,
            $current,
            PlanNote::tryFrom($request->query('note')),
            $request->query('day'),
            $request->query('lunch_note'),
            $request->query('lunch_day'),
        );
    }

    private function show(
        Week $week,
        Week $current,
        ?PlanNote $note = null,
        string $noteDay = '',
        string $lunchNote = '',
        string $lunchDay = '',
    ): Response
    {
        $isNext = $week->is($current->next());
        if ($isNext) {
            $this->plans->draft($week, $this->config->random());
        }
        $saved = $this->plans->days($week);
        if ($saved === null && !$week->is($current)) {
            throw new NotFound("No plan for {$week->key()}.");
        }

        $days = [];
        $states = [];
        foreach ($saved === null ? [] : $week->days() as $key => $date) {
            ['meal' => $meal, 'pinned' => $pinned] = $saved[$key] ?? ['meal' => null, 'pinned' => false];
            $states[] = $state = WeekPlans::dayState($meal?->key(), $pinned);
            $days[] = [
                'key' => $key,
                'pinned' => $pinned,
                'state' => $state,
                'note' => $key === $noteDay ? $note?->message() : null,
                'name' => $date->format('l'),
                'date' => $date->format('j F'),
                'meal' => $meal,
                // Checked now, because an allergy or a meal may have changed since the plan was made.
                'allergens' => $meal === null ? [] : $this->allergies->in($meal->foods),
            ];
        }
        return Response::page('week', [
            'title' => match (true) {
                $isNext => 'Next week',
                $week->is($current) => 'This week',
                default => "{$week->label()} {$week->monday->format('Y')}",
            },
            'week' => $week,
            'isNext' => $isNext,
            'isCurrent' => $week->is($current),
            'current' => $current,
            'days' => $days,
            'lunches' => $days === [] ? null : $this->lunches->onWeekPage($week, $current, $lunchNote, $lunchDay),
            'changeable' => $days !== [] && ($isNext || $week->is($current)),
            'weekState' => WeekPlans::weekState($states),
            // A note about one day is shown there instead.
            'note' => isset($week->days()[$noteDay]) ? null : $note?->message(),
            'hasMeals' => $isNext && in_array(null, array_column($days, 'meal'), true) && $this->meals->available() !== [],
            'timeZone' => $this->household->timeZone()?->getName(),
        ]);
    }

    /** @param \Closure(Week): Response $page given the week it is now where the household lives */
    private function inTimeZone(\Closure $page): Response
    {
        $zone = $this->household->timeZone();
        return $zone === null ? $this->timeZoneForm(null) : $page(Week::at($this->config->now(), $zone));
    }

    private function setTimeZone(Request $request): Response
    {
        try {
            $this->household->setTimeZone($request->field('time_zone'));
            return Response::redirect('/');
        } catch (InvalidInput $e) {
            return $this->timeZoneForm($this->household->timeZone()?->getName(), $e->getMessage(), 422);
        }
    }

    private function timeZoneForm(?string $saved, ?string $problem = null, int $status = 200): Response
    {
        return Response::page('time-zone', [
            'title' => 'Your time zone',
            'zones' => \DateTimeZone::listIdentifiers(),
            'saved' => $saved,
            'now' => $saved === null ? null : $this->config->now()->setTimezone(new \DateTimeZone($saved))->format('l j F, H:i'),
            'problem' => $problem,
        ], $status);
    }
}
