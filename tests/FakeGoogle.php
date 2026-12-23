<?php

declare(strict_types=1);

namespace MealPlanner\Tests;

/** The household's Drive folder, as the stand-in Google server in fixtures/fake-google.php shows it. */
final class FakeGoogle
{
    public const FOLDER = 'recipes-Folder_1';
    public const EMAIL = 'meal-planner@example-project.iam.gserviceaccount.com';

    /** Generated for each run, so there's no key in the repository. */
    private static ?string $privateKey = null;

    /** @var array<string, mixed> */
    private array $state;

    public function __construct(private readonly string $folder)
    {
        $public = openssl_pkey_get_details(openssl_pkey_get_private(self::privateKey()))['key'];
        $this->state = [
            'email' => self::EMAIL,
            'publicKey' => $public,
            'pageSize' => 100,
            'down' => null,
            'laterPagesFail' => false,
            'incompleteSearch' => false,
            'exportMilliseconds' => 0,
            'files' => [],
        ];
        $this->put(self::FOLDER, 'Recipes', '', ['mimeType' => 'application/vnd.google-apps.folder', 'parent' => 'root']);
    }

    public static function privateKey(): string
    {
        if (self::$privateKey === null) {
            openssl_pkey_export(openssl_pkey_new(['private_key_bits' => 2048]), self::$privateKey);
        }
        return self::$privateKey;
    }

    /** Changes how the server behaves. See the constructor for what can be changed. */
    public function set(string $name, mixed $value): void
    {
        $this->state[$name] = $value;
        $this->save();
    }

    /**
     * Adds a document to the recipe folder, or changes one.
     *
     * @param array<string, mixed> $details to put it elsewhere, or make reading it fail
     */
    public function put(string $id, string $name, string $text, array $details = []): void
    {
        $this->state['files'][$id] = $details + [
            'id' => $id,
            'name' => $name,
            'text' => $text,
            'version' => ($this->state['files'][$id]['version'] ?? 0) + 1,
            'mimeType' => 'application/vnd.google-apps.document',
            'parent' => self::FOLDER,
            'trashed' => false,
            'problem' => null,
        ];
        $this->save();
    }

    /**
     * Adds a file that isn't a Google Doc.
     *
     * @param array<string, mixed> $details
     */
    public function putFile(string $id, string $name, string $mimeType, string $bytes, array $details = []): void
    {
        $this->put($id, $name, '', $details + ['mimeType' => $mimeType, 'bytes' => base64_encode($bytes), 'size' => strlen($bytes)]);
    }

    /** Adds one of the invented recipes in fixtures/recipes. */
    public function putRecipe(string $id, string $name, string $fixture): void
    {
        $this->put($id, $name, file_get_contents(__DIR__ . "/fixtures/recipes/$fixture.txt"));
    }

    public function remove(string $id): void
    {
        unset($this->state['files'][$id]);
        $this->save();
    }

    /** @return list<array{method: string, path: string, query: array<string, string>}> */
    public function requests(): array
    {
        $lines = @file($this->folder . '/google-requests.jsonl') ?: [];
        return array_map(static fn ($line) => json_decode($line, true), $lines);
    }

    /** How many documents and files have been read. */
    public function textsRead(): int
    {
        return count(array_filter($this->requests(), static fn ($request) => str_ends_with($request['path'], '/export') || ($request['query']['alt'] ?? '') === 'media'));
    }

    private function save(): void
    {
        file_put_contents($this->folder . '/google-state.json', json_encode($this->state));
    }
}
