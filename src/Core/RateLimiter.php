<?php
namespace App\Core;
class RateLimiter {
  public static function tooMany(string $bucket, int $max, int $minutes): bool {
    $h = hash('sha256', $bucket);
    Db::q('DELETE FROM login_attempts WHERE created_at < (NOW() - INTERVAL 1 DAY)');
    return (int) Db::val('SELECT COUNT(*) FROM login_attempts WHERE bucket=? AND created_at > (NOW() - INTERVAL ? MINUTE)', [$h, $minutes]) >= $max;
  }
  public static function hit(string $bucket): void { Db::insert('login_attempts', ['bucket' => hash('sha256', $bucket)]); }
  public static function clear(string $bucket): void { Db::q('DELETE FROM login_attempts WHERE bucket=?', [hash('sha256', $bucket)]); }
}
