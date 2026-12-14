<?php
namespace App\Core;
use PDO;
class Db {
  private static ?PDO $pdo = null;
  public static function pdo(): PDO {
    if (!self::$pdo) {
      $c = cfg('db');
      self::$pdo = new PDO("mysql:host={$c['host']};dbname={$c['name']};charset={$c['charset']}", $c['user'], $c['pass'], [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES => false,
      ]);
      self::$pdo->exec("SET time_zone = '" . date('P') . "'");
    }
    return self::$pdo;
  }
  public static function q(string $sql, array $p = []): \PDOStatement { $s = self::pdo()->prepare($sql); $s->execute($p); return $s; }
  public static function one(string $sql, array $p = []): ?array { return self::q($sql, $p)->fetch() ?: null; }
  public static function all(string $sql, array $p = []): array { return self::q($sql, $p)->fetchAll(); }
  public static function val(string $sql, array $p = []) { $r = self::q($sql, $p)->fetchColumn(); return $r === false ? null : $r; }
  public static function insert(string $table, array $row): int {
    $cols = array_keys($row);
    self::q('INSERT INTO `' . $table . '` (`' . implode('`,`', $cols) . '`) VALUES (' . implode(',', array_fill(0, count($cols), '?')) . ')', array_values($row));
    return (int) self::pdo()->lastInsertId();
  }
  public static function tx(callable $fn) {
    $pdo = self::pdo(); $pdo->beginTransaction();
    try { $r = $fn(); $pdo->commit(); return $r; } catch (\Throwable $e) { $pdo->rollBack(); throw $e; }
  }
}
