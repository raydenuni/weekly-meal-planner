<?php

declare(strict_types=1);

namespace MealPlanner;

/** Reads the recipes in one Drive folder (Google Docs, PDFs and Word files), as a service account that can only view. */
final class GoogleDrive
{
    private const TOKEN_URL = 'https://oauth2.googleapis.com/token';
    private const FILES_URL = 'https://www.googleapis.com/drive/v3/files';
    private const SCOPE = 'https://www.googleapis.com/auth/drive.readonly';

    private const NO_ANSWER = "Google Drive didn't answer. Try again in a few minutes.";
    private const BUSY = 'Google Drive is busy. Try again in a few minutes.';
    private const KEY_REFUSED = "Google didn't accept the app's key. Connect Google Drive again, as described in the setup guide.";
    private const API_OFF = "The Google Drive API isn't turned on for the app's Google project. See the setup guide.";
    private const NO_FOLDER = "The app can't see the recipe folder. Check that it's still there and still shared with the app.";
    private const LIST_INCOMPLETE = "Google Drive didn't list every document. Try again in a few minutes.";
    private const REFUSED = "Google Drive refused the app's request. The website's error log has a short code for the reason.";

    /** Larger files would need more memory than shared hosting may allow. Google has the same limit for documents. */
    private const MAX_BYTES = 10_000_000;
    private const TOO_LARGE = 'The file is too large.';

    private \CurlHandle $curl;
    private ?string $token = null;

    /**
     * @param array{folder: string, email: string, key: string} $settings
     * @param ?string $address of a server that stands in for Google, for tests
     */
    public function __construct(#[\SensitiveParameter] private readonly array $settings, private readonly ?string $address = null)
    {
        $this->curl = curl_init();
    }

    /**
     * Lists the folder's recipes. The list is always complete: if any of it is missing, this throws.
     *
     * @return array<string, array{name: string, version: int, type: FileType, size: int}> keyed by Drive's id
     */
    public function documents(): array
    {
        $this->checkFolder();
        $documents = [];
        $types = implode(' or ', array_map(static fn (FileType $type) => "mimeType = '{$type->mimeType()}'", FileType::cases()));
        $pageToken = null;
        do {
            $page = $this->getJson('', [
                'q' => "'{$this->settings['folder']}' in parents"
                    . " and ($types) and trashed = false",
                'fields' => 'nextPageToken, incompleteSearch, files(id, name, version, mimeType, size)',
                'pageSize' => 1000,
            ] + ($pageToken === null ? [] : ['pageToken' => $pageToken]));
            if (($page['incompleteSearch'] ?? false) || !isset($page['files'])) {
                throw new DriveProblem(self::LIST_INCOMPLETE);
            }
            foreach ($page['files'] as $file) {
                $type = FileType::fromMimeType($file['mimeType']);
                $documents[$file['id']] = [
                    'name' => $type->tidyName($file['name']),
                    'version' => (int) $file['version'],
                    'type' => $type,
                    'size' => (int) ($file['size'] ?? 0),
                ];
            }
            $pageToken = $page['nextPageToken'] ?? null;
        } while ($pageToken !== null);
        return $documents;
    }

    /**
     * A recipe's text, with ordinary line endings. It's empty for a file that has none, such as a scan.
     *
     * @param array{name: string, version: int, type: FileType, size: int} $document as documents() gives it
     */
    public function text(string $id, array $document): string
    {
        $path = '/' . rawurlencode($id);
        // Google gives a size for its own documents too, but only their text is fetched.
        if ($document['type'] !== FileType::GoogleDoc && $document['size'] > self::MAX_BYTES) {
            throw new DriveProblem(self::TOO_LARGE, isWholeDrive: false);
        }
        $text = mb_scrub(match ($document['type']) {
            FileType::GoogleDoc => $this->get("$path/export", ['mimeType' => 'text/plain']),
            FileType::Pdf => PdfText::from($this->get($path, ['alt' => 'media'])),
            FileType::Word => WordText::from($this->get($path, ['alt' => 'media'])),
        }, 'UTF-8');
        return trim(str_replace(["\u{FEFF}", "\r\n", "\r"], ['', "\n", "\n"], $text));
    }

    /** Without this, a folder that is no longer shared could look like an empty one. */
    private function checkFolder(): void
    {
        $folder = $this->getJson('/' . rawurlencode($this->settings['folder']), ['fields' => 'mimeType, trashed']);
        if (($folder['mimeType'] ?? '') !== 'application/vnd.google-apps.folder' || ($folder['trashed'] ?? false)) {
            throw new DriveProblem(self::NO_FOLDER);
        }
    }

    /**
     * @param array<string, string|int> $query
     * @return array<string, mixed>
     */
    private function getJson(string $path, array $query): array
    {
        $body = json_decode($this->get($path, $query), true);
        return is_array($body) ? $body : throw new DriveProblem(self::NO_ANSWER);
    }

    /** @param array<string, string|int> $query */
    private function get(string $path, array $query): string
    {
        $this->token ??= $this->requestToken();
        [$status, $body] = $this->send($this->url(self::FILES_URL) . "$path?" . http_build_query($query), [
            CURLOPT_HTTPGET => true,
            CURLOPT_HTTPHEADER => ["Authorization: Bearer $this->token"],
        ]);
        if ($status === 200) {
            return $body;
        }
        $reason = self::logReason($status, $body);
        throw match (true) {
            self::isRateLimit($status, $reason) => new DriveProblem(self::BUSY),
            $status === 401 => new DriveProblem(self::KEY_REFUSED),
            $reason === 'accessNotConfigured' => new DriveProblem(self::API_OFF),
            $status >= 500 => new DriveProblem(self::NO_ANSWER, isWholeDrive: false),
            $status === 404 => new DriveProblem(self::NO_FOLDER, isWholeDrive: false),
            default => new DriveProblem(self::REFUSED, isWholeDrive: false),
        };
    }

    /** Exchanges a note signed with the app's key for a token that lasts an hour. */
    private function requestToken(): string
    {
        $encode = static fn (string $part): string => rtrim(strtr(base64_encode($part), '+/', '-_'), '=');
        $now = time();
        $note = $encode(json_encode(['alg' => 'RS256', 'typ' => 'JWT'])) . '.' . $encode(json_encode([
            'iss' => $this->settings['email'],
            'scope' => self::SCOPE,
            'aud' => self::TOKEN_URL,
            'iat' => $now,
            'exp' => $now + 3600,
        ]));
        $key = openssl_pkey_get_private($this->settings['key']);
        if (!$key || !openssl_sign($note, $signature, $key, OPENSSL_ALGO_SHA256)) {
            error_log("Google Drive: the saved key can't be used.");
            throw new DriveProblem(self::KEY_REFUSED);
        }

        [$status, $body] = $this->send($this->url(self::TOKEN_URL), [
            CURLOPT_HTTPHEADER => [],
            CURLOPT_POSTFIELDS => http_build_query([
                'grant_type' => 'urn:ietf:params:oauth:grant-type:jwt-bearer',
                'assertion' => $note . '.' . $encode($signature),
            ]),
        ]);
        $token = $status === 200 ? json_decode($body, true)['access_token'] ?? null : null;
        if (is_string($token)) {
            return $token;
        }
        $reason = self::logReason($status, $body);
        throw new DriveProblem(match (true) {
            self::isRateLimit($status, $reason) => self::BUSY,
            $status >= 400 && $status < 500 => self::KEY_REFUSED,
            default => self::NO_ANSWER,
        });
    }

    /**
     * Sends a request, and once more if Google asks for a pause.
     *
     * @param array<int, mixed> $options
     * @return array{int, string} the status and body
     */
    private function send(string $url, array $options): array
    {
        curl_reset($this->curl);
        curl_setopt_array($this->curl, $options + [
            CURLOPT_URL => $url,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_CONNECTTIMEOUT => 5,
            CURLOPT_TIMEOUT => 10,
        ]);
        for ($attempt = 1; ; $attempt++) {
            $body = curl_exec($this->curl);
            if ($body === false) {
                error_log('Google Drive: ' . curl_strerror(curl_errno($this->curl)));
                throw new DriveProblem(self::NO_ANSWER);
            }
            $status = curl_getinfo($this->curl, CURLINFO_RESPONSE_CODE);
            if ($attempt === 2 || ($status < 500 && !self::isRateLimit($status, self::reason($body)))) {
                return [$status, $body];
            }
            sleep(1);
        }
    }

    private function url(string $url): string
    {
        return $this->address === null ? $url : $this->address . parse_url($url, PHP_URL_PATH);
    }

    private static function isRateLimit(int $status, string $reason): bool
    {
        return $status === 429
            || ($status === 403 && in_array($reason, ['rateLimitExceeded', 'userRateLimitExceeded'], true));
    }

    private static function logReason(int $status, string $body): string
    {
        $reason = self::reason($body);
        error_log("Google Drive: status $status, $reason");
        return $reason;
    }

    /** Google's short code for an error, such as "notFound". Its longer messages are never used. */
    private static function reason(string $body): string
    {
        $error = json_decode($body, true)['error'] ?? null;
        $reason = is_array($error) ? $error['errors'][0]['reason'] ?? null : $error;
        return is_string($reason) && preg_match('/^\w{1,50}$/D', $reason) ? $reason : 'no reason given';
    }
}
