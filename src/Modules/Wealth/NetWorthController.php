<?php
namespace App\Modules\Wealth;
use App\Core\{Audit, Db, Guard, HttpError, Request, Settings};
use App\Modules\Banking\BankAccountController;
use App\Modules\Investments\InvestmentController;

/** Patrimônio líquido = ativos (contas, dinheiro, investimentos, outros) − passivos (dívidas, parcelas a pagar, faturas em aberto). */
class NetWorthController {
  public static function otherAssets(int $a): array { return array_values(array_filter((array)Settings::get($a, 'other_assets', []), fn($x) => isset($x['name'], $x['value']))); }

  public static function compute(int $a): array {
    $acc = 0; $cash = 0; foreach (BankAccountController::summary($a)['bank_accounts'] as $b) { if (in_array($b['type'], ['cash', 'wallet'], true)) $cash += $b['balance']; else $acc += $b['balance']; }
    $inv = (int)InvestmentController::summary($a)['totals']['current']; $other = array_sum(array_map(fn($x) => (int)$x['value'], self::otherAssets($a)));
    $debts = (int)Db::val('SELECT COALESCE(SUM(current_amount),0) FROM debts WHERE account_id=? AND deleted_at IS NULL', [$a]);
    $inst = (int)Db::val("SELECT COALESCE(SUM(amount),0) FROM transactions WHERE account_id=? AND deleted_at IS NULL AND type='expense' AND status='pending' AND installment_id IS NOT NULL", [$a]);
    $cards = (int)Db::val("SELECT COALESCE(SUM(amount),0) FROM transactions WHERE account_id=? AND deleted_at IS NULL AND type='expense' AND status='pending' AND credit_card_id IS NOT NULL AND installment_id IS NULL", [$a]);
    $assets = [['key' => 'accounts', 'label' => 'Saldo bancário', 'value' => $acc], ['key' => 'cash', 'label' => 'Dinheiro e carteiras', 'value' => $cash], ['key' => 'investments', 'label' => 'Investimentos', 'value' => $inv], ['key' => 'other', 'label' => 'Outros ativos', 'value' => $other]];
    $liab = [['key' => 'debts', 'label' => 'Dívidas e financiamentos', 'value' => $debts], ['key' => 'installments', 'label' => 'Parcelamentos a pagar', 'value' => $inst], ['key' => 'cards', 'label' => 'Faturas de cartão em aberto', 'value' => $cards]];
    $ta = array_sum(array_column($assets, 'value')); $tl = array_sum(array_column($liab, 'value'));
    return ['assets' => $assets, 'liabilities' => $liab, 'total_assets' => $ta, 'total_liabilities' => $tl, 'net_worth' => $ta - $tl];
  }

  /** Guarda a foto do dia (1 por dia) para montar a evolução ao longo do tempo. */
  public static function snapshot(int $a, array $c): void {
    Db::q('INSERT INTO net_worth_snapshots (account_id,snapshot_date,assets,liabilities) VALUES (?,CURDATE(),?,?) ON DUPLICATE KEY UPDATE assets=VALUES(assets),liabilities=VALUES(liabilities)', [$a, $c['total_assets'], $c['total_liabilities']]);
  }
  public static function history(int $a, int $days = 400): array {
    $by = []; foreach (Db::all('SELECT snapshot_date,assets,liabilities FROM net_worth_snapshots WHERE account_id=? AND snapshot_date>=? ORDER BY snapshot_date', [$a, date('Y-m-d', strtotime("-$days days"))]) as $s)
      $by[substr($s['snapshot_date'], 0, 7)] = ['month' => substr($s['snapshot_date'], 0, 7), 'date' => $s['snapshot_date'], 'assets' => (int)$s['assets'], 'liabilities' => (int)$s['liabilities'], 'net' => (int)$s['assets'] - (int)$s['liabilities']];
    return array_values($by);
  }
  /** Variação do patrimônio contra o registro mais antigo dos últimos 120 dias (com pelo menos 20 dias de distância). */
  public static function growth(int $a, int $netNow): ?array {
    $s = Db::one('SELECT snapshot_date,assets-liabilities AS net FROM net_worth_snapshots WHERE account_id=? AND snapshot_date>=? AND snapshot_date<=? ORDER BY snapshot_date LIMIT 1', [$a, date('Y-m-d', strtotime('-120 days')), date('Y-m-d', strtotime('-20 days'))]);
    if (!$s) return null; $then = (int)$s['net']; return ['pct' => ($netNow - $then) / max(abs($then), 10000), 'days' => (int)((strtotime('today') - strtotime($s['snapshot_date'])) / 86400)];
  }

  public static function index(Request $r, array $u): array {
    $a = $u['account_id']; $c = self::compute($a); self::snapshot($a, $c);
    return $c + ['history' => self::history($a), 'other_assets' => self::otherAssets($a)];
  }
  public static function saveOtherAssets(Request $r, array $u): array {
    $items = $r->body['items'] ?? []; if (!is_array($items) || count($items) > 20) Guard::fail('items', 'Informe até 20 itens.'); $clean = [];
    foreach ($items as $i => $it) { $n = mb_substr(trim((string)($it['name'] ?? '')), 0, 80); if ($n === '') Guard::fail('items', 'Todo item precisa de um nome.'); $clean[] = ['name' => $n, 'value' => Guard::cents($it['value'] ?? 0, 'items', 'Valor de "' . $n . '"', true)]; }
    $old = self::otherAssets($u['account_id']); Settings::set($u['account_id'], 'other_assets', $clean); Audit::log($u['account_id'], $u['id'], 'update', 'other_assets', null, ['items' => $old], ['items' => $clean]);
    return self::index($r, $u);
  }
}
