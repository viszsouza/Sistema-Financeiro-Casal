<?php
namespace App\Modules\Reports;
use App\Core\{Db, Request};
use App\Modules\Dashboard\DashboardController;
use App\Modules\Investments\InvestmentController;
use App\Modules\Cards\CardController;
use App\Modules\Purchases\PurchaseController;
use App\Modules\Debts\DebtController;
use App\Modules\Goals\GoalController;
use App\Modules\Wealth\NetWorthController;

class ReportService {
  /** chave => [título, descrição, usa período, usa filtro de pessoa] */
  const KINDS = [
    'categories' => ['Gastos por categoria', 'Quanto foi gasto em cada categoria no período.', true, true], 'users' => ['Gastos por usuário', 'Receitas, gastos, investimentos e quanto cada pessoa economizou.', true, false],
    'income' => ['Receitas', 'Todas as receitas do período.', true, true], 'expenses' => ['Despesas', 'Todas as despesas do período.', true, true], 'investments' => ['Investimentos', 'Posição atual da carteira e rentabilidade.', false, false],
    'networth' => ['Patrimônio', 'Ativos, passivos e patrimônio líquido estimado.', false, false], 'installments' => ['Parcelamentos', 'Compras parceladas, parcelas pagas e saldo a pagar.', false, false],
    'cards' => ['Cartões', 'Limite, uso e próxima fatura de cada cartão.', false, false], 'debts' => ['Dívidas', 'Saldo devedor, parcelas e juros estimados.', false, false],
    'goals' => ['Metas', 'Progresso e valor mensal necessário de cada meta.', false, false], 'monthly' => ['Evolução mensal', 'Receitas, despesas e investimentos mês a mês.', true, false]];
  const SYM = ['BRL' => 'R$', 'USD' => 'US$', 'EUR' => '€'];
  private static function c(string $k, string $l, string $t = 'text'): array { return ['key' => $k, 'label' => $l, 'type' => $t]; }
  private static function sums(array $rows, array $keys): array { $o = []; foreach ($keys as $k) $o[$k] = array_sum(array_column($rows, $k)); return $o; }
  private static function fake(int $a): array { return ['account_id' => $a, 'role' => 'admin', 'id' => 0]; }

  public static function build(int $a, string $kind, string $from, string $to, ?int $user): array {
    $uw = $user ? ' AND t.responsible_user_id=' . (int)$user : ''; $today = date('Y-m-d'); $notes = []; $totals = null;
    $stat = fn($s, $d) => $s === 'paid' ? 'Pago' : ($d < $today ? 'Atrasado' : 'Pendente');
    switch ($kind) {
      case 'categories':
        $rows = Db::all("SELECT COALESCE(c.name,'Sem categoria') AS cat,SUM(t.amount) AS total,COUNT(*) AS n FROM transactions t LEFT JOIN categories c ON c.id=t.category_id WHERE t.account_id=? AND t.deleted_at IS NULL AND t.type='expense' AND t.date BETWEEN ? AND ?$uw GROUP BY cat ORDER BY total DESC", [$a, $from, $to]);
        $sum = array_sum(array_column($rows, 'total')); $cols = [self::c('cat', 'Categoria'), self::c('total', 'Valor', 'money'), self::c('pct', '% do total', 'pct'), self::c('n', 'Lançamentos', 'int')];
        $rows = array_map(fn($r) => ['cat' => $r['cat'], 'total' => (int)$r['total'], 'pct' => $sum ? $r['total'] / $sum * 100 : 0, 'n' => (int)$r['n']], $rows); $totals = ['cat' => 'Total', 'total' => (int)$sum, 'pct' => $sum ? 100 : 0, 'n' => array_sum(array_column($rows, 'n'))];
        $notes[] = 'Considera despesas pagas e pendentes pela data de vencimento (cartão: vencimento da fatura).'; break;
      case 'users':
        $people = DashboardController::couple($a, $from, $to)['people']; $cols = [self::c('name', 'Pessoa'), self::c('income', 'Receitas', 'money'), self::c('expense', 'Gastos', 'money'), self::c('investment', 'Investimentos', 'money'), self::c('saved', 'Economizou', 'money'), self::c('expense_share', '% das despesas', 'pct'), self::c('income_share', '% das receitas', 'pct')];
        $rows = array_map(fn($p) => ['name' => $p['name'], 'income' => $p['income'], 'expense' => $p['expense'], 'investment' => $p['investment'], 'saved' => $p['saved'], 'expense_share' => $p['expense_share'], 'income_share' => $p['income_share']], $people);
        $totals = ['name' => 'Total conjunto'] + self::sums($rows, ['income', 'expense', 'investment', 'saved']); $notes[] = 'Gastos compartilhados entram pela divisão combinada; "Economizou" = receitas − gastos.'; break;
      case 'income': case 'expenses':
        $type = $kind === 'income' ? 'income' : 'expense';
        $rows = Db::all("SELECT t.date,t.description,COALESCE(c.name,'Sem categoria') AS cat,u.name AS who,COALESCE(cc.name,b.name,'') AS acc,t.status,t.amount FROM transactions t LEFT JOIN categories c ON c.id=t.category_id LEFT JOIN users u ON u.id=t.responsible_user_id
          LEFT JOIN bank_accounts b ON b.id=t.bank_account_id LEFT JOIN credit_cards cc ON cc.id=t.credit_card_id WHERE t.account_id=? AND t.deleted_at IS NULL AND t.type=? AND t.date BETWEEN ? AND ?$uw ORDER BY t.date,t.id LIMIT 5000", [$a, $type, $from, $to]);
        $cols = [self::c('date', 'Data', 'date'), self::c('description', 'Descrição'), self::c('cat', 'Categoria'), self::c('who', 'Pessoa'), self::c('acc', $type === 'expense' ? 'Conta / cartão' : 'Conta'), self::c('status', 'Situação'), self::c('amount', 'Valor', 'money')];
        $rows = array_map(fn($r) => ['date' => $r['date'], 'description' => $r['description'], 'cat' => $r['cat'], 'who' => $r['who'], 'acc' => $r['acc'], 'status' => $stat($r['status'], $r['date']), 'amount' => (int)$r['amount']], $rows);
        $totals = ['description' => 'Total (' . count($rows) . ' lançamentos)', 'amount' => array_sum(array_column($rows, 'amount'))]; if (count($rows) === 5000) $notes[] = 'Mostrando os primeiros 5.000 lançamentos; reduza o período para ver o restante.'; break;
      case 'investments':
        $d = InvestmentController::summary($a); $names = ['fixed_income' => 'Renda fixa', 'cdb' => 'CDB', 'treasury' => 'Tesouro Direto', 'stocks' => 'Ações', 'etf' => 'ETFs', 'fund' => 'Fundos', 'crypto' => 'Criptomoedas', 'savings' => 'Poupança', 'other' => 'Outros'];
        $cols = [self::c('name', 'Investimento'), self::c('type', 'Tipo'), self::c('inst', 'Instituição'), self::c('invested', 'Investido', 'money'), self::c('current', 'Valor atual', 'money'), self::c('ret', 'Rentabilidade', 'money'), self::c('pct', 'Rent. %', 'pct')];
        $rows = array_map(fn($i) => ['name' => $i['name'], 'type' => $names[$i['type']] ?? $i['type'], 'inst' => $i['institution'], 'invested' => $i['invested_amount'], 'current' => $i['current_value'], 'ret' => $i['return_amount'], 'pct' => $i['return_pct']], $d['investments']);
        $t = $d['totals']; $totals = ['name' => 'Total', 'invested' => $t['invested'], 'current' => $t['current'], 'ret' => $t['return'], 'pct' => $t['return_pct']]; $notes[] = 'Posição atual da carteira (não depende do período).'; break;
      case 'networth':
        $n = NetWorthController::compute($a); $cols = [self::c('item', 'Item'), self::c('value', 'Valor', 'money')]; $rows = [['item' => 'ATIVOS', 'value' => null, 'bold' => true]];
        foreach ($n['assets'] as $x) $rows[] = ['item' => $x['label'], 'value' => $x['value']]; $rows[] = ['item' => 'Total de ativos', 'value' => $n['total_assets'], 'bold' => true]; $rows[] = ['item' => 'PASSIVOS', 'value' => null, 'bold' => true];
        foreach ($n['liabilities'] as $x) $rows[] = ['item' => $x['label'], 'value' => $x['value']]; $rows[] = ['item' => 'Total de passivos', 'value' => $n['total_liabilities'], 'bold' => true]; $totals = ['item' => 'Patrimônio líquido estimado', 'value' => $n['net_worth']];
        $notes[] = 'Posição de hoje. "Outros ativos" são valores informados manualmente.'; break;
      case 'installments':
        $d = PurchaseController::index(new Request('GET', '/', []), self::fake($a)); $cols = [self::c('d', 'Compra'), self::c('card', 'Cartão'), self::c('who', 'Responsável'), self::c('p', 'Parcelas'), self::c('amt', 'Parcela', 'money'), self::c('rest', 'A pagar', 'money'), self::c('next', 'Próxima', 'date')];
        $rows = array_map(fn($x) => ['d' => $x['description'], 'card' => $x['card_name'] ?: 'Sem cartão', 'who' => $x['responsible_name'], 'p' => $x['paid_count'] . ' de ' . $x['total_installments'] . ' pagas', 'amt' => $x['installment_amount'], 'rest' => $x['remaining_amount'], 'next' => $x['next_date']], $d['installments']);
        $totals = ['d' => 'Comprometimento futuro', 'rest' => $d['future_commitment']]; break;
      case 'cards':
        $d = CardController::index(new Request('GET', '/', []), self::fake($a))['cards']; $cols = [self::c('name', 'Cartão'), self::c('owner', 'Responsável'), self::c('limit', 'Limite', 'money'), self::c('used', 'Usado', 'money'), self::c('avail', 'Disponível', 'money'), self::c('close', 'Fecha dia', 'int'), self::c('due', 'Vence dia', 'int'), self::c('nd', 'Próx. fatura', 'date'), self::c('na', 'Valor', 'money')];
        $rows = array_map(fn($c) => ['name' => $c['name'], 'owner' => $c['owner_name'], 'limit' => $c['credit_limit'], 'used' => $c['used'], 'avail' => $c['available'], 'close' => $c['closing_day'], 'due' => $c['due_day'], 'nd' => $c['next_invoice']['due_date'] ?? null, 'na' => $c['next_invoice']['amount'] ?? null], $d);
        $totals = ['name' => 'Total', 'limit' => array_sum(array_column($rows, 'limit')), 'used' => array_sum(array_column($rows, 'used')), 'avail' => array_sum(array_column($rows, 'avail'))]; break;
      case 'debts':
        $d = DebtController::summary($a); $cols = [self::c('cred', 'Credor'), self::c('orig', 'Valor original', 'money'), self::c('cur', 'Saldo devedor', 'money'), self::c('rate', 'Juros a.m.', 'pct'), self::c('inst', 'Parcelas'), self::c('pmt', 'Parcela estimada', 'money'), self::c('int', 'Juros estimados', 'money')];
        $rows = array_map(fn($x) => ['cred' => $x['creditor'], 'orig' => $x['original_amount'], 'cur' => $x['current_amount'], 'rate' => $x['interest_rate'], 'inst' => $x['total_installments'] ? $x['paid_installments'] . ' de ' . $x['total_installments'] : '—', 'pmt' => $x['estimated_payment'], 'int' => $x['estimated_interest']], $d['debts']);
        $totals = ['cred' => 'Total', 'orig' => $d['totals']['original'], 'cur' => $d['totals']['remaining'], 'pmt' => $d['totals']['monthly'], 'int' => $d['totals']['interest']]; $notes[] = 'Parcela e juros são estimativas pela tabela Price com a taxa informada; o contrato real pode diferir.'; break;
      case 'goals':
        $d = GoalController::data($a)['goals']; $cols = [self::c('name', 'Meta'), self::c('target', 'Objetivo', 'money'), self::c('cur', 'Guardado', 'money'), self::c('pct', 'Progresso', 'pct'), self::c('dl', 'Prazo', 'date'), self::c('need', 'Guardar por mês', 'money'), self::c('st', 'Situação')];
        $rows = array_map(fn($g) => ['name' => $g['name'], 'target' => $g['target_amount'], 'cur' => $g['current_amount'], 'pct' => $g['progress'], 'dl' => $g['deadline'], 'need' => $g['monthly_needed'], 'st' => $g['achieved'] ? 'Atingida' : ($g['overdue'] ? 'Prazo vencido' : ($g['on_track'] === null ? 'Sem prazo' : ($g['on_track'] ? 'No ritmo' : 'Abaixo do ritmo')))], $d);
        $totals = ['name' => 'Total', 'target' => array_sum(array_column($rows, 'target')), 'cur' => array_sum(array_column($rows, 'cur'))]; break;
      case 'monthly':
        $m = []; for ($d = new \DateTimeImmutable(substr($from, 0, 7) . '-01'), $i = 0; $d->format('Y-m') <= substr($to, 0, 7) && $i < 36; $d = $d->modify('+1 month'), $i++) $m[$d->format('Y-m')] = ['income' => 0, 'expense' => 0, 'investment' => 0];
        foreach (Db::all("SELECT DATE_FORMAT(date,'%Y-%m') AS ym,type,SUM(amount) AS s FROM transactions WHERE account_id=? AND deleted_at IS NULL AND type IN ('income','expense','investment') AND date BETWEEN ? AND ? GROUP BY ym,type", [$a, $from, $to]) as $x) if (isset($m[$x['ym']])) $m[$x['ym']][$x['type']] = (int)$x['s'];
        $cols = [self::c('month', 'Mês'), self::c('income', 'Receitas', 'money'), self::c('expense', 'Despesas', 'money'), self::c('investment', 'Investimentos', 'money'), self::c('result', 'Resultado', 'money')]; $rows = [];
        foreach ($m as $ym => $v) $rows[] = ['month' => substr($ym, 5, 2) . '/' . substr($ym, 0, 4)] + $v + ['result' => $v['income'] - $v['expense'] - $v['investment']];
        $totals = ['month' => 'Total'] + self::sums($rows, ['income', 'expense', 'investment', 'result']); $notes[] = 'Resultado = receitas − despesas − investimentos.'; break;
      default: throw new \InvalidArgumentException('relatório desconhecido');
    }
    return ['kind' => $kind, 'title' => self::KINDS[$kind][0], 'columns' => $cols, 'rows' => $rows, 'totals' => $totals, 'notes' => $notes];
  }

  public static function fmt($v, string $type, string $cur, string $mode): string {
    if ($v === null || $v === '') return ''; $sym = self::SYM[$cur] ?? 'R$';
    return match ($type) { 'money' => $mode === 'pdf' ? $sym . ' ' . number_format($v / 100, 2, ',', '.') : number_format($v / 100, 2, ',', ''), 'pct' => number_format((float)$v, 1, ',', '') . '%', 'date' => substr($v, 8, 2) . '/' . substr($v, 5, 2) . '/' . substr($v, 0, 4), 'int' => (string)(int)$v, default => (string)$v };
  }
}
