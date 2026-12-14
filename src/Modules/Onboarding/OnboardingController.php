<?php
namespace App\Modules\Onboarding;
use App\Core\{Audit, Db, Guard, HttpError, Request, Settings};
use App\Modules\Accounts\AccountController;
use App\Modules\Recurring\RecurringService;

/** Primeiro acesso: 8 perguntas viram a configuração inicial (receita recorrente, limites sugeridos, metas, reserva, convite). */
class OnboardingController {
  /** Parcela da renda sugerida para cada categoria (ponto de partida; o casal ajusta no Orçamento). */
  const WEIGHTS = ['Moradia' => 0.30, 'Alimentação' => 0.15, 'Transporte' => 0.10, 'Saúde' => 0.05, 'Educação' => 0.05, 'Assinaturas' => 0.03, 'Lazer' => 0.08, 'Compras' => 0.05, 'Viagens' => 0.04, 'Outros' => 0.05];

  private static function ob(int $a): array { return (array)(Settings::get($a, 'onboarding', [])); }
  private static function save(int $a, array $patch): void { Settings::set($a, 'onboarding', array_merge(self::ob($a), $patch)); }

  public static function status(Request $r, array $u): array {
    $a = $u['account_id']; $ob = self::ob($a); $n = fn($sql) => (int)Db::val($sql, [$a]);
    $c = ['banks' => $n('SELECT COUNT(*) FROM bank_accounts WHERE account_id=? AND deleted_at IS NULL'), 'income' => $n("SELECT COUNT(*) FROM transactions WHERE account_id=? AND deleted_at IS NULL AND type='income'"),
      'cards' => $n('SELECT COUNT(*) FROM credit_cards WHERE account_id=? AND deleted_at IS NULL'), 'rec' => $n("SELECT COUNT(*) FROM recurring_transactions WHERE account_id=? AND deleted_at IS NULL AND type='expense'"),
      'inv' => $n('SELECT COUNT(*) FROM investments WHERE account_id=? AND deleted_at IS NULL'), 'goals' => $n('SELECT COUNT(*) FROM goals WHERE account_id=? AND deleted_at IS NULL'), 'debts' => $n('SELECT COUNT(*) FROM debts WHERE account_id=? AND deleted_at IS NULL'),
      'people' => $n('SELECT COUNT(*) FROM account_members WHERE account_id=?') + $n('SELECT COUNT(*) FROM invitations WHERE account_id=? AND accepted_at IS NULL AND expires_at>NOW()')];
    $steps = [['key' => 'accounts', 'title' => 'Cadastre suas contas bancárias', 'route' => 'contas', 'done' => $c['banks'] > 0], ['key' => 'income', 'title' => 'Registre ou programe suas receitas', 'route' => 'recorrentes', 'done' => $c['income'] > 0],
      ['key' => 'cards', 'title' => 'Cadastre seus cartões de crédito', 'route' => 'cartoes', 'done' => $c['cards'] > 0], ['key' => 'recurring', 'title' => 'Cadastre as despesas recorrentes (aluguel, assinaturas…)', 'route' => 'recorrentes', 'done' => $c['rec'] > 0]];
    if (!empty($ob['has_debts'])) $steps[] = ['key' => 'debts', 'title' => 'Cadastre suas dívidas', 'route' => 'dividas', 'done' => $c['debts'] > 0];
    $steps[] = ['key' => 'investments', 'title' => 'Cadastre seus investimentos', 'route' => 'investimentos', 'done' => $c['inv'] > 0]; $steps[] = ['key' => 'goals', 'title' => 'Crie suas metas', 'route' => 'metas', 'done' => $c['goals'] > 0];
    $steps[] = ['key' => 'partner', 'title' => 'Convide seu parceiro ou parceira', 'route' => 'pessoas', 'done' => $c['people'] > 1];
    $done = count(array_filter($steps, fn($s) => $s['done']));
    return ['needed' => $u['role'] === 'admin' && !$u['demo'] && empty($ob['done']), 'dismissed' => !empty($ob['dismissed']), 'steps' => $steps, 'done_count' => $done, 'completed' => $done === count($steps), 'partner_name' => $ob['partner_name'] ?? null,
      'categories' => array_values(array_map(fn($x) => $x['name'], Db::all("SELECT name FROM categories WHERE account_id=? AND kind='expense' AND deleted_at IS NULL ORDER BY name", [$a])))];
  }

  public static function skip(Request $r, array $u): array { self::save($u['account_id'], ['done' => true]); return self::status($r, $u); }
  public static function dismiss(Request $r, array $u): array { self::save($u['account_id'], ['dismissed' => true]); return self::status($r, $u); }

  public static function submit(Request $r, array $u): array {
    $a = $u['account_id']; $b = $r->body; $sum = ['budgets' => 0, 'goals' => 0, 'recurring' => false, 'reserve' => false, 'invite' => null];
    $name = $r->str('name', 120); if ($name === '') Guard::fail('name', 'Informe seu nome.');
    $partner = $r->str('partner_name', 80); $pemail = strtolower($r->str('partner_email', 190)); if ($pemail !== '' && !filter_var($pemail, FILTER_VALIDATE_EMAIL)) Guard::fail('partner_email', 'E-mail inválido.');
    $income = ($b['income'] ?? '') === '' || $b['income'] === null ? 0 : Guard::cents($b['income'], 'income', 'Renda', true); $day = ($b['income_day'] ?? '') === '' ? null : (int)$b['income_day']; if ($day !== null && ($day < 1 || $day > 31)) Guard::fail('income_day', 'Dia entre 1 e 31.');
    $exp = array_slice(array_values(array_unique(array_filter(array_map('strval', (array)($b['expenses'] ?? []))))), 0, 12); $goals = array_slice((array)($b['goals'] ?? []), 0, 8);
    $hasDebts = !empty($b['has_debts']); $hasInv = !empty($b['has_investments']); $hasRes = !empty($b['has_reserve']); $reserve = $hasRes ? Guard::cents($b['reserve_amount'] ?? 0, 'reserve_amount', 'Valor da reserva', true) : 0;
    Db::tx(function () use ($a, $u, $name, $partner, $income, $day, $exp, $goals, $hasDebts, $hasInv, $hasRes, $reserve, &$sum) {
      Db::q('UPDATE users SET name=? WHERE id=?', [$name, $u['id']]);
      if ($income > 0 && $day) {   // salário como receita recorrente (spec 9)
        $cat = Db::val("SELECT id FROM categories WHERE account_id=? AND kind='income' AND name='Salário' AND deleted_at IS NULL LIMIT 1", [$a]) ?: null;
        $id = Db::insert('recurring_transactions', ['account_id' => $a, 'type' => 'income', 'description' => 'Salário ' . explode(' ', $name)[0], 'amount' => $income, 'frequency' => 'monthly', 'day_of_month' => $day, 'start_date' => date('Y-m-d'), 'category_id' => $cat, 'responsible_user_id' => $u['id'], 'scope' => 'individual', 'created_by' => $u['id']]);
        Audit::log($a, $u['id'], 'create', 'recurring', $id, null, ['description' => 'Salário ' . explode(' ', $name)[0], 'amount' => $income]); $sum['recurring'] = true;
      }
      if ($income > 0) foreach ($exp as $cn) {   // limites sugeridos como % da renda
        $w = self::WEIGHTS[$cn] ?? null; $cid = Db::val("SELECT id FROM categories WHERE account_id=? AND kind='expense' AND name=? AND deleted_at IS NULL LIMIT 1", [$a, $cn]); if (!$w || !$cid) continue;
        $lim = (int)(round($income * $w / 1000) * 1000); if ($lim < 1000) continue;
        Db::q('INSERT IGNORE INTO budgets (account_id,category_id,month,limit_amount,created_by,updated_by) VALUES (?,?,?,?,?,?)', [$a, $cid, date('Y-m'), $lim, $u['id'], $u['id']]); $sum['budgets']++;
      }
      $ideas = [];
      foreach ($goals as $g) {
        $gn = mb_substr(trim((string)($g['name'] ?? '')), 0, 120); if ($gn === '') continue; $amt = ($g['amount'] ?? '') === '' ? 0 : Guard::cents($g['amount'], 'goals', 'Valor da meta "' . $gn . '"', true); $dl = !empty($g['deadline']) && Guard::date((string)$g['deadline']) ? $g['deadline'] : null;
        if ($amt > 0) { $id = Db::insert('goals', ['account_id' => $a, 'name' => $gn, 'target_amount' => $amt, 'current_amount' => 0, 'deadline' => $dl, 'owner_user_id' => $u['id'], 'scope' => 'shared', 'created_by' => $u['id']]); Audit::log($a, $u['id'], 'create', 'goal', $id, null, ['name' => $gn, 'target_amount' => $amt]); $sum['goals']++; } else $ideas[] = $gn;
      }
      $em = (array)Settings::get($a, 'emergency', []); Settings::set($a, 'emergency', ['reserve_amount' => $reserve, 'monthly_cost' => $em['monthly_cost'] ?? null, 'target_months' => (int)($em['target_months'] ?? 6)]); $sum['reserve'] = $hasRes;
      self::save($a, ['done' => true, 'partner_name' => $partner ?: null, 'income' => $income, 'expenses' => $exp, 'goal_ideas' => $ideas, 'has_debts' => $hasDebts, 'has_investments' => $hasInv, 'has_reserve' => $hasRes]);
      Audit::log($a, $u['id'], 'create', 'onboarding', null, null, ['budgets' => $sum['budgets'], 'goals' => $sum['goals'], 'recurring' => $sum['recurring']]);
    });
    if ($sum['recurring']) RecurringService::generate($a);
    if ($pemail !== '') { try { $req = new Request('GET', '/', []); $req->body = ['email' => $pemail]; AccountController::invite($req, $u); $sum['invite'] = 'sent'; } catch (HttpError $e) { $sum['invite'] = $e->getMessage(); } }
    return ['summary' => $sum, 'status' => self::status($r, ['demo' => $u['demo']] + $u)];
  }
}
