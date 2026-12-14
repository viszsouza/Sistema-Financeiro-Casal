<?php
namespace App\Modules\Transactions;
use App\Core\{Audit, Db, Guard, HttpError, Request};

class TransactionController {
  const TYPES = ['income', 'expense', 'transfer', 'investment'];
  const METHODS = ['cash', 'debit', 'credit', 'pix', 'transfer', 'boleto', 'other'];
  const EFF = "CASE WHEN t.status='pending' AND t.date < CURDATE() THEN 'overdue' ELSE t.status END";

  /* ---------- Listagem com busca e filtros ---------- */
  public static function index(Request $r, array $u): array {
    $q = $r->query; $w = ['t.account_id=?', 't.deleted_at IS NULL']; $p = [$u['account_id']];
    foreach (['from' => 't.date>=?', 'to' => 't.date<=?'] as $k => $sql) if (!empty($q[$k]) && Guard::date((string)$q[$k])) { $w[] = $sql; $p[] = $q[$k]; }
    $eq = ['user' => 't.responsible_user_id', 'category' => 't.category_id', 'bank_account' => 't.bank_account_id', 'card' => 't.credit_card_id'];
    foreach ($eq as $k => $col) if (!empty($q[$k])) { $w[] = "$col=?"; $p[] = (int)$q[$k]; }
    if (!empty($q['type']) && in_array($q['type'], self::TYPES, true)) { $w[] = 't.type=?'; $p[] = $q['type']; }
    if (!empty($q['scope']) && in_array($q['scope'], ['individual', 'shared'], true)) { $w[] = 't.scope=?'; $p[] = $q['scope']; }
    if (!empty($q['status']) && in_array($q['status'], ['pending', 'paid', 'overdue'], true)) { $w[] = '(' . self::EFF . ')=?'; $p[] = $q['status']; }
    if (isset($q['min']) && $q['min'] !== '' && is_numeric($q['min'])) { $w[] = 't.amount>=?'; $p[] = (int)$q['min']; }
    if (isset($q['max']) && $q['max'] !== '' && is_numeric($q['max'])) { $w[] = 't.amount<=?'; $p[] = (int)$q['max']; }
    if (!empty($q['q'])) {
      $like = '%' . addcslashes(mb_substr(trim((string)$q['q']), 0, 60), '%_\\') . '%';
      $w[] = '(t.description LIKE ? OR t.notes LIKE ? OR CAST(t.tags AS CHAR) LIKE ?)'; array_push($p, $like, $like, $like);
    }
    $where = implode(' AND ', $w);
    $per = max(1, min(100, (int)($q['per_page'] ?? 30))); $page = max(1, (int)($q['page'] ?? 1)); $off = ($page - 1) * $per;

    $rows = Db::all("SELECT t.id,t.type,t.description,t.amount,t.date,t.category_id,t.subcategory_id,t.responsible_user_id,t.scope,t.bank_account_id,t.to_bank_account_id,
        t.credit_card_id,t.purchase_date,t.investment_id,t.payment_method,t.status,(" . self::EFF . ") AS status_effective,t.installment_id,t.installment_no,t.recurring_id,t.notes,t.tags,t.created_by,t.created_at,
        (SELECT COUNT(*) FROM attachments at WHERE at.transaction_id=t.id AND at.deleted_at IS NULL) AS attachment_count,cc.name AS card_name,c.name AS category_name,c.icon AS category_icon,s.name AS subcategory_name,ru.name AS responsible_name,b.name AS bank_account_name,bt.name AS to_bank_account_name
      FROM transactions t
      LEFT JOIN categories c ON c.id=t.category_id LEFT JOIN subcategories s ON s.id=t.subcategory_id
      LEFT JOIN users ru ON ru.id=t.responsible_user_id LEFT JOIN bank_accounts b ON b.id=t.bank_account_id LEFT JOIN bank_accounts bt ON bt.id=t.to_bank_account_id LEFT JOIN credit_cards cc ON cc.id=t.credit_card_id
      WHERE $where ORDER BY t.date DESC,t.id DESC LIMIT $per OFFSET $off", $p);
    $tot = Db::one("SELECT COUNT(*) AS n,COALESCE(SUM(CASE WHEN t.type='income' THEN t.amount END),0) AS income,
        COALESCE(SUM(CASE WHEN t.type='expense' THEN t.amount END),0) AS expense,COALESCE(SUM(CASE WHEN t.type='investment' THEN t.amount END),0) AS investment,
        COALESCE(SUM(CASE WHEN t.type='income' AND t.status='paid' THEN t.amount END),0) AS p_income,COALESCE(SUM(CASE WHEN t.type='expense' AND t.status='paid' THEN t.amount END),0) AS p_expense,
        COALESCE(SUM(CASE WHEN t.type='investment' AND t.status='paid' THEN t.amount END),0) AS p_investment
      FROM transactions t WHERE $where", $p);
    self::attachSplits($rows, $u['account_id']);
    foreach ($rows as &$x) { $x['tags'] = $x['tags'] ? json_decode($x['tags'], true) : []; $x['locked'] = $x['credit_card_id'] !== null || $x['installment_id'] !== null || $x['investment_id'] !== null; $x['can_edit'] = !$x['locked'] && Guard::canModify($x, $u); }
    return ['transactions' => $rows, 'page' => $page, 'per_page' => $per, 'total' => (int)$tot['n'],
      'totals' => ['income' => (int)$tot['income'], 'expense' => (int)$tot['expense'], 'investment' => (int)$tot['investment'],
      'paid' => ['income' => (int)$tot['p_income'], 'expense' => (int)$tot['p_expense'], 'investment' => (int)$tot['p_investment']]]];
  }

  private static function attachSplits(array &$rows, int $aid): void {
    if (!$rows) return;
    $ids = array_map(fn($x) => (int)$x['id'], $rows);
    $sp = Db::all('SELECT transaction_id,user_id,amount,percent FROM transaction_splits WHERE account_id=? AND transaction_id IN (' . implode(',', $ids) . ') ORDER BY id', [$aid]);
    $by = []; foreach ($sp as $s) $by[$s['transaction_id']][] = ['user_id' => (int)$s['user_id'], 'amount' => (int)$s['amount'], 'percent' => $s['percent'] !== null ? (float)$s['percent'] : null];
    foreach ($rows as &$x) $x['splits'] = $by[$x['id']] ?? [];
  }

  /* ---------- Validação e divisão ---------- */
  private static function err(string $f, string $m): never { throw new HttpError($m, 422, [$f => $m]); }

  private static function clean(Request $r, array $u): array {
    $b = $r->body; $aid = $u['account_id'];
    $type = (string)($b['type'] ?? ''); if (!in_array($type, self::TYPES, true)) self::err('type', 'Escolha o tipo do lançamento.');
    $desc = $r->str('description', 190); if ($desc === '' && $type === 'transfer') $desc = 'Transferência'; if ($desc === '') self::err('description', 'Informe uma descrição.');
    $amount = $b['amount'] ?? null; if (!is_numeric($amount) || (int)$amount != $amount || $amount <= 0 || $amount > 1e12) self::err('amount', 'Informe um valor maior que zero.');
    $date = $r->str('date', 10); if (!Guard::date($date)) self::err('date', 'Informe uma data válida.');
    $scope = $type === 'transfer' ? 'individual' : ((string)($b['scope'] ?? 'individual'));
    if (!in_array($scope, ['individual', 'shared'], true)) self::err('scope', 'Tipo inválido.');
    $status = (string)($b['status'] ?? 'paid'); if (!in_array($status, ['pending', 'paid'], true)) self::err('status', 'Situação inválida.');
    $method = $r->str('payment_method', 10) ?: null; if ($method !== null && !in_array($method, self::METHODS, true)) self::err('payment_method', 'Forma de pagamento inválida.');
    $cat = $type === 'transfer' ? null : Guard::ref('categories', $b['category_id'] ?? null, $aid, 'category_id', 'Categoria');
    $sub = $cat ? Guard::ref('subcategories', $b['subcategory_id'] ?? null, $aid, 'subcategory_id', 'Subcategoria') : null;
    if ($sub && (int)Db::val('SELECT category_id FROM subcategories WHERE id=?', [$sub]) !== $cat) self::err('subcategory_id', 'Subcategoria não pertence à categoria.');
    $bank = Guard::ref('bank_accounts', $b['bank_account_id'] ?? null, $aid, 'bank_account_id', 'Conta');
    $to = null;
    if ($type === 'transfer') {
      $to = Guard::ref('bank_accounts', $b['to_bank_account_id'] ?? null, $aid, 'to_bank_account_id', 'Conta de destino');
      if (!$bank) self::err('bank_account_id', 'Escolha a conta de origem.'); if (!$to) self::err('to_bank_account_id', 'Escolha a conta de destino.');
      if ($bank === $to) self::err('to_bank_account_id', 'Origem e destino devem ser diferentes.');
    }
    $resp = !empty($b['responsible_user_id']) ? Guard::member($b['responsible_user_id'], $aid) : $u['id'];
    $tags = array_values(array_unique(array_filter(array_map(fn($t) => mb_substr(trim((string)$t), 0, 30), is_array($b['tags'] ?? null) ? array_slice($b['tags'], 0, 10) : []))));
    $row = ['type' => $type, 'description' => $desc, 'amount' => (int)$amount, 'date' => $date, 'category_id' => $cat, 'subcategory_id' => $sub, 'responsible_user_id' => $resp,
      'scope' => $scope, 'bank_account_id' => $bank, 'to_bank_account_id' => $to, 'payment_method' => $method, 'status' => $status,
      'notes' => $r->str('notes', 2000) ?: null, 'tags' => $tags ? json_encode($tags, JSON_UNESCAPED_UNICODE) : null];
    return [$row, self::splits((int)$amount, $b['split'] ?? [], $scope, $aid)];
  }

  /** Divide o valor (em centavos) entre as pessoas; a soma sempre fecha exatamente com o total. */
  public static function splits(int $total, $s, string $scope, int $aid): array {
    if ($scope !== 'shared') return [];
    $s = is_array($s) ? $s : []; $mode = $s['mode'] ?? 'equal'; $items = is_array($s['items'] ?? null) ? $s['items'] : [];
    $all = array_map('intval', array_column(Db::all('SELECT user_id FROM account_members WHERE account_id=? ORDER BY id', [$aid]), 'user_id'));
    $ids = $items ? array_map(fn($i) => (int)($i['user_id'] ?? 0), $items) : $all;
    if (!$ids || count($ids) !== count(array_unique($ids)) || array_diff($ids, $all)) self::err('split', 'Escolha pessoas válidas para dividir o gasto.');
    $out = [];
    if ($mode === 'equal') {
      $n = count($ids); $base = intdiv($total, $n); $rem = $total - $base * $n;
      foreach ($ids as $i => $id) $out[] = [$id, $base + ($i < $rem ? 1 : 0)];
    } elseif ($mode === 'percent') {
      $vals = array_map(fn($i) => (float)($i['value'] ?? 0), $items);
      if (abs(array_sum($vals) - 100) > 0.01) self::err('split', 'Os percentuais devem somar 100%.');
      $acc = 0; foreach ($ids as $i => $id) { $a = $i === count($ids) - 1 ? $total - $acc : (int)round($total * $vals[$i] / 100); $acc += $a; $out[] = [$id, $a]; }
    } elseif ($mode === 'amount') {
      $vals = array_map(fn($i) => (int)($i['value'] ?? 0), $items);
      if (array_sum($vals) !== $total) self::err('split', 'A soma das partes deve ser igual ao valor total.');
      foreach ($ids as $i => $id) $out[] = [$id, $vals[$i]];
    } else self::err('split', 'Modo de divisão inválido.');
    foreach ($out as [$id, $a]) if ($a < 0) self::err('split', 'Nenhuma parte pode ser negativa.');
    return array_map(fn($o) => ['user_id' => $o[0], 'amount' => $o[1], 'percent' => round($o[1] / $total * 100, 2)], $out);
  }

  private static function saveSplits(int $aid, int $txId, array $splits): void {
    Db::q('DELETE FROM transaction_splits WHERE transaction_id=? AND account_id=?', [$txId, $aid]);
    foreach ($splits as $s) Db::insert('transaction_splits', ['account_id' => $aid, 'transaction_id' => $txId, 'user_id' => $s['user_id'], 'amount' => $s['amount'], 'percent' => $s['percent']]);
  }

  /* ---------- CRUD ---------- */
  public static function store(Request $r, array $u): array {
    [$row, $splits] = self::clean($r, $u);
    $id = Db::tx(function () use ($row, $splits, $u) {
      $id = Db::insert('transactions', $row + ['account_id' => $u['account_id'], 'created_by' => $u['id']]);
      self::saveSplits($u['account_id'], $id, $splits);
      Audit::log($u['account_id'], $u['id'], 'create', 'transaction', $id, null, $row + ['splits' => $splits]);
      return $id;
    });
    return self::one($id, $u);
  }

  private static function load(int $id, array $u, bool $status = false): array {
    $row = Db::one('SELECT * FROM transactions WHERE id=? AND account_id=? AND deleted_at IS NULL', [$id, $u['account_id']]);
    if (!$row) throw new HttpError('Lançamento não encontrado.', 404);
    // compras de cartão e parcelas pertencem às telas de Cartões/Parcelamentos (mantêm fatura e parcelas coerentes)
    if ($row['credit_card_id'] !== null) throw new HttpError('Lançamentos de cartão são geridos na tela Cartões (pague a fatura ou exclua a compra).', 409);
    if ($row['investment_id'] !== null) throw new HttpError('Aportes e resgates são geridos na tela Investimentos.', 409);
    if ($row['installment_id'] !== null && !$status) throw new HttpError('Parcelas são geridas na tela Parcelamentos.', 409);
    if (!Guard::canModify($row, $u)) throw new HttpError('Você só pode alterar lançamentos que criou.', 403);
    return $row;
  }

  private static function one(int $id, array $u): array {
    $rows = Db::all('SELECT t.*,(' . self::EFF . ') AS status_effective FROM transactions t WHERE t.id=? AND t.account_id=?', [$id, $u['account_id']]);
    self::attachSplits($rows, $u['account_id']);
    return ['transaction' => $rows[0]];
  }

  public static function update(Request $r, array $u): array {
    $id = (int)$r->params['id']; $old = self::load($id, $u);
    [$row, $splits] = self::clean($r, $u);
    $oldSplits = Db::all('SELECT user_id,amount,percent FROM transaction_splits WHERE transaction_id=? AND account_id=?', [$id, $u['account_id']]);
    Db::tx(function () use ($id, $row, $splits, $old, $oldSplits, $u) {
      $set = implode(',', array_map(fn($k) => "`$k`=?", array_keys($row)));
      Db::q("UPDATE transactions SET $set,updated_by=? WHERE id=? AND account_id=?", [...array_values($row), $u['id'], $id, $u['account_id']]);
      self::saveSplits($u['account_id'], $id, $splits);
      Audit::log($u['account_id'], $u['id'], 'update', 'transaction', $id, array_intersect_key($old, $row) + ['splits' => $oldSplits], $row + ['splits' => $splits]);
    });
    return self::one($id, $u);
  }

  public static function setStatus(Request $r, array $u): array {
    $id = (int)$r->params['id']; $old = self::load($id, $u, true); $st = (string)($r->body['status'] ?? '');
    if (!in_array($st, ['pending', 'paid'], true)) self::err('status', 'Situação inválida.');
    $bank = array_key_exists('bank_account_id', $r->body) ? Guard::ref('bank_accounts', $r->body['bank_account_id'], $u['account_id'], 'bank_account_id', 'Conta') : $old['bank_account_id'];   // ao pagar, indica de qual conta saiu
    Db::q('UPDATE transactions SET status=?,bank_account_id=?,updated_by=? WHERE id=? AND account_id=?', [$st, $bank, $u['id'], $id, $u['account_id']]);
    Audit::log($u['account_id'], $u['id'], 'update', 'transaction', $id, ['status' => $old['status'], 'bank_account_id' => $old['bank_account_id']], ['status' => $st, 'bank_account_id' => $bank]);
    return self::one($id, $u);
  }

  public static function destroy(Request $r, array $u): array {
    $id = (int)$r->params['id']; $old = self::load($id, $u);
    Db::q('UPDATE transactions SET deleted_at=NOW(),updated_by=? WHERE id=? AND account_id=?', [$u['id'], $id, $u['account_id']]);
    Audit::log($u['account_id'], $u['id'], 'delete', 'transaction', $id, ['description' => $old['description'], 'amount' => (int)$old['amount'], 'date' => $old['date'], 'type' => $old['type']]);
    return ['ok' => true];
  }
}
