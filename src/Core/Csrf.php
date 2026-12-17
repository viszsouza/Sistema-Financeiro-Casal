<?php
namespace App\Core;
class Csrf {
  public static function token(): string { return $_SESSION['csrf'] ??= bin2hex(random_bytes(32)); }
  public static function verify(): void {
    $sent = $_SERVER['HTTP_X_CSRF_TOKEN'] ?? '';
    if (!hash_equals(self::token(), $sent)) throw new HttpError('Sessão expirada. Recarregue a página.', 403, [], 'csrf');   // 419 não é padrão: o Apache o transformaria em 500
  }
}
