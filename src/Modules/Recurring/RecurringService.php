<?php
namespace App\Modules\Recurring;
use App\Core\Db;
use DateTimeImmutable as D;

/** Gera as ocorrências futuras (padrão: 90 dias). Idempotente: a chave única (recurring_id,date) impede duplicar. */
class RecurringService {
  public static function generate(int $aid, int $days = 90): int {
    $horizon = new D("+$days days"); $created = 0; $members = null;
    foreach (Db::all('SELECT * FROM recurring_transactions WHERE account_id=? AND is_active=1 AND deleted_at IS NULL', [$aid]) as $t) {
      $start = new D($t['start_date']);
      $from = $t['last_generated_until'] ? max($start, new D($t['last_generated_until'] . ' +1 day')) : $start;
      $to = ($t['end_date'] && $t['end_date'] < $horizon->format('Y-m-d')) ? new D($t['end_date']) : $horizon;
      if ($from > $to) continue;
      $members ??= array_map('intval', array_column(Db::all('SELECT user_id FROM account_members WHERE account_id=? ORDER BY id', [$aid]), 'user_id'));
      Db::tx(function () use ($t, $from, $to, $aid, $members, &$created) {
        foreach (self::dates($t, $from, $to) as $date) {
          $st = Db::q('INSERT IGNORE INTO transactions (account_id,type,description,amount,date,category_id,responsible_user_id,scope,bank_account_id,status,recurring_id,created_by)
                       VALUES (?,?,?,?,?,?,?,?,?,?,?,?)', [$aid, $t['type'], $t['description'], $t['amount'], $date, $t['category_id'], $t['responsible_user_id'], $t['scope'], $t['bank_account_id'], 'pending', $t['id'], $t['created_by']]);
          if (!$st->rowCount()) continue;
          $created++;
          if ($t['scope'] === 'shared' && $members) {
            $txId = (int)Db::pdo()->lastInsertId(); $n = count($members); $base = intdiv((int)$t['amount'], $n); $rem = $t['amount'] - $base * $n;
            foreach ($members as $i => $uid) { $a = $base + ($i < $rem ? 1 : 0); Db::insert('transaction_splits', ['account_id' => $aid, 'transaction_id' => $txId, 'user_id' => $uid, 'amount' => $a, 'percent' => round($a / $t['amount'] * 100, 2)]); }
          }
        }
        Db::q('UPDATE recurring_transactions SET last_generated_until=? WHERE id=?', [$to->format('Y-m-d'), $t['id']]);
      });
    }
    return $created;
  }

  private static function dates(array $t, D $from, D $to): array {
    $out = []; $start = new D($t['start_date']);
    if ($t['frequency'] === 'weekly') {
      $d = $start; while ($d < $from) $d = $d->modify('+7 days');
      for (; $d <= $to && count($out) < 600; $d = $d->modify('+7 days')) $out[] = $d->format('Y-m-d');
    } elseif ($t['frequency'] === 'monthly') {
      $dom = (int)($t['day_of_month'] ?: $start->format('j'));
      for ($m = new D($from->format('Y-m-01')); $m <= $to && count($out) < 600; $m = $m->modify('+1 month')) {
        $d = $m->setDate((int)$m->format('Y'), (int)$m->format('n'), min($dom, (int)$m->format('t')));
        if ($d >= $from && $d <= $to && $d >= $start) $out[] = $d->format('Y-m-d');
      }
    } else {   // yearly
      for ($y = (int)$from->format('Y'); $y <= (int)$to->format('Y') && count($out) < 600; $y++) {
        $mo = (int)$start->format('n'); $dim = (int)(new D("$y-$mo-01"))->format('t');
        $d = new D(sprintf('%04d-%02d-%02d', $y, $mo, min((int)$start->format('j'), $dim)));
        if ($d >= $from && $d <= $to && $d >= $start) $out[] = $d->format('Y-m-d');
      }
    }
    return $out;
  }
}
