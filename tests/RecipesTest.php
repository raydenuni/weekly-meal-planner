<?php

declare(strict_types=1);

namespace MealPlanner\Tests;

final class RecipesTest extends AppTestCase
{
    private Browser $browser;
    private FakeGoogle $google;
    /** Where the server standing in for Google is. */
    private string $address;

    protected function setUp(): void
    {
        parent::setUp();
        $this->browser = $this->openAppSignedIn();
        $this->google = new FakeGoogle($this->workDir);
    }

    public function testWithoutDriveSettingsTheAppSaysDriveIsNotConnected(): void
    {
        self::assertStringContainsString('href="/recipes"', $this->browser->get('/')->body);

        $page = $this->browser->get('/recipes');
        self::assertSame(200, $page->status);
        self::assertStringContainsString("Google Drive isn't connected yet", $page->body);
        self::assertStringNotContainsString('/recipes/refresh', $page->body);

        self::assertSame('/recipes', $this->browser->post('/recipes/refresh')->redirectsTo());
        self::assertSame(200, $this->browser->get('/profiles')->status);
    }

    public function testARefreshLoadsEveryDocumentAcrossSeveralPages(): void
    {
        $this->connect();
        self::assertStringContainsString('never been refreshed', $this->browser->get('/recipes')->body);
        $this->google->set('pageSize', 2);
        foreach (['Soup', 'Curry', 'Bean stew', 'Apple sauce', 'Dal'] as $i => $name) {
            $this->google->put("doc-$i", $name, "How to make $name");
        }

        $page = $this->refresh();

        self::assertSame(['Apple sauce', 'Bean stew', 'Curry', 'Dal', 'Soup'], $this->names($page));
        self::assertStringContainsString('Last complete refresh: just now', $page->body);
        self::assertStringNotContainsString('class="problem"', $page->body);
    }

    public function testARecipeShowsItsTextAndOpensTheOriginal(): void
    {
        $this->connect();
        $this->google->putRecipe('Soup_ID-1', 'Lentil soup', 'lentil-soup');
        $this->google->putRecipe('bake-1', 'Pasta bake', 'pasta-bake');
        $this->google->putRecipe('sauce-1', 'Apple sauce', 'apple-sauce');
        $this->refresh();

        foreach (['Lentil soup' => 'lentil-soup', 'Pasta bake' => 'pasta-bake', 'Apple sauce' => 'apple-sauce'] as $name => $file) {
            $page = $this->openRecipe($name);
            self::assertStringContainsString("<h1>$name</h1>", $page->body);
            self::assertStringContainsString(trim(file_get_contents(__DIR__ . "/fixtures/recipes/$file.txt")), $page->body);
            self::assertStringNotContainsString("\u{FEFF}", $page->body);
        }
        self::assertStringContainsString(
            'href="https://docs.google.com/document/d/Soup_ID-1/edit"',
            $this->openRecipe('Lentil soup')->body,
        );
    }

    public function testOnlyDocumentsInTheOneFolderAreRead(): void
    {
        $this->connect();
        $this->google->put('mine', 'Soup', 'Soup text');
        $this->google->put('elsewhere', 'Private letter', 'Private', ['parent' => 'another-folder']);
        $this->google->put('binned', 'Old recipe', 'Old', ['trashed' => true]);
        $this->google->put('photo', 'Photo of a cake', '', ['mimeType' => 'image/jpeg']);

        self::assertSame(['Soup'], $this->names($this->refresh()));

        foreach ($this->google->requests() as $request) {
            if ($request['path'] === '/token') {
                continue;
            }
            self::assertSame('GET', $request['method'], 'Drive is only ever read.');
            $isAllowed = in_array($request['path'], ['/drive/v3/files/' . FakeGoogle::FOLDER, '/drive/v3/files/mine/export'], true)
                || str_starts_with($request['query']['q'] ?? '', "'" . FakeGoogle::FOLDER . "' in parents and ");
            self::assertTrue($isAllowed, "Unexpected request: {$request['path']}");
        }
    }

    public function testAnotherRefreshPicksUpEditsAndKeepsEachRecipesAddress(): void
    {
        $this->connect();
        $this->google->put('Doc-A', 'Soup', 'Old soup text');
        $this->google->put('doc-a', 'Stew', 'Stew text');
        $this->refresh();
        $address = $this->addressOf('Soup');
        self::assertSame(2, $this->google->textsRead());

        $this->google->put('Doc-A', 'Better soup', 'New soup text');
        $page = $this->refresh();

        self::assertSame(['Better soup', 'Stew'], $this->names($page));
        self::assertSame($address, $this->addressOf('Better soup'));
        self::assertStringContainsString('New soup text', $this->browser->get($address)->body);
        self::assertSame(3, $this->google->textsRead(), "Unchanged documents aren't read again.");
    }

    public function testARecipeWhoseDocumentIsGoneIsNotDeleted(): void
    {
        $this->connect();
        $this->google->put('a', 'Soup', 'Soup text');
        $this->google->put('b', 'Stew', 'Stew text');
        $this->refresh();
        $this->google->remove('a');

        self::assertSame(['Stew', 'Soup'], $this->names($this->refresh()), 'The removed recipe is listed last.');
    }

    public function testAFailedRefreshSaysWhyAndKeepsEverything(): void
    {
        $this->connect();
        $this->google->put('a', 'Soup', 'Soup text');
        $this->refresh();
        $this->setClock('2026-03-04 15:00');
        $this->google->put('b', 'Stew', 'Stew text');

        $failures = [
            "Google Drive didn't answer" => [500, 'backendError'],
            'Google Drive is busy' => [403, 'userRateLimitExceeded'],
            "Google Drive API isn't turned on" => [403, 'accessNotConfigured'],
            "can't see the recipe folder" => [404, 'notFound'],
        ];
        foreach ($failures as $message => $answer) {
            $this->google->set('down', $answer);
            $this->assertRefreshFails($message);
        }

        $this->google->set('down', null);
        $this->google->set('email', 'someone-else@example.com');
        $this->assertRefreshFails("didn't accept the app's key");

        $this->google->set('email', FakeGoogle::EMAIL);
        $page = $this->refresh();
        self::assertSame(['Soup', 'Stew'], $this->names($page));
        self::assertStringNotContainsString('class="problem"', $page->body);
        self::assertStringContainsString('Last complete refresh: just now', $page->body);
    }

    public function testAnIncompleteListOfDocumentsChangesNothing(): void
    {
        $this->connect();
        $this->google->put('a', 'Soup', 'Soup text');
        $this->refresh();
        $this->setClock('2026-03-04 15:00');
        $this->google->put('b', 'Stew', 'Stew text');
        $this->google->set('pageSize', 1);

        $this->google->set('laterPagesFail', true);
        $this->assertRefreshFails("Google Drive didn't answer");

        $this->google->set('laterPagesFail', false);
        $this->google->set('incompleteSearch', true);
        $this->assertRefreshFails("Google Drive didn't list every document");
    }

    public function testABinnedOrUnsharedFolderIsAFailureNotAnEmptyFolder(): void
    {
        $this->connect();
        $this->google->put('a', 'Soup', 'Soup text');
        $this->refresh();
        $this->setClock('2026-03-04 15:00');

        $folder = ['mimeType' => 'application/vnd.google-apps.folder', 'parent' => 'root'];
        $this->google->put(FakeGoogle::FOLDER, 'Recipes', '', $folder + ['trashed' => true]);
        $this->assertRefreshFails("can't see the recipe folder");

        $this->google->remove(FakeGoogle::FOLDER);
        $this->assertRefreshFails("can't see the recipe folder");
    }

    public function testNoAnswerFromGoogleIsAFailedRefresh(): void
    {
        $this->connect();
        $this->google->put('a', 'Soup', 'Soup text');
        $this->refresh();
        $this->setClock('2026-03-04 15:00');

        $this->changeSettings(['google' => ['address' => 'http://127.0.0.1:1']]);
        $this->assertRefreshFails("Google Drive didn't answer");
    }

    public function testOneUnreadableDocumentIsNamedAndTheOthersStillLoad(): void
    {
        $this->connect();
        $this->google->put('a', 'Soup', 'Soup text');
        $this->google->put('b', 'Broken stew', '', ['problem' => [403, 'exportSizeLimitExceeded']]);
        $this->google->put('c', 'Curry', 'Curry text');

        $page = $this->refresh();

        self::assertSame(['Curry', 'Soup'], $this->names($page));
        self::assertStringContainsString("couldn't be read: Broken stew", $page->body);
        self::assertStringContainsString('never been refreshed', $page->body);
    }

    public function testALongRefreshStopsInTimeAndTheNextOneCarriesOn(): void
    {
        $this->connect();
        foreach (range(1, 4) as $i) {
            $this->google->put("doc-$i", "Soup $i", "Text $i");
        }
        $this->google->set('exportMilliseconds', 400);
        $this->changeSettings(['google' => ['address' => $this->address, 'seconds' => 1]]);

        $page = $this->refresh();
        $loaded = count($this->names($page));
        self::assertGreaterThan(0, $loaded);
        self::assertLessThan(4, $loaded);
        self::assertStringContainsString("$loaded of 4", $page->body);
        self::assertStringContainsString('Refresh again', $page->body);

        $this->google->set('exportMilliseconds', 0);
        $page = $this->refresh();
        self::assertCount(4, $this->names($page));
        self::assertSame(4, $this->google->textsRead());
        self::assertStringContainsString('Last complete refresh: just now', $page->body);
    }

    public function testTheKeyTokenAndGooglesOwnErrorsStayPrivate(): void
    {
        $this->connect();
        $this->google->put('a', 'Soup', 'Soup text');
        $pages = $this->refresh()->html . $this->openRecipe('Soup')->html;
        $this->google->put('a', 'Soup', '', ['problem' => [400, 'badRequest']]);
        $pages .= $this->refresh()->html;
        foreach ([[401, 'authError'], [403, 'x'], [500, 'backendError']] as $answer) {
            $this->google->set('down', $answer);
            $pages .= $this->refresh()->html;
        }
        $this->google->set('email', 'someone-else@example.com');
        $pages .= $this->refresh()->html;
        $this->changeSettings(['drive' => ['key' => 'nonsense-secret'] + $this->driveSettings()]);
        $page = $this->refresh();
        self::assertStringContainsString("didn't accept the app's key", $page->body);
        $pages .= $page->html;

        $log = file_get_contents($this->workDir . '/server.log');
        self::assertStringContainsString('backendError', $log, 'The log says what kind of error it was.');
        $keyLine = explode("\n", FakeGoogle::privateKey())[1];
        foreach ([$keyLine, 'secret-access-token', 'nonsense-secret', 'Raw Google error text'] as $secret) {
            self::assertStringNotContainsString($secret, $pages);
            self::assertStringNotContainsString($secret, $log);
        }
        self::assertStringNotContainsString(FakeGoogle::EMAIL, $pages);
    }

    public function testNamesAndTextAreShownAsPlainText(): void
    {
        $this->connect();
        $this->google->put('a', '<b>Soup</b>', '<i>stir</i>');

        $html = $this->refresh()->html . $this->browser->get('/recipes/1')->html;

        self::assertStringContainsString('&lt;i&gt;stir', $html);
        self::assertStringNotContainsString('<b>Soup', $html);
        self::assertStringNotContainsString('<i>stir', $html);
    }

    public function testEmptyAndUntitledDocumentsStillLoad(): void
    {
        $this->connect();
        $this->google->put('a', ' ', "\n\n");

        self::assertSame(['Untitled document'], $this->names($this->refresh()));
        self::assertStringContainsString('This document is empty', $this->openRecipe('Untitled document')->body);
    }

    public function testUnknownRecipesAndVisitorsAreTurnedAway(): void
    {
        self::assertSame(404, $this->browser->get('/recipes/99')->status);
        $visitor = new Browser($this->browser->address);
        foreach (['/recipes', '/recipes/1'] as $path) {
            self::assertSame('/sign-in', $visitor->get($path)->redirectsTo());
        }
        self::assertSame('/sign-in', $visitor->post('/recipes/refresh')->redirectsTo());
    }

    public function testConnectDriveSavesAWorkingKeyAndRemovesTheUploadedCopy(): void
    {
        $this->startFakeGoogle();
        $this->google->put('a', 'Soup', 'Soup text');
        $keyFile = $this->keyFile();
        $link = 'https://drive.google.com/drive/folders/' . FakeGoogle::FOLDER . '?usp=sharing';

        $run = $this->runCommand('connect-drive', [$keyFile], $this->config, "$link\n");

        self::assertSame(0, $run['exit'], $run['output']);
        self::assertStringContainsString('1 Google Doc', $run['output']);
        self::assertStringNotContainsString('PRIVATE KEY', $run['output']);
        self::assertFileDoesNotExist($keyFile);
        self::assertSame(0600, fileperms($this->config) & 0777);
        self::assertSame(['Soup'], $this->names($this->refresh()));

        // Entering the database details again keeps the connection.
        $s = self::databaseSettings();
        $answers = implode("\n", ["{$s['host']}:{$s['port']}", $s['name'], $s['user'], $s['password']]) . "\n";
        self::assertSame(0, $this->runCommand('configure', [], $this->config, $answers)['exit']);
        self::assertStringNotContainsString('class="problem"', $this->refresh()->body);

        // The folder can be changed without the key.
        $this->google->put('new-folder', 'New', '', ['mimeType' => 'application/vnd.google-apps.folder', 'parent' => 'root']);
        $this->google->put('n', 'New soup', 'New text', ['parent' => 'new-folder']);
        self::assertSame(0, $this->runCommand('connect-drive', [], $this->config, "new-folder\n")['exit']);
        self::assertContains('New soup', $this->names($this->refresh()));
    }

    public function testConnectDriveSavesNothingWhenSomethingIsWrong(): void
    {
        $this->startFakeGoogle();
        $keyFile = $this->keyFile();
        $notAKey = $this->workDir . '/holiday.json';
        file_put_contents($notAKey, '{"private_key": "abc-secret"}');
        $before = file_get_contents($this->config);

        $attempts = [
            // The folder isn't shared: the message says which address to share it with.
            [[$keyFile], 'some-other-folder', FakeGoogle::EMAIL],
            [[$keyFile], 'https://example.com/', "isn't a link to a Drive folder"],
            [[$notAKey], FakeGoogle::FOLDER, "isn't a service account key"],
            [[$this->workDir . '/missing.json'], FakeGoogle::FOLDER, "can't find"],
            [[], FakeGoogle::FOLDER, 'key file'],
        ];
        foreach ($attempts as [$arguments, $folder, $message]) {
            $run = $this->runCommand('connect-drive', $arguments, $this->config, "$folder\n");
            self::assertSame(1, $run['exit'], $run['output']);
            self::assertStringContainsString($message, $run['output']);
            self::assertStringContainsString('Nothing was saved', $run['output']);
            self::assertStringNotContainsString('abc-secret', $run['output']);
            self::assertStringNotContainsString('Raw Google error text', $run['output']);
        }
        self::assertFileExists($keyFile);
        self::assertSame($before, file_get_contents($this->config));
    }

    private function startFakeGoogle(): void
    {
        $this->address = $this->startGoogle();
        $this->changeSettings(['google' => ['address' => $this->address]]);
    }

    private function connect(): void
    {
        $this->startFakeGoogle();
        $this->changeSettings(['drive' => $this->driveSettings()]);
    }

    /** @return array{folder: string, email: string, key: string} */
    private function driveSettings(): array
    {
        return ['folder' => FakeGoogle::FOLDER, 'email' => FakeGoogle::EMAIL, 'key' => FakeGoogle::privateKey()];
    }

    private function keyFile(): string
    {
        $path = $this->workDir . '/drive-key.json';
        file_put_contents($path, json_encode([
            'type' => 'service_account',
            'client_email' => FakeGoogle::EMAIL,
            'private_key' => FakeGoogle::privateKey(),
        ]));
        return $path;
    }

    private function refresh(): Page
    {
        $address = $this->browser->post('/recipes/refresh')->redirectsTo();
        self::assertSame('/recipes', $address);
        return $this->browser->get($address);
    }

    /** Expects a refresh, three hours after the last good one, to change nothing but the message. */
    private function assertRefreshFails(string $message): void
    {
        $page = $this->refresh();
        self::assertStringContainsString('class="problem"', $page->body);
        self::assertStringContainsString($message, $page->body);
        self::assertStringContainsString('Last complete refresh: 3 hours ago', $page->body);
        self::assertSame(['Soup'], $this->names($page));
        self::assertStringContainsString('Soup text', $this->openRecipe('Soup')->body);
    }

    private function openRecipe(string $name): Page
    {
        return $this->browser->get($this->addressOf($name));
    }

    private function addressOf(string $name): string
    {
        $body = $this->browser->get('/recipes')->body;
        self::assertSame(1, preg_match('~href="(/recipes/\d+)">' . preg_quote($name) . '<~', $body, $match), $name);
        return $match[1];
    }

    /** @return list<string> */
    private function names(Page $page): array
    {
        preg_match_all('~href="/recipes/\d+">([^<]+)<~', $page->body, $match);
        return $match[1];
    }
}
