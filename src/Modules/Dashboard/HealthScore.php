<?php
namespace App\Modules\Dashboard;

/**
 * Indicador de saúde financeira. Cada critério vale de 0 a 100 por uma regra linear e explícita;
 * a nota final é a média ponderada dos critérios que têm dados (os pesos são reajustados).
 */
class HealthScore {
  private static function lin(float $v, float $bad, float $good): float { return max(0, min(100, ($v - $bad) / ($good - $bad) * 100)); }

  public static function compute(array $x): array {
    $c = []; $inc = $x['income'];
    $add = function (string $key, string $name, int $w, ?float $score, ?string $value, string $rule) use (&$c) { $c[] = ['key' => $key, 'name' => $name, 'weight' => $w, 'score' => $score === null ? null : round($score), 'value' => $value, 'rule' => $rule]; };
    $pct = fn($v) => number_format($v * 100, 1, ',', '.') . '%'; $has = fn($k) => isset($x[$k]) && $x[$k] !== null;
    $rate = $inc > 0 ? ($inc - $x['expense']) / $inc : null;
    $add('savings', 'Receita x despesa', 25, $rate === null ? null : self::lin($rate, 0, 0.20), $rate === null ? null : 'Sobra ' . $pct($rate) . ' da renda', 'Nota 100 quando sobra 20% ou mais da renda; 0 quando as despesas igualam ou superam a renda.');
    $inv = $inc > 0 ? $x['investment'] / $inc : null;
    $add('invest', 'Percentual investido', 15, $inv === null ? null : self::lin($inv, 0, 0.10), $inv === null ? null : $pct($inv) . ' da renda investida', 'Nota 100 quando 10% ou mais da renda é investida; 0 quando nada é investido.');
    $ins = $inc > 0 ? $x['installments'] / $inc : null;
    $add('installments', 'Comprometimento com parcelas', 10, $ins === null ? null : 100 - self::lin($ins, 0.10, 0.40), $ins === null ? null : $pct($ins) . ' da renda em parcelas', 'Nota 100 até 10% da renda em parcelas; cai até 0 em 40% ou mais.');
    $use = $x['card_limit'] > 0 ? $x['card_used'] / $x['card_limit'] : null;
    $add('card', 'Uso do limite do cartão', 15, $use === null ? null : 100 - self::lin($use, 0.30, 0.90), $use === null ? null : $pct($use) . ' do limite usado', 'Nota 100 até 30% do limite; cai até 0 em 90% ou mais.');
    $add('overdue', 'Contas em dia', 10, 100 - min(100, 25 * $x['overdue_count']), $x['overdue_count'] ? $x['overdue_count'] . ($x['overdue_count'] === 1 ? ' conta vencida' : ' contas vencidas') : 'Nenhuma conta vencida', 'Nota 100 sem contas vencidas; perde 25 pontos por conta vencida.');
    $rm = $has('reserve_months') && $has('reserve_target') && $x['reserve_target'] > 0 ? $x['reserve_months'] / $x['reserve_target'] : null;
    $add('reserve', 'Reserva de emergência', 15, $rm === null ? null : min(100, $rm * 100), $rm === null ? null : number_format($x['reserve_months'], 1, ',', '.') . ' meses de despesas (meta: ' . $x['reserve_target'] . ')', 'Nota proporcional aos meses cobertos em relação à meta; 100 ao atingir a meta.');
    $dr = $has('debt_ratio') ? $x['debt_ratio'] : null;
    $add('debts', 'Comprometimento com dívidas', 10, $dr === null ? null : 100 - self::lin($dr, 0.15, 0.40), $dr === null ? null : $pct($dr) . ' da renda mensal em parcelas de dívidas', 'Nota 100 até 15% da renda mensal em dívidas; cai até 0 em 40% ou mais.');
    $gs = $has('goals_score') ? $x['goals_score'] : null;
    $add('goals', 'Cumprimento das metas', 10, $gs, $gs === null ? null : round($gs) . '% do ritmo esperado nas metas com prazo', 'Compara o que já foi guardado com o esperado pelo tempo decorrido até o prazo (100 = em dia ou adiantada).');
    $ng = $has('networth_growth') ? $x['networth_growth'] : null;
    $add('networth', 'Evolução patrimonial', 10, $ng === null ? null : self::lin($ng['pct'], -0.02, 0.05), $ng === null ? null : 'Patrimônio ' . ($ng['pct'] >= 0 ? '+' : '') . number_format($ng['pct'] * 100, 1, ',', '.') . '% em ' . $ng['days'] . ' dias', 'Nota 0 com queda de 2% ou mais; 100 com alta de 5% ou mais (aparece depois de 20 dias de histórico).');
    if ($inc <= 0) return ['score' => null, 'level' => 'Sem dados', 'criteria' => $c, 'note' => 'Lance receitas no período para calcular o indicador.'];
    $sw = 0; $sum = 0; foreach ($c as $k) if ($k['score'] !== null) { $sw += $k['weight']; $sum += $k['score'] * $k['weight']; }
    $score = $sw > 0 ? (int)round($sum / $sw) : null; $level = $score === null ? 'Sem dados' : ($score >= 75 ? 'Saudável' : ($score >= 50 ? 'Atenção' : 'Crítica'));
    return ['score' => $score, 'level' => $level, 'criteria' => $c, 'note' => 'Nota baseada apenas nos dados lançados. Não é recomendação de investimento.'];
  }
}
