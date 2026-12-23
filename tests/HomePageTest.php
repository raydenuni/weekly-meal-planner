<?php

declare(strict_types=1);

namespace MealPlanner\Tests;

final class HomePageTest extends AppTestCase
{
    public function testShowsThatTheAppCanReachItsDatabase(): void
    {
        $page = $this->get($this->startApp($this->writeConfig()) . '/');

        self::assertSame(200, $page['status']);
        self::assertStringContainsString('Weekly meal planner', $page['body']);
        self::assertStringContainsString('Database connected', $page['body']);
        self::assertStringContainsString('width=device-width', $page['body']);
        self::assertStringNotContainsStringIgnoringCase('x-powered-by', $page['headers']);
        foreach (['host', 'port', 'name', 'user', 'password'] as $setting) {
            self::assertStringNotContainsString((string) self::databaseSettings()[$setting], $page['body']);
        }
    }

    public function testShowsAPlainErrorWhenTheDatabaseIsUnreachable(): void
    {
        $url = $this->startApp($this->writeConfig(['password' => 'wrong-secret']));
        $page = $this->get("$url/");

        self::assertSame(503, $page['status']);
        self::assertStringContainsString("can't reach its database", $page['body']);
        self::assertNothingInternal($page['body']);
        self::assertStringNotContainsString('wrong-secret', file_get_contents($this->workDir . '/server.log'));
    }

    public function testShowsAPlainErrorWhenTheConfigurationIsMissing(): void
    {
        $page = $this->get($this->startApp($this->workDir . '/missing.php') . '/');

        self::assertSame(500, $page['status']);
        self::assertStringContainsString("isn't set up yet", $page['body']);
        self::assertNothingInternal($page['body']);
    }

    public function testUnknownAddressesShowANotFoundPage(): void
    {
        $page = $this->get($this->startApp($this->writeConfig()) . '/no-such-page');

        self::assertSame(404, $page['status']);
        self::assertStringContainsString('Page not found', $page['body']);
    }

    public function testStylesheetIsServed(): void
    {
        $url = $this->startApp($this->writeConfig());
        preg_match('~href="(/assets/[^"]+\.css[^"]*)"~', $this->get("$url/")['body'], $match);

        self::assertSame(200, $this->get($url . $match[1])['status']);
    }

    private static function assertNothingInternal(string $body): void
    {
        foreach (['wrong-secret', 'db_local_user', 'SQLSTATE', '.php', 'Stack trace', '127.0.0.1'] as $text) {
            self::assertStringNotContainsString($text, $body);
        }
    }
}
