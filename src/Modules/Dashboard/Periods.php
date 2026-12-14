<?php
namespace App\Modules\Dashboard;
use App\Core\{Guard, HttpError};
use DateTimeImmutable as D;

class Periods {
  const NAMES = ['today' => 'Hoje', 'week' => 'Esta semana', 'month' => 'Este mês', 'prev_month' => 'Mês anterior', 'next_month' => 'Próximo mês', 'year' => 'Este ano', 'custom' => 'Personalizado'];
  /** @return array{from:string,to:string,prev_from:string,prev_to:string,label:string,period:string} */
  public static function resolve(string $p, ?string $from = null, ?string $to = null): array {
    $t = new D('today'); $f = fn(D $d) => $d->format('Y-m-d');
    switch ($p) {
      case 'today': $a = $b = $t; $pa = $pb = $t->modify('-1 day'); break;
      case 'week': $a = $t->modify('monday this week'); $b = $a->modify('+6 days'); $pa = $a->modify('-7 days'); $pb = $a->modify('-1 day'); break;
      case 'prev_month': $a = $t->modify('first day of last month'); $b = $a->modify('last day of this month'); $pa = $a->modify('-1 month'); $pb = $pa->modify('last day of this month'); break;
      case 'next_month': $a = $t->modify('first day of next month'); $b = $a->modify('last day of this month'); $pa = $t->modify('first day of this month'); $pb = $pa->modify('last day of this month'); break;
      case 'year': $a = new D($t->format('Y') . '-01-01'); $b = new D($t->format('Y') . '-12-31'); $pa = $a->modify('-1 year'); $pb = $b->modify('-1 year'); break;
      case 'custom':
        if (!$from || !$to || !Guard::date($from) || !Guard::date($to) || $from > $to) throw new HttpError('Informe um período válido.', 422);
        $a = new D($from); $b = new D($to); if ($a->diff($b)->days > 1830) throw new HttpError('O período máximo é de 5 anos.', 422);
        $len = $a->diff($b)->days + 1; $pb = $a->modify('-1 day'); $pa = $pb->modify('-' . ($len - 1) . ' days'); break;
      default: $p = 'month'; $a = $t->modify('first day of this month'); $b = $a->modify('last day of this month'); $pa = $a->modify('-1 month'); $pb = $pa->modify('last day of this month');
    }
    return ['period' => $p, 'from' => $f($a), 'to' => $f($b), 'prev_from' => $f($pa), 'prev_to' => $f($pb), 'label' => self::NAMES[$p]];
  }
}
