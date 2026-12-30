<?php
declare(strict_types=1);

function config(): array {
    static $settings = null;
    if ($settings !== null) return $settings;
    $path = __DIR__ . '/config.php';
    if (!is_file($path)) throw new RuntimeException('Configuração não instalada.');
    $settings = require $path;
    if (!is_array($settings)) throw new RuntimeException('Configuração inválida.');
    return $settings;
}
function database(): PDO {
    static $pdo = null;
    if ($pdo !== null) return $pdo;
    $c = config();
    $dsn = 'mysql:host=' . $c['db_host'] . ';port=' . (int)$c['db_port'] . ';dbname=' . $c['db_name'] . ';charset=utf8mb4';
    $pdo = new PDO($dsn, $c['db_user'], $c['db_pass'], [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES => false,
    ]);
    return $pdo;
}
function start_session(): void {
    if (session_status() === PHP_SESSION_ACTIVE) return;
    ini_set('session.use_strict_mode', '1');
    ini_set('session.use_only_cookies', '1');
    $https = !empty($_SERVER['HTTPS']) && strtolower((string)$_SERVER['HTTPS']) !== 'off';
    session_name('miguel_portfolio');
    session_set_cookie_params(['lifetime'=>0,'path'=>'/','secure'=>$https,'httponly'=>true,'samesite'=>'Strict']);
    session_start();
}
function csrf_token(): string {
    if (!isset($_SESSION['csrf'])) $_SESSION['csrf'] = bin2hex(random_bytes(32));
    return $_SESSION['csrf'];
}
function csrf_valid($token): bool {
    return is_string($token) && isset($_SESSION['csrf']) && hash_equals($_SESSION['csrf'],$token);
}
function is_admin(): bool {
    if (empty($_SESSION['admin']) || (int)($_SESSION['admin_seen'] ?? 0) < time()-7200) {
        unset($_SESSION['admin'], $_SESSION['admin_seen']);
        return false;
    }
    $_SESSION['admin_seen'] = time();
    return true;
}
function e($value): string {
    return htmlspecialchars((string)$value,ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8');
}
function field(array $input, string $key): string {
    return is_string($input[$key] ?? null) ? trim($input[$key]) : '';
}
function length(string $value): int {
    return function_exists('mb_strlen') ? mb_strlen($value,'UTF-8') : strlen($value);
}
function valid_url(string $url): bool {
    if ($url === '') return true;
    if (strlen($url)>500 || !filter_var($url,FILTER_VALIDATE_URL)) return false;
    return in_array(strtolower((string)parse_url($url,PHP_URL_SCHEME)),['http','https'],true);
}
function security_headers(): void {
    header('X-Content-Type-Options: nosniff');
    header('X-Frame-Options: DENY');
    header('Referrer-Policy: strict-origin-when-cross-origin');
    header('Content-Security-Policy: default-src \'self\'; style-src \'self\'; script-src \'self\'; img-src \'self\' https: http: blob:; connect-src \'self\'; base-uri \'self\'; form-action \'self\'; frame-ancestors \'none\'');
    header('Cache-Control: no-store');
}
