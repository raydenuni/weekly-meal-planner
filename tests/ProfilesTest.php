<?php

declare(strict_types=1);

namespace MealPlanner\Tests;

final class ProfilesTest extends AppTestCase
{
    private Browser $browser;

    protected function setUp(): void
    {
        parent::setUp();
        $this->browser = $this->openAppSignedIn();
    }

    public function testAProfileNeedsOnlyAName(): void
    {
        self::assertStringContainsString('href="/profiles"', $this->browser->get('/')->body);

        $profile = $this->addProfile('  Robin  ');

        self::assertStringContainsString('<h1>Robin</h1>', $this->browser->get($profile)->body);
        $list = $this->browser->get('/profiles')->body;
        self::assertStringContainsString("href=\"$profile\"", $list);
        self::assertSame(1, preg_match_all('/<input(?![^>]*type="hidden")/', $list), 'Only the name is asked for.');
    }

    public function testNamesMustBePresentShortAndDifferent(): void
    {
        $this->addProfile('Robin');
        $problems = [
            ' ' => 'Enter a first name or nickname',
            'robin' => 'already a profile called',
            str_repeat('x', 51) => 'at most 50 characters',
        ];

        foreach ($problems as $name => $problem) {
            $page = $this->browser->post('/profiles', ['name' => $name]);
            self::assertSame(422, $page->status);
            self::assertStringContainsString($problem, $page->body);
        }
        self::assertStringContainsString('value="robin"', $this->browser->post('/profiles', ['name' => 'robin'])->body);
        self::assertSame(1, preg_match_all('~href="/profiles/\d+"~', $this->browser->get('/profiles')->body));
    }

    public function testAProfileCanBeRenamed(): void
    {
        $this->addProfile('Alex');
        $profile = $this->addProfile('Robin');

        self::assertSame($profile, $this->browser->post($profile, ['name' => 'Rob'])->redirectsTo());
        self::assertStringContainsString('<h1>Rob</h1>', $this->browser->get($profile)->body);
        self::assertSame($profile, $this->browser->post($profile, ['name' => 'ROB'])->redirectsTo());

        $page = $this->browser->post($profile, ['name' => 'Alex']);
        self::assertSame(422, $page->status);
        self::assertStringContainsString('already a profile called', $page->body);
    }

    public function testLikesDislikesAndAllergiesAreKeptApart(): void
    {
        $robin = $this->addProfile('Robin');
        $alex = $this->addProfile('Alex');
        $this->addFood($robin, 'like', 'Mushrooms');
        $this->addFood($robin, 'dislike', 'olives');
        $this->addFood($robin, 'allergy', 'cashews');

        self::assertSame(['Mushrooms'], $this->foods($robin, 'like'));
        self::assertSame(['olives'], $this->foods($robin, 'dislike'));
        self::assertSame(['cashews'], $this->foods($robin, 'allergy'));
        self::assertSame([], $this->foods($alex, 'allergy'));
        self::assertStringContainsString('cashews', $this->browser->get('/profiles')->body);
    }

    public function testSeveralIngredientsCanBeAddedAtOnceWithoutDuplicates(): void
    {
        $robin = $this->addProfile('Robin');
        $this->addFood($robin, 'like', ' tofu,  sweet   potato,, Tofu ');
        $this->addFood($robin, 'like', 'TOFU');

        self::assertSame(['sweet potato', 'tofu'], $this->foods($robin, 'like'));
    }

    public function testAnIngredientCannotBeBothLikedAndDisliked(): void
    {
        $robin = $this->addProfile('Robin');
        $this->addFood($robin, 'like', 'peanuts');
        $this->addFood($robin, 'allergy', 'peanuts');
        $this->addFood($robin, 'dislike', 'Peanuts');

        self::assertSame([], $this->foods($robin, 'like'));
        self::assertSame(['Peanuts'], $this->foods($robin, 'dislike'));
        self::assertSame(['peanuts'], $this->foods($robin, 'allergy'));
    }

    public function testAnIngredientCanBeRemoved(): void
    {
        $robin = $this->addProfile('Robin');
        $this->addFood($robin, 'allergy', 'eggs, cashews');
        preg_match('~<li[^>]*>\s*eggs.*?action="([^"]+)"~s', $this->browser->get($robin)->body, $match);

        $this->browser->post($match[1]);

        self::assertSame(['cashews'], $this->foods($robin, 'allergy'));
    }

    public function testUnusableIngredientsAreRefused(): void
    {
        $robin = $this->addProfile('Robin');

        self::assertSame(422, $this->addFood($robin, 'like', ' , ')->status);
        $page = $this->addFood($robin, 'allergy', 'eggs, ' . str_repeat('x', 101));
        self::assertSame(422, $page->status);
        self::assertStringContainsString('at most 100 characters', $page->body);
        self::assertSame([], $this->foods($robin, 'allergy'), 'Nothing is saved from a refused list.');
        self::assertSame(404, $this->addFood($robin, 'favourite', 'eggs')->status);
        self::assertSame(422, $this->addFood($robin, 'like', "\xff")->status);
    }

    public function testRemovingAProfileAsksFirst(): void
    {
        $robin = $this->addProfile('Robin');
        $alex = $this->addProfile('Alex');
        $this->addFood($robin, 'like', 'tofu');

        $question = $this->browser->get("$robin/remove");
        self::assertStringContainsString('Remove Robin?', $question->body);
        self::assertSame(200, $this->browser->get($robin)->status);

        self::assertSame('/profiles', $this->browser->post("$robin/remove")->redirectsTo());
        self::assertSame(200, $this->browser->get($alex)->status);
        foreach ([$robin, "$robin/remove"] as $path) {
            self::assertSame(404, $this->browser->get($path)->status);
        }
        self::assertSame(404, $this->browser->post($robin, ['name' => 'Back'])->status);
        self::assertSame(404, $this->addFood($robin, 'like', 'tofu')->status);
    }

    public function testNamesAndIngredientsAreShownAsPlainText(): void
    {
        $robin = $this->addProfile('<b>R</b>');
        $this->addFood($robin, 'like', '<i>tofu</i>');

        foreach (['/profiles', $robin, "$robin/remove"] as $path) {
            $html = $this->browser->get($path)->html;
            self::assertStringNotContainsString('<b>R', $html);
            self::assertStringNotContainsString('<i>tofu', $html);
        }
    }

    private function addProfile(string $name): string
    {
        $path = $this->browser->post('/profiles', ['name' => $name])->redirectsTo();
        self::assertMatchesRegularExpression('~^/profiles/\d+$~', $path);
        return $path;
    }

    private function addFood(string $profile, string $kind, string $ingredients): Page
    {
        return $this->browser->post("$profile/preferences", ['kind' => $kind, 'ingredients' => $ingredients]);
    }

    /** @return list<string> what the profile's page lists under one heading */
    private function foods(string $profile, string $kind): array
    {
        $body = $this->browser->get($profile)->body;
        self::assertSame(1, preg_match("~<section id=\"$kind\">.*?</section>~s", $body, $section));
        preg_match_all('~<li[^>]*>\s*([^<]+?)\s*<~', $section[0], $items);
        return $items[1];
    }
}
