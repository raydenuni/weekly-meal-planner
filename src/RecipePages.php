<?php

declare(strict_types=1);

namespace MealPlanner;

final readonly class RecipePages
{
    public function __construct(private Recipes $recipes, private Ratings $ratings, private Config $config)
    {
    }

    /** @return array<string, \Closure(Request, int...): Response> */
    public function routes(): array
    {
        return [
            'GET /recipes' => fn () => $this->list(),
            'POST /recipes/refresh' => fn () => $this->refresh(),
            'GET /recipes/{id}' => fn (Request $request, int $id) => $this->show($id),
        ];
    }

    private function list(): Response
    {
        $refresh = $this->recipes->lastRefresh();
        $time = $refresh['succeededAt'];
        return Response::page('recipes', [
            'title' => 'Recipes',
            'recipes' => $this->recipes->all(),
            'isConnected' => $this->config->drive !== null,
            'problem' => $refresh['problem'],
            'refreshed' => $time === null ? null : Text::ago($time, $this->config->now()),
        ]);
    }

    private function refresh(): Response
    {
        $drive = $this->config->googleDrive();
        if ($drive !== null) {
            // Carry on if the phone locks or the page is closed.
            ignore_user_abort(true);
            $this->recipes->refresh($drive, $this->config->refreshSeconds());
        }
        return Response::redirect('/recipes');
    }

    private function show(int $id): Response
    {
        $recipe = $this->recipes->get($id);
        return Response::page('recipe', [
            'title' => $recipe['name'],
            'text' => $recipe['text'],
            'link' => 'https://docs.google.com/document/d/' . rawurlencode($recipe['drive_id']) . '/edit',
            'mealPath' => MealKind::Recipe->path($id),
            'ratings' => $this->ratings->forMeal(MealKind::Recipe, $id),
        ]);
    }
}
