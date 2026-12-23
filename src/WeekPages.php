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
        private MealHistory $history,
        private LunchPages $lunches,
        private AdultLunchPages $adultLunches,
    ) {
    }

    /** @return array<string, \Closure(Request, int|string...): Response> */
    public function routes(): array
    {
        return [
            'GET /' => fn () => $this->inTimeZone(fn (Week $current) => $this->show($current->next(), $current)),
            'GET /weeks/{date}' => fn (Request $request, string $date) => $this->inTimeZone(fn (Week $current) => $this->atDate($request, $date, $current)),
            'GET /weeks/{date}/days/{date}' => fn (Request $request, string $monday, string $day) => $this->inTimeZone(fn (Week $current) => $this->showDay($monday, $day, $current)),
            'GET /weeks' => fn () => $this->inTimeZone(fn (Week $current) => Response::page('past-weeks', [
                'title' => 'Past weeks',
                'weeks' => $this->plans->before($current),
            ])),
            'POST /weeks/{date}/reroll' => fn (Request $request, string $monday) => $this->inTimeZone(fn (Week $current) => $this->rerollWeek($request, $monday, $current)),
            'POST /weeks/{date}/days/{date}/pin' => $this->dayChange(fn (Request $request, Week $week, string $day) => $this->plans->pin(
                $week, $day, $request->field('pinned') === '1', $request->field('seen'),
            )),
            'POST /weeks/{date}/days/{date}/reroll' => $this->dayChange(fn (Request $request, Week $week, string $day) => $this->plans->reroll(
                $week, $day, $request->field('seen'), $this->config->random(), $this->config->now(), $this->today(),
            )),
            'POST /weeks/{date}/days/{date}/choose' => $this->dayChange(fn (Request $request, Week $week, string $day) => $this->plans->choose(
                $week, $day, $request->field('meal'), $request->field('seen'),
            )),
            'POST /weeks/{date}/days/{date}/side' => $this->dayChange(fn (Request $request, Week $week, string $day) => $this->plans->side(
                $week, $day, self::sideId($request->field('side')), $request->field('seen'),
            )),
            'POST /weeks/{date}/days/{date}/mark' => $this->dayChange(fn (Request $request, Week $week, string $day) => $this->plans->mark(
                $week, $day, DayKind::tryFrom($request->field('kind')) ?? throw new NotFound('No such kind of day.'),
                $request->field('seen'), $this->config->random(), $this->today(),
            )),
            'POST /weeks/{date}/days/{date}/move' => fn (Request $request, string $monday, string $day) => $this->inTimeZone(fn (Week $current) => $this->move($request, $monday, $day, $current)),
            ...(new HistoryPages($this->household, $this->plans, $this->history, $this->meals, $this->config, $this->lunches, $this->adultLunches))->routes(),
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

    /** Empty means no side. Anything else that isn't a number can't be one of the sides. */
    private static function sideId(string $field): ?int
    {
        return $field === '' ? null : (int) $field;
    }

    private function rerollWeek(Request $request, string $monday, Week $current): Response
    {
        $week = $this->changeable($monday, $current);
        if ($week === null) {
            return self::tooLate();
        }
        // Days of this week that have gone by are left alone.
        $from = $week->is($current) ? $this->today() : $week->key();
        $note = $this->plans->rerollWeek($week, $request->field('seen'), $from, $this->config->random(), $this->config->now(), $this->today());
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
        ['kind' => $kind, 'meal' => $meal, 'pinned' => $pinned, 'side' => $side] = $days[$day] ?? self::NOTHING;

        $planned = [];
        $others = [];
        $states = [];
        foreach ($week->days() as $key => $other) {
            $there = $days[$key]['meal'] ?? null;
            $states[] = self::stateOf($days[$key] ?? self::NOTHING);
            if ($there !== null) {
                $planned[$there->key()][] = $other->format('l');
            }
            if ($key !== $day) {
                $others[$key] = ['name' => $other->format('l'), 'meal' => $there, 'kind' => $days[$key]['kind'] ?? DayKind::Meal];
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
            'kind' => $kind,
            'recordable' => isset($days[$day]) && $day <= $this->today(),
            'meal' => $meal,
            'allergens' => $meal === null ? [] : $this->allergies->in($meal->foods),
            'pinned' => $pinned,
            'side' => $this->withWarnings($side),
            'takesSide' => $meal?->kind === MealKind::Recipe && in_array($meal->id, $this->meals->mainIds(), true),
            'sides' => $this->plans->sides(),
            'leftovers' => $kind === DayKind::Leftovers ? $this->leftovers($day) : null,
            'others' => $others,
            'choices' => $choices,
            'dayState' => self::stateOf($days[$day] ?? self::NOTHING),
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
            $this->plans->draft($week, $this->config->random(), $this->today());
        }
        $saved = $this->plans->days($week);
        if ($saved === null && !$week->is($current)) {
            throw new NotFound("No plan for {$week->key()}.");
        }

        $days = [];
        $states = [];
        foreach ($saved === null ? [] : $week->days() as $key => $date) {
            ['kind' => $kind, 'meal' => $meal, 'pinned' => $pinned, 'side' => $side, 'reason' => $reason] = $saved[$key] ?? self::NOTHING;
            $states[] = $state = self::stateOf($saved[$key] ?? self::NOTHING);
            $days[] = [
                'key' => $key,
                'pinned' => $pinned,
                'state' => $state,
                'note' => $key === $noteDay ? $note?->message() : null,
                'name' => $date->format('l'),
                'date' => $date->format('j F'),
                'kind' => $kind,
                'meal' => $meal,
                'reason' => $reason,
                // Checked now, because an allergy or a meal may have changed since the plan was made.
                'allergens' => $meal === null ? [] : $this->allergies->in($meal->foods),
                'side' => $this->withWarnings($side),
                'leftovers' => $kind === DayKind::Leftovers ? $this->leftovers($key) : null,
            ];
        }
        $approved = $saved !== null && $this->plans->isApproved($week);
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
            'adultLunches' => $days === [] ? null : $this->adultLunches->onWeekPage($week, $current),
            'approved' => $approved,
            'records' => $this->history->recorded($week),
            // The nights that can be recorded: up to today, this week or in a past week that was approved.
            'recordUntil' => $week->is($current) || ($week->key() < $current->key() && $approved) ? $this->today() : '',
            'changeable' => $days !== [] && ($isNext || $week->is($current)),
            'weekState' => WeekPlans::weekState($states),
            // A note about one day is shown there instead.
            'note' => isset($week->days()[$noteDay]) ? null : $note?->message(),
            // Marked days aren't missing anything.
            'unfilled' => $unfilled = (bool) array_filter($days, static fn (array $day) => $day['kind'] === DayKind::Meal && $day['meal'] === null),
            'emptyDays' => count(array_filter($days, static fn (array $day) => $day['kind'] === DayKind::Meal && $day['meal'] === null)),
            // Approving can't be undone and stops the app from filling days, so an untouched, empty plan isn't offered.
            'hasNothing' => $days !== [] && !array_filter($days, static fn (array $day) => $day['kind'] !== DayKind::Meal || $day['meal'] !== null),
            'hasMeals' => $isNext && !$approved && $unfilled && $this->meals->available() !== [],
            'timeZone' => $this->household->timeZone()?->getName(),
        ]);
    }

    /** A day that the plan has nothing saved for. */
    private const NOTHING = ['kind' => DayKind::Meal, 'meal' => null, 'pinned' => false, 'side' => null, 'reason' => null];

    /** @param array{kind: DayKind, meal: ?Meal, pinned: bool, side: ?Meal, reason: ?string} $day as WeekPlans::days() gives it */
    private static function stateOf(array $day): string
    {
        return WeekPlans::dayState($day['kind'], $day['meal']?->key(), $day['pinned'], $day['side']?->id);
    }

    /** @return ?array{meal: Meal, allergens: list<array{person: string, allergy: string, foods: list<string>}>} */
    private function withWarnings(?Meal $meal): ?array
    {
        return $meal === null ? null : ['meal' => $meal, 'allergens' => $this->allergies->in($meal->foods)];
    }

    /**
     * What a night of leftovers eats: the dinner cooked the night before, if one was.
     *
     * @return array{from: string, meal: ?Meal, side: ?Meal, why: string, allergens: list<array{person: string, allergy: string, foods: list<string>}>}
     *     from is the name of the night before, and why says what it is instead when meal is null
     */
    private function leftovers(string $day): array
    {
        $before = self::nightBefore($day);
        ['meal' => $meal, 'side' => $side, 'why' => $why] = $this->history->cookedOn($before->format('Y-m-d'));
        return [
            'from' => $before->format('l'),
            'meal' => $meal,
            'side' => $side,
            'why' => $why ?? '',
            'allergens' => $meal === null ? [] : $this->allergies->in([...$meal->foods, ...($side->foods ?? [])]),
        ];
    }

    private static function nightBefore(string $day): \DateTimeImmutable
    {
        return (new \DateTimeImmutable($day, new \DateTimeZone('UTC')))->modify('-1 day');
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
