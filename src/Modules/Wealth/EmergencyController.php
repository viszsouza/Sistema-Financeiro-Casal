<?php
namespace App\Modules\Wealth;
use App\Core\{Audit, Db, Guard, Request, Settings};

/** Reserva de emergência: quantos meses de despesas a reserva cobre. */
class EmergencyController {
  /** Custo mensal automático: média das despesas dos 3 últimos meses fechados (ou do mês atual, se ainda não há histórico). */
  public static function autoCost(int $a): ?int {
    $from = date('Y-m-01', strtotime('first day of -3 months')); $to = date('Y-m-t', strtotime('last day of last month'));
    $sum = (int)Db::val("SELECT COALESCE(SUM(amount),0) FROM transactions WHERE account_id=? AND deleted_at IS NULL AND type='expense' AND date BETWEEN ? AND ?", [$a, $from, $to]);
    if ($sum > 0) return intdiv($sum, 3);
    $cur = (int)Db::val("SELECT COALESCE(SUM(amount),0) FROM transactions WHERE account_id=? AND deleted_at IS NULL AND type='expense' AND date BETWEEN ? AND ?", [$a, date('Y-m-01'), date('Y-m-t')]);
    return $cur > 0 ? $cur : null;
  }
  public static function data(int $a): array {
    $s = (array)Settings::get($a, 'emergency', []); $manual = !empty($s['monthly_cost']) ? (int)$s['monthly_cost'] : null; $auto = self::autoCost($a); $cost = $manual ?? $auto;
    $reserve = (int)($s['reserve_amount'] ?? 0); $target = (int)($s['target_months'] ?? 6); $configured = array_key_exists('reserve_amount', $s);
    $months = $cost ? round($reserve / $cost, 1) : null;
    $level = $months === null ? null : ($months < 1 ? 'critical' : ($months < 3 ? 'low' : ($months < $target ? 'good' : 'great')));
    return ['configured' => $configured, 'monthly_cost' => $cost, 'monthly_cost_manual' => $manual, 'monthly_cost_auto' => $auto, 'reserve_amount' => $reserve, 'target_months' => $target, 'months' => $months, 'level' => $level,
      'progress' => $months !== null && $target > 0 ? min(100, round($months / $target * 100, 1)) : 0, 'missing' => $cost ? max(0, $target * $cost - $reserve) : null];
  }
  public static function index(Request $r, array $u): array { return self::data($u['account_id']); }
  public static function save(Request $r, array $u): array {
    $b = $r->body; $a = $u['account_id']; $old = (array)Settings::get($a, 'emergency', []);
    $reserve = Guard::cents($b['reserve_amount'] ?? null, 'reserve_amount', 'Valor da reserva', true); $mc = ($b['monthly_cost'] ?? '') === '' || $b['monthly_cost'] === null ? null : Guard::cents($b['monthly_cost'], 'monthly_cost', 'Custo mensal', true);
    $t = (int)($b['target_months'] ?? 6); if ($t < 1 || $t > 60) Guard::fail('target_months', 'Meta entre 1 e 60 meses.');
    $new = ['reserve_amount' => $reserve, 'monthly_cost' => $mc ?: null, 'target_months' => $t]; Settings::set($a, 'emergency', $new); Audit::log($a, $u['id'], 'update', 'emergency_fund', null, $old, $new);
    return self::data($a);
  }
}
