<?php

declare(strict_types=1);

// Stands in for Google's sign-in and Drive addresses. Run by FakeGoogle with PHP's built-in server.
// It is as strict as the real thing is documented to be, so a badly formed request fails.

const TOKEN = 'secret-access-token';
const RAW_ERROR = 'Raw Google error text';

$folder = getenv('FAKE_GOOGLE_DIR');
$state = json_decode(file_get_contents("$folder/google-state.json"), true);
$path = parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH);
parse_str($_SERVER['QUERY_STRING'] ?? '', $query);
file_put_contents(
    "$folder/google-requests.jsonl",
    json_encode(['method' => $_SERVER['REQUEST_METHOD'], 'path' => $path, 'query' => $query]) . "\n",
    FILE_APPEND,
);

function answer(int $status, array $body): never
{
    http_response_code($status);
    header('Content-Type: application/json');
    exit(json_encode($body));
}

function refuse(int $status, string $reason): never
{
    answer($status, ['error' => [
        'code' => $status,
        'message' => RAW_ERROR,
        'errors' => [['domain' => 'global', 'reason' => $reason, 'message' => RAW_ERROR]],
    ]]);
}

function decode(string $part): string
{
    return base64_decode(strtr($part, '-_', '+/'));
}

if ($path === '/token') {
    [$head, $claims, $signature] = explode('.', $_POST['assertion'] ?? '..');
    $claim = json_decode(decode($claims), true) ?? [];
    $isValid = $_SERVER['REQUEST_METHOD'] === 'POST'
        && ($_POST['grant_type'] ?? '') === 'urn:ietf:params:oauth:grant-type:jwt-bearer'
        && json_decode(decode($head), true)['alg'] === 'RS256'
        && openssl_verify("$head.$claims", decode($signature), $state['publicKey'], OPENSSL_ALGO_SHA256) === 1
        && $claim['iss'] === $state['email']
        && $claim['scope'] === 'https://www.googleapis.com/auth/drive.readonly'
        && $claim['aud'] === 'https://oauth2.googleapis.com/token'
        && abs($claim['iat'] - time()) < 60
        && $claim['exp'] > time() && $claim['exp'] <= $claim['iat'] + 3600;
    if (!$isValid) {
        answer(400, ['error' => 'invalid_grant', 'error_description' => RAW_ERROR]);
    }
    answer(200, ['access_token' => TOKEN, 'expires_in' => 3599, 'token_type' => 'Bearer']);
}

if (($_SERVER['HTTP_AUTHORIZATION'] ?? '') !== 'Bearer ' . TOKEN) {
    refuse(401, 'authError');
}
if ($_SERVER['REQUEST_METHOD'] !== 'GET') {
    refuse(403, 'insufficientPermissions');
}
if ($state['down']) {
    refuse(...$state['down']);
}

if ($path === '/drive/v3/files') {
    $type = "mimeType = '[\w./-]+'";
    $wanted = "~^'([\w-]+)' in parents and \(($type(?: or $type)*)\) and trashed = false$~D";
    if (!preg_match($wanted, $query['q'] ?? '', $match)) {
        refuse(400, 'invalid');
    }
    preg_match_all("~'([^']+)'~", $match[2], $types);
    $found = array_values(array_filter(
        $state['files'],
        static fn ($file) => $file['parent'] === $match[1] && !$file['trashed']
            && in_array($file['mimeType'], $types[1], true),
    ));
    $start = (int) ($query['pageToken'] ?? 0);
    if ($start > 0 && $state['laterPagesFail']) {
        refuse(500, 'backendError');
    }
    $page = array_slice($found, $start, $state['pageSize']);
    $next = $start + $state['pageSize'];
    answer(200, [
        'incompleteSearch' => $state['incompleteSearch'],
        'files' => array_map(static fn ($file) => [
            'id' => $file['id'],
            'name' => $file['name'],
            'version' => (string) $file['version'],
            'mimeType' => $file['mimeType'],
        ] + (isset($file['size']) ? ['size' => (string) $file['size']] : []), $page),
    ] + ($next < count($found) ? ['nextPageToken' => (string) $next] : []));
}

if (!preg_match('~^/drive/v3/files/([\w-]+)(/export)?$~D', $path, $match) || !isset($state['files'][$match[1]])) {
    refuse(404, 'notFound');
}
$file = $state['files'][$match[1]];
if (!isset($match[2]) && ($query['alt'] ?? '') === 'media') {
    if ($file['problem']) {
        refuse(...$file['problem']);
    }
    if (!isset($file['bytes'])) {
        refuse(403, 'fileNotDownloadable');
    }
    header("Content-Type: {$file['mimeType']}");
    exit(base64_decode($file['bytes']));
}
if (!isset($match[2])) {
    answer(200, ['id' => $file['id'], 'mimeType' => $file['mimeType'], 'trashed' => $file['trashed']]);
}
if (isset($file['bytes'])) {
    refuse(403, 'fileNotExportable');
}
if (($query['mimeType'] ?? '') !== 'text/plain') {
    refuse(400, 'badRequest');
}
if ($file['problem']) {
    refuse(...$file['problem']);
}
usleep($state['exportMilliseconds'] * 1000);
header('Content-Type: text/plain');
// Text exports start with a byte order mark and use Windows line endings.
echo "\u{FEFF}" . str_replace("\n", "\r\n", $file['text']);
