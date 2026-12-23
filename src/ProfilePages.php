<?php

declare(strict_types=1);

namespace MealPlanner;

final readonly class ProfilePages
{
    public function __construct(private Profiles $profiles)
    {
    }

    /** @return array<string, \Closure(Request, int...): Response> */
    public function routes(): array
    {
        return [
            'GET /profiles' => fn () => $this->list(),
            'POST /profiles' => $this->add(...),
            'GET /profiles/{id}' => fn (Request $request, int $id) => $this->show($id),
            'POST /profiles/{id}' => $this->rename(...),
            'POST /profiles/{id}/leftover-lunches' => $this->setLeftovers(...),
            'GET /profiles/{id}/remove' => fn (Request $request, int $id) => Response::page('profile-remove', [
                'title' => "Remove {$this->profiles->get($id)['name']}?",
                'id' => $id,
            ]),
            'POST /profiles/{id}/remove' => $this->remove(...),
            'POST /profiles/{id}/preferences' => $this->addFoods(...),
            'POST /profiles/{id}/preferences/{id}/remove' => $this->removeFood(...),
        ];
    }

    private function list(string $name = '', ?string $problem = null): Response
    {
        return Response::page('profiles', [
            'title' => 'Profiles',
            'profiles' => $this->profiles->all(),
            'name' => $name,
            'problem' => $problem,
        ], $problem === null ? 200 : 422);
    }

    /**
     * @param array<string, string> $problems by form: "name" or a FoodKind value
     * @param array<string, string> $entered what was typed in those forms
     */
    private function show(int $id, array $problems = [], array $entered = []): Response
    {
        $profile = $this->profiles->get($id);
        return Response::page('profile', [
            'title' => $profile['name'],
            'profile' => $profile,
            'problems' => $problems,
            'entered' => $entered,
        ], $problems ? 422 : 200);
    }

    private function add(Request $request): Response
    {
        $name = $request->field('name');
        try {
            return Response::redirect("/profiles/{$this->profiles->add($name)}");
        } catch (InvalidInput $e) {
            return $this->list($name, $e->getMessage());
        }
    }

    private function rename(Request $request, int $id): Response
    {
        $name = $request->field('name');
        try {
            $this->profiles->rename($id, $name);
            return Response::redirect("/profiles/$id");
        } catch (InvalidInput $e) {
            return $this->show($id, ['name' => $e->getMessage()], ['name' => $name]);
        }
    }

    private function setLeftovers(Request $request, int $id): Response
    {
        $this->profiles->setEatsLeftovers($id, $request->field('eats') === '1');
        return Response::redirect("/profiles/$id#lunch");
    }

    private function remove(Request $request, int $id): Response
    {
        $this->profiles->remove($id);
        return Response::redirect('/profiles');
    }

    private function addFoods(Request $request, int $id): Response
    {
        $kind = FoodKind::tryFrom($request->field('kind')) ?? throw new NotFound('No such kind of preference.');
        $ingredients = $request->field('ingredients');
        try {
            $this->profiles->addFoods($id, $kind, $ingredients);
            return Response::redirect("/profiles/$id#$kind->value");
        } catch (InvalidInput $e) {
            return $this->show($id, [$kind->value => $e->getMessage()], [$kind->value => $ingredients]);
        }
    }

    private function removeFood(Request $request, int $id, int $foodId): Response
    {
        $this->profiles->removeFood($id, $foodId);
        return Response::redirect("/profiles/$id");
    }
}
