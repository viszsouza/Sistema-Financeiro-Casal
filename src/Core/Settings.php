<?php
namespace App\Core;
/** Configurações da conta em accounts.settings (JSON), por chave. */
class Settings {
  public static function all(int $aid): array { $j = Db::val('SELECT settings FROM accounts WHERE id=?', [$aid]); return $j ? (json_decode($j, true) ?: []) : []; }
  public static function get(int $aid, string $key, $default = null) { return self::all($aid)[$key] ?? $default; }
  public static function set(int $aid, string $key, $value): void {
    $s = self::all($aid); $s[$key] = $value;
    Db::q('UPDATE accounts SET settings=? WHERE id=?', [json_encode($s, JSON_UNESCAPED_UNICODE), $aid]);
  }
}
