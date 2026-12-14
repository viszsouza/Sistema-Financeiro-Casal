<?php
namespace App\Modules\Dashboard;
use App\Core\{Db, Request};
use App\Modules\Banking\BankAccountController;
use App\Modules\Payables\PayablesController;
use App\Modules\Investments\InvestmentController;
use App\Modules\Goals\GoalController;
use App\Modules\Budgets\BudgetController;
use App\Modules\Debts\DebtController;
use App\Modules\Wealth\{NetWorthController, EmergencyController};
use DateTimeImmutable as D;

class DashboardController {
  const IN_TYPES = "('income','expense','investment')";

  private static function totals(int $a, string $from, string $to): array {
    $o = ['income' => 0, 'expense' => 0, 'investment' => 0, 'income_paid' => 0, 'expense_paid' => 0, 'investment_paid' => 0];
    foreach (Db::all("SELECT type,SUM(amount) AS s,SUM(CASE WHEN status='paid' THEN amount ELSE 0 END) AS p FROM transactions WHERE account_id=? AND deleted_at IS NULL AND date BETWEEN ? AND ? AND type IN " . self::IN_TYPES . ' GROUP BY type', [$a, $from, $to]) as $r) { $o[$r['type']] = (int)$r['s']; $o[$r['type'] . '_paid'] = (int)$r['p']; }
    return $o;
  }

  /** Por pessoa: lançamento individual vai inteiro para o responsável; compartilhado vai pelas divisões (splits). */
  public static function couple(int $a, string $from, string $to): array {
    $base = "t.account_id=? AND t.deleted_at IS NULL AND t.date BETWEEN ? AND ? AND t.type IN " . self::IN_TYPES;
    $rows = Db::all("SELECT x.uid,x.type,SUM(x.amt) AS s FROM (
        SELECT t.responsible_user_id AS uid,t.type,t.amount AS amt FROM transactions t WHERE $base AND (t.scope='individual' OR NOT EXISTS (SELECT 1 FROM transaction_splits s WHERE s.transaction_id=t.id))
        UNION ALL
        SELECT s.user_id,t.type,s.amount FROM transactions t JOIN transaction_splits s ON s.transaction_id=t.id WHERE $base AND t.scope='shared') x GROUP BY x.uid,x.type", [$a, $from, $to, $a, $from, $to]);
    $mem = Db::all('SELECT u.id,u.name,m.color FROM account_members m JOIN users u ON u.id=m.user_id WHERE m.account_id=? ORDER BY m.id', [$a]);
    $by = []; foreach ($mem as $m) $by[(int)$m['id']] = ['id' => (int)$m['id'], 'name' => $m['name'], 'color' => $m['color'], 'income' => 0, 'expense' => 0, 'investment' => 0];
    foreach ($rows as $r) if (isset($by[(int)$r['uid']])) $by[(int)$r['uid']][$r['type']] = (int)$r['s'];
    $te = array_sum(array_column($by, 'expense')); $ti = array_sum(array_column($by, 'income'));
    foreach ($by as &$p) { $p['saved'] = $p['income'] - $p['expense']; $p['expense_share'] = $te ? round($p['expense'] / $te * 100, 1) : null; $p['income_share'] = $ti ? round($p['income'] / $ti * 100, 1) : null; }
    $shared = (int)Db::val("SELECT COALESCE(SUM(amount),0) FROM transactions WHERE account_id=? AND deleted_at IS NULL AND type='expense' AND scope='shared' AND date BETWEEN ? AND ?", [$a, $from, $to]);
    return ['people' => array_values($by), 'shared_expense' => $shared];
  }

  private static function byCategory(int $a, string $from, string $to): array {
    return Db::all("SELECT COALESCE(c.id,0) AS id,COALESCE(c.name,'Sem categoria') AS name,SUM(t.amount) AS amount FROM transactions t LEFT JOIN categories c ON c.id=t.category_id
      WHERE t.account_id=? AND t.deleted_at IS NULL AND t.type='expense' AND t.date BETWEEN ? AND ? GROUP BY COALESCE(c.id,0),COALESCE(c.name,'Sem categoria') ORDER BY amount DESC", [$a, $from, $to]);
  }

  private static function months(string $from, string $to, string $period): array {
    $end = new D(substr($to, 0, 7) . '-01'); $n = $period === 'year' ? 12 : 6; $start = $period === 'year' ? new D(substr($from, 0, 4) . '-01-01') : $end->modify('-5 months');
    $out = []; for ($m = $start, $i = 0; $i < $n; $m = $m->modify('+1 month'), $i++) $out[] = $m->format('Y-m'); return $out;
  }

  public static function index(Request $r, array $u): array {
    $a = $u['account_id']; $q = $r->query;
    $rg = Periods::resolve((string)($q['period'] ?? 'month'), $q['from'] ?? null, $q['to'] ?? null);
    [$from, $to] = [$rg['from'], $rg['to']]; $today = date('Y-m-d');
    $cur = self::totals($a, $from, $to); $prev = self::totals($a, $rg['prev_from'], $rg['prev_to']);
    $bank = BankAccountController::summary($a); $pay = PayablesController::data($a);

    // parcelas e cartões
    $instRange = (int)Db::val("SELECT COALESCE(SUM(amount),0) FROM transactions WHERE account_id=? AND deleted_at IS NULL AND installment_id IS NOT NULL AND date BETWEEN ? AND ?", [$a, $from, $to]);
    $instFuture = (int)Db::val("SELECT COALESCE(SUM(amount),0) FROM transactions WHERE account_id=? AND deleted_at IS NULL AND installment_id IS NOT NULL AND status='pending'", [$a]);
    $cards = Db::one("SELECT COALESCE(SUM(c.credit_limit),0) AS lim,COUNT(*) AS n FROM credit_cards c WHERE c.account_id=? AND c.deleted_at IS NULL AND c.credit_limit>0", [$a]);
    $used = (int)Db::val("SELECT COALESCE(SUM(t.amount),0) FROM transactions t JOIN credit_cards c ON c.id=t.credit_card_id AND c.deleted_at IS NULL AND c.credit_limit>0 WHERE t.account_id=? AND t.type='expense' AND t.status='pending' AND t.deleted_at IS NULL", [$a]);
    $dueUntil = (int)Db::val("SELECT COALESCE(SUM(amount),0) FROM transactions WHERE account_id=? AND deleted_at IS NULL AND type='expense' AND status='pending' AND date<=?", [$a, $to]);
    $invested = (int)Db::val("SELECT COALESCE(SUM(amount),0) FROM transactions WHERE account_id=? AND deleted_at IS NULL AND type='investment' AND status='paid'", [$a]);

    $invSum = InvestmentController::summary($a); $hasInv = count($invSum['investments']) > 0; $evMap = [];
    if ($hasInv) { $invested = (int)$invSum['totals']['current']; foreach (InvestmentController::evolution($a, 24) as $e) $evMap[$e['month']] = $e['value']; }

    // série mensal e evolução do saldo
    $ms = self::months($from, $to, $rg['period']); $first = $ms[0] . '-01'; $last = (new D(end($ms) . '-01'))->modify('last day of this month')->format('Y-m-d');
    $series = array_fill_keys($ms, ['income' => 0, 'expense' => 0, 'investment' => 0]);
    foreach (Db::all("SELECT DATE_FORMAT(date,'%Y-%m') AS ym,type,SUM(amount) AS s FROM transactions WHERE account_id=? AND deleted_at IS NULL AND date BETWEEN ? AND ? AND type IN " . self::IN_TYPES . ' GROUP BY ym,type', [$a, $first, $last]) as $x) if (isset($series[$x['ym']])) $series[$x['ym']][$x['type']] = (int)$x['s'];
    $mov = "CASE WHEN t.type='income' THEN t.amount WHEN t.type IN ('expense','investment') THEN -t.amount WHEN t.type='transfer' AND t.to_bank_account_id IS NULL THEN -t.amount ELSE 0 END";
    $bankFilter = "t.account_id=? AND t.deleted_at IS NULL AND t.status='paid' AND (t.credit_card_id IS NULL OR t.type='transfer')";
    $opening = (int)Db::val('SELECT COALESCE(SUM(opening_balance),0) FROM bank_accounts WHERE account_id=? AND deleted_at IS NULL', [$a]);
    $before = (int)Db::val("SELECT COALESCE(SUM($mov),0) FROM transactions t JOIN bank_accounts b ON b.id=t.bank_account_id AND b.deleted_at IS NULL WHERE $bankFilter AND t.date<?", [$a, $first]);
    $mv = []; foreach (Db::all("SELECT DATE_FORMAT(t.date,'%Y-%m') AS ym,SUM($mov) AS s FROM transactions t JOIN bank_accounts b ON b.id=t.bank_account_id AND b.deleted_at IS NULL WHERE $bankFilter AND t.date BETWEEN ? AND ? GROUP BY ym", [$a, $first, $last]) as $x) $mv[$x['ym']] = (int)$x['s'];
    $inFlow = fn($extra, $p) => Db::all("SELECT DATE_FORMAT(t.date,'%Y-%m') AS ym,SUM(t.amount) AS s FROM transactions t JOIN bank_accounts b ON b.id=t.to_bank_account_id AND b.deleted_at IS NULL WHERE t.account_id=? AND t.deleted_at IS NULL AND t.status='paid' AND t.type='transfer' AND t.bank_account_id IS NULL $extra GROUP BY ym", $p);
    $beforeIn = (int)Db::val("SELECT COALESCE(SUM(t.amount),0) FROM transactions t JOIN bank_accounts b ON b.id=t.to_bank_account_id AND b.deleted_at IS NULL WHERE t.account_id=? AND t.deleted_at IS NULL AND t.status='paid' AND t.type='transfer' AND t.bank_account_id IS NULL AND t.date<?", [$a, $first]);
    foreach ($inFlow('AND t.date BETWEEN ? AND ?', [$a, $first, $last]) as $x) $mv[$x['ym']] = ($mv[$x['ym']] ?? 0) + (int)$x['s'];
    $before += $beforeIn;
    $invBefore = (int)Db::val("SELECT COALESCE(SUM(amount),0) FROM transactions WHERE account_id=? AND deleted_at IS NULL AND type='investment' AND status='paid' AND date<?", [$a, $first]);
    $invMv = []; foreach (Db::all("SELECT DATE_FORMAT(date,'%Y-%m') AS ym,SUM(amount) AS s FROM transactions WHERE account_id=? AND deleted_at IS NULL AND type='investment' AND status='paid' AND date BETWEEN ? AND ? GROUP BY ym", [$a, $first, $last]) as $x) $invMv[$x['ym']] = (int)$x['s'];
    $bal = $opening + $before; $inv = $invBefore; $monthly = [];
    $lastEv = $evMap ? end($evMap) : 0; $curYm = date('Y-m');
    foreach ($series as $ym => $v) { $bal += $mv[$ym] ?? 0; $inv += $invMv[$ym] ?? 0; $it = $hasInv ? ($evMap[$ym] ?? ($ym > $curYm ? $lastEv : 0)) : $inv; $monthly[] = ['month' => $ym] + $v + ['balance' => $bal, 'invested_total' => $it]; }

    // categorias (com comparação) e distribuição da renda
    $cats = self::byCategory($a, $from, $to); $pc = []; foreach (self::byCategory($a, $rg['prev_from'], $rg['prev_to']) as $c) $pc[(int)$c['id']] = (int)$c['amount'];
    foreach ($cats as &$c) { $c['id'] = (int)$c['id']; $c['amount'] = (int)$c['amount']; $c['previous'] = $pc[$c['id']] ?? 0; }
    $groups = ['essential' => 0, 'personal' => 0, 'leisure' => 0, 'investment' => 0, 'reserve' => 0, 'debt' => 0, 'ungrouped' => 0];
    foreach (Db::all("SELECT CASE WHEN t.type='investment' THEN 'investment' ELSE COALESCE(c.budget_group,'ungrouped') END AS g,SUM(t.amount) AS s FROM transactions t LEFT JOIN categories c ON c.id=t.category_id
        WHERE t.account_id=? AND t.deleted_at IS NULL AND t.type IN ('expense','investment') AND t.date BETWEEN ? AND ? GROUP BY g", [$a, $from, $to]) as $g) $groups[$g['g']] = (int)$g['s'];

    $debtS = DebtController::summary($a); $em = EmergencyController::data($a); $goals = GoalController::data($a)['goals']; $bud = BudgetController::data($a, date('Y-m'));
    $nw = NetWorthController::compute($a); NetWorthController::snapshot($a, $nw); $grow = NetWorthController::growth($a, $nw['net_worth']);
    $days = max(1, (int)(new D($from))->diff(new D($to))->days + 1); $monthlyIncome = $cur['income'] * 30.4375 / $days;
    $gs = []; foreach ($goals as $g) { if ($g['achieved']) { $gs[] = 100; continue; } if (!$g['deadline'] || $g['target_amount'] <= 0) continue;
      $c0 = strtotime(substr($g['created_at'], 0, 10)); $dl = strtotime($g['deadline']); $tot = max(1, $dl - $c0); $exp = max(0, min(1, (time() - $c0) / $tot)); $ratio = $g['current_amount'] / $g['target_amount'];
      $gs[] = $exp <= 0.02 ? 100 : min(100, $ratio / $exp * 100); }
    $health = HealthScore::compute(['reserve_months' => $em['configured'] ? $em['months'] : null, 'reserve_target' => $em['configured'] ? $em['target_months'] : null,
      'debt_ratio' => $debtS['totals']['monthly'] > 0 && $monthlyIncome > 0 ? $debtS['totals']['monthly'] / $monthlyIncome : null, 'goals_score' => $gs ? array_sum($gs) / count($gs) : null, 'networth_growth' => $grow] + ['income' => $cur['income'], 'expense' => $cur['expense'], 'investment' => $cur['investment'], 'installments' => $instRange, 'card_limit' => (int)$cards['lim'], 'card_used' => $used, 'overdue_count' => $pay['counts']['overdue']]);
    $recent = Db::all("SELECT t.id,t.type,t.description,t.amount,t.date,t.status,ru.name AS responsible_name FROM transactions t LEFT JOIN users ru ON ru.id=t.responsible_user_id WHERE t.account_id=? AND t.deleted_at IS NULL AND t.date<=? AND t.type<>'transfer' ORDER BY t.date DESC,t.id DESC LIMIT 6", [$a, $today]);
    foreach ($recent as &$x) $x['amount'] = (int)$x['amount'];
    $soon = array_slice(array_merge($pay['buckets']['overdue'], $pay['buckets']['today'], $pay['buckets']['week']), 0, 5);

    return ['range' => $rg, 'summary' => $cur + ['balance_period' => $cur['income'] - $cur['expense'] - $cur['investment'], 'current_balance' => $bank['total_balance'], 'available' => $bank['total_balance'] - $dueUntil,
        'accounts_count' => count($bank['bank_accounts']), 'total_invested' => $invested, 'investments_return' => $hasInv ? $invSum['totals']['return'] : null, 'total_debts' => $debtS['totals']['remaining'], 'net_worth' => $nw['net_worth'], 'installments_range' => $instRange, 'installments_future' => $instFuture, 'overdue' => ['count' => $pay['counts']['overdue'], 'total' => $pay['totals']['overdue']]],
      'previous' => $prev, 'couple' => self::couple($a, $from, $to), 'monthly' => $monthly, 'categories' => $cats, 'distribution' => ['groups' => $groups, 'income' => $cur['income']],
      'budget' => ['month' => $bud['month'], 'totals' => $bud['totals'], 'alerts' => array_slice(array_values(array_filter($bud['items'], fn($i) => $i['level'] !== 'ok')), 0, 4)], 'goals' => array_slice(array_values(array_filter($goals, fn($g) => !$g['achieved'])), 0, 3), 'emergency' => $em,
      'insights' => array_slice(\App\Modules\Insights\InsightsController::data($a), 0, 3),
      'health' => $health, 'upcoming' => $soon, 'recent' => $recent, 'card' => ['limit' => (int)$cards['lim'], 'used' => $used]];
  }
}
