<?php

declare(strict_types=1);

namespace MealPlanner;

/** Approving a week plan, and recording what was eaten on a night that has come. */
final readonly class HistoryPages
{
    public function __construct(
        private Household $household,
        private WeekPlans $plans,
        private MealHistory $history,
        private Meals $meals,
        private Config $config,
        private LunchPages $lunches,
        private AdultLunchPages $adultLunches,
    ) {
    }

    /** @return array<string, \Closure(Request, string...): Response> */
    public function routes(): array
    {
        return [
            'GET /weeks/{date}/approve' => fn (Request $request, string $monday) => $this->confirmPast($monday),
            'POST /weeks/{date}/approve' => fn (Request $request, string $monday) => $this->approve($request, $monday),
            'GET /weeks/{date}/days/{date}/eaten' => fn (Request $request, string $monday, string $day) => $this->show($monday, $day),
            'POST /weeks/{date}/days/{date}/eaten' => fn (Request $request, string $monday, string $day) => $this->record($request, $monday, $day),
        ];
    }

    /** A past week is approved from a page of its own, because it can't be taken back. */
    private function confirmPast(string $monday): Response
    {
        $week = self::week($monday);
        $seen = $this->plans->savedState($week) ?? throw new NotFound("No plan for $monday.");
        $zone = $this->household->timeZone();
        if ($zone === null || $week->key() >= Week::at($this->config->now(), $zone)->key() || $this->plans->isApproved($week)) {
            return Response::redirect($week->path());
        }
        return Response::page('approve-past', [
            'title' => 'Approve a past week?',
            'week' => $week,
            'seen' => $seen,
            'lunchesSeen' => $this->lunches->weekState($week),
            'adultsSeen' => $this->adultLunches->weekState($week),
        ]);
    }

    /** Any week up to next week, so that one nobody approved in time isn't lost to history. */
    private function approve(Request $request, string $monday): Response
    {
        $week = self::week($monday);
        $zone = $this->household->timeZone();
        if ($zone === null) {
            return Response::redirect('/');
        }
        if ($week->key() > Week::at($this->config->now(), $zone)->next()->key()) {
            throw new NotFound("Too soon to approve $monday.");
        }
        $note = $this->plans->approve(
            $week,
            $request->field('seen'),
            fn () => $request->field('lunches_seen') === $this->lunches->weekState($week)
                && $request->field('adults_seen') === $this->adultLunches->weekState($week),
            $this->config->now(),
        );
        return Response::redirect($week->path() . ($note === null ? '' : "?note=$note->value") . '#plan');
    }

    private function show(string $monday, string $day): Response
    {
        $week = self::week($monday, $day);
        $refusal = $this->refusal($week, $day);
        if ($refusal !== null) {
            return $refusal;
        }
        $planned = $this->plans->days($week)[$day] ?? null;
        $date = $week->days()[$day];
        $choices = $this->meals->available();
        usort($choices, static fn (Meal $a, Meal $b) => strnatcasecmp($a->name, $b->name));
        return Response::page('eaten', [
            'title' => 'What we ate on ' . $date->format('l j F'),
            'week' => $week,
            'day' => $day,
            'dayName' => $date->format('l'),
            'marked' => ($planned['kind'] ?? DayKind::Meal) === DayKind::Meal ? null : $planned['kind']->label(),
            'meal' => $planned['meal'] ?? null,
            'side' => $planned['side'] ?? null,
            'record' => $this->history->recorded($week)[$day] ?? null,
            'seen' => $this->history->state($week, $day),
            'choices' => $choices,
        ]);
    }

    private function record(Request $request, string $monday, string $day): Response
    {
        $week = self::week($monday, $day);
        $refusal = $this->refusal($week, $day);
        if ($refusal !== null) {
            return $refusal;
        }
        $seen = $request->field('seen');
        $note = match ($request->field('what')) {
            'skipped' => $this->history->skip($week, $day, $seen),
            'meal' => $this->history->replaceWithMeal($week, $day, $request->field('meal'), $seen),
            'note' => $this->history->replaceWithNote($week, $day, $request->field('note'), $seen),
            'planned' => $this->history->undo($week, $day, $seen),
            default => throw new NotFound('No such kind of record.'),
        };
        $query = $note === null ? '' : '?' . http_build_query(['note' => $note->value, 'day' => $day]);
        return Response::redirect($week->path() . $query . "#day-$day");
    }

    /**
     * Why nothing can be recorded for a night, or null if it can: it's today or gone by, in this week or in a past
     * week that was approved.
     */
    private function refusal(Week $week, string $day): ?Response
    {
        $zone = $this->household->timeZone();
        if ($zone === null || $this->plans->days($week) === null) {
            throw new NotFound("No plan for {$week->key()}.");
        }
        $now = $this->config->now();
        $why = match (true) {
            $day > $now->setTimezone($zone)->format('Y-m-d') => "That day hasn't come yet.",
            $week->key() < Week::at($now, $zone)->key() && !$this->plans->isApproved($week) =>
                'That week was never approved. Approve it first, on its page.',
            default => null,
        };
        return $why === null ? null : Response::page('message', ['title' => "That can't be recorded", 'message' => $why], 403);
    }

    /** The week that starts on $monday. $day must be one of its days. */
    private static function week(string $monday, ?string $day = null): Week
    {
        $week = Week::withDate($monday);
        if ($week === null || $week->key() !== $monday || ($day !== null && !isset($week->days()[$day]))) {
            throw new NotFound('No such day.');
        }
        return $week;
    }
}
