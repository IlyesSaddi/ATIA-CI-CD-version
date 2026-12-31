<?php
// Load .env if present
$envFile = __DIR__ . '/../.env';
if (is_file($envFile)) {
    foreach (file($envFile, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) as $line) {
        $line = trim($line);
        if ($line === '' || strpos($line, '#') === 0) continue;
        if (strpos($line, '=') === false) continue;
        list($key, $val) = explode('=', $line, 2);
        $key = trim($key);
        $val = trim($val);
        if ($key === '') continue;
        // strip inline comments for unquoted values
        if ($val !== '' && $val[0] !== '"' && $val[0] !== "'") {
            $hashPos = strpos($val, ' #');
            if ($hashPos !== false) $val = trim(substr($val, 0, $hashPos));
            // also handle trailing # without space? spec: comments begin # on separate lines; keep simple
        }
        // handle quoted values
        if (strlen($val) >= 2 && (($val[0] === '"' && substr($val, -1) === '"') || ($val[0] === "'" && substr($val, -1) === "'"))) {
            $val = substr($val, 1, -1);
        }
        if (getenv($key) === false) {
            putenv($key . '=' . $val);
            $_ENV[$key] = $val;
            $_SERVER[$key] = $val;
        }
    }
}
// ============================================================
// config/db.php — LOCAL development config (Native PHP + PDO)
// Secrets loaded from environment variables only.
// ============================================================

function loadSecrets() {
    static $secrets = null;
    if ($secrets === null) {
        $file = __DIR__ . '/secrets.php';
        $loaded = is_file($file) ? include $file : array();
        $secrets = is_array($loaded) ? $loaded : array();
    }
    return $secrets;
}

function env($key, $default = null) {
    $value = getenv($key);
    if ($value === false || $value === null || $value === '') {
        $value = $_SERVER[$key] ?? ($_ENV[$key] ?? ($_SERVER['REDIRECT_' . $key] ?? null));
    }
    if ($value === null || $value === '') {
        $secrets = loadSecrets();
        $value = $secrets[$key] ?? null;
    }
    if ($value === null || $value === '') {
        return $default;
    }
    return $value;
}

define('DB_HOST', env('DB_HOST', 'localhost'));
define('DB_PORT', env('DB_PORT', '3306'));
define('DB_NAME', env('DB_NAME', 'atia_newsite'));
define('DB_USER', env('DB_USER', 'atia_user'));
define('DB_PASS', env('DB_PASS', 'xPu8x57%7'));
define('DB_CHARSET', env('DB_CHARSET', 'utf8mb4'));

define('JWT_SECRET', env('JWT_SECRET'));
define('APP_PUBLIC_URL', env('APP_PUBLIC_URL', 'http://localhost:8080'));
define('APP_ADMIN_URL', env('APP_ADMIN_URL', 'http://localhost:8080/admin'));
define('ALLOWED_ORIGINS', env('ALLOWED_ORIGINS', 'http://localhost:4200,http://localhost:4201,http://localhost:8080'));


if (DB_PASS === null || DB_PASS === '' || JWT_SECRET === null || JWT_SECRET === '') {
    http_response_code(500);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode(array('message' => 'Configuration locale incomplete: DB_PASS ou JWT_SECRET manquant.'));
    exit;
}

define('APP_DEBUG', env('APP_DEBUG', '0') === '1');
ini_set('display_errors', APP_DEBUG ? '1' : '0');
ini_set('log_errors', '1');

function renderServerError($detail) {
    if (!headers_sent()) {
        http_response_code(500);
        header('Content-Type: application/json; charset=utf-8');
    }
    $out = array('message' => 'Erreur serveur.');
    if (APP_DEBUG) {
        $out['detail'] = $detail;
    }
    echo json_encode($out, JSON_UNESCAPED_UNICODE);
}

set_exception_handler(function ($e) {
    error_log('ATIA exception: ' . $e->getMessage() . ' @ ' . $e->getFile() . ':' . $e->getLine());
    renderServerError($e->getMessage() . ' @ ' . basename($e->getFile()) . ':' . $e->getLine());
    exit;
});

register_shutdown_function(function () {
    $err = error_get_last();
    if ($err && in_array($err['type'], array(E_ERROR, E_PARSE, E_CORE_ERROR, E_COMPILE_ERROR), true)) {
        error_log('ATIA fatal: ' . $err['message'] . ' @ ' . $err['file'] . ':' . $err['line']);
        renderServerError($err['message'] . ' @ ' . basename($err['file']) . ':' . $err['line']);
    }
});

function getDB() {
    static $pdo = null;
    if ($pdo === null) {
        try {
            $dsn = 'mysql:host=' . DB_HOST . ';port=' . DB_PORT . ';dbname=' . DB_NAME . ';charset=' . DB_CHARSET;
            $options = [
                PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
                PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                PDO::ATTR_EMULATE_PREPARES => false,
            ];
            $pdo = new PDO($dsn, DB_USER, DB_PASS, $options);
        } catch (PDOException $e) {
            http_response_code(500);
            header('Content-Type: application/json; charset=utf-8');
            echo json_encode(['error' => 'Erreur de connexion à la base de données.']);
            exit;
        }
    }
    return $pdo;
}

function closeDB() {}

function getAllowedOriginsArray(): array {
    $parts = array_map('trim', explode(',', ALLOWED_ORIGINS));
    return array_values(array_filter($parts, 'strlen'));
}

function getRequestedOrigin(): string {
    return $_SERVER['HTTP_ORIGIN'] ?? '';
}

function applyCorsHeaders(): void {
    $origin = getRequestedOrigin();
    $allowed = getAllowedOriginsArray();
    if (in_array($origin, $allowed, true)) {
        header('Access-Control-Allow-Origin: ' . $origin);
        header('Vary: Origin');
    } else {
        header('Access-Control-Allow-Origin: http://localhost:4200');
    }
    header('Access-Control-Allow-Methods: GET, POST, PUT, DELETE, OPTIONS');
    header('Access-Control-Allow-Headers: Content-Type, Authorization');
}

if (isset($_SERVER['REQUEST_METHOD']) && $_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    applyCorsHeaders();
    http_response_code(200);
    exit;
}

applyCorsHeaders();
header('Content-Type: application/json; charset=utf-8');

function sanitize($input) {
    if (is_array($input)) {
        return array_map('sanitize', $input);
    }
    if ($input === null) {
        return '';
    }
    return htmlspecialchars(strip_tags(trim((string)$input)), ENT_QUOTES, 'UTF-8');
}

function getRequestBody() {
    $raw = file_get_contents('php://input');
    if ($raw === false || trim($raw) === '') {
        return [];
    }
    $decoded = json_decode($raw, true);
    return is_array($decoded) ? $decoded : [];
}

function snakeToCamelKeys($data) {
    if (!is_array($data)) {
        return $data;
    }
    $out = [];
    foreach ($data as $k => $v) {
        $newKey = $k;
        if (is_string($k) && strpos($k, '_') !== false) {
            $newKey = lcfirst(str_replace(' ', '', ucwords(str_replace('_', ' ', $k))));
        }
        $out[$newKey] = snakeToCamelKeys($v);
    }
    return $out;
}

function jsonResponse($data, $code = 200) {
    http_response_code($code);
    echo json_encode(snakeToCamelKeys($data), JSON_UNESCAPED_UNICODE);
    exit;
}

function base64UrlEncode($data) {
    return rtrim(strtr(base64_encode($data), '+/', '-_'), '=');
}

function base64UrlDecode($data) {
    $padding = strlen($data) % 4;
    if ($padding > 0) {
        $data .= str_repeat('=', 4 - $padding);
    }
    return base64_decode(strtr($data, '-_', '+/'), true);
}

function generateToken($payload) {
    $header = ['alg' => 'HS256', 'typ' => 'JWT'];
    $headerSegment = base64UrlEncode(json_encode($header, JSON_UNESCAPED_UNICODE));
    $payloadSegment = base64UrlEncode(json_encode($payload, JSON_UNESCAPED_UNICODE));
    $signatureInput = $headerSegment . '.' . $payloadSegment;
    $signature = hash_hmac('sha256', $signatureInput, JWT_SECRET, true);
    return $signatureInput . '.' . base64UrlEncode($signature);
}

function verifyToken($token) {
    if (!is_string($token) || trim($token) === '') {
        return null;
    }
    $parts = explode('.', $token);
    if (count($parts) !== 3) {
        return null;
    }
    list($headerBase64, $payloadBase64, $signature) = $parts;
    $expectedSignature = base64UrlEncode(hash_hmac(
        'sha256',
        $headerBase64 . '.' . $payloadBase64,
        JWT_SECRET,
        true
    ));
    if (!hash_equals($expectedSignature, $signature)) {
        return null;
    }
    $decodedPayload = base64UrlDecode($payloadBase64);
    if ($decodedPayload === false) {
        return null;
    }
    $payload = json_decode($decodedPayload, true);
    if (!is_array($payload)) {
        return null;
    }
    if (isset($payload['exp']) && is_numeric($payload['exp']) && (int)$payload['exp'] < time()) {
        return null;
    }
    return $payload;
}

function getAuthorizationToken() {
    $authHeader = '';

    $serverKeys = [
        'HTTP_AUTHORIZATION',
        'REDIRECT_HTTP_AUTHORIZATION',
        'Authorization',
        'REDIRECT_REDIRECT_HTTP_AUTHORIZATION',
        'HTTP_AUTHORIZATION_HEADER'
    ];

    foreach ($serverKeys as $key) {
        if (!empty($_SERVER[$key]) && is_string($_SERVER[$key])) {
            $authHeader = $_SERVER[$key];
            break;
        }
    }

    if ($authHeader === '' && function_exists('getallheaders')) {
        $headers = getallheaders();
        if (is_array($headers)) {
            foreach ($headers as $key => $value) {
                if (strcasecmp($key, 'Authorization') === 0 && is_string($value)) {
                    $authHeader = $value;
                    break;
                }
            }
        }
    }

    if (preg_match('/^Bearer\\s+(.+)$/i', trim($authHeader), $matches) === 1) {
        return trim($matches[1]);
    }

    return null;
}
function getTokenFromHeader() {
    return getAuthorizationToken();
}

function requireAuth($allowedRoles = ['ADMIN', 'ADMINISTRATIF', 'MEMBRE']) {
    $token = getAuthorizationToken();
    if ($token === null || $token === '') {
        jsonResponse(['message' => 'Authentification requise.'], 401);
    }
    $payload = verifyToken($token);
    if ($payload === null) {
        jsonResponse(['message' => 'Token JWT invalide ou expiré.'], 401);
    }
    $role = $payload['role'] ?? (
        !empty($payload['statutMembre']) ? 'MEMBRE' : null
    );
    if (!empty($allowedRoles) && !in_array($role, $allowedRoles, true)) {
        jsonResponse(['message' => 'Accès interdit.'], 403);
    }
    $payload['role'] = $role;
    return $payload;
}
