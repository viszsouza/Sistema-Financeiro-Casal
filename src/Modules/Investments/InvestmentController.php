<?php
namespace App\Modules\Investments;
use App\Core\{Audit, Db, Guard, HttpError, Request};
use App\Modules\Transactions\TransactionController as T;

class InvestmentController {
  const TYPES = ['fixed_income', 'cdb', 'treasury', 'stocks', 'etf', 'fund', 'crypto', 'savings', 'other'];
  const CAT = ['fixed_income' => 'Renda fixa', 'cdb' => 'Renda fixa', 'treasury' => 'Renda fixa', 'savings' => 'Renda fixa', 'stocks' => 'Renda variável', 'etf' => 'Renda variável', 'fund' => 'Renda variável', 'crypto' => 'Criptomoedas'];

  public static function summary(int $a): array {
    $rows = Db::all('SELECT i.id,i.name,i.type,i.institution,i.invested_amount,i.current_value,i.invested_at,i.owner_user_id,i.scope,i.created_by,ru.name AS owner_name FROM investments i LEFT JOIN users ru ON ru.id=i.owner_user_id WHERE i.account_id=? AND i.deleted_at IS NULL ORDER BY i.current_value DESC', [$a]);
    $inv = 0; $cur = 0; $by = [];
    foreach ($rows as &$x) {
      $x['invested_amount'] = (int)$x['invested_amount']; $x['current_value'] = (int)$x['current_value']; $x['return_amount'] = $x['current_value'] - $x['invested_amount'];
      $x['return_pct'] = $x['invested_amount'] > 0 ? round($x['return_amount'] / $x['invested_amount'] * 100, 2) : null;
      $inv += $x['invested_amount']; $cur += $x['current_value']; $by[$x['type']] = ($by[$x['type']] ?? 0) + $x['current_value'];
    }
    $types = []; foreach ($by as $t => $v) $types[] = ['type' => $t, 'value' => $v]; usort($types, fn($p, $q) => $q['value'] <=> $p['value']);
    return ['investments' => $rows, 'totals' => ['invested' => $inv, 'current' => $cur, 'return' => $cur - $inv, 'return_pct' => $inv > 0 ? round(($cur - $inv) / $inv * 100, 2) : null], 'by_type' => $types];
  }

  /** Patrimônio investido ao fim de cada mês, reconstruído a partir do histórico de movimentos. */
  public static function evolution(int $a, int $n = 12): array {
    $rows = Db::all('SELECT it.investment_id AS id,it.kind,it.amount,it.date FROM investment_transactions it JOIN investments i ON i.id=it.investment_id AND i.deleted_at IS NULL WHERE it.account_id=? ORDER BY it.date,it.id', [$a]);
    $val = []; $p = 0; $out = [];
    for ($i = $n - 1; $i >= 0; $i--) {
      $ym = date('Y-m', strtotime("first day of -$i months")); $end = date('Y-m-t', strtotime("$ym-01"));
      while ($p < count($rows) && $rows[$p]['date'] <= $end) { $r = $rows[$p++]; $k = $r['id']; $amt = (int)$r['amount'];
        $val[$k] = $r['kind'] === 'deposit' ? ($val[$k] ?? 0) + $amt : ($r['kind'] === 'withdrawal' ? ($val[$k] ?? 0) - $amt : $amt); }
      $out[] = ['month' => $ym, 'value' => array_sum($val)];
    }
    return $out;
  }

  public static function index(Request $r, array $u): array {
    $d = self::summary($u['account_id']);
    foreach ($d['investments'] as &$x) $x['can_edit'] = Guard::canModify($x, $u);
    return $d + ['evolution' => self::evolution($u['account_id'])];
  }

  private static function data(Request $r, array $u): array {
    $b = $r->body; $name = $r->str('name', 120); if ($name === '') Guard::fail('name', 'Informe o nome do investimento.');
    $type = (string)($b['type'] ?? ''); if (!in_array($type, self::TYPES, true)) Guard::fail('type', 'Escolha o tipo.');
    $scope = (string)($b['scope'] ?? 'individual'); if (!in_array($scope, ['individual', 'shared'], true)) Guard::fail('scope', 'Tipo inválido.');
    $at = $r->str('invested_at', 10) ?: null; if ($at !== null && !Guard::date($at)) Guard::fail('invested_at', 'Data inválida.');
    return ['name' => $name, 'type' => $type, 'institution' => $r->str('institution', 80) ?: null, 'invested_at' => $at, 'scope' => $scope,
      'owner_user_id' => !empty($b['owner_user_id']) ? Guard::member($b['owner_user_id'], $u['account_id'], 'owner_user_id') : $u['id']];
  }

  private static function find(int $id, array $u): array {
    $i = Db::one('SELECT * FROM investments WHERE id=? AND account_id=? AND deleted_at IS NULL', [$id, $u['account_id']]);
    if (!$i) throw new HttpError('Investimento não encontrado.', 404);
    if (!Guard::canModify($i, $u)) throw new HttpError('Você só pode alterar investimentos que criou.', 403);
    return $i;
  }
  private static function log(int $a, int $id, string $kind, int $amt, string $date, array $u): void { Db::insert('investment_transactions', ['account_id' => $a, 'investment_id' => $id, 'kind' => $kind, 'amount' => $amt, 'date' => $date, 'created_by' => $u['id']]); }

  public static function store(Request $r, array $u): array {
    $d = self::data($r, $u); $a = $u['account_id'];
    $inv = Guard::cents($r->body['invested_amount'] ?? 0, 'invested_amount', 'Valor investido', true);
    $cur = isset($r->body['current_value']) && $r->body['current_value'] !== '' ? Guard::cents($r->body['current_value'], 'current_value', 'Valor atual', true) : $inv;
    $id = Db::tx(function () use ($d, $a, $u, $inv, $cur) {
      $id = Db::insert('investments', $d + ['account_id' => $a, 'invested_amount' => $inv, 'current_value' => $cur, 'created_by' => $u['id']]); $dt = $d['invested_at'] ?: date('Y-m-d');
      if ($inv > 0) self::log($a, $id, 'deposit', $inv, $dt, $u); if ($cur !== $inv) self::log($a, $id, 'valuation', $cur, $dt, $u);
      Audit::log($a, $u['id'], 'create', 'investment', $id, null, $d + ['invested_amount' => $inv, 'current_value' => $cur]); return $id;
    });
    return self::index($r, $u);
  }
  public static function update(Request $r, array $u): array {
    $id = (int)$r->params['id']; $old = self::find($id, $u); $d = self::data($r, $u);
    Db::q('UPDATE investments SET name=?,type=?,institution=?,invested_at=?,scope=?,owner_user_id=?,updated_by=? WHERE id=? AND account_id=?', [$d['name'], $d['type'], $d['institution'], $d['invested_at'], $d['scope'], $d['owner_user_id'], $u['id'], $id, $u['account_id']]);
    Audit::log($u['account_id'], $u['id'], 'update', 'investment', $id, array_intersect_key($old, $d), $d); return self::index($r, $u);
  }
  public static function destroy(Request $r, array $u): array {
    $id = (int)$r->params['id']; $old = self::find($id, $u);
    Db::q('UPDATE investments SET deleted_at=NOW(),updated_by=? WHERE id=? AND account_id=?', [$u['id'], $id, $u['account_id']]);
    Audit::log($u['account_id'], $u['id'], 'delete', 'investment', $id, ['name' => $old['name'], 'current_value' => (int)$old['current_value']]); return self::index($r, $u);
  }

  private static function catId(int $a, string $type): ?int { $n = self::CAT[$type] ?? null; return $n ? (Db::val("SELECT id FROM categories WHERE account_id=? AND kind='investment' AND name=? AND deleted_at IS NULL LIMIT 1", [$a, $n]) ?: null) : null; }
  private static function dateOf(Request $r): string { $d = $r->str('date', 10) ?: date('Y-m-d'); if (!Guard::date($d)) Guard::fail('date', 'Data inválida.'); if ($d > date('Y-m-d')) Guard::fail('date', 'Registre apenas movimentos já realizados.'); return $d; }

  /** Aporte: soma ao investimento e vira um lançamento de investimento (entra no dashboard e, se informada, debita a conta). */
  public static function aporte(Request $r, array $u): array {
    $id = (int)$r->params['id']; $i = self::find($id, $u); $a = $u['account_id']; $amt = Guard::cents($r->body['amount'] ?? null, 'amount', 'Valor'); $date = self::dateOf($r);
    $bank = Guard::ref('bank_accounts', $r->body['bank_account_id'] ?? null, $a, 'bank_account_id', 'Conta');
    Db::tx(function () use ($i, $id, $a, $u, $amt, $date, $bank) {
      Db::q('UPDATE investments SET invested_amount=invested_amount+?,current_value=current_value+?,updated_by=? WHERE id=?', [$amt, $amt, $u['id'], $id]); self::log($a, $id, 'deposit', $amt, $date, $u);
      $tid = Db::insert('transactions', ['account_id' => $a, 'type' => 'investment', 'description' => 'Aporte ' . $i['name'], 'amount' => $amt, 'date' => $date, 'category_id' => self::catId($a, $i['type']), 'responsible_user_id' => $i['owner_user_id'] ?: $u['id'],
        'scope' => $i['scope'], 'bank_account_id' => $bank, 'status' => 'paid', 'investment_id' => $id, 'created_by' => $u['id']]);
      foreach (T::splits($amt, ['mode' => 'equal'], $i['scope'], $a) as $s) Db::insert('transaction_splits', ['account_id' => $a, 'transaction_id' => $tid, 'user_id' => $s['user_id'], 'amount' => $s['amount'], 'percent' => $s['percent']]);
      Audit::log($a, $u['id'], 'create', 'investment_deposit', $id, null, ['amount' => $amt, 'date' => $date]);
    });
    return self::index($r, $u);
  }

  /** Resgate: reduz o valor atual (e o custo proporcionalmente, preservando a rentabilidade) e, se informada, credita a conta. */
  public static function resgate(Request $r, array $u): array {
    $id = (int)$r->params['id']; $i = self::find($id, $u); $a = $u['account_id']; $amt = Guard::cents($r->body['amount'] ?? null, 'amount', 'Valor'); $date = self::dateOf($r);
    if ($amt > (int)$i['current_value']) Guard::fail('amount', 'O resgate é maior que o valor atual do investimento.');
    $bank = Guard::ref('bank_accounts', $r->body['bank_account_id'] ?? null, $a, 'bank_account_id', 'Conta');
    $cost = (int)$i['current_value'] > 0 ? (int)round((int)$i['invested_amount'] * $amt / (int)$i['current_value']) : 0;
    Db::tx(function () use ($i, $id, $a, $u, $amt, $date, $bank, $cost) {
      Db::q('UPDATE investments SET invested_amount=GREATEST(0,invested_amount-?),current_value=current_value-?,updated_by=? WHERE id=?', [$cost, $amt, $u['id'], $id]); self::log($a, $id, 'withdrawal', $amt, $date, $u);
      if ($bank) Db::insert('transactions', ['account_id' => $a, 'type' => 'transfer', 'description' => 'Resgate ' . $i['name'], 'amount' => $amt, 'date' => $date, 'to_bank_account_id' => $bank, 'responsible_user_id' => $u['id'], 'status' => 'paid', 'investment_id' => $id, 'created_by' => $u['id']]);
      Audit::log($a, $u['id'], 'create', 'investment_withdrawal', $id, null, ['amount' => $amt, 'date' => $date]);
    });
    return self::index($r, $u);
  }

  public static function valuation(Request $r, array $u): array {
    $id = (int)$r->params['id']; $i = self::find($id, $u); $val = Guard::cents($r->body['value'] ?? null, 'value', 'Valor atual', true); $date = self::dateOf($r);
    Db::tx(function () use ($i, $id, $u, $val, $date) { Db::q('UPDATE investments SET current_value=?,updated_by=? WHERE id=?', [$val, $u['id'], $id]); self::log($u['account_id'], $id, 'valuation', $val, $date, $u);
      Audit::log($u['account_id'], $u['id'], 'update', 'investment_value', $id, ['current_value' => (int)$i['current_value']], ['current_value' => $val]); });
    return self::index($r, $u);
  }
}
