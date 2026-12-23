<?php

declare(strict_types=1);

namespace MealPlanner;

/** Turns a request into a page. */
final class App
{
    public function handle(string $path): void
    {
        try {
            if ($path !== '/') {
                $this->show(404, 'message', [
                    'title' => 'Page not found',
                    'message' => "There's nothing at this address.",
                ]);
                return;
            }
            Database::connect(Config::load())->query('SELECT 1');
            $this->show(200, 'home', ['title' => 'Weekly meal planner']);
        } catch (\Throwable $e) {
            $this->showError($e);
        }
    }

    private function showError(\Throwable $e): void
    {
        // Only the message is logged: a full trace could include settings.
        error_log(sprintf('%s: %s (%s:%d)', $e::class, $e->getMessage(), $e->getFile(), $e->getLine()));

        [$status, $message] = match (true) {
            $e instanceof NotConfigured => [500, "The app isn't set up yet."],
            $e instanceof DatabaseUnavailable => [503, "The app can't reach its database. Try again in a few minutes."],
            default => [500, 'The app had a problem. Try again in a few minutes.'],
        };
        $this->show($status, 'message', ['title' => 'Something went wrong', 'message' => $message]);
    }

    /** @param array<string, mixed> $data */
    private function show(int $status, string $template, array $data): void
    {
        $e = static fn (string $text): string => htmlspecialchars($text, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
        $templates = dirname(__DIR__) . '/templates';
        extract($data);

        ob_start();
        try {
            require "$templates/$template.php";
        } finally {
            $content = ob_get_clean();
        }

        http_response_code($status);
        header('Content-Type: text/html; charset=utf-8');
        header('Cache-Control: no-store');
        header('X-Content-Type-Options: nosniff');
        require "$templates/layout.php";
    }
}
