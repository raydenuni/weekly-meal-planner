<?php

declare(strict_types=1);

namespace MealPlanner\Tests;

/** What came back from a request. */
final readonly class Page
{
    public int $status;
    /** The page with HTML entities decoded. */
    public string $body;

    /** @param list<string> $headerLines */
    public function __construct(public array $headerLines, public string $html)
    {
        preg_match('~^HTTP/\S+ (\d+)~', $headerLines[0], $match);
        $this->status = (int) $match[1];
        $this->body = html_entity_decode($html, ENT_QUOTES | ENT_HTML5);
    }

    /** @return list<string> */
    public function headers(string $name): array
    {
        $values = [];
        foreach ($this->headerLines as $line) {
            if (stripos($line, "$name:") === 0) {
                $values[] = trim(substr($line, strlen($name) + 1));
            }
        }
        return $values;
    }

    public function redirectsTo(): ?string
    {
        return $this->headers('Location')[0] ?? null;
    }
}
