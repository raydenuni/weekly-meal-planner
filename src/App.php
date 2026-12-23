<?php

declare(strict_types=1);

namespace MealPlanner;

use PDO;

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
                    'signedIn' => false,
                ], 403);
            }
            $config = Config::load();
            $database = Database::connect($config);
            return $this->route($request, new SignIn($database, $config->now()), $database, $config);
        } catch (\Throwable $e) {
            return $this->error($e);
        }
    }

    private function route(Request $request, SignIn $signIn, PDO $database, Config $config): Response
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

        $response = $this->signedInPage($request, $database, $config);
        return $signIn->renew($token)
            ? $response->withHeader(self::cookie($token, SignIn::SESSION_DAYS))
            : $response;
    }

    private function signedInPage(Request $request, PDO $database, Config $config): Response
    {
        $recipes = new Recipes($database, $config->now());
        $meals = new QuickMeals($database);
        $ratings = new Ratings($database);
        $profiles = new Profiles($database);
        $allergies = new Allergies($profiles);
        $dinners = new Meals($meals, $recipes);
        $history = new MealHistory($database, $dinners);
        $plans = new WeekPlans($database, $dinners, $allergies, new Suggestions($database, $dinners, $profiles, $history));
        $household = new Household($database);
        $lunchItems = new LunchItems($database);
        $lunches = new LunchPages(new LunchPlans($database, $lunchItems, $allergies), $lunchItems, $plans, $household, $allergies, $config);
        $adultChoices = new AdultLunches($database);
        $adultLunches = new AdultLunchPages($adultChoices, $lunches, $plans, $history, $dinners, $allergies);
        $shopping = new ShoppingList($plans, $recipes, $meals, new LunchPlans($database, $lunchItems, $allergies), $lunchItems, $adultChoices, $dinners);
        $routes = [
            ...(new WeekPages($household, $plans, $dinners, $allergies, $config, $history, $lunches, $adultLunches))->routes(),
            ...$lunches->routes(),
            ...$adultLunches->routes(),
            ...(new ShoppingListPages($shopping, new ShoppingEdits($database), $plans, $history, $household, $config))->routes(),
            ...(new LunchItemPages($lunchItems))->routes(),
            'GET /sign-in' => fn () => Response::redirect('/'),
            'POST /sign-in' => fn () => Response::redirect('/'),
            ...(new ProfilePages($profiles))->routes(),
            ...(new RecipePages($recipes, $ratings, $config))->routes(),
            ...(new QuickMealPages($meals, $ratings))->routes(),
            ...(new RatingPages($ratings, $meals, $recipes))->routes(),
        ];
        try {
            foreach ($routes as $route => $handler) {
                $pattern = '~^' . strtr($route, ['{id}' => '(\d{1,9})', '{date}' => '(\d{4}-\d{2}-\d{2})']) . '$~D';
                if (preg_match($pattern, "$request->method $request->path", $match)) {
                    return $handler($request, ...array_map(
                        static fn (string $value) => ctype_digit($value) ? (int) $value : $value,
                        array_slice($match, 1),
                    ));
                }
            }
            throw new NotFound('No such address.');
        } catch (NotFound) {
            return Response::page('message', [
                'title' => 'Page not found',
                'message' => "There's nothing at this address. It may have been removed.",
            ], 404);
        }
    }

    private function signInPage(SignIn $signIn, ?string $problem = null, int $status = 200): Response
    {
        $signIn->requirePassword();
        return Response::page('sign-in', ['title' => 'Weekly meal planner', 'problem' => $problem, 'signedIn' => false], $status);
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
        return Response::page('message', ['title' => 'Something went wrong', 'message' => $message, 'signedIn' => false], $status);
    }
}
