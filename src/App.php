<?php

declare(strict_types=1);

namespace MealPlanner;

/** Turns a request into a page. */
final class App
{
    // The prefix makes browsers insist that the cookie is secure and belongs to this site alone.
    private const COOKIE = '__Host-session';

    public function handle(Request $request): Response
    {
        try {
            if (!$request->isTrusted()) {
                return Response::page('message', [
                    'title' => "That didn't work",
                    'message' => "The request didn't come from this app. Go back, reload the page and try again.",
                ], 403);
            }
            $config = Config::load();
            return $this->route($request, new SignIn(Database::connect($config), $config->now()));
        } catch (\Throwable $e) {
            return $this->error($e);
        }
    }

    private function route(Request $request, SignIn $signIn): Response
    {
        $action = "$request->method $request->path";
        $token = $request->cookie(self::COOKIE);

        if (!$signIn->isSignedIn($token)) {
            return match ($action) {
                'GET /sign-in' => $this->signInPage($signIn),
                'POST /sign-in' => $this->signIn($request, $signIn),
                default => Response::redirect('/sign-in'),
            };
        }
        if ($action === 'POST /sign-out') {
            $signIn->signOut($token);
            return Response::redirect('/sign-in')->withHeader(self::cookie('', 0));
        }

        $response = $this->signedInPage($action);
        return $signIn->renew($token)
            ? $response->withHeader(self::cookie($token, SignIn::SESSION_DAYS))
            : $response;
    }

    private function signedInPage(string $action): Response
    {
        return match ($action) {
            'GET /' => Response::page('home', ['title' => 'Weekly meal planner', 'signedIn' => true]),
            'GET /sign-in', 'POST /sign-in' => Response::redirect('/'),
            default => Response::page('message', [
                'title' => 'Page not found',
                'message' => "There's nothing at this address.",
                'signedIn' => true,
            ], 404),
        };
    }

    private function signInPage(SignIn $signIn, ?string $problem = null, int $status = 200): Response
    {
        $signIn->requirePassword();
        return Response::page('sign-in', ['title' => 'Weekly meal planner', 'problem' => $problem], $status);
    }

    private function signIn(Request $request, SignIn $signIn): Response
    {
        try {
            $token = $signIn->signIn($request->field('password'), $request->ip());
        } catch (TooManyAttempts) {
            $minutes = SignIn::LIMIT_MINUTES;
            return $this->signInPage($signIn, "Too many wrong passwords. Try again in $minutes minutes.", 429);
        }
        return $token === null
            ? $this->signInPage($signIn, "That password isn't right. Try again.", 422)
            : Response::redirect('/')->withHeader(self::cookie($token, SignIn::SESSION_DAYS));
    }

    private static function cookie(string $token, int $days): string
    {
        return sprintf(
            'Set-Cookie: %s=%s; Max-Age=%d; Path=/; Secure; HttpOnly; SameSite=Lax',
            self::COOKIE,
            $token,
            $days * 86400,
        );
    }

    private function error(\Throwable $e): Response
    {
        // Only the message is logged: a full trace could include settings.
        error_log(sprintf('%s: %s (%s:%d)', $e::class, $e->getMessage(), $e->getFile(), $e->getLine()));

        [$status, $message] = match (true) {
            $e instanceof NotConfigured => [500, "The app isn't set up yet."],
            $e instanceof DatabaseUnavailable => [503, "The app can't reach its database. Try again in a few minutes."],
            default => [500, 'The app had a problem. Try again in a few minutes.'],
        };
        return Response::page('message', ['title' => 'Something went wrong', 'message' => $message], $status);
    }
}
