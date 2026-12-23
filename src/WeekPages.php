<?php

declare(strict_types=1);

namespace MealPlanner;

/** The week plan. Next week's is made when someone first opens it; every other week only shows what was saved. */
final readonly class WeekPages
{
    public function __construct(
        private Household $household,
        private WeekPlans $plans,
        private Meals $meals,
        private Allergies $allergies,
        private Config $config,
    ) {
    }

    /** @return array<string, \Closure(Request, int|string...): Response> */
    public function routes(): array
    {
        return [
            'GET /' => fn () => $this->inTimeZone(fn (Week $current) => $this->show($current->next(), $current)),
            'GET /weeks/{date}' => fn (Request $request, string $date) => $this->inTimeZone(fn (Week $current) => $this->atDate($date, $current)),
            'GET /time-zone' => fn () => $this->timeZoneForm($this->household->timeZone()?->getName()),
            'POST /time-zone' => $this->setTimeZone(...),
        ];
    }

    private function atDate(string $date, Week $current): Response
    {
        $week = Week::withDate($date) ?? throw new NotFound("No date $date.");
        // One address for each week.
        return $week->key() === $date ? $this->show($week, $current) : Response::redirect($week->path());
    }

    private function show(Week $week, Week $current): Response
    {
        $isNext = $week->is($current->next());
        if ($isNext) {
            $this->plans->draft($week, $this->config->random());
        }
        $dinners = $this->plans->dinners($week);
        if ($dinners === null && !$week->is($current)) {
            throw new NotFound("No plan for {$week->key()}.");
        }

        $days = [];
        foreach ($dinners === null ? [] : $week->days() as $key => $date) {
            $meal = $dinners[$key] ?? null;
            $days[] = [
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
            'hasMeals' => $isNext && in_array(null, $dinners ?? [], true) && $this->meals->available() !== [],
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
