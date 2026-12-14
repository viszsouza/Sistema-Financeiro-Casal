<?php
namespace App\Modules\Budgets;
use App\Core\{Audit, Db, Guard, HttpError, Request};

class BudgetController {
  const LEVELS = ['reached' => 100, 'alert' => 80, 'info' => 50];
  private static function ym(?string $v): string { return preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', (string)$v) ? $v : date('Y-m'); }

  /** Consumo do orçamento do mês: 50% informativo, 80% alerta, 100% atingido. */
  public static function data(int $a, string $ym): array {
    $from = "$ym-01"; $to = date('Y-m-t', strtotime($from));
    $spent = []; foreach (Db::all("SELECT category_id,SUM(amount) AS s FROM transactions WHERE account_id=? AND deleted_at IS NULL AND type='expense' AND date BETWEEN ? AND ? GROUP BY category_id", [$a, $from, $to]) as $x) $spent[(int)$x['category_id']] = (int)$x['s'];
    $items = []; $limit = 0; $used = 0;
    foreach (Db::all('SELECT b.id,b.category_id,b.limit_amount,c.name,c.icon FROM budgets b JOIN categories c ON c.id=b.category_id AND c.deleted_at IS NULL WHERE b.account_id=? AND b.month=? ORDER BY c.name', [$a, $ym]) as $b) {
      $l = (int)$b['limit_amount']; $s = $spent[(int)$b['category_id']] ?? 0; $pct = $l > 0 ? round($s / $l * 100, 1) : 0; $lvl = 'ok'; foreach (self::LEVELS as $k => $t) if ($pct >= $t) { $lvl = $k; break; }
      $items[] = ['id' => (int)$b['id'], 'category_id' => (int)$b['category_id'], 'name' => $b['name'], 'icon' => $b['icon'], 'limit' => $l, 'spent' => $s, 'remaining' => $l - $s, 'pct' => $pct, 'level' => $lvl];
      $limit += $l; $used += $s; unset($spent[(int)$b['category_id']]);
    }
    $free = []; foreach (Db::all("SELECT id,name FROM categories WHERE account_id=? AND kind='expense' AND deleted_at IS NULL ORDER BY name", [$a]) as $c) { $s = $spent[(int)$c['id']] ?? 0; if (isset($spent[(int)$c['id']]) || true) $free[] = ['category_id' => (int)$c['id'], 'name' => $c['name'], 'spent' => $s]; }
    $budgeted = array_column($items, 'category_id'); $free = array_values(array_filter($free, fn($f) => !in_array($f['category_id'], $budgeted, true)));
    return ['month' => $ym, 'items' => $items, 'without_budget' => $free, 'totals' => ['limit' => $limit, 'spent' => $used, 'pct' => $limit > 0 ? round($used / $limit * 100, 1) : 0]];
  }
  public static function index(Request $r, array $u): array { return self::data($u['account_id'], self::ym($r->query['month'] ?? null)); }

  public static function save(Request $r, array $u): array {
    $a = $u['account_id']; $ym = self::ym($r->body['month'] ?? null); $cat = Guard::ref('categories', $r->body['category_id'] ?? null, $a, 'category_id', 'Categoria');
    if (!$cat || Db::val('SELECT kind FROM categories WHERE id=?', [$cat]) !== 'expense') Guard::fail('category_id', 'Escolha uma categoria de despesa.');
    $lim = Guard::cents($r->body['limit'] ?? null, 'limit', 'Limite'); $old = Db::val('SELECT limit_amount FROM budgets WHERE account_id=? AND category_id=? AND month=?', [$a, $cat, $ym]);
    Db::q('INSERT INTO budgets (account_id,category_id,month,limit_amount,created_by,updated_by) VALUES (?,?,?,?,?,?) ON DUPLICATE KEY UPDATE limit_amount=VALUES(limit_amount),updated_by=VALUES(updated_by)', [$a, $cat, $ym, $lim, $u['id'], $u['id']]);
    Audit::log($a, $u['id'], $old === null ? 'create' : 'update', 'budget', $cat, $old === null ? null : ['limit' => (int)$old], ['month' => $ym, 'limit' => $lim]); return self::data($a, $ym);
  }
  public static function destroy(Request $r, array $u): array {
    $b = Db::one('SELECT id,month,category_id FROM budgets WHERE id=? AND account_id=?', [(int)$r->params['id'], $u['account_id']]); if (!$b) throw new HttpError('Orçamento não encontrado.', 404);
    Db::q('DELETE FROM budgets WHERE id=? AND account_id=?', [$b['id'], $u['account_id']]); Audit::log($u['account_id'], $u['id'], 'delete', 'budget', (int)$b['category_id'], ['month' => $b['month']]); return self::data($u['account_id'], $b['month']);
  }
  /** Copia os limites de um mês para outro (sem sobrescrever o que já existe). */
  public static function copy(Request $r, array $u): array {
    $a = $u['account_id']; $from = self::ym($r->body['from'] ?? null); $to = self::ym($r->body['to'] ?? null); if ($from === $to) Guard::fail('to', 'Escolha meses diferentes.');
    $n = Db::q('INSERT IGNORE INTO budgets (account_id,category_id,month,limit_amount,created_by,updated_by) SELECT account_id,category_id,?,limit_amount,?,? FROM budgets WHERE account_id=? AND month=?', [$to, $u['id'], $u['id'], $a, $from])->rowCount();
    Audit::log($a, $u['id'], 'create', 'budget_copy', null, null, ['from' => $from, 'to' => $to, 'copied' => $n]); return self::data($a, $to) + ['copied' => $n];
  }
}
