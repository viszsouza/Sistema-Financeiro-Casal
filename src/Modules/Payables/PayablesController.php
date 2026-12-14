<?php
namespace App\Modules\Payables;
use App\Core\{Db, Request};

/** Contas a pagar: despesas pendentes (contas avulsas) + faturas de cartão agrupadas por vencimento. */
class PayablesController {
  public static function index(Request $r, array $u): array { return self::data($u['account_id']); }

  public static function data(int $a): array {
    $today = date('Y-m-d'); $d7 = date('Y-m-d', strtotime('+7 days')); $d30 = date('Y-m-d', strtotime('+30 days')); $back = date('Y-m-d', strtotime('-60 days'));
    $items = [];
    foreach (Db::all("SELECT t.id,t.description,t.amount,t.date,t.responsible_user_id,t.scope,t.bank_account_id,t.recurring_id,t.installment_id,ru.name AS responsible_name,c.name AS category_name
        FROM transactions t LEFT JOIN users ru ON ru.id=t.responsible_user_id LEFT JOIN categories c ON c.id=t.category_id
        WHERE t.account_id=? AND t.type='expense' AND t.credit_card_id IS NULL AND t.status='pending' AND t.deleted_at IS NULL AND t.date<=? ORDER BY t.date,t.id", [$a, $d30]) as $t)
      $items[] = ['kind' => 'bill', 'id' => (int)$t['id'], 'description' => $t['description'], 'amount' => (int)$t['amount'], 'due' => $t['date'], 'responsible_name' => $t['responsible_name'],
        'category_name' => $t['category_name'], 'scope' => $t['scope'], 'bank_account_id' => $t['bank_account_id'] ? (int)$t['bank_account_id'] : null, 'recurring' => $t['recurring_id'] !== null, 'installment' => $t['installment_id'] !== null];
    foreach (Db::all("SELECT t.credit_card_id,c.name AS card_name,t.date,SUM(t.amount) AS amt,COUNT(*) AS n FROM transactions t JOIN credit_cards c ON c.id=t.credit_card_id
        WHERE t.account_id=? AND t.credit_card_id IS NOT NULL AND t.type='expense' AND t.status='pending' AND t.deleted_at IS NULL AND t.date<=? GROUP BY t.credit_card_id,c.name,t.date ORDER BY t.date", [$a, $d30]) as $g)
      $items[] = ['kind' => 'invoice', 'id' => null, 'card_id' => (int)$g['credit_card_id'], 'description' => 'Fatura ' . $g['card_name'], 'amount' => (int)$g['amt'], 'due' => $g['date'], 'count' => (int)$g['n'], 'bank_account_id' => null];
    usort($items, fn($x, $y) => [$x['due'], $x['description']] <=> [$y['due'], $y['description']]);
    $b = ['overdue' => [], 'today' => [], 'week' => [], 'month' => []];
    foreach ($items as $it) { $k = $it['due'] < $today ? 'overdue' : ($it['due'] === $today ? 'today' : ($it['due'] <= $d7 ? 'week' : 'month')); $it['status'] = $k === 'overdue' ? 'overdue' : 'pending'; $b[$k][] = $it; }
    $paid = [];
    foreach (Db::all("SELECT t.id,t.description,t.amount,t.date,t.type,t.credit_card_id,ru.name AS responsible_name FROM transactions t LEFT JOIN users ru ON ru.id=t.responsible_user_id
        WHERE t.account_id=? AND t.deleted_at IS NULL AND t.status='paid' AND t.date>=? AND t.date<=? AND ((t.type='expense' AND t.credit_card_id IS NULL) OR (t.type='transfer' AND t.credit_card_id IS NOT NULL))
        ORDER BY t.date DESC,t.id DESC LIMIT 100", [$a, $back, $today]) as $t)
      $paid[] = ['kind' => $t['credit_card_id'] ? 'invoice_payment' : 'bill', 'id' => (int)$t['id'], 'card_id' => $t['credit_card_id'] ? (int)$t['credit_card_id'] : null, 'description' => $t['description'], 'amount' => (int)$t['amount'], 'due' => $t['date'], 'responsible_name' => $t['responsible_name'], 'status' => 'paid'];
    $sum = fn($l) => array_sum(array_column($l, 'amount'));
    return ['buckets' => $b + ['paid' => $paid], 'totals' => ['overdue' => $sum($b['overdue']), 'today' => $sum($b['today']), 'week' => $sum($b['week']), 'month' => $sum($b['month']), 'paid' => $sum($paid)],
      'counts' => ['overdue' => count($b['overdue']), 'today' => count($b['today']), 'week' => count($b['week']), 'month' => count($b['month'])]];
  }
}
