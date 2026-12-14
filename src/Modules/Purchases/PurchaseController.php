<?php
namespace App\Modules\Purchases;
use App\Core\{Audit, Db, Guard, HttpError, Request};
use App\Modules\Cards\Invoice;
use App\Modules\Transactions\TransactionController as T;
use DateTimeImmutable as D;

/** Compras parceladas (com ou sem cartão). Cada parcela vira um lançamento pendente no mês certo. */
class PurchaseController {
  private static function err(string $f, string $m): never { throw new HttpError($m, 422, [$f => $m]); }

  public static function store(Request $r, array $u): array {
    $b = $r->body; $a = $u['account_id'];
    $desc = $r->str('description', 190); if ($desc === '') self::err('description', 'Informe o que foi comprado.');
    $total = $b['amount'] ?? null; if (!is_numeric($total) || (int)$total != $total || $total <= 0 || $total > 1e12) self::err('amount', 'Informe o valor total.');
    $n = (int)($b['installments'] ?? 1); if ($n < 1 || $n > 120) self::err('installments', 'Número de parcelas entre 1 e 120.');
    $date = $r->str('date', 10); if (!Guard::date($date)) self::err('date', 'Informe a data da compra.');
    $scope = (string)($b['scope'] ?? 'individual'); if (!in_array($scope, ['individual', 'shared'], true)) self::err('scope', 'Tipo inválido.');
    $cardId = Guard::ref('credit_cards', $b['credit_card_id'] ?? null, $a, 'credit_card_id', 'Cartão');
    $cat = Guard::ref('categories', $b['category_id'] ?? null, $a, 'category_id', 'Categoria');
    $resp = !empty($b['responsible_user_id']) ? Guard::member($b['responsible_user_id'], $a) : $u['id'];
    $bank = null; $dueDay = null; $first = null; $over = false; $card = null;
    if ($cardId) {
      $card = Db::one('SELECT * FROM credit_cards WHERE id=?', [$cardId]);
      $first = Invoice::dueFor($date, (int)$card['closing_day'], (int)$card['due_day']); $dueDay = (int)$card['due_day'];
      $used = (int)Db::val("SELECT COALESCE(SUM(amount),0) FROM transactions WHERE account_id=? AND credit_card_id=? AND type='expense' AND status='pending' AND deleted_at IS NULL", [$a, $cardId]);
      $over = $card['credit_limit'] > 0 && $used + (int)$total > (int)$card['credit_limit'];
    } else {
      $bank = Guard::ref('bank_accounts', $b['bank_account_id'] ?? null, $a, 'bank_account_id', 'Conta');
      $fd = $r->str('first_due_date', 10) ?: $date; if (!Guard::date($fd)) self::err('first_due_date', 'Data inválida.');
      $first = new D($fd); $dueDay = (int)$first->format('j');
    }
    $total = (int)$total; $base = intdiv($total, $n); $rem = $total - $base * $n;
    $iid = Db::tx(function () use ($a, $u, $desc, $total, $n, $date, $scope, $cardId, $cat, $resp, $bank, $first, $dueDay, $base, $rem, $r) {
      $iid = Db::insert('installments', ['account_id' => $a, 'description' => $desc, 'total_amount' => $total, 'total_installments' => $n, 'first_due_date' => $first->format('Y-m-d'),
        'credit_card_id' => $cardId, 'responsible_user_id' => $resp, 'category_id' => $cat, 'created_by' => $u['id']]);
      for ($k = 1; $k <= $n; $k++) {
        $amt = $base + ($k <= $rem ? 1 : 0); $due = Invoice::addMonths($first, $k - 1, $dueDay)->format('Y-m-d');
        $tid = Db::insert('transactions', ['account_id' => $a, 'type' => 'expense', 'description' => $n > 1 ? "$desc ($k/$n)" : $desc, 'amount' => $amt, 'date' => $due, 'purchase_date' => $date,
          'category_id' => $cat, 'responsible_user_id' => $resp, 'scope' => $scope, 'bank_account_id' => $bank, 'credit_card_id' => $cardId, 'payment_method' => $cardId ? 'credit' : null,
          'status' => 'pending', 'installment_id' => $iid, 'installment_no' => $k, 'notes' => $r->str('notes', 2000) ?: null, 'created_by' => $u['id']]);
        foreach (T::splits($amt, ['mode' => 'equal'], $scope, $a) as $s) Db::insert('transaction_splits', ['account_id' => $a, 'transaction_id' => $tid, 'user_id' => $s['user_id'], 'amount' => $s['amount'], 'percent' => $s['percent']]);
      }
      Audit::log($a, $u['id'], 'create', 'purchase', $iid, null, ['description' => $desc, 'total' => $total, 'installments' => $n, 'card_id' => $cardId, 'first_due' => $first->format('Y-m-d')]);
      return $iid;
    });
    return ['installment_id' => $iid, 'first_due_date' => $first->format('Y-m-d'), 'over_limit' => $over];
  }

  /** Remove as parcelas ainda pendentes. Parcelas já pagas permanecem no histórico. */
  public static function destroy(Request $r, array $u): array {
    $id = (int)$r->params['id']; $a = $u['account_id'];
    $i = Db::one('SELECT * FROM installments WHERE id=? AND account_id=? AND deleted_at IS NULL', [$id, $a]);
    if (!$i) throw new HttpError('Compra não encontrada.', 404);
    if ($u['role'] !== 'admin' && (int)$i['created_by'] !== $u['id']) throw new HttpError('Você só pode excluir compras que registrou.', 403);
    $removed = Db::tx(function () use ($id, $a, $u, $i) {
      $n = Db::q("UPDATE transactions SET deleted_at=NOW(),updated_by=? WHERE account_id=? AND installment_id=? AND status='pending' AND deleted_at IS NULL", [$u['id'], $a, $id])->rowCount();
      if (!Db::val('SELECT id FROM transactions WHERE account_id=? AND installment_id=? AND deleted_at IS NULL LIMIT 1', [$a, $id])) Db::q('UPDATE installments SET deleted_at=NOW() WHERE id=?', [$id]);
      Audit::log($a, $u['id'], 'delete', 'purchase', $id, ['description' => $i['description'], 'total' => (int)$i['total_amount'], 'removed_installments' => $n]);
      return $n;
    });
    return ['removed' => $removed];
  }

  public static function index(Request $r, array $u): array {
    $a = $u['account_id'];
    $rows = Db::all("SELECT i.id,i.description,i.total_amount,i.total_installments,i.first_due_date,i.credit_card_id,i.created_by,c.name AS card_name,ru.name AS responsible_name,
        COUNT(t.id) AS n,SUM(t.status='paid') AS paid_count,COALESCE(SUM(CASE WHEN t.status='pending' THEN t.amount END),0) AS remaining_amount,
        MIN(CASE WHEN t.status='pending' THEN t.date END) AS next_date,
        (SELECT x.amount FROM transactions x WHERE x.installment_id=i.id AND x.status='pending' AND x.deleted_at IS NULL ORDER BY x.date LIMIT 1) AS next_amount,
        (SELECT x.amount FROM transactions x WHERE x.installment_id=i.id AND x.deleted_at IS NULL ORDER BY x.installment_no LIMIT 1) AS installment_amount
      FROM installments i JOIN transactions t ON t.installment_id=i.id AND t.deleted_at IS NULL
      LEFT JOIN credit_cards c ON c.id=i.credit_card_id LEFT JOIN users ru ON ru.id=i.responsible_user_id
      WHERE i.account_id=? AND i.deleted_at IS NULL AND i.total_installments>1 GROUP BY i.id ORDER BY (MIN(CASE WHEN t.status='pending' THEN t.date END) IS NULL),MIN(CASE WHEN t.status='pending' THEN t.date END)", [$a]);
    foreach ($rows as &$x) {
      foreach (['total_amount', 'n', 'paid_count', 'remaining_amount', 'next_amount', 'installment_amount', 'total_installments'] as $k) $x[$k] = $x[$k] === null ? null : (int)$x[$k];
      $x['remaining_count'] = $x['n'] - $x['paid_count']; $x['can_delete'] = $u['role'] === 'admin' || (int)$x['created_by'] === $u['id'];
    }
    $by = Db::all("SELECT DATE_FORMAT(t.date,'%Y-%m') AS month,SUM(t.amount) AS amount FROM transactions t WHERE t.account_id=? AND t.installment_id IS NOT NULL AND t.status='pending' AND t.deleted_at IS NULL GROUP BY month ORDER BY month", [$a]);
    foreach ($by as &$m) $m['amount'] = (int)$m['amount'];
    return ['installments' => $rows, 'future_commitment' => array_sum(array_column($by, 'amount')), 'by_month' => $by];
  }
}
