<?php

declare(strict_types=1);

namespace MealPlanner;

final readonly class Response
{
    /** @param list<string> $headers complete header lines */
    private function __construct(private int $status, private array $headers, private string $body = '')
    {
    }

    /** @param array<string, mixed> $data values for the template; "title" is required */
    public static function page(string $template, array $data, int $status = 200): self
    {
        $content = self::render($template, $data);
        return new self(
            $status,
            ['Content-Type: text/html; charset=utf-8'],
            self::render('layout', $data + ['content' => $content]),
        );
    }

    /** Always answered with a GET, so reloading doesn't submit a form again. */
    public static function redirect(string $path): self
    {
        return new self(303, ["Location: $path"]);
    }

    public function withHeader(string $line): self
    {
        return new self($this->status, [...$this->headers, $line], $this->body);
    }

    public function send(): void
    {
        http_response_code($this->status);
        header('Cache-Control: no-store');
        header('X-Content-Type-Options: nosniff');
        header("Content-Security-Policy: default-src 'self'; img-src 'self' data:; frame-ancestors 'none'; form-action 'self'; base-uri 'none'");
        foreach ($this->headers as $line) {
            header($line, replace: false);
        }
        echo $this->body;
    }

    /** @param array<string, mixed> $data */
    private static function render(string $template, array $data): string
    {
        $e = static fn (string $text): string => htmlspecialchars($text, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
        extract($data);
        ob_start();
        try {
            require dirname(__DIR__) . "/templates/$template.php";
            return ob_get_contents();
        } finally {
            ob_end_clean();
        }
    }
}
