<?php

declare(strict_types=1);

namespace MealPlanner;

use PDO;

/** Gathers what the planner needs to know from everything the household has saved. */
final readonly class Suggestions
{
    public function __construct(
        private PDO $database,
        private Meals $meals,
        private Profiles $profiles,
        private MealHistory $history,
    ) {
    }

    /**
     * Everything about the household that matters for suggesting dinners in a week.
     *
     * @param list<Meal> $meals those that may be suggested
     * @param string $today the date where the household lives
     */
    public function facts(Week $week, array $meals, string $today): SuggestionFacts
    {
        return new SuggestionFacts(
            $today,
            $this->people(),
            $this->history->lastEaten($today),
            $this->history->timesEaten($today, SuggestionWeights::OFTEN_DAYS),
            $this->planned($week, $today),
            $this->rerolls($today),
            $this->mains($week, $meals),
        );
    }

    /** @return list<array{ratings: array<string, Rating>, likes: list<string>, dislikes: list<string>}> */
    private function people(): array
    {
        $ratings = (new Ratings($this->database))->all();
        return array_map(static fn (array $profile) => [
            'ratings' => $ratings[$profile['id']] ?? [],
            'likes' => array_values($profile['foods'][FoodKind::Like->value]),
            'dislikes' => array_values($profile['foods'][FoodKind::Dislike->value]),
        ], $this->profiles->all());
    }

    /**
     * The dinners of the weeks on either side that don't count as eaten, or not yet: this week's Friday when next
     * week is drafted on a Wednesday. Days gone by in a week that nobody approved count here too, because they were
     * probably eaten. That only makes a suggestion less likely, and isn't meal history.
     *
     * @return array<string, string>
     */
    private function planned(Week $week, string $today): array
    {
        $rows = $this->database->prepare(
            "SELECT d.day, d.meal_kind, d.meal_id, r.day AS recorded, r.meal_kind AS eaten_kind, r.meal_id AS eaten_id
             FROM week_plan_dinners d
             JOIN week_plans w ON w.monday = d.monday
             LEFT JOIN dinner_records r ON r.day = d.day
             WHERE d.monday IN (?, ?) AND NOT (w.approved_at IS NOT NULL AND d.day < ?)
             ORDER BY d.day"
        );
        $rows->execute([$week->monday->modify('-7 days')->format('Y-m-d'), $week->next()->key(), $today]);
        $planned = [];
        foreach ($rows as $row) {
            // A record of what was eaten instead wins, as it does in meal history.
            [$kind, $id] = $row['recorded'] === null ? [$row['meal_kind'], $row['meal_id']] : [$row['eaten_kind'], $row['eaten_id']];
            if ($id !== null) {
                $planned[$row['day']] = MealKind::from($kind)->key((int) $id);
            }
        }
        return $planned;
    }

    /** @return list<array{meal: string, date: string, wholeWeek: bool}> those that still make a difference */
    private function rerolls(string $today): array
    {
        $rows = $this->database->prepare(
            'SELECT DISTINCT meal_kind, meal_id, DATE(rerolled_at) AS date, whole_week FROM rerolls WHERE rerolled_at >= DATE_SUB(?, INTERVAL ? DAY)'
        );
        $rows->execute([$today, SuggestionWeights::REROLL_HALF_LIFE_DAYS * 8]);
        return array_map(static fn (array $row) => [
            'meal' => MealKind::from($row['meal_kind'])->key((int) $row['meal_id']),
            'date' => $row['date'],
            'wholeWeek' => (bool) $row['whole_week'],
        ], $rows->fetchAll());
    }

    /**
     * @param list<Meal> $meals
     * @return array<string, list<string>>
     */
    private function mains(Week $week, array $meals): array
    {
        $mains = [];
        foreach ($meals as $meal) {
            $mains[$meal->key()] = MainIngredients::of($meal);
        }
        // A dinner already in the week may be one that can't be suggested any more.
        $rows = $this->database->prepare('SELECT meal_kind, meal_id FROM week_plan_dinners WHERE monday = ? AND meal_id IS NOT NULL');
        $rows->execute([$week->key()]);
        foreach ($rows->fetchAll() as $row) {
            $kind = MealKind::from($row['meal_kind']);
            $mains[$kind->key((int) $row['meal_id'])] ??= MainIngredients::of($this->meals->get($kind, (int) $row['meal_id']));
        }
        return $mains;
    }
}
