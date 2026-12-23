<?php

declare(strict_types=1);

namespace MealPlanner\Tests;

/** A minimal browser: keeps cookies, sends the headers a real one would, and doesn't follow redirects. */
final class Browser
{
    /** @var array<string, string> */
    public array $cookies = [];

    public function __construct(public readonly string $address)
    {
    }

    /** @param array<string, string> $headers */
    public function get(string $path, array $headers = []): Page
    {
        return $this->send('GET', $path, '', $headers);
    }

    /**
     * @param array<string, mixed> $fields
     * @param array<string, string> $headers added to, or replacing, the usual ones
     */
    public function post(string $path, array $fields = [], array $headers = []): Page
    {
        return $this->send('POST', $path, http_build_query($fields), $headers + [
            'Content-Type' => 'application/x-www-form-urlencoded',
            'Origin' => $this->address,
            'Sec-Fetch-Site' => 'same-origin',
        ]);
    }

    /** @param array<string, string> $headers */
    private function send(string $method, string $path, string $content, array $headers): Page
    {
        if ($this->cookies) {
            $headers['Cookie'] = implode('; ', array_map(
                static fn ($name, $value) => "$name=$value",
                array_keys($this->cookies),
                $this->cookies,
            ));
        }
        $lines = [];
        foreach ($headers as $name => $value) {
            if ($value !== '') {
                $lines[] = "$name: $value";
            }
        }
        $body = file_get_contents($this->address . $path, false, stream_context_create(['http' => [
            'method' => $method,
            'header' => $lines,
            'content' => $content,
            'ignore_errors' => true,
            'follow_location' => 0,
        ]]));

        $page = new Page($http_response_header, $body);
        foreach ($page->headers('Set-Cookie') as $cookie) {
            [$name, $value] = explode('=', explode(';', $cookie)[0], 2);
            if ($value === '' || str_contains($cookie, 'Max-Age=0')) {
                unset($this->cookies[$name]);
            } else {
                $this->cookies[$name] = $value;
            }
        }
        return $page;
    }
}
