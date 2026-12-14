<?php
namespace App\Core;
class Session {
  public static function start(): void {
    if (session_status() === PHP_SESSION_ACTIVE) return;
    $https = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') || (($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https');
    session_name('fd_sess');
    session_set_cookie_params(['lifetime' => 0, 'path' => '/', 'secure' => $https, 'httponly' => true, 'samesite' => 'Lax']);
    ini_set('session.use_strict_mode', '1');
    ini_set('session.gc_maxlifetime', '28800');
    session_start();
    // expira por inatividade (8h)
    if (isset($_SESSION['last']) && time() - $_SESSION['last'] > 28800) { self::destroy(); session_start(); }
    $_SESSION['last'] = time();
  }
  public static function login(int $userId): void { session_regenerate_id(true); $_SESSION['uid'] = $userId; $_SESSION['csrf'] = bin2hex(random_bytes(32)); }
  public static function destroy(): void {
    $_SESSION = [];
    if (ini_get('session.use_cookies')) { $p = session_get_cookie_params(); setcookie(session_name(), '', time() - 42000, $p['path'], $p['domain'], $p['secure'], $p['httponly']); }
    session_destroy();
  }
}
