<?php
namespace App\Modules\Cards;
use DateTimeImmutable as D;

/** Regras de fatura. Compra feita até o dia de fechamento (inclusive) entra na fatura que fecha naquele mês. */
class Invoice {
  public static function clamp(int $y, int $m, int $d): D {
    $dim = (int)(new D(sprintf('%04d-%02d-01', $y, $m)))->format('t');
    return new D(sprintf('%04d-%02d-%02d', $y, $m, max(1, min($d, $dim))));
  }
  public static function addMonths(D $base, int $n, int $day): D {
    $t = $base->modify('first day of this month')->modify(($n >= 0 ? '+' : '') . $n . ' months');
    return self::clamp((int)$t->format('Y'), (int)$t->format('n'), $day);
  }
  /** Data de vencimento da fatura em que a compra cai. */
  public static function dueFor(string $purchase, int $closing, int $due): D {
    $p = new D($purchase);
    $closeMonth = (int)$p->format('j') <= min($closing, (int)$p->format('t')) ? $p : $p->modify('first day of next month');
    return self::addMonths($closeMonth, $due > $closing ? 0 : 1, $due);
  }
  /** Data de fechamento da fatura que vence em $due. */
  public static function closingFor(D $due, int $closing, int $dueDay): D {
    $m = $dueDay > $closing ? $due : $due->modify('first day of last month');
    return self::clamp((int)$m->format('Y'), (int)$m->format('n'), $closing);
  }
}
