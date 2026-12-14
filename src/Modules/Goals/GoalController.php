<?php
namespace App\Modules\Goals;
use App\Core\{Audit, Db, Guard, HttpError, Request};
use DateTimeImmutable as D;

class GoalController {
  public static function data(int $a): array {
    $rows = Db::all('SELECT g.id,g.name,g.target_amount,g.current_amount,g.deadline,g.owner_user_id,g.scope,g.created_by,g.created_at,ru.name AS owner_name FROM goals g LEFT JOIN users ru ON ru.id=g.owner_user_id WHERE g.account_id=? AND g.deleted_at IS NULL ORDER BY (g.current_amount>=g.target_amount),g.deadline IS NULL,g.deadline', [$a]);
    $pace = []; foreach (Db::all("SELECT goal_id,SUM(amount) AS s FROM goal_contributions WHERE account_id=? AND date>=? GROUP BY goal_id", [$a, date('Y-m-d', strtotime('-90 days'))]) as $p) $pace[(int)$p['goal_id']] = (int)$p['s'];
    $today = new D('today');
    foreach ($rows as &$g) {
      $g['target_amount'] = (int)$g['target_amount']; $g['current_amount'] = (int)$g['current_amount']; $rem = max(0, $g['target_amount'] - $g['current_amount']);
      $g['remaining'] = $rem; $g['progress'] = $g['target_amount'] > 0 ? min(100, round($g['current_amount'] / $g['target_amount'] * 100, 1)) : 0; $g['achieved'] = $rem === 0;
      $g['months_left'] = null; $g['monthly_needed'] = $rem === 0 ? 0 : null; $g['overdue'] = false;
      if ($g['deadline'] && $rem > 0) {
        $dl = new D($g['deadline']); $g['overdue'] = $dl < $today; $days = $g['overdue'] ? 0 : (int)$today->diff($dl)->days; $g['months_left'] = max(1, (int)ceil($days / 30.4375));
        $g['monthly_needed'] = $g['overdue'] ? $rem : (int)ceil($rem / $g['months_left']);
      }
      $g['monthly_pace'] = (int)round(($pace[(int)$g['id']] ?? 0) / 3); $g['on_track'] = $g['monthly_needed'] === null || $g['monthly_needed'] === 0 ? null : $g['monthly_pace'] >= $g['monthly_needed'];
    }
    return ['goals' => $rows];
  }
  public static function index(Request $r, array $u): array { $d = self::data($u['account_id']); foreach ($d['goals'] as &$g) $g['can_edit'] = Guard::canModify($g, $u); return $d; }

  private static function clean(Request $r, array $u): array {
    $b = $r->body; $name = $r->str('name', 120); if ($name === '') Guard::fail('name', 'Informe o nome da meta.');
    $dl = $r->str('deadline', 10) ?: null; if ($dl !== null && !Guard::date($dl)) Guard::fail('deadline', 'Data inválida.');
    $scope = (string)($b['scope'] ?? 'shared'); if (!in_array($scope, ['individual', 'shared'], true)) Guard::fail('scope', 'Tipo inválido.');
    return ['name' => $name, 'target_amount' => Guard::cents($b['target_amount'] ?? null, 'target_amount', 'Valor da meta'), 'deadline' => $dl, 'scope' => $scope,
      'owner_user_id' => !empty($b['owner_user_id']) ? Guard::member($b['owner_user_id'], $u['account_id'], 'owner_user_id') : $u['id']];
  }
  private static function find(int $id, array $u): array {
    $g = Db::one('SELECT * FROM goals WHERE id=? AND account_id=? AND deleted_at IS NULL', [$id, $u['account_id']]);
    if (!$g) throw new HttpError('Meta não encontrada.', 404); if (!Guard::canModify($g, $u)) throw new HttpError('Você só pode alterar metas que criou.', 403); return $g;
  }
  public static function store(Request $r, array $u): array {
    $d = self::clean($r, $u); $cur = Guard::cents($r->body['current_amount'] ?? 0, 'current_amount', 'Valor já guardado', true);
    $id = Db::insert('goals', $d + ['account_id' => $u['account_id'], 'current_amount' => $cur, 'created_by' => $u['id']]);
    if ($cur > 0) Db::insert('goal_contributions', ['account_id' => $u['account_id'], 'goal_id' => $id, 'amount' => $cur, 'date' => date('Y-m-d'), 'created_by' => $u['id']]);
    Audit::log($u['account_id'], $u['id'], 'create', 'goal', $id, null, $d + ['current_amount' => $cur]); return self::index($r, $u);
  }
  public static function update(Request $r, array $u): array {
    $id = (int)$r->params['id']; $old = self::find($id, $u); $d = self::clean($r, $u);
    Db::q('UPDATE goals SET name=?,target_amount=?,deadline=?,scope=?,owner_user_id=?,updated_by=? WHERE id=? AND account_id=?', [$d['name'], $d['target_amount'], $d['deadline'], $d['scope'], $d['owner_user_id'], $u['id'], $id, $u['account_id']]);
    Audit::log($u['account_id'], $u['id'], 'update', 'goal', $id, array_intersect_key($old, $d), $d); return self::index($r, $u);
  }
  public static function destroy(Request $r, array $u): array {
    $id = (int)$r->params['id']; $old = self::find($id, $u);
    Db::q('UPDATE goals SET deleted_at=NOW(),updated_by=? WHERE id=? AND account_id=?', [$u['id'], $id, $u['account_id']]); Audit::log($u['account_id'], $u['id'], 'delete', 'goal', $id, ['name' => $old['name']]); return self::index($r, $u);
  }
  /** Guardar (valor positivo) ou retirar (negativo) dinheiro da meta. É uma reserva "virtual": não mexe nos saldos das contas. */
  public static function contribute(Request $r, array $u): array {
    $id = (int)$r->params['id']; $g = self::find($id, $u); $amt = $r->body['amount'] ?? null;
    if (!is_numeric($amt) || (int)$amt != $amt || (int)$amt === 0 || abs($amt) > 1e12) Guard::fail('amount', 'Informe um valor diferente de zero.');
    $amt = (int)$amt; if ((int)$g['current_amount'] + $amt < 0) Guard::fail('amount', 'A retirada é maior que o valor guardado.');
    $date = $r->str('date', 10) ?: date('Y-m-d'); if (!Guard::date($date)) Guard::fail('date', 'Data inválida.');
    Db::tx(function () use ($id, $u, $amt, $date, $g) { Db::q('UPDATE goals SET current_amount=current_amount+?,updated_by=? WHERE id=?', [$amt, $u['id'], $id]);
      Db::insert('goal_contributions', ['account_id' => $u['account_id'], 'goal_id' => $id, 'amount' => $amt, 'date' => $date, 'created_by' => $u['id']]);
      Audit::log($u['account_id'], $u['id'], 'update', 'goal_contribution', $id, ['current_amount' => (int)$g['current_amount']], ['current_amount' => (int)$g['current_amount'] + $amt]); });
    return self::index($r, $u);
  }
}
