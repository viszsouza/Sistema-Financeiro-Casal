<?php
namespace App\Modules\Calendar;
use App\Core\{Db, Request};
use App\Modules\Cards\Invoice;
use DateTimeImmutable as D;

class CalendarController {
  public static function index(Request $r, array $u): array {
    $a = $u['account_id']; $ym = (string)($r->query['month'] ?? ''); if (!preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $ym)) $ym = date('Y-m');
    $from = "$ym-01"; $to = (new D($from))->modify('last day of this month')->format('Y-m-d'); $today = date('Y-m-d'); $ev = [];
    foreach (Db::all("SELECT t.id,t.type,t.description,t.amount,t.date,t.status,t.installment_id,ru.name AS who FROM transactions t LEFT JOIN users ru ON ru.id=t.responsible_user_id
        WHERE t.account_id=? AND t.deleted_at IS NULL AND t.date BETWEEN ? AND ? AND t.credit_card_id IS NULL AND t.type IN ('income','expense','investment') ORDER BY t.date,t.id LIMIT 600", [$a, $from, $to]) as $t) {
      $st = $t['status'] === 'pending' && $t['date'] < $today ? 'overdue' : $t['status'];
      $ev[] = ['date' => $t['date'], 'kind' => $t['installment_id'] ? 'installment' : $t['type'], 'title' => $t['description'], 'amount' => (int)$t['amount'], 'status' => $st, 'who' => $t['who']];
    }
    foreach (Db::all("SELECT t.credit_card_id,c.name,t.date,SUM(t.amount) AS amt,SUM(t.status='pending') AS open FROM transactions t JOIN credit_cards c ON c.id=t.credit_card_id
        WHERE t.account_id=? AND t.type='expense' AND t.deleted_at IS NULL AND t.date BETWEEN ? AND ? GROUP BY t.credit_card_id,c.name,t.date", [$a, $from, $to]) as $g)
      $ev[] = ['date' => $g['date'], 'kind' => 'invoice', 'title' => 'Fatura ' . $g['name'], 'amount' => (int)$g['amt'], 'status' => (int)$g['open'] === 0 ? 'paid' : ($g['date'] < $today ? 'overdue' : 'pending'), 'who' => null];
    foreach (Db::all('SELECT name,closing_day FROM credit_cards WHERE account_id=? AND deleted_at IS NULL', [$a]) as $c) {
      $d = Invoice::clamp((int)substr($ym, 0, 4), (int)substr($ym, 5, 2), (int)$c['closing_day']);
      $ev[] = ['date' => $d->format('Y-m-d'), 'kind' => 'closing', 'title' => 'Fecha a fatura ' . $c['name'], 'amount' => null, 'status' => 'info', 'who' => null];
    }
    foreach (Db::all('SELECT name,deadline,target_amount-current_amount AS missing FROM goals WHERE account_id=? AND deleted_at IS NULL AND deadline BETWEEN ? AND ?', [$a, $from, $to]) as $g)
      $ev[] = ['date' => $g['deadline'], 'kind' => 'goal', 'title' => 'Prazo da meta: ' . $g['name'], 'amount' => (int)$g['missing'], 'status' => 'info', 'who' => null];
    usort($ev, fn($x, $y) => $x['date'] <=> $y['date']);
    return ['month' => $ym, 'events' => $ev];
  }
}
