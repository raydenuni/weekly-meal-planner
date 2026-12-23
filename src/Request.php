<?php

declare(strict_types=1);

namespace MealPlanner;

final readonly class Request
{
    /**
     * @param array<string, mixed> $form
     * @param array<string, mixed> $cookies
     * @param array<string, mixed> $server
     * @param array<string, mixed> $query
     */
    public function __construct(
        public string $method,
        public string $path,
        private array $form,
        private array $cookies,
        private array $server,
        private array $query = [],
    ) {
    }

    public static function current(): self
    {
        return new self(
            // PHP drops the body of a HEAD response, so the rest of the app needn't know about it.
            $_SERVER['REQUEST_METHOD'] === 'HEAD' ? 'GET' : $_SERVER['REQUEST_METHOD'],
            parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH) ?: '/',
            $_POST,
            $_COOKIE,
            $_SERVER,
            $_GET,
        );
    }

    /** A submitted text field, or an empty string if it's missing or isn't text. */
    public function field(string $name): string
    {
        $value = $this->form[$name] ?? '';
        return is_string($value) && mb_check_encoding($value, 'UTF-8') ? $value : '';
    }

    /** A value from the address, after the "?", or an empty string if it's missing or isn't text. */
    public function query(string $name): string
    {
        $value = $this->query[$name] ?? '';
        return is_string($value) ? $value : '';
    }

    /** The text values sent under one name by several inputs, such as rows of a form, in the order they were sent. @return list<string> */
    public function fields(string $name): array
    {
        $values = $this->form[$name] ?? [];
        if (!is_array($values)) {
            return [];
        }
        return array_values(array_map(
            static fn ($value) => is_string($value) && mb_check_encoding($value, 'UTF-8') ? $value : '',
            $values,
        ));
    }

    public function cookie(string $name): string
    {
        $value = $this->cookies[$name] ?? '';
        return is_string($value) ? $value : '';
    }

    public function ip(): string
    {
        return $this->server['REMOTE_ADDR'];
    }

    /** Whether the request only reads, or was sent by one of the app's own pages. */
    public function isTrusted(): bool
    {
        if ($this->method === 'GET') {
            return true;
        }
        if (isset($this->server['HTTP_SEC_FETCH_SITE'])) {
            return $this->server['HTTP_SEC_FETCH_SITE'] === 'same-origin';
        }
        // Browsers without that header still say which site a form was on.
        $host = $this->server['HTTP_HOST'] ?? '';
        return in_array($this->server['HTTP_ORIGIN'] ?? '', ["https://$host", "http://$host"], true);
    }
}
