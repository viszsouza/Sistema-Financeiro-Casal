<?php
namespace App\Modules\Recurring;
use App\Core\{Audit, Db, Guard, HttpError, Request};

class RecurringController {
  public static function index(Request $r, array $u): array {
    $rows = Db::all('SELECT x.id,x.type,x.description,x.amount,x.frequency,x.day_of_month,x.start_date,x.end_date,x.category_id,x.bank_account_id,x.responsible_user_id,x.scope,x.is_active,x.created_by,
        c.name AS category_name,ru.name AS responsible_name,b.name AS bank_account_name
      FROM recurring_transactions x LEFT JOIN categories c ON c.id=x.category_id LEFT JOIN users ru ON ru.id=x.responsible_user_id LEFT JOIN bank_accounts b ON b.id=x.bank_account_id
      WHERE x.account_id=? AND x.deleted_at IS NULL ORDER BY x.is_active DESC,x.description', [$u['account_id']]);
    foreach ($rows as &$x) $x['can_edit'] = Guard::canModify($x, $u);
    return ['recurring' => $rows];
  }

  private static function err(string $f, string $m): never { throw new HttpError($m, 422, [$f => $m]); }

  private static function clean(Request $r, array $u): array {
    $b = $r->body; $aid = $u['account_id'];
    $type = (string)($b['type'] ?? ''); if (!in_array($type, ['income', 'expense', 'investment'], true)) self::err('type', 'Escolha receita, despesa ou investimento.');
    $desc = $r->str('description', 190); if ($desc === '') self::err('description', 'Informe uma descrição.');
    $amount = $b['amount'] ?? null; if (!is_numeric($amount) || (int)$amount != $amount || $amount <= 0 || $amount > 1e12) self::err('amount', 'Informe um valor maior que zero.');
    $freq = (string)($b['frequency'] ?? 'monthly'); if (!in_array($freq, ['weekly', 'monthly', 'yearly'], true)) self::err('frequency', 'Frequência inválida.');
    $start = $r->str('start_date', 10); if (!Guard::date($start)) self::err('start_date', 'Informe a data inicial.');
    $end = $r->str('end_date', 10) ?: null; if ($end !== null && (!Guard::date($end) || $end < $start)) self::err('end_date', 'A data final deve ser depois da inicial.');
    $dom = $freq === 'monthly' ? (int)($b['day_of_month'] ?? (int)substr($start, 8, 2)) : null; if ($dom !== null && ($dom < 1 || $dom > 31)) self::err('day_of_month', 'Dia entre 1 e 31.');
    $scope = (string)($b['scope'] ?? 'individual'); if (!in_array($scope, ['individual', 'shared'], true)) self::err('scope', 'Tipo inválido.');
    return ['type' => $type, 'description' => $desc, 'amount' => (int)$amount, 'frequency' => $freq, 'day_of_month' => $dom, 'start_date' => $start, 'end_date' => $end,
      'category_id' => Guard::ref('categories', $b['category_id'] ?? null, $aid, 'category_id', 'Categoria'), 'bank_account_id' => Guard::ref('bank_accounts', $b['bank_account_id'] ?? null, $aid, 'bank_account_id', 'Conta'),
      'responsible_user_id' => !empty($b['responsible_user_id']) ? Guard::member($b['responsible_user_id'], $aid) : $u['id'], 'scope' => $scope, 'is_active' => isset($b['is_active']) && !$b['is_active'] ? 0 : 1];
  }

  public static function store(Request $r, array $u): array {
    $d = self::clean($r, $u);
    $id = Db::insert('recurring_transactions', $d + ['account_id' => $u['account_id'], 'created_by' => $u['id']]);
    Audit::log($u['account_id'], $u['id'], 'create', 'recurring', $id, null, $d);
    RecurringService::generate($u['account_id']);
    return self::index($r, $u);
  }

  private static function load(int $id, array $u): array {
    $row = Db::one('SELECT * FROM recurring_transactions WHERE id=? AND account_id=? AND deleted_at IS NULL', [$id, $u['account_id']]);
    if (!$row) throw new HttpError('Recorrência não encontrada.', 404);
    if (!Guard::canModify($row, $u)) throw new HttpError('Você só pode alterar recorrências que criou.', 403);
    return $row;
  }

  /** Ocorrências futuras ainda pendentes são refeitas com os novos dados; o histórico (pago/passado) não muda. */
  private static function resetFuture(int $id, int $aid): void {
    Db::q("DELETE FROM transactions WHERE account_id=? AND recurring_id=? AND status='pending' AND date>CURDATE() AND deleted_at IS NULL", [$aid, $id]);
    Db::q('UPDATE recurring_transactions SET last_generated_until=CURDATE() WHERE id=? AND account_id=?', [$id, $aid]);
  }

  public static function update(Request $r, array $u): array {
    $id = (int)$r->params['id']; $old = self::load($id, $u); $d = self::clean($r, $u);
    Db::tx(function () use ($id, $d, $old, $u) {
      $set = implode(',', array_map(fn($k) => "`$k`=?", array_keys($d)));
      Db::q("UPDATE recurring_transactions SET $set,updated_by=? WHERE id=? AND account_id=?", [...array_values($d), $u['id'], $id, $u['account_id']]);
      self::resetFuture($id, $u['account_id']);
      Audit::log($u['account_id'], $u['id'], 'update', 'recurring', $id, array_intersect_key($old, $d), $d);
    });
    RecurringService::generate($u['account_id']);
    return self::index($r, $u);
  }

  public static function destroy(Request $r, array $u): array {
    $id = (int)$r->params['id']; $old = self::load($id, $u);
    Db::tx(function () use ($id, $old, $u) {
      self::resetFuture($id, $u['account_id']);
      Db::q('UPDATE recurring_transactions SET deleted_at=NOW(),is_active=0,updated_by=? WHERE id=? AND account_id=?', [$u['id'], $id, $u['account_id']]);
      Audit::log($u['account_id'], $u['id'], 'delete', 'recurring', $id, ['description' => $old['description'], 'amount' => (int)$old['amount']]);
    });
    return self::index($r, $u);
  }
}
