<?php

declare(strict_types=1);

namespace MealPlanner\Tests;

final class SignInTest extends AppTestCase
{
    protected const NEEDS_EMPTY_DATABASE = true;

    public function testTheHouseholdPasswordSignsIn(): void
    {
        $browser = $this->openApp();

        self::assertSame('/', $browser->post('/sign-in', ['password' => self::PASSWORD])->redirectsTo());
        self::assertSame(200, $browser->get('/')->status);
        self::assertSame('/', $browser->get('/sign-in')->redirectsTo());
    }

    public function testAWrongPasswordIsRefusedWithAClearMessage(): void
    {
        $browser = $this->openApp();
        $page = $browser->post('/sign-in', ['password' => 'something else']);

        self::assertSame(422, $page->status);
        self::assertStringContainsString("That password isn't right", $page->body);
        self::assertStringNotContainsString('something else', $page->body);
        self::assertSame('/sign-in', $browser->get('/')->redirectsTo());
        self::assertSame(422, $browser->post('/sign-in')->status);
        self::assertSame(422, $browser->post('/sign-in', ['password' => ['odd']])->status);
    }

    public function testSignedOutVisitorsAreSentToSignInFromEveryPage(): void
    {
        $browser = $this->openApp();
        $browser->cookies = ['__Host-session' => 'made-up'];

        foreach (['/', '/no-such-page'] as $path) {
            $page = $browser->get($path);
            self::assertSame('/sign-in', $page->redirectsTo());
            self::assertSame('', $page->body);
        }
        self::assertSame('/sign-in', $browser->post('/sign-out')->redirectsTo());
        self::assertSame(200, $browser->get('/sign-in')->status);
    }

    public function testTheSessionCookieIsSecureAndOutlivesTheBrowser(): void
    {
        [$cookie] = $this->openApp()->post('/sign-in', ['password' => self::PASSWORD])->headers('Set-Cookie');

        foreach (['Secure', 'HttpOnly', 'SameSite=Lax', 'Path=/'] as $attribute) {
            self::assertStringContainsStringIgnoringCase("; $attribute", $cookie);
        }
        self::assertSame(1, preg_match('/Max-Age=(\d+)/i', $cookie, $match));
        self::assertGreaterThan(90 * 86400, (int) $match[1]);
    }

    public function testStaysSignedInWhileTheAppIsUsedAndNotForeverOtherwise(): void
    {
        $browser = $this->openAppSignedIn();

        foreach (['2026-07-01', '2026-11-01', '2027-03-01'] as $day) {
            $this->setClock($day);
            $page = $browser->get('/');
            self::assertSame(200, $page->status, $day);
            self::assertCount(1, $page->headers('Set-Cookie'), 'The cookie is renewed too.');
        }

        $this->setClock('2028-03-01');
        self::assertSame('/sign-in', $browser->get('/')->redirectsTo());
    }

    public function testRepeatedWrongPasswordsAreLimitedForAWhile(): void
    {
        $browser = $this->openApp();
        for ($i = 0; $i < 5; $i++) {
            self::assertSame(422, $browser->post('/sign-in', ['password' => "guess $i"])->status);
        }

        $page = $browser->post('/sign-in', ['password' => self::PASSWORD]);
        self::assertSame(429, $page->status);
        self::assertStringContainsString('Too many wrong passwords', $page->body);
        self::assertSame('/sign-in', $browser->get('/')->redirectsTo());

        $this->setClock('2026-03-04 12:16');
        self::assertSame('/', $browser->post('/sign-in', ['password' => self::PASSWORD])->redirectsTo());
    }

    public function testSigningInClearsEarlierWrongPasswords(): void
    {
        $browser = $this->openApp();
        for ($round = 0; $round < 2; $round++) {
            for ($i = 0; $i < 4; $i++) {
                $browser->post('/sign-in', ['password' => 'typo']);
            }
            self::assertSame('/', $browser->post('/sign-in', ['password' => self::PASSWORD])->redirectsTo());
            $browser->post('/sign-out');
        }
    }

    public function testSigningOutEndsTheSessionOnThisDeviceOnly(): void
    {
        $phone = $this->openAppSignedIn();
        $tablet = new Browser($phone->address);
        $tablet->post('/sign-in', ['password' => self::PASSWORD]);
        $oldCookies = $phone->cookies;

        self::assertStringContainsString('action="/sign-out"', $phone->get('/')->body);
        self::assertSame('/sign-in', $phone->post('/sign-out')->redirectsTo());
        self::assertSame([], $phone->cookies);

        $phone->cookies = $oldCookies;
        self::assertSame('/sign-in', $phone->get('/')->redirectsTo());
        self::assertSame(200, $tablet->get('/')->status);
    }

    public function testOtherWebsitesCannotSubmitForms(): void
    {
        $browser = $this->openAppSignedIn();
        $attempts = [
            ['Origin' => 'https://elsewhere.example', 'Sec-Fetch-Site' => 'cross-site'],
            ['Origin' => 'https://other.127.0.0.1', 'Sec-Fetch-Site' => 'same-site'],
            ['Origin' => 'https://elsewhere.example', 'Sec-Fetch-Site' => ''],
            ['Origin' => 'null', 'Sec-Fetch-Site' => ''],
            ['Origin' => '', 'Sec-Fetch-Site' => ''],
        ];

        foreach ($attempts as $headers) {
            self::assertSame(403, $browser->post('/sign-out', [], $headers)->status);
        }
        self::assertSame(403, (new Browser($browser->address))
            ->post('/sign-in', ['password' => self::PASSWORD], $attempts[0])->status);
        self::assertSame(200, $browser->get('/')->status);

        // Older browsers send only Origin.
        self::assertSame('/sign-in', $browser->post('/sign-out', [], ['Sec-Fetch-Site' => ''])->redirectsTo());
    }

    public function testChangingThePasswordSignsEveryoneOut(): void
    {
        $browser = $this->openAppSignedIn();

        $this->setPassword("beans & 'toast' tonight");

        self::assertSame('/sign-in', $browser->get('/')->redirectsTo());
        self::assertSame(422, $browser->post('/sign-in', ['password' => self::PASSWORD])->status);
        self::assertSame('/', $browser->post('/sign-in', ['password' => "beans & 'toast' tonight"])->redirectsTo());
    }

    public function testSaysTheAppIsNotSetUpUntilAPasswordIsChosen(): void
    {
        $config = $this->writeConfig();
        $this->runCommand('migrate', [], $config);
        $browser = new Browser($this->startApp($config));

        self::assertStringContainsString("isn't set up yet", $browser->get('/sign-in')->body);
        self::assertSame(500, $browser->post('/sign-in', ['password' => ''])->status);
    }
}
