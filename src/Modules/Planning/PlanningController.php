<?php
namespace App\Modules\Planning;
use App\Core\{Db, Request};
use DateTimeImmutable as D;

/** Planejamento do mês e previsão dos próximos meses, com base no que já está lançado (recorrências, parcelas, contas, faturas). */
class PlanningController {
  private static function month(int $a, string $ym): array {
    $from = "$ym-01"; $to = (new D($from))->modify('last day of this month')->format('Y-m-d');
    $r = Db::one("SELECT COALESCE(SUM(CASE WHEN type='income' THEN amount END),0) AS income,
        COALESCE(SUM(CASE WHEN type='expense' AND installment_id IS NULL THEN amount END),0) AS expense,
        COALESCE(SUM(CASE WHEN type='expense' AND installment_id IS NOT NULL THEN amount END),0) AS installments,
        COALESCE(SUM(CASE WHEN type='investment' THEN amount END),0) AS investment,
        COALESCE(SUM(CASE WHEN type='income' AND status='paid' THEN amount END),0) AS income_paid,
        COALESCE(SUM(CASE WHEN type='expense' AND status='paid' THEN amount END),0) AS expense_paid
      FROM transactions WHERE account_id=? AND deleted_at IS NULL AND date BETWEEN ? AND ?", [$a, $from, $to]);
    $r = array_map('intval', $r); $r['month'] = $ym; $r['balance'] = $r['income'] - $r['expense'] - $r['installments'] - $r['investment']; return $r;
  }

  public static function index(Request $r, array $u): array {
    $ym = (string)($r->query['month'] ?? ''); if (!preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $ym)) $ym = date('Y-m');
    $m = self::month($u['account_id'], $ym); $forecast = [];
    for ($i = 0; $i < 3; $i++) $forecast[] = self::month($u['account_id'], (new D("$ym-01"))->modify("+$i months")->format('Y-m'));
    $end = new D((new D("$ym-01"))->modify('last day of this month')->format('Y-m-d')); $today = new D('today');
    $daysLeft = $ym === date('Y-m') ? (int)$today->diff($end)->days + 1 : ($ym > date('Y-m') ? (int)$end->format('j') : 0);
    return ['month' => $m, 'forecast' => $forecast, 'spendable' => max(0, $m['balance']), 'days_left' => $daysLeft, 'per_day' => $daysLeft > 0 ? intdiv(max(0, $m['balance']), $daysLeft) : null,
      'note' => 'Considera apenas o que já está lançado: recorrências geradas, parcelas, contas e faturas.'];
  }
}
