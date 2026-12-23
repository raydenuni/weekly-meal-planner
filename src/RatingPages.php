<?php

declare(strict_types=1);

namespace MealPlanner;

/** Saves ratings. They're shown on each meal's own page, by templates/ratings.php. */
final readonly class RatingPages
{
    public function __construct(private Ratings $ratings, private QuickMeals $meals, private Recipes $recipes)
    {
    }

    /** @return array<string, \Closure(Request, int...): Response> */
    public function routes(): array
    {
        return [
            'POST /quick-meals/{id}/ratings' => fn (Request $request, int $id) => $this->save($request, MealKind::QuickMeal, $id),
            'POST /recipes/{id}/ratings' => fn (Request $request, int $id) => $this->save($request, MealKind::Recipe, $id),
        ];
    }

    private function save(Request $request, MealKind $kind, int $id): Response
    {
        match ($kind) {
            MealKind::QuickMeal => $this->meals->get($id),
            MealKind::Recipe => $this->recipes->get($id),
        };
        $chosen = $request->field('rating');
        // "none" clears the rating. A missing value is refused, so it can't clear by accident.
        $rating = $chosen === 'none' ? null : (Rating::tryFrom($chosen) ?? throw new NotFound('No such rating.'));
        $profileId = (int) $request->field('profile');
        $this->ratings->set($kind, $id, $profileId, $rating);
        return Response::redirect($kind->path($id) . "#rating-$profileId");
    }
}
