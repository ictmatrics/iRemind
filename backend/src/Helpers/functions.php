<?php

declare(strict_types=1);

use IRemind\Config\Env;

function env(string $key, ?string $default = null): ?string
{
    return Env::get($key, $default);
}

function esc(?string $value): string
{
    return htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function app_url(string $path = ''): string
{
    $base = rtrim((string) env('APP_URL', 'http://localhost:8080'), '/');
    if ($path === '') {
        return $base;
    }
    return $base . '/' . ltrim($path, '/');
}

function random_token(int $bytes = 24): string
{
    return bin2hex(random_bytes($bytes));
}

function random_pairing_code(): string
{
    $alphabet = 'ABCDEFGHJKLMNPQRSTUVWXYZ23456789';
    $code = '';
    for ($i = 0; $i < 8; $i++) {
        if ($i === 4) {
            $code .= '-';
        }
        $code .= $alphabet[random_int(0, strlen($alphabet) - 1)];
    }
    return $code;
}

function utc_now(): string
{
    return gmdate('Y-m-d H:i:s');
}

function normalize_datetime(string $input): string
{
    $dt = new DateTimeImmutable($input, new DateTimeZone('UTC'));
    return $dt->setTimezone(new DateTimeZone('UTC'))->format('Y-m-d H:i:s');
}

function format_event_time(string $utcDateTime, string $timezone, string $format = 'D, M j, Y \a\t g:i A'): string
{
    try {
        $tz = new DateTimeZone($timezone !== '' ? $timezone : 'UTC');
    } catch (Throwable) {
        $tz = new DateTimeZone('UTC');
    }
    $dt = new DateTimeImmutable($utcDateTime, new DateTimeZone('UTC'));
    return $dt->setTimezone($tz)->format($format);
}

function sanitize_phone(string $raw): string
{
    $trimmed = trim($raw);
    if ($trimmed === '') {
        return '';
    }
    $hasPlus = str_starts_with($trimmed, '+');
    $digits = preg_replace('/\D+/', '', $trimmed) ?? '';
    if ($digits === '') {
        return '';
    }
    return $hasPlus ? '+' . $digits : $digits;
}

function build_maps_url(?string $location): ?string
{
    $loc = trim((string) $location);
    if ($loc === '') {
        return null;
    }
    if (preg_match('#^https?://#i', $loc) === 1) {
        return $loc;
    }
    return 'https://www.google.com/maps/search/?api=1&query=' . rawurlencode($loc);
}

/**
 * Renders an SMS template with {{placeholder}} tokens.
 *
 * @param array<string, string|null> $vars
 */
function render_sms_template(string $template, array $vars): string
{
    $result = preg_replace_callback(
        '/\{\{\s*([a-zA-Z0-9_]+)\s*\}\}/',
        static function (array $matches) use ($vars): string {
            $key = $matches[1];
            return trim((string) ($vars[$key] ?? ''));
        },
        $template
    );

    $cleaned = preg_replace("/\n{3,}/", "\n\n", (string) $result);
    return trim((string) $cleaned);
}

/**
 * @param array<string, mixed> $payload
 */
function json_response(array $payload, int $status = 200): void
{
    http_response_code($status);
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store');
    echo json_encode($payload, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
}

/**
 * @return array<string, mixed>
 */
function read_json_body(): array
{
    $raw = file_get_contents('php://input');
    if ($raw === false || trim($raw) === '') {
        return [];
    }
    $decoded = json_decode($raw, true);
    return is_array($decoded) ? $decoded : [];
}

function get_bearer_token(): ?string
{
    $header = $_SERVER['HTTP_AUTHORIZATION'] ?? $_SERVER['REDIRECT_HTTP_AUTHORIZATION'] ?? '';
    if ($header === '' && function_exists('getallheaders')) {
        $headers = getallheaders();
        foreach ($headers as $k => $v) {
            if (strtolower((string) $k) === 'authorization') {
                $header = (string) $v;
                break;
            }
        }
    }

    if (preg_match('/^\s*Bearer\s+(.+)\s*$/i', $header, $matches) === 1) {
        return trim($matches[1]);
    }

    $altKey = $_SERVER['HTTP_X_IREMIND_KEY'] ?? '';
    return trim($altKey) !== '' ? trim($altKey) : null;
}

/**
 * @param array<string, mixed> $data
 */
function render_view(string $viewName, array $data = [], int $status = 200): void
{
    http_response_code($status);
    header('Content-Type: text/html; charset=utf-8');
    $viewsDir = dirname(__DIR__) . DIRECTORY_SEPARATOR . 'Views';
    $viewFile = $viewsDir . DIRECTORY_SEPARATOR . $viewName . '.php';
    if (!is_file($viewFile)) {
        echo 'View not found.';
        return;
    }

    extract($data, EXTR_SKIP);
    ob_start();
    require $viewFile;
    $content = (string) ob_get_clean();

    $pageTitle = (string) ($data['pageTitle'] ?? 'iRemind');
    require $viewsDir . DIRECTORY_SEPARATOR . 'layout.php';
}
