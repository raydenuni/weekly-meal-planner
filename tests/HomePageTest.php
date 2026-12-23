<?php

declare(strict_types=1);

namespace MealPlanner\Tests;

final class HomePageTest extends AppTestCase
{
    public function testShowsThatTheAppCanReachItsDatabase(): void
    {
        $page = $this->openAppSignedIn()->get('/');

        self::assertSame(200, $page->status);
        self::assertStringContainsString('Weekly meal planner', $page->body);
        self::assertStringContainsString('Database connected', $page->body);
        self::assertStringContainsString('width=device-width', $page->body);
        self::assertSame([], $page->headers('X-Powered-By'));
        foreach (['host', 'port', 'name', 'user', 'password'] as $setting) {
            self::assertStringNotContainsString((string) self::databaseSettings()[$setting], $page->body);
        }
    }

    public function testShowsAPlainErrorWhenTheDatabaseIsUnreachable(): void
    {
        $page = $this->openWith($this->writeConfig(['password' => 'wrong-secret']))->get('/');

        self::assertSame(503, $page->status);
        self::assertStringContainsString("can't reach its database", $page->body);
        self::assertNothingInternal($page->body);
        self::assertStringNotContainsString('wrong-secret', file_get_contents($this->workDir . '/server.log'));
    }

    public function testShowsAPlainErrorWhenTheConfigurationIsMissing(): void
    {
        $page = $this->openWith($this->workDir . '/missing.php')->get('/');

        self::assertSame(500, $page->status);
        self::assertStringContainsString("isn't set up yet", $page->body);
        self::assertNothingInternal($page->body);
    }

    public function testUnknownAddressesShowANotFoundPage(): void
    {
        $page = $this->openAppSignedIn()->get('/no-such-page');

        self::assertSame(404, $page->status);
        self::assertStringContainsString('Page not found', $page->body);
    }

    public function testStylesheetIsServedWithoutSigningIn(): void
    {
        $browser = $this->openApp();
        preg_match('~href="(/assets/[^"]+\.css[^"]*)"~', $browser->get('/sign-in')->body, $match);

        self::assertSame(200, $browser->get($match[1])->status);
    }

    private function openWith(string $configPath): Browser
    {
        return new Browser($this->startApp($configPath));
    }

    private static function assertNothingInternal(string $body): void
    {
        foreach (['wrong-secret', 'db_local_user', 'SQLSTATE', '.php', 'Stack trace', '127.0.0.1'] as $text) {
            self::assertStringNotContainsString($text, $body);
        }
    }
}
