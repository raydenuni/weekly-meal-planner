<?php

declare(strict_types=1);

namespace MealPlanner;

/**
 * Leftover lunches: their part of the week page, and the page where a person chooses something else for one day.
 * Past weeks show only what was chosen, because who ate leftovers then isn't saved.
 *
 * @phpstan-import-type Choice from AdultLunches
 */
final readonly class AdultLunchPages
{
    public function __construct(
        private AdultLunches $lunches,
        private LunchPages $kidsLunches,
        private WeekPlans $plans,
        private MealHistory $history,
        private Meals $meals,
        private Allergies $allergies,
    ) {
    }

    /** @return array<string, \Closure(Request, int|string...): Response> */
    public function routes(): array
    {
        return [
            'GET /weeks/{date}/adult-lunches/{date}' => $this->showDay(...),
            'POST /weeks/{date}/adult-lunches/{date}/{id}' => $this->choose(...),
        ];
    }

    /** What a page shows of the week's leftover lunches, sent back when the week is approved. */
    public function weekState(Week $week): string
    {
        return $this->lunches->weekState($week);
    }

    /**
     * What the week page shows. Days without anything to show are left out, which is every day for a household where
     * nobody eats leftovers.
     *
     * @return array{days: array<string, array{lines: list<array<string, mixed>>, dinnerToo: bool}>,
     *     unsafe: list<string>, changeable: bool, weekState: string}
     */
    public function onWeekPage(Week $week, Week $current): array
    {
        $changeable = $week->is($current) || $week->is($current->next());
        $eaters = $changeable ? $this->lunches->eaters() : [];
        $saved = $this->lunches->saved($week);
        $dinners = $eaters ? $this->plans->days($week) : null;

        $days = [];
        $unsafe = [];
        foreach (LunchPlans::weekdays($week) as $day => $date) {
            $choices = $saved[$day] ?? [];
            if ($changeable) {
                $choices = array_intersect_key($choices, $eaters);
            }
            $lines = [];
            // Those who haven't chosen all eat the same, so they share a line.
            $rest = array_diff_key($eaters, $choices);
            if ($rest) {
                $lines[] = $this->leftovers($day, $rest);
            }
            foreach ($choices as $id => $choice) {
                $lines[] = $this->chosen($id, $choice);
            }
            if (!$lines) {
                continue;
            }
            if (array_filter(array_column($lines, 'allergens'))) {
                $unsafe[] = $date->format('l');
            }
            $days[$day] = [
                'lines' => $lines,
                // A dinner of leftovers is the night before's again, as this lunch is.
                'dinnerToo' => $rest && $lines[0]['meal'] !== null && ($dinners[$day]['kind'] ?? null) === DayKind::Leftovers,
            ];
        }
        return [
            'days' => $days,
            'unsafe' => $unsafe,
            'changeable' => $changeable,
            'weekState' => $this->lunches->weekState($week),
        ];
    }

    private function showDay(Request $request, string $monday, string $day): Response
    {
        $week = $this->kidsLunches->changeable($monday, $day) ?? throw new NotFound("$monday is over.");
        if ($this->plans->days($week) === null) {
            throw new NotFound("No plan for $monday.");
        }
        $saved = $this->lunches->saved($week)[$day] ?? [];
        $meals = $this->meals->available();
        usort($meals, static fn (Meal $a, Meal $b) => strnatcasecmp($a->name, $b->name));

        $people = [];
        foreach ($this->lunches->eaters() as $id => $name) {
            $choice = $saved[$id] ?? null;
            $options = [];
            foreach ($meals as $meal) {
                $options[$meal->key()] = [
                    'name' => $meal->name,
                    'allergies' => array_column($this->allergiesOf([$name], $meal->foods), 'allergy'),
                ];
            }
            $people[$id] = [
                'name' => $name,
                'line' => $choice === null ? $this->leftovers($day, [$id => $name]) : $this->chosen($id, $choice),
                'isChosen' => $choice !== null,
                'seen' => AdultLunches::state($choice),
                'options' => $options,
            ];
        }
        $date = $week->days()[$day];
        return Response::page('adult-lunch-day', [
            'title' => 'Leftover lunch on ' . $date->format('l j F'),
            'week' => $week,
            'day' => $day,
            'dayName' => $date->format('l'),
            'people' => $people,
            'note' => AdultLunchNote::tryFrom($request->query('note'))?->message(),
        ]);
    }

    private function choose(Request $request, string $monday, string $day, int $profileId): Response
    {
        $week = $this->kidsLunches->changeable($monday, $day);
        if ($week === null) {
            return LunchPages::tooLate();
        }
        $meal = null;
        $text = null;
        $problem = null;
        switch ($request->field('what')) {
            case 'meal':
                // Looked at before the lock, because looking at recipes can start a transaction of its own.
                $key = $request->field('meal');
                $meal = array_values(array_filter($this->meals->available(), static fn (Meal $meal) => $meal->key() === $key))[0] ?? null;
                $problem = $meal === null ? AdultLunchNote::Unavailable : null;
                break;
            case 'note':
                $text = Text::tidy($request->field('note'));
                $problem = $text === '' || mb_strlen($text) > 200 ? AdultLunchNote::BadNote : null;
                break;
            case 'leftovers':
                break;
            default:
                throw new NotFound('No such kind of lunch.');
        }
        $problem ??= $this->lunches->choose($week, $day, $profileId, $meal, $text, $request->field('seen'));
        return Response::redirect($problem === null
            ? $week->path() . "#day-$day"
            : $week->path() . "/adult-lunches/$day?note=$problem->value");
    }

    /**
     * The line for people who eat what was cooked the night before, or who have nothing to eat because nothing was.
     *
     * @param array<int, string> $people names by profile id
     * @return array<string, mixed>
     */
    private function leftovers(string $day, array $people): array
    {
        $before = (new \DateTimeImmutable($day, new \DateTimeZone('UTC')))->modify('-1 day');
        ['meal' => $meal, 'side' => $side, 'why' => $why] = $this->history->cookedOn($before->format('Y-m-d'));
        return [
            'ids' => array_keys($people),
            'names' => array_values($people),
            'chosen' => false,
            'meal' => $meal,
            'side' => $side,
            'note' => null,
            'from' => $before->format('l'),
            'why' => $why,
            'allergens' => $meal === null ? [] : $this->allergiesOf($people, [...$meal->foods, ...($side->foods ?? [])]),
        ];
    }

    /**
     * @param Choice $choice
     * @return array<string, mixed>
     */
    private function chosen(int $profileId, array $choice): array
    {
        $meal = $choice['kind'] === null ? null : $this->meals->get($choice['kind'], $choice['id']);
        return [
            'ids' => [$profileId],
            'names' => [$choice['name']],
            'chosen' => true,
            'meal' => $meal,
            'side' => null,
            'note' => $choice['note'],
            'from' => null,
            'why' => null,
            // Checked now, because an allergy or a meal may have changed since it was chosen.
            'allergens' => $meal === null ? [] : $this->allergiesOf([$choice['name']], $meal->foods),
        ];
    }

    /**
     * @param array<string> $people their names
     * @param list<array{name: string, amount: ?string}> $foods
     * @return list<array{person: string, allergy: string, foods: list<string>}>
     */
    private function allergiesOf(array $people, array $foods): array
    {
        return array_values(array_filter(
            $this->allergies->in($foods),
            static fn (array $found) => in_array($found['person'], $people, true),
        ));
    }
}
