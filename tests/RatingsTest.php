<?php

declare(strict_types=1);

namespace MealPlanner\Tests;

final class RatingsTest extends AppTestCase
{
    private Browser $browser;

    protected function setUp(): void
    {
        parent::setUp();
        $this->browser = $this->openAppSignedIn();
    }

    public function testAQuickMealShowsEveryProfileAsNotRatedAtFirst(): void
    {
        $this->addProfile('Sam');
        $this->addProfile('Alex');
        $meal = $this->addMeal('Tacos');

        self::assertSame(['Alex' => null, 'Sam' => null], $this->ratings($meal));
        $body = $this->browser->get($meal)->body;
        self::assertSame(2, preg_match_all('~>Not rated<~', $body));
        self::assertStringContainsString('src="/assets/ratings.js"', $body);
        self::assertSame(200, $this->browser->get('/assets/ratings.js')->status);
    }

    public function testSeveralPeopleAreRatedAndRatingsAreChangedAndCleared(): void
    {
        $alex = $this->addProfile('Alex');
        $sam = $this->addProfile('Sam');
        $robin = $this->addProfile('Robin');
        $meal = $this->addMeal('Tacos');

        self::assertSame("$meal#rating-$alex", $this->rate($meal, $alex, 'up')->redirectsTo());
        $this->rate($meal, $sam, 'down');
        self::assertSame(['Alex' => 'up', 'Robin' => null, 'Sam' => 'down'], $this->ratings($meal));

        $this->rate($meal, $alex, 'okay');
        $this->rate($meal, $robin, 'up');
        $this->rate($meal, $sam, 'none');
        self::assertSame(['Alex' => 'okay', 'Robin' => 'up', 'Sam' => null], $this->ratings($meal));
    }

    public function testLoveItIsARatingAboveThumbsUp(): void
    {
        $alex = $this->addProfile('Alex');
        $meal = $this->addMeal('Tacos');

        $this->rate($meal, $alex, 'love');

        self::assertSame(['Alex' => 'love'], $this->ratings($meal));
        $body = $this->browser->get($meal)->body;
        self::assertSame(1, preg_match_all('~>Rated love it<~', $body));
        self::assertLessThan(strpos($body, '>Thumbs up<'), strpos($body, '>Love it<'), 'Best first.');
    }

    public function testNotRatedLooksDifferentFromOkay(): void
    {
        $alex = $this->addProfile('Alex');
        $this->addProfile('Sam');
        $meal = $this->addMeal('Tacos');
        $this->rate($meal, $alex, 'okay');

        $body = $this->browser->get($meal)->body;

        self::assertSame(1, preg_match_all('~>Not rated<~', $body));
        self::assertSame(1, preg_match_all('~>Rated okay<~', $body));
        self::assertSame(1, preg_match_all('~aria-pressed="true"~', $body));
    }

    public function testEachMealHasItsOwnRatings(): void
    {
        $alex = $this->addProfile('Alex');
        $tacos = $this->addMeal('Tacos');
        $pizza = $this->addMeal('Frozen pizza');
        $soup = $this->addRecipe('Lentil soup');
        self::assertSame(basename($tacos), basename($soup), 'A quick meal and a recipe with the same number.');

        $this->rate($tacos, $alex, 'up');
        $this->rate($soup, $alex, 'down');

        self::assertSame(['Alex' => 'up'], $this->ratings($tacos));
        self::assertSame(['Alex' => null], $this->ratings($pizza));
        self::assertSame(['Alex' => 'down'], $this->ratings($soup));
    }

    public function testRecipesAreRatedToo(): void
    {
        $alex = $this->addProfile('Alex');
        $sam = $this->addProfile('Sam');
        $soup = $this->addRecipe('Lentil soup');

        self::assertSame("$soup#rating-$sam", $this->rate($soup, $sam, 'up')->redirectsTo());
        $this->rate($soup, $alex, 'okay');
        self::assertSame(['Alex' => 'okay', 'Sam' => 'up'], $this->ratings($soup));

        $this->rate($soup, $alex, 'none');
        self::assertSame(['Alex' => null, 'Sam' => 'up'], $this->ratings($soup));
    }

    public function testRemovingAProfileRemovesItsRatings(): void
    {
        $alex = $this->addProfile('Alex');
        $sam = $this->addProfile('Sam');
        $meal = $this->addMeal('Tacos');
        $soup = $this->addRecipe('Lentil soup');
        foreach ([$meal, $soup] as $path) {
            $this->rate($path, $alex, 'up');
            $this->rate($path, $sam, 'down');
        }

        self::assertStringContainsString('meal ratings', $this->browser->get("/profiles/$alex/remove")->body);
        $this->browser->post("/profiles/$alex/remove");

        self::assertSame(['Sam' => 'down'], $this->ratings($meal));
        self::assertSame(['Sam' => 'down'], $this->ratings($soup));
        self::assertSame(2, (int) self::database()->query('SELECT COUNT(*) FROM ratings')->fetchColumn());
    }

    public function testWithoutProfilesTheMealAsksForOne(): void
    {
        $body = $this->browser->get($this->addMeal('Tacos'))->body;

        self::assertStringContainsString('to rate meals', $body);
        self::assertStringNotContainsString('/ratings"', $body);
    }

    public function testUnusableRatingsAreRefusedAndChangeNothing(): void
    {
        $alex = $this->addProfile('Alex');
        $meal = $this->addMeal('Tacos');
        $this->rate($meal, $alex, 'up');

        self::assertSame(404, $this->rate($meal, $alex, 'brilliant')->status);
        self::assertSame(404, $this->browser->post("$meal/ratings", ['profile' => $alex])->status, 'Nothing chosen.');
        self::assertSame(404, $this->rate($meal, 999, 'down')->status);
        self::assertSame(404, $this->rate('/quick-meals/999', $alex, 'down')->status);
        self::assertSame(404, $this->rate('/recipes/999', $alex, 'down')->status);

        self::assertSame(['Alex' => 'up'], $this->ratings($meal));
    }

    public function testRatingNeedsASignInAndComesFromTheApp(): void
    {
        $alex = $this->addProfile('Alex');
        $meal = $this->addMeal('Tacos');

        $stranger = new Browser($this->browser->address);
        $page = $stranger->post("$meal/ratings", ['profile' => $alex, 'rating' => 'down']);
        self::assertSame('/sign-in', $page->redirectsTo());
        $page = $this->browser->post(
            "$meal/ratings",
            ['profile' => $alex, 'rating' => 'down'],
            ['Sec-Fetch-Site' => 'cross-site'],
        );
        self::assertSame(403, $page->status);

        self::assertSame(['Alex' => null], $this->ratings($meal));
    }

    public function testAFailedSaveSaysSo(): void
    {
        $alex = $this->addProfile('Alex');
        $meal = $this->addMeal('Tacos');
        $this->breakTables('DROP TABLE ratings');

        $page = $this->rate($meal, $alex, 'up');

        self::assertSame(500, $page->status);
        self::assertStringContainsString('The app had a problem', $page->body);
    }

    public function testNamesAreShownAsPlainText(): void
    {
        $this->addProfile('<b>R</b>');

        self::assertStringNotContainsString('<b>R', $this->browser->get($this->addMeal('Tacos'))->html);
    }

    private function addProfile(string $name): int
    {
        $path = $this->browser->post('/profiles', ['name' => $name])->redirectsTo() ?? '';
        self::assertMatchesRegularExpression('~^/profiles/\d+$~', $path);
        return (int) basename($path);
    }

    private function addMeal(string $name): string
    {
        $path = $this->browser->post('/quick-meals', [
            'name' => $name,
            'ingredient_name' => ['Beans'],
            'ingredient_amount' => ['1 tin'],
        ])->redirectsTo() ?? '';
        self::assertMatchesRegularExpression('~^/quick-meals/\d+$~', $path);
        return $path;
    }

    private function addRecipe(string $name): string
    {
        $this->changeSettings(['google' => ['address' => $this->startGoogle()], 'drive' => [
            'folder' => FakeGoogle::FOLDER,
            'email' => FakeGoogle::EMAIL,
            'key' => FakeGoogle::privateKey(),
        ]]);
        (new FakeGoogle($this->workDir))->put('soup', $name, 'Simmer the lentils.');
        $this->browser->post('/recipes/refresh');
        self::assertSame(1, preg_match('~href="(/recipes/\d+)"~', $this->browser->get('/recipes')->body, $match));
        return $match[1];
    }

    private function rate(string $meal, int $profile, string $rating): Page
    {
        return $this->browser->post("$meal/ratings", ['profile' => $profile, 'rating' => $rating]);
    }

    /** @return array<string, ?string> the rating shown as current for each name on the meal's page */
    private function ratings(string $meal): array
    {
        $page = $this->browser->get($meal);
        self::assertSame(200, $page->status);
        preg_match_all('~<form[^>]*class="rating[ "].*?</form>~s', $page->html, $forms);
        $ratings = [];
        foreach ($forms[0] as $form) {
            self::assertSame(1, preg_match('~<legend>(.*?)</legend>~s', $form, $name));
            preg_match_all('~value="(\w*)"\s+aria-pressed="true"~', $form, $pressed);
            self::assertLessThanOrEqual(1, count($pressed[1]));
            $ratings[$name[1]] = $pressed[1][0] ?? null;
        }
        return $ratings;
    }
}
