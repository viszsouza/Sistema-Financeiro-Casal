<?php
namespace App\Modules\Insights;
use App\Core\{Db, Request};
use App\Modules\Budgets\BudgetController;
use App\Modules\Goals\GoalController;
use App\Modules\Payables\PayablesController;
use App\Modules\Wealth\EmergencyController;
use DateTimeImmutable as D;

/** Insights determinísticos, baseados apenas nos dados registrados. Não são recomendação de investimento. */
class InsightsController {
  const MES = ['janeiro', 'fevereiro', 'março', 'abril', 'maio', 'junho', 'julho', 'agosto', 'setembro', 'outubro', 'novembro', 'dezembro'];
  private static function spend(int $a, string $f, string $t): array {
    $o = []; foreach (Db::all("SELECT COALESCE(c.name,'Sem categoria') AS n,SUM(t.amount) AS s FROM transactions t LEFT JOIN categories c ON c.id=t.category_id WHERE t.account_id=? AND t.deleted_at IS NULL AND t.type='expense' AND t.date BETWEEN ? AND ? GROUP BY n", [$a, $f, $t]) as $x) $o[$x['n']] = (int)$x['s']; return $o;
  }
  public static function data(int $a): array {
    $m = fn($c) => 'R$ ' . number_format($c / 100, 2, ',', '.'); $out = []; $add = function (string $id, string $tone, string $text, string $route) use (&$out) { $out[] = ['id' => $id, 'tone' => $tone, 'text' => $text, 'route' => $route]; };
    $today = new D('today'); $day = (int)$today->format('j'); $cf = date('Y-m-01'); $ct = date('Y-m-d'); $pf = date('Y-m-01', strtotime('first day of last month')); $pdim = (int)date('t', strtotime($pf)); $pt = date('Y-m-', strtotime($pf)) . str_pad((string)min($day, $pdim), 2, '0', STR_PAD_LEFT);
    $cur = self::spend($a, $cf, $ct); $prev = self::spend($a, $pf, $pt); $tc = array_sum($cur); $tp = array_sum($prev);
    // categorias que mudaram bastante (mesmo período do mês anterior)
    $ch = []; foreach ($cur as $n => $v) { $p = $prev[$n] ?? 0; if ($p >= 5000 && $v >= 5000) { $pct = ($v - $p) / $p * 100; if (abs($pct) >= 15) $ch[] = [$n, $pct, abs($v - $p)]; } } usort($ch, fn($x, $y) => $y[2] <=> $x[2]);
    foreach (array_slice($ch, 0, 2) as [$n, $pct]) $add("cat:$n", $pct > 0 ? 'attention' : 'positive', 'Seus gastos com ' . mb_strtolower($n) . ($pct > 0 ? ' aumentaram ' : ' caíram ') . round(abs($pct)) . '% este mês, comparando com o mesmo período do mês anterior.', 'dashboard');
    if ($tp > 0 && abs($tc - $tp) >= 5000) $add('total', $tc < $tp ? 'positive' : 'attention', 'Vocês gastaram ' . $m(abs($tc - $tp)) . ($tc < $tp ? ' a menos' : ' a mais') . ' que no mesmo período do mês anterior.', 'lancamentos');
    // parcelamentos do próximo mês
    $nf = date('Y-m-01', strtotime('first day of next month')); $nt = date('Y-m-t', strtotime($nf));
    $row = Db::one("SELECT COALESCE(SUM(CASE WHEN installment_id IS NOT NULL THEN amount END),0) AS i,COALESCE(SUM(amount),0) AS e FROM transactions WHERE account_id=? AND deleted_at IS NULL AND type='expense' AND date BETWEEN ? AND ?", [$a, $nf, $nt]);
    if ((int)$row['i'] > 0) $add('inst', 'info', 'Os parcelamentos representam ' . $m((int)$row['i']) . ' dos gastos previstos para ' . self::MES[(int)date('n', strtotime($nf)) - 1] . ' (' . round($row['i'] / max(1, $row['e']) * 100) . '% das despesas já lançadas).', 'parcelamentos');
    // metas: projeção pelo ritmo dos últimos 3 meses
    foreach (array_slice(array_filter(GoalController::data($a)['goals'], fn($g) => !$g['achieved'] && $g['monthly_pace'] > 0), 0, 2) as $g) {
      $mo = (int)ceil($g['remaining'] / $g['monthly_pace']); $eta = $today->modify("+$mo months"); $late = $g['deadline'] && $eta->format('Y-m-d') > $g['deadline'];
      $add('goal:' . $g['id'], $late ? 'attention' : 'positive', 'Se continuarem guardando ' . $m($g['monthly_pace']) . ' por mês, alcançarão a meta ' . $g['name'] . ' em aproximadamente ' . $mo . ($mo === 1 ? ' mês' : ' meses') . ($late ? ', depois do prazo de ' . date('d/m/Y', strtotime($g['deadline'])) . '.' : ($g['deadline'] ? ', dentro do prazo.' : '.')), 'metas');
    }
    // poupança e investimento do último mês fechado
    $lf = $pf; $lt = date('Y-m-t', strtotime($pf));
    $lm = Db::one("SELECT COALESCE(SUM(CASE WHEN type='income' THEN amount END),0) AS i,COALESCE(SUM(CASE WHEN type='expense' THEN amount END),0) AS e,COALESCE(SUM(CASE WHEN type='investment' THEN amount END),0) AS v FROM transactions WHERE account_id=? AND deleted_at IS NULL AND date BETWEEN ? AND ?", [$a, $lf, $lt]);
    if ((int)$lm['i'] > 0) { $rate = ((int)$lm['i'] - (int)$lm['e']) / (int)$lm['i'] * 100; $mn = self::MES[(int)date('n', strtotime($lf)) - 1];
      $add('save', $rate >= 20 ? 'positive' : ($rate < 5 ? 'attention' : 'info'), "Em $mn, sobraram " . round($rate) . '% da renda depois das despesas' . ((int)$lm['v'] > 0 ? ' e vocês investiram ' . $m((int)$lm['v']) . '.' : '.'), 'dashboard'); }
    // maior categoria do mês passado
    $lastSp = self::spend($a, $lf, $lt); arsort($lastSp); $top = array_key_first($lastSp);
    if ($top !== null && array_sum($lastSp) > 0) $add('top', 'info', ucfirst(mb_strtolower($top)) . ' foi a maior categoria de ' . self::MES[(int)date('n', strtotime($lf)) - 1] . ': ' . round($lastSp[$top] / array_sum($lastSp) * 100) . '% das despesas (' . $m($lastSp[$top]) . ').', 'dashboard');
    // orçamento perto do limite
    $left = (int)date('t') - $day; foreach (BudgetController::data($a, date('Y-m'))['items'] as $i) if (in_array($i['level'], ['alert', 'reached'], true) && $left > 0) $add('bud:' . $i['category_id'], 'attention', 'Você já usou ' . round($i['pct']) . '% do orçamento de ' . mb_strtolower($i['name']) . ' e ainda faltam ' . $left . ($left === 1 ? ' dia' : ' dias') . ' no mês.', 'orcamento');
    // recorrentes
    $rc = 0; foreach (Db::all("SELECT amount,frequency FROM recurring_transactions WHERE account_id=? AND type='expense' AND is_active=1 AND deleted_at IS NULL", [$a]) as $x) $rc += $x['frequency'] === 'weekly' ? (int)$x['amount'] * 4.345 : ($x['frequency'] === 'yearly' ? (int)$x['amount'] / 12 : (int)$x['amount']);
    if ($rc > 0) $add('rec', 'info', 'Suas despesas recorrentes somam cerca de ' . $m((int)round($rc)) . ' por mês.', 'recorrentes');
    $em = EmergencyController::data($a); if ($em['configured'] && $em['months'] !== null && $em['months'] < $em['target_months'] && $em['missing'] > 0) $add('res', 'attention', 'Sua reserva cobre ' . str_replace('.', ',', (string)$em['months']) . ' meses de despesas; faltam ' . $m($em['missing']) . ' para a meta de ' . $em['target_months'] . ' meses.', 'reserva');
    $ov = PayablesController::data($a)['counts']['overdue']; if ($ov > 0) $add('late', 'attention', 'Há ' . $ov . ($ov === 1 ? ' conta vencida' : ' contas vencidas') . ' esperando pagamento.', 'pagar');
    $ord = ['attention' => 0, 'positive' => 1, 'info' => 2]; usort($out, fn($x, $y) => $ord[$x['tone']] <=> $ord[$y['tone']]);
    return array_slice($out, 0, 10);
  }
  public static function index(Request $r, array $u): array {
    return ['insights' => self::data($u['account_id']), 'disclaimer' => 'Estes insights usam apenas os dados que vocês registraram e não são recomendação financeira ou de investimento personalizada.'];
  }
}
