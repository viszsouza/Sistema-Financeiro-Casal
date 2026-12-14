<?php
namespace App\Modules\Banking;
use App\Core\{Audit, Db, Guard, HttpError, Request, Validator};

class BankAccountController {
  const TYPES = ['checking', 'savings', 'wallet', 'cash', 'other'];

  /** Saldo = saldo inicial + receitas pagas − despesas/investimentos pagos (fora do cartão) ± transferências. */
  public static function index(Request $r, array $u): array { return self::summary($u['account_id']); }

  public static function summary(int $a): array {
    $rows = Db::all("SELECT b.id,b.name,b.bank,b.type,b.opening_balance,b.owner_user_id,b.is_shared,
      b.opening_balance
      + COALESCE((SELECT SUM(CASE WHEN t.type='income' THEN t.amount ELSE -t.amount END)
          FROM transactions t WHERE t.account_id=b.account_id AND t.bank_account_id=b.id AND t.deleted_at IS NULL AND t.status='paid' AND (t.credit_card_id IS NULL OR t.type='transfer')),0)
      + COALESCE((SELECT SUM(t.amount) FROM transactions t WHERE t.account_id=b.account_id AND t.to_bank_account_id=b.id AND t.type='transfer' AND t.deleted_at IS NULL AND t.status='paid'),0) AS balance
      FROM bank_accounts b WHERE b.account_id=? AND b.deleted_at IS NULL ORDER BY b.is_shared DESC,b.name", [$a]);
    foreach ($rows as &$x) { $x['balance'] = (int)$x['balance']; }
    return ['bank_accounts' => $rows, 'total_balance' => array_sum(array_column($rows, 'balance'))];
  }

  private static function data(Request $r, array $u): array {
    $name = $r->str('name', 80); $type = $r->str('type', 10) ?: 'checking';
    (new Validator)->required('name', $name)->check();
    if (!in_array($type, self::TYPES, true)) throw new HttpError('Tipo inválido.', 422, ['type' => 'Tipo inválido.']);
    $open = $r->body['opening_balance'] ?? 0;
    if (!is_numeric($open) || abs((float)$open) > 1e12) throw new HttpError('Saldo inicial inválido.', 422, ['opening_balance' => 'Saldo inicial inválido.']);
    $shared = !empty($r->body['is_shared']) ? 1 : 0;
    if ($shared && $u['role'] !== 'admin') throw new HttpError('Apenas o administrador cria contas compartilhadas.', 403);
    $owner = $shared ? null : ($u['role'] === 'admin' && !empty($r->body['owner_user_id']) ? Guard::member($r->body['owner_user_id'], $u['account_id'], 'owner_user_id') : $u['id']);
    return ['name' => $name, 'bank' => $r->str('bank', 80) ?: null, 'type' => $type, 'opening_balance' => (int)$open, 'owner_user_id' => $owner, 'is_shared' => $shared];
  }

  private static function find(int $id, array $u): array {
    $row = Db::one('SELECT * FROM bank_accounts WHERE id=? AND account_id=? AND deleted_at IS NULL', [$id, $u['account_id']]);
    if (!$row) throw new HttpError('Conta não encontrada.', 404);
    if ($u['role'] !== 'admin' && (int)$row['owner_user_id'] !== $u['id']) throw new HttpError('Você só pode alterar contas suas.', 403);
    return $row;
  }

  public static function store(Request $r, array $u): array {
    $d = self::data($r, $u);
    $id = Db::insert('bank_accounts', $d + ['account_id' => $u['account_id'], 'created_by' => $u['id']]);
    Audit::log($u['account_id'], $u['id'], 'create', 'bank_account', $id, null, $d);
    return self::index($r, $u);
  }

  public static function update(Request $r, array $u): array {
    $id = (int)$r->params['id']; $old = self::find($id, $u); $d = self::data($r, $u);
    Db::q('UPDATE bank_accounts SET name=?,bank=?,type=?,opening_balance=?,owner_user_id=?,is_shared=?,updated_by=? WHERE id=? AND account_id=?',
      [$d['name'], $d['bank'], $d['type'], $d['opening_balance'], $d['owner_user_id'], $d['is_shared'], $u['id'], $id, $u['account_id']]);
    Audit::log($u['account_id'], $u['id'], 'update', 'bank_account', $id, array_intersect_key($old, $d), $d);
    return self::index($r, $u);
  }

  public static function destroy(Request $r, array $u): array {
    $id = (int)$r->params['id']; self::find($id, $u);
    Db::q('UPDATE bank_accounts SET deleted_at=NOW(),updated_by=? WHERE id=? AND account_id=?', [$u['id'], $id, $u['account_id']]);
    Audit::log($u['account_id'], $u['id'], 'delete', 'bank_account', $id);
    return self::index($r, $u);
  }
}
