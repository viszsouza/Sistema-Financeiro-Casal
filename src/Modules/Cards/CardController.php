<?php
namespace App\Modules\Cards;
use App\Core\{Audit, Db, Guard, HttpError, Request, Validator};
use DateTimeImmutable as D;

class CardController {
  public static function index(Request $r, array $u): array {
    $a = $u['account_id'];
    $cards = Db::all('SELECT c.id,c.name,c.bank,c.brand,c.credit_limit,c.closing_day,c.due_day,c.owner_user_id,ru.name AS owner_name FROM credit_cards c LEFT JOIN users ru ON ru.id=c.owner_user_id WHERE c.account_id=? AND c.deleted_at IS NULL ORDER BY c.name', [$a]);
    $open = Db::all("SELECT credit_card_id,date,SUM(amount) AS amt FROM transactions WHERE account_id=? AND credit_card_id IS NOT NULL AND type='expense' AND status='pending' AND deleted_at IS NULL GROUP BY credit_card_id,date ORDER BY date", [$a]);
    $used = []; $next = [];
    foreach ($open as $o) { $k = (int)$o['credit_card_id']; $used[$k] = ($used[$k] ?? 0) + (int)$o['amt']; $next[$k] ??= ['due_date' => $o['date'], 'amount' => (int)$o['amt']]; }
    foreach ($cards as &$c) {
      $c['credit_limit'] = (int)$c['credit_limit']; $c['used'] = $used[$c['id']] ?? 0; $c['available'] = $c['credit_limit'] - $c['used'];
      $c['next_invoice'] = $next[$c['id']] ?? null; $c['can_edit'] = $u['role'] === 'admin' || (int)$c['owner_user_id'] === $u['id'];
    }
    return ['cards' => $cards];
  }

  private static function err(string $f, string $m): never { throw new HttpError($m, 422, [$f => $m]); }
  private static function data(Request $r, array $u): array {
    $b = $r->body; $name = $r->str('name', 80); (new Validator)->required('name', $name)->check();
    $lim = $b['credit_limit'] ?? 0; if (!is_numeric($lim) || $lim < 0 || $lim > 1e12) self::err('credit_limit', 'Limite inválido.');
    foreach (['closing_day' => 'fechamento', 'due_day' => 'vencimento'] as $k => $l) { $v = $b[$k] ?? null; if (!is_numeric($v) || $v < 1 || $v > 31) self::err($k, "Informe o dia de $l (1 a 31)."); }
    $owner = $u['role'] === 'admin' && !empty($b['owner_user_id']) ? Guard::member($b['owner_user_id'], $u['account_id'], 'owner_user_id') : $u['id'];
    return ['name' => $name, 'bank' => $r->str('bank', 80) ?: null, 'brand' => $r->str('brand', 30) ?: null, 'credit_limit' => (int)$lim, 'closing_day' => (int)$b['closing_day'], 'due_day' => (int)$b['due_day'], 'owner_user_id' => $owner];
  }
  private static function find(int $id, array $u, bool $edit = true): array {
    $c = Db::one('SELECT * FROM credit_cards WHERE id=? AND account_id=? AND deleted_at IS NULL', [$id, $u['account_id']]);
    if (!$c) throw new HttpError('Cartão não encontrado.', 404);
    if ($edit && $u['role'] !== 'admin' && (int)$c['owner_user_id'] !== $u['id']) throw new HttpError('Você só pode alterar cartões seus.', 403);
    return $c;
  }

  public static function store(Request $r, array $u): array {
    $d = self::data($r, $u); $id = Db::insert('credit_cards', $d + ['account_id' => $u['account_id'], 'created_by' => $u['id']]);
    Audit::log($u['account_id'], $u['id'], 'create', 'credit_card', $id, null, $d); return self::index($r, $u);
  }
  public static function update(Request $r, array $u): array {
    $id = (int)$r->params['id']; $old = self::find($id, $u); $d = self::data($r, $u);
    Db::q('UPDATE credit_cards SET name=?,bank=?,brand=?,credit_limit=?,closing_day=?,due_day=?,owner_user_id=?,updated_by=? WHERE id=? AND account_id=?',
      [$d['name'], $d['bank'], $d['brand'], $d['credit_limit'], $d['closing_day'], $d['due_day'], $d['owner_user_id'], $u['id'], $id, $u['account_id']]);
    Audit::log($u['account_id'], $u['id'], 'update', 'credit_card', $id, array_intersect_key($old, $d), $d);   // compras já feitas mantêm os vencimentos originais
    return self::index($r, $u);
  }
  public static function destroy(Request $r, array $u): array {
    $id = (int)$r->params['id']; self::find($id, $u);
    if (Db::val("SELECT id FROM transactions WHERE account_id=? AND credit_card_id=? AND type='expense' AND status='pending' AND deleted_at IS NULL LIMIT 1", [$u['account_id'], $id]))
      throw new HttpError('Este cartão tem compras em aberto. Pague a fatura ou exclua as compras antes.', 409);
    Db::q('UPDATE credit_cards SET deleted_at=NOW(),updated_by=? WHERE id=? AND account_id=?', [$u['id'], $id, $u['account_id']]);
    Audit::log($u['account_id'], $u['id'], 'delete', 'credit_card', $id); return self::index($r, $u);
  }

  /** Fatura que vence no mês informado (AAAA-MM). */
  public static function invoice(Request $r, array $u): array {
    $c = self::find((int)$r->params['id'], $u, false); $a = $u['account_id'];
    $ym = (string)($r->query['month'] ?? ''); if (!preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $ym)) $ym = date('Y-m');
    $from = "$ym-01"; $to = (new D($from))->modify('last day of this month')->format('Y-m-d');
    $items = Db::all("SELECT t.id,t.description,t.amount,t.date,t.purchase_date,t.status,t.installment_id,t.installment_no,i.total_installments,ru.name AS responsible_name,cat.name AS category_name
      FROM transactions t LEFT JOIN installments i ON i.id=t.installment_id LEFT JOIN users ru ON ru.id=t.responsible_user_id LEFT JOIN categories cat ON cat.id=t.category_id
      WHERE t.account_id=? AND t.credit_card_id=? AND t.type='expense' AND t.deleted_at IS NULL AND t.date BETWEEN ? AND ? ORDER BY t.purchase_date,t.id", [$a, $c['id'], $from, $to]);
    $total = array_sum(array_map(fn($x) => (int)$x['amount'], $items)); $pending = array_sum(array_map(fn($x) => $x['status'] === 'pending' ? (int)$x['amount'] : 0, $items));
    $due = Invoice::clamp((int)substr($ym, 0, 4), (int)substr($ym, 5, 2), (int)$c['due_day']);
    $close = Invoice::closingFor($due, (int)$c['closing_day'], (int)$c['due_day']);
    $payment = Db::one("SELECT p.id,p.date,p.amount,p.bank_account_id,b.name AS bank_account_name FROM transactions p LEFT JOIN bank_accounts b ON b.id=p.bank_account_id
      WHERE p.account_id=? AND p.credit_card_id=? AND p.type='transfer' AND p.deleted_at IS NULL AND p.id IN (SELECT invoice_payment_id FROM transactions WHERE account_id=? AND credit_card_id=? AND date=? AND invoice_payment_id IS NOT NULL) LIMIT 1",
      [$a, $c['id'], $a, $c['id'], $due->format('Y-m-d')]);
    $status = !$items ? 'empty' : ($pending === 0 ? 'paid' : ($due->format('Y-m-d') < date('Y-m-d') ? 'overdue' : 'pending'));
    foreach ($items as &$x) { $x['amount'] = (int)$x['amount']; }
    return ['card' => ['id' => (int)$c['id'], 'name' => $c['name']], 'month' => $ym, 'due_date' => $due->format('Y-m-d'), 'closing_date' => $close->format('Y-m-d'), 'closed' => date('Y-m-d') > $close->format('Y-m-d'),
      'items' => $items, 'total' => $total, 'pending' => $pending, 'status' => $status, 'payment' => $payment];
  }

  public static function payInvoice(Request $r, array $u): array {
    $c = self::find((int)$r->params['id'], $u, false); $a = $u['account_id'];
    $due = $r->str('due_date', 10); if (!Guard::date($due)) self::err('due_date', 'Vencimento inválido.');
    $paid = $r->str('paid_at', 10) ?: date('Y-m-d'); if (!Guard::date($paid)) self::err('paid_at', 'Data inválida.');
    $bank = Guard::ref('bank_accounts', $r->body['bank_account_id'] ?? null, $a, 'bank_account_id', 'Conta'); if (!$bank) self::err('bank_account_id', 'Escolha de qual conta sairá o pagamento.');
    $id = Db::tx(function () use ($c, $a, $u, $due, $paid, $bank) {
      $sum = (int)Db::val("SELECT COALESCE(SUM(amount),0) FROM transactions WHERE account_id=? AND credit_card_id=? AND type='expense' AND status='pending' AND date=? AND deleted_at IS NULL FOR UPDATE", [$a, $c['id'], $due]);
      if ($sum <= 0) throw new HttpError('Não há valores em aberto nesta fatura.', 409);
      $pid = Db::insert('transactions', ['account_id' => $a, 'type' => 'transfer', 'description' => 'Fatura ' . $c['name'] . ' ' . substr($due, 8, 2) . '/' . substr($due, 5, 2), 'amount' => $sum, 'date' => $paid,
        'bank_account_id' => $bank, 'credit_card_id' => $c['id'], 'status' => 'paid', 'scope' => 'individual', 'responsible_user_id' => $u['id'], 'created_by' => $u['id']]);
      Db::q("UPDATE transactions SET status='paid',invoice_payment_id=?,updated_by=? WHERE account_id=? AND credit_card_id=? AND type='expense' AND status='pending' AND date=? AND deleted_at IS NULL", [$pid, $u['id'], $a, $c['id'], $due]);
      Audit::log($a, $u['id'], 'create', 'invoice_payment', $pid, null, ['card' => $c['name'], 'due' => $due, 'amount' => $sum, 'bank_account_id' => $bank]);
      return $pid;
    });
    return ['ok' => true, 'payment_id' => $id];
  }

  public static function undoPayment(Request $r, array $u): array {
    $c = self::find((int)$r->params['id'], $u, false); $a = $u['account_id']; $pid = (int)($r->body['payment_id'] ?? 0);
    $p = Db::one("SELECT id,amount FROM transactions WHERE id=? AND account_id=? AND credit_card_id=? AND type='transfer' AND deleted_at IS NULL", [$pid, $a, $c['id']]);
    if (!$p) throw new HttpError('Pagamento não encontrado.', 404);
    Db::tx(function () use ($p, $a, $u, $c) {
      Db::q("UPDATE transactions SET status='pending',invoice_payment_id=NULL,updated_by=? WHERE account_id=? AND invoice_payment_id=?", [$u['id'], $a, $p['id']]);
      Db::q('UPDATE transactions SET deleted_at=NOW(),updated_by=? WHERE id=? AND account_id=?', [$u['id'], $p['id'], $a]);
      Audit::log($a, $u['id'], 'delete', 'invoice_payment', (int)$p['id'], ['card' => $c['name'], 'amount' => (int)$p['amount']]);
    });
    return ['ok' => true];
  }
}
