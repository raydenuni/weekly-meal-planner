<?php

declare(strict_types=1);

namespace MealPlanner\Tests;

/** Loads invented recipes from a fake Drive folder and fills in their review forms. */
trait ReviewsRecipes
{
    private Browser $browser;
    private FakeGoogle $google;

    protected function setUp(): void
    {
        parent::setUp();
        $this->browser = $this->openAppSignedIn();
        $this->google = new FakeGoogle($this->workDir);
        $this->changeSettings([
            'google' => ['address' => $this->startGoogle()],
            'drive' => ['folder' => FakeGoogle::FOLDER, 'email' => FakeGoogle::EMAIL, 'key' => FakeGoogle::privateKey()],
        ]);
    }

    /** Loads one of the invented recipes and returns its address. */
    private function load(string $name, string $fixture): string
    {
        $this->google->putRecipe(str_replace(' ', '-', $name), $name, $fixture);
        $this->browser->post('/recipes/refresh');
        return $this->addressOf($name);
    }

    private function addressOf(string $name): string
    {
        $body = $this->browser->get('/recipes')->body;
        self::assertSame(1, preg_match('~href="(/recipes/\d+)">' . preg_quote($name) . '<~', $body, $match), $name);
        return $match[1];
    }

    /** @return array{list<string>, list<string>} names of the recipes that need review, then of the reviewed ones */
    private function lists(): array
    {
        $body = $this->browser->get('/recipes')->body;
        return array_map(static function (string $heading) use ($body): array {
            preg_match("~<h2>$heading \(.*?</ul>~s", $body, $section);
            preg_match_all('~href="/recipes/\d+">([^<]+)<~', $section[0] ?? '', $match);
            return $match[1];
        }, ['Needs review', 'Reviewed']);
    }

    /** @return list<array{string, string}> the name and amount of each ingredient on the recipe's review form */
    private function ingredients(string $recipe): array
    {
        $form = $this->form($recipe);
        return array_values(array_filter(
            array_map(null, $form['ingredient_name'], $form['ingredient_amount']),
            static fn (array $row) => $row[0] !== '',
        ));
    }

    /** @return array<string, mixed> what the recipe's review form would send if nothing were changed */
    private function form(string $recipe): array
    {
        return $this->read($this->browser->get("$recipe/review"));
    }

    /** @return array<string, mixed> */
    private function read(Page $page): array
    {
        $fields = ['ingredient_id' => [], 'ingredient_name' => [], 'ingredient_amount' => [], 'ingredient_remove' => []];
        $dom = new \DOMDocument();
        @$dom->loadHTML('<?xml encoding="utf-8">' . $page->html);
        foreach ($dom->getElementsByTagName('input') as $input) {
            $name = $input->getAttribute('name');
            if (in_array($input->getAttribute('type'), ['radio', 'checkbox'], true) && !$input->hasAttribute('checked')) {
                continue;
            }
            if (str_ends_with($name, '[]')) {
                $fields[substr($name, 0, -2)][] = $input->getAttribute('value');
            } else {
                $fields[$name] = $input->getAttribute('value');
            }
        }
        return $fields;
    }

    /**
     * @param array<string, mixed> $form
     * @return array<string, mixed> the form with the first empty row filled in
     */
    private function withRow(array $form, string $name, string $amount): array
    {
        foreach ($form['ingredient_name'] as $i => $typed) {
            if ($typed === '' && $form['ingredient_amount'][$i] === '') {
                $form['ingredient_name'][$i] = $name;
                $form['ingredient_amount'][$i] = $amount;
                return $form;
            }
        }
        self::fail('The form has no empty row.');
    }
}
