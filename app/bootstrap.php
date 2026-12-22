<?php
declare(strict_types=1);
foreach (@file(__DIR__.'/../.env', FILE_IGNORE_NEW_LINES|FILE_SKIP_EMPTY_LINES) ?: [] as $l)
    if ($l[0] !== '#' && str_contains($l, '=')) { [$k,$v] = explode('=', $l, 2); $_ENV[trim($k)] = trim($v); }
date_default_timezone_set('Asia/Kolkata');
ini_set('display_errors', '0'); ini_set('log_errors', '1'); ini_set('error_log', __DIR__.'/../storage/logs/app.log');
set_exception_handler(function (Throwable $e) { error_log((string)$e); http_response_code(500); echo 'Something went wrong. Please try again.'; });
function db(): PDO { static $p; if (!$p) { $p = new PDO("mysql:host={$_ENV['DB_HOST']};dbname={$_ENV['DB_NAME']};charset=utf8mb4", $_ENV['DB_USER'], $_ENV['DB_PASS'],
    [PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC, PDO::ATTR_EMULATE_PREPARES=>false]); $p->exec("SET time_zone='+05:30'"); } return $p; }
function q(string $sql, array $a = []): PDOStatement { $s = db()->prepare($sql); $s->execute($a); return $s; }
function e(mixed $v): string { return htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8'); }
function post(string $k): string { return is_string($_POST[$k] ?? null) ? trim($_POST[$k]) : ''; }
function go(string $r, string $msg = ''): never { if ($msg) $_SESSION['flash'] = $msg; header("Location: index.php?r=$r", true, 303); exit; }
function csrf(): string { return '<input type="hidden" name="csrf" value="'.e($_SESSION['csrf']).'">'; }
function audit(string $a, ?int $t = null): void { q('INSERT INTO audit_logs(user_id,action,target_id,ip) VALUES(?,?,?,?)', [$_SESSION['uid'] ?? null, $a, $t, $_SERVER['REMOTE_ADDR']]); }
function user(): ?array {
    if (empty($_SESSION['uid'])) return null;
    $u = q('SELECT id,name,role,password_hash FROM users WHERE id=? AND is_active=1', [$_SESSION['uid']])->fetch();
    return $u && hash_equals($_SESSION['pw'] ?? '', hash('sha256', $u['password_hash'])) ? $u : null;
}
function create_user(string $name, string $email, string $pw): int {
    if ($name === '' || mb_strlen($name) > 100 || strlen($email) > 190 || !filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($pw) < 10 || strlen($pw) > 72)
        throw new InvalidArgumentException('Enter a name, a valid email and a password of 10 to 72 characters.');
    db()->beginTransaction();
    try {
        q('INSERT INTO users(name,email,password_hash) VALUES(?,?,?)', [$name, strtolower($email), password_hash($pw, PASSWORD_DEFAULT)]);
        $id = (int)db()->lastInsertId();
        q('INSERT INTO client_profiles(user_id,client_code) VALUES(?,?)', [$id, sprintf('PT%05d', $id)]);
        db()->commit(); return $id;
    } catch (PDOException $x) { db()->rollBack(); if ($x->getCode() === '23000') throw new InvalidArgumentException('That account could not be created. Check the details or try signing in.'); throw $x; }
}
if (PHP_SAPI === 'cli') return;
$https = !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off';
if (($_ENV['APP_ENV'] ?? 'production') === 'production') {
    if (!$https) { header('Location: '.$_ENV['APP_URL'], true, 301); exit; }
    header('Strict-Transport-Security: max-age=31536000');
}
header("Content-Security-Policy: default-src 'self'; script-src 'self' https://cdn.jsdelivr.net; style-src 'self' https://fonts.googleapis.com; font-src https://fonts.gstatic.com; frame-ancestors 'none'; base-uri 'self'; form-action 'self'; object-src 'none'");
header('X-Content-Type-Options: nosniff'); header('Referrer-Policy: same-origin'); header('Cache-Control: no-store');
ini_set('session.use_strict_mode', '1');
session_set_cookie_params(['httponly'=>true, 'secure'=>$https, 'samesite'=>'Lax', 'path'=>'/']);
session_start();
if (isset($_SESSION['seen']) && (time()-$_SESSION['seen'] > 1800 || time()-$_SESSION['born'] > 28800)) { $_SESSION = []; session_regenerate_id(true); }
$_SESSION['born'] ??= time(); $_SESSION['seen'] = time(); $_SESSION['csrf'] ??= bin2hex(random_bytes(32));
