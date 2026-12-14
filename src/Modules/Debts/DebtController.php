<?php
namespace App\Modules\Debts;
use App\Core\{Audit, Db, Guard, HttpError, Request};

class DebtController {
  /** Parcela estimada (tabela Price) para saldo B, taxa mensal i (em %) e n parcelas restantes. */
  public static function pmt(int $b, float $ratePct, int $n): int {
    if ($n <= 0) return $b; $i = $ratePct / 100; if ($i <= 0) return (int)ceil($b / $n);
    return (int)ceil($b * $i / (1 - pow(1 + $i, -$n)));
  }
  public static function summary(int $a): array {
    $paid = []; foreach (Db::all('SELECT debt_id,SUM(amount) AS s FROM debt_payments WHERE account_id=? GROUP BY debt_id', [$a]) as $p) $paid[(int)$p['debt_id']] = (int)$p['s'];
    $rows = Db::all('SELECT d.*,ru.name AS responsible_name FROM debts d LEFT JOIN users ru ON ru.id=d.responsible_user_id WHERE d.account_id=? AND d.deleted_at IS NULL ORDER BY d.current_amount=0,d.current_amount DESC', [$a]);
    $t = ['original' => 0, 'paid' => 0, 'remaining' => 0, 'interest' => 0, 'monthly' => 0];
    foreach ($rows as &$d) {
      foreach (['original_amount', 'current_amount'] as $k) $d[$k] = (int)$d[$k]; $d['interest_rate'] = $d['interest_rate'] !== null ? (float)$d['interest_rate'] : null;
      $d['paid_total'] = $paid[(int)$d['id']] ?? 0; $d['progress'] = $d['original_amount'] > 0 ? max(0, min(100, round(($d['original_amount'] - $d['current_amount']) / $d['original_amount'] * 100, 1))) : 0;
      $n = $d['total_installments'] ? max(0, (int)$d['total_installments'] - (int)$d['paid_installments']) : null; $d['remaining_installments'] = $n;
      $d['estimated_payment'] = 0; $d['estimated_interest'] = 0;
      if ($d['current_amount'] > 0 && $n) { $d['estimated_payment'] = self::pmt($d['current_amount'], (float)($d['interest_rate'] ?? 0), $n); $d['estimated_interest'] = max(0, $d['estimated_payment'] * $n - $d['current_amount']); }
      elseif ($d['current_amount'] > 0 && $d['interest_rate']) $d['estimated_interest'] = (int)round($d['current_amount'] * $d['interest_rate'] / 100);   // sem parcelas: juros de 1 mês
      $d['interest_basis'] = $n ? 'total' : 'monthly';
      $t['original'] += $d['original_amount']; $t['paid'] += $d['paid_total']; $t['remaining'] += $d['current_amount']; $t['interest'] += $d['estimated_interest']; $t['monthly'] += $d['estimated_payment'];
    }
    return ['debts' => $rows, 'totals' => $t];
  }
  public static function index(Request $r, array $u): array { return self::summary($u['account_id']); }

  private static function clean(Request $r, array $u): array {
    $b = $r->body; $cred = $r->str('creditor', 120); if ($cred === '') Guard::fail('creditor', 'Informe o credor.');
    $orig = Guard::cents($b['original_amount'] ?? null, 'original_amount', 'Valor original'); $cur = isset($b['current_amount']) && $b['current_amount'] !== '' ? Guard::cents($b['current_amount'], 'current_amount', 'Valor atual', true) : $orig;
    $rate = $b['interest_rate'] ?? null; if ($rate === '' || $rate === null) $rate = null; elseif (!is_numeric($rate) || $rate < 0 || $rate > 100) Guard::fail('interest_rate', 'Taxa entre 0 e 100% ao mês.');
    $tot = ($b['total_installments'] ?? '') === '' ? null : (int)$b['total_installments']; $paid = (int)($b['paid_installments'] ?? 0);
    if ($tot !== null && ($tot < 1 || $tot > 600)) Guard::fail('total_installments', 'Parcelas entre 1 e 600.'); if ($paid < 0 || ($tot !== null && $paid > $tot)) Guard::fail('paid_installments', 'Parcelas pagas inválidas.');
    $due = ($b['due_day'] ?? '') === '' ? null : (int)$b['due_day']; if ($due !== null && ($due < 1 || $due > 31)) Guard::fail('due_day', 'Dia entre 1 e 31.');
    return ['creditor' => $cred, 'original_amount' => $orig, 'current_amount' => $cur, 'interest_rate' => $rate, 'total_installments' => $tot, 'paid_installments' => $paid, 'due_day' => $due,
      'responsible_user_id' => !empty($b['responsible_user_id']) ? Guard::member($b['responsible_user_id'], $u['account_id'], 'responsible_user_id') : $u['id']];
  }
  private static function find(int $id, array $u): array {
    $d = Db::one('SELECT * FROM debts WHERE id=? AND account_id=? AND deleted_at IS NULL', [$id, $u['account_id']]); if (!$d) throw new HttpError('Dívida não encontrada.', 404);
    if (!Guard::canModify(['created_by' => $d['created_by'], 'scope' => 'shared'], $u)) throw new HttpError('Você só pode alterar dívidas que criou.', 403); return $d;
  }
  public static function store(Request $r, array $u): array {
    $d = self::clean($r, $u); $id = Db::insert('debts', $d + ['account_id' => $u['account_id'], 'created_by' => $u['id']]); Audit::log($u['account_id'], $u['id'], 'create', 'debt', $id, null, $d); return self::index($r, $u);
  }
  public static function update(Request $r, array $u): array {
    $id = (int)$r->params['id']; $old = self::find($id, $u); $d = self::clean($r, $u); $set = implode(',', array_map(fn($k) => "`$k`=?", array_keys($d)));
    Db::q("UPDATE debts SET $set,updated_by=? WHERE id=? AND account_id=?", [...array_values($d), $u['id'], $id, $u['account_id']]); Audit::log($u['account_id'], $u['id'], 'update', 'debt', $id, array_intersect_key($old, $d), $d); return self::index($r, $u);
  }
  public static function destroy(Request $r, array $u): array {
    $id = (int)$r->params['id']; $old = self::find($id, $u); Db::q('UPDATE debts SET deleted_at=NOW(),updated_by=? WHERE id=? AND account_id=?', [$u['id'], $id, $u['account_id']]);
    Audit::log($u['account_id'], $u['id'], 'delete', 'debt', $id, ['creditor' => $old['creditor'], 'current_amount' => (int)$old['current_amount']]); return self::index($r, $u);
  }
  /** Pagamento: abate do saldo devedor e vira uma despesa (grupo Dívidas) que debita a conta informada. */
  public static function pay(Request $r, array $u): array {
    $id = (int)$r->params['id']; $d = self::find($id, $u); $a = $u['account_id']; $amt = Guard::cents($r->body['amount'] ?? null, 'amount', 'Valor');
    $date = $r->str('date', 10) ?: date('Y-m-d'); if (!Guard::date($date) || $date > date('Y-m-d')) Guard::fail('date', 'Informe uma data válida (até hoje).');
    $bank = Guard::ref('bank_accounts', $r->body['bank_account_id'] ?? null, $a, 'bank_account_id', 'Conta'); $cat = Db::val("SELECT id FROM categories WHERE account_id=? AND kind='expense' AND budget_group='debt' AND deleted_at IS NULL LIMIT 1", [$a]) ?: null;
    Db::tx(function () use ($d, $id, $a, $u, $amt, $date, $bank, $cat) {
      $tid = Db::insert('transactions', ['account_id' => $a, 'type' => 'expense', 'description' => 'Pagamento: ' . $d['creditor'], 'amount' => $amt, 'date' => $date, 'category_id' => $cat, 'responsible_user_id' => $d['responsible_user_id'] ?: $u['id'], 'scope' => 'individual', 'bank_account_id' => $bank, 'status' => 'paid', 'created_by' => $u['id']]);
      Db::insert('debt_payments', ['account_id' => $a, 'debt_id' => $id, 'amount' => $amt, 'paid_at' => $date, 'transaction_id' => $tid, 'created_by' => $u['id']]);
      $inc = $d['total_installments'] && (int)$d['paid_installments'] < (int)$d['total_installments'] ? 1 : 0;
      Db::q('UPDATE debts SET current_amount=GREATEST(0,current_amount-?),paid_installments=paid_installments+?,updated_by=? WHERE id=?', [$amt, $inc, $u['id'], $id]);
      Audit::log($a, $u['id'], 'create', 'debt_payment', $id, ['current_amount' => (int)$d['current_amount']], ['amount' => $amt, 'date' => $date]);
    });
    return self::index($r, $u);
  }
  public static function undo(Request $r, array $u): array {
    $id = (int)$r->params['id']; $d = self::find($id, $u); $a = $u['account_id'];
    $p = Db::one('SELECT * FROM debt_payments WHERE account_id=? AND debt_id=? ORDER BY id DESC LIMIT 1', [$a, $id]); if (!$p) throw new HttpError('Não há pagamentos para desfazer.', 404);
    Db::tx(function () use ($p, $d, $id, $a, $u) {
      $dec = $d['total_installments'] && (int)$d['paid_installments'] > 0 ? 1 : 0;
      Db::q('UPDATE debts SET current_amount=current_amount+?,paid_installments=paid_installments-?,updated_by=? WHERE id=?', [$p['amount'], $dec, $u['id'], $id]);
      if ($p['transaction_id']) Db::q('UPDATE transactions SET deleted_at=NOW(),updated_by=? WHERE id=? AND account_id=?', [$u['id'], $p['transaction_id'], $a]);
      Db::q('DELETE FROM debt_payments WHERE id=?', [$p['id']]); Audit::log($a, $u['id'], 'delete', 'debt_payment', $id, ['amount' => (int)$p['amount'], 'date' => $p['paid_at']]);
    });
    return self::index($r, $u);
  }
}
