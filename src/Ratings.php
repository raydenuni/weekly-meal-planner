<?php

declare(strict_types=1);

namespace MealPlanner;

use PDO;

/** What each person in the household thinks of each meal. */
final readonly class Ratings
{
    public function __construct(private PDO $database)
    {
    }

    /** @return list<array{profileId: int, name: string, rating: ?Rating}> every profile, in name order */
    public function forMeal(MealKind $kind, int $mealId): array
    {
        $statement = $this->database->prepare(
            'SELECT profiles.id, profiles.name, ratings.rating FROM profiles
             LEFT JOIN ratings ON ratings.profile_id = profiles.id AND ratings.meal_kind = ? AND ratings.meal_id = ?
             ORDER BY profiles.name'
        );
        $statement->execute([$kind->value, $mealId]);
        return array_map(static fn (array $row) => [
            'profileId' => (int) $row['id'],
            'name' => $row['name'],
            'rating' => $row['rating'] === null ? null : Rating::from($row['rating']),
        ], $statement->fetchAll());
    }

    /** @return array<int, array<string, Rating>> every rating, by profile id and then Meal::key() */
    public function all(): array
    {
        $ratings = [];
        foreach ($this->database->query('SELECT profile_id, meal_kind, meal_id, rating FROM ratings') as $row) {
            $ratings[$row['profile_id']][MealKind::from($row['meal_kind'])->key((int) $row['meal_id'])] = Rating::from($row['rating']);
        }
        return $ratings;
    }

    /** The meal must exist. A null rating clears it. */
    public function set(MealKind $kind, int $mealId, int $profileId, ?Rating $rating): void
    {
        $profile = $this->database->prepare('SELECT 1 FROM profiles WHERE id = ?');
        $profile->execute([$profileId]);
        if ($profile->fetch() === false) {
            throw new NotFound("No profile $profileId.");
        }

        if ($rating === null) {
            $this->database->prepare('DELETE FROM ratings WHERE meal_kind = ? AND meal_id = ? AND profile_id = ?')
                ->execute([$kind->value, $mealId, $profileId]);
            return;
        }
        $this->database->prepare(
            'INSERT INTO ratings (meal_kind, meal_id, profile_id, rating) VALUES (?, ?, ?, ?) AS new
             ON DUPLICATE KEY UPDATE rating = new.rating'
        )->execute([$kind->value, $mealId, $profileId, $rating->value]);
    }
}
