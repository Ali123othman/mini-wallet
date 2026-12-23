<?php
// Helpers shared by the three services (copied into each image).
ini_set('display_errors', '0');
mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);

set_exception_handler(function ($e) {
    error_log((string) $e);              // visible with: docker compose logs
    respond(['error' => 'Server error'], 500);
});

function env(string $name): string {
    $value = getenv($name);
    if ($value === false) throw new RuntimeException("Missing setting $name");
    return $value;
}

function respond(array $data, int $code = 200): void {
    http_response_code($code);
    header('Content-Type: application/json');
    echo json_encode($data);
    exit;
}

function db(): mysqli {
    static $db = null;
    return $db ??= new mysqli(env('DB_HOST'), env('DB_USER'), env('DB_PASSWORD'), env('DB_NAME'));
}

// Prepared statement helper: every query goes through here.
function query(string $sql, array $params = []): mysqli_stmt {
    $stmt = db()->prepare($sql);
    $stmt->execute($params);
    return $stmt;
}

function route(): string {
    return $_SERVER['REQUEST_METHOD'] . ' ' . parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH);
}

function input(): array {
    $data = json_decode(file_get_contents('php://input'), true);
    return is_array($data) ? $data : [];
}

function text(array $data, string $key): string {
    return is_string($data[$key] ?? null) ? trim($data[$key]) : '';
}

// Signed token instead of PHP sessions, so any service can check a login by itself.
function sign(string $body): string {
    return hash_hmac('sha256', $body, env('TOKEN_SECRET'));
}

function makeToken(int $id, string $email): string {
    $body = base64_encode(json_encode(['id' => $id, 'email' => $email, 'exp' => time() + 3600]));
    return $body . '.' . sign($body);
}

function currentUser(): array {
    $headers = array_change_key_case(getallheaders());
    $token = preg_replace('/^Bearer /', '', $headers['authorization'] ?? '');
    [$body, $signature] = array_pad(explode('.', $token, 2), 2, '');
    if (!hash_equals(sign($body), $signature)) respond(['error' => 'Please log in'], 401);
    $user = json_decode(base64_decode($body), true);
    if ($user['exp'] < time()) respond(['error' => 'Session expired'], 401);
    return $user;
}

// Calls between services use a shared key that browsers never see.
function requireInternal(): void {
    $headers = array_change_key_case(getallheaders());
    if (!hash_equals(env('INTERNAL_KEY'), $headers['x-internal-key'] ?? '')) {
        respond(['error' => 'Forbidden'], 403);
    }
}

function callService(string $method, string $url, ?array $body = null): array {
    $context = stream_context_create(['http' => [
        'method' => $method,
        'header' => "Content-Type: application/json\r\nX-Internal-Key: " . env('INTERNAL_KEY'),
        'content' => $body === null ? '' : json_encode($body),
        'ignore_errors' => true,
        'timeout' => 3,
    ]]);
    $raw = @file_get_contents($url, false, $context);
    if ($raw === false) return [0, []];
    $status = (int) explode(' ', $http_response_header[0])[1];
    return [$status, json_decode($raw, true) ?? []];
}
