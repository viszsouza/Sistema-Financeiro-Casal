<?php
namespace App\Modules\Notifications;
use App\Core\{Db, Mailer, Settings};
use App\Modules\Budgets\BudgetController;
use App\Modules\Goals\GoalController;
use App\Modules\Cards\Invoice;
use DateTimeImmutable as D;

/** Gera alertas (contas, cartões, orçamento, metas, parcelas) e avisos da atividade do casal. Idempotente (chave única por aviso). */
class NotificationService {
  const TYPES = ['bills' => 'Contas e vencimentos', 'cards' => 'Cartões', 'budget' => 'Orçamento', 'goals' => 'Metas', 'installments' => 'Parcelas', 'activity' => 'Atividade do casal'];
  const ROUTES = ['bills' => 'pagar', 'cards' => 'cartoes', 'budget' => 'orcamento', 'goals' => 'metas', 'installments' => 'parcelamentos', 'activity' => 'atividades'];
  private static array $members = [];
  /** Canais futuros (push, WhatsApp) entram aqui: basta registrar um callable que receba (membro, título). */
  public static array $channels = [];

  public static function prefs(int $a, int $uid): array {
    $p = (Settings::get($a, 'notify_prefs', []))[$uid] ?? [];
    return ['types' => array_merge(array_fill_keys(array_keys(self::TYPES), true), array_intersect_key($p['types'] ?? [], self::TYPES)), 'email' => !empty($p['email'])];
  }
  public static function setPrefs(int $a, int $uid, array $types, bool $email): void {
    $all = Settings::get($a, 'notify_prefs', []); $all[$uid] = ['types' => array_map('boolval', array_intersect_key($types, self::TYPES)), 'email' => $email]; Settings::set($a, 'notify_prefs', $all);
  }
  private static function members(int $a): array {
    return self::$members[$a] ??= Db::all('SELECT u.id,u.name,u.email FROM account_members m JOIN users u ON u.id=m.user_id WHERE m.account_id=? ORDER BY m.id', [$a]);
  }
  private static function emit(int $a, string $type, string $title, string $key, ?int $only = null, ?int $except = null): int {
    $n = 0;
    foreach (self::members($a) as $m) {
      $uid = (int)$m['id']; if (($only && $uid !== $only) || ($except && $uid === $except)) continue; $p = self::prefs($a, $uid); if (empty($p['types'][$type])) continue;
      $ok = Db::q("INSERT IGNORE INTO notifications (account_id,user_id,type,title,channel,dedupe_key) VALUES (?,?,?,?, 'in_app', ?)", [$a, $uid, $type, mb_substr($title, 0, 190), "$key:$uid"])->rowCount();
      if (!$ok) continue; $n++;
      if ($p['email'] && Db::q("INSERT IGNORE INTO notifications (account_id,user_id,type,title,channel,dedupe_key,sent_at) VALUES (?,?,?,?, 'email', ?, NOW())", [$a, $uid, $type, mb_substr($title, 0, 190), "$key:$uid:email"])->rowCount())
        Mailer::send($m['email'], $title, Mailer::layout('Aviso', '<p>' . htmlspecialchars($title) . '</p><p><a href="' . htmlspecialchars(cfg('app_url')) . '/#/' . self::ROUTES[$type] . '">Abrir no sistema</a></p>'));
      foreach (self::$channels as $ch) $ch($m, $title, $type);
    }
    return $n;
  }

  public static function run(int $a): int {
    $n = 0; $t = ActivityFormatter::class; $money = fn($c) => ActivityFormatter::money($c);
    $today = date('Y-m-d'); $tom = date('Y-m-d', strtotime('+1 day')); $back = date('Y-m-d', strtotime('-30 days')); $dm = fn($d) => substr($d, 8, 2) . '/' . substr($d, 5, 2);
    // contas avulsas
    foreach (Db::all("SELECT id,description,amount,date FROM transactions WHERE account_id=? AND deleted_at IS NULL AND type='expense' AND status='pending' AND credit_card_id IS NULL AND date BETWEEN ? AND ?", [$a, $back, $tom]) as $b) {
      [$k, $msg] = $b['date'] === $tom ? ['d1', "A conta {$b['description']} vence amanhã (" . $money($b['amount']) . ').'] : ($b['date'] === $today ? ['d0', "A conta {$b['description']} vence hoje (" . $money($b['amount']) . ').'] : ['late', "A conta {$b['description']} está vencida desde " . $dm($b['date']) . '.']);
      $n += self::emit($a, 'bills', $msg, "bill:{$b['id']}:$k");
    }
    // faturas e fechamentos
    foreach (Db::all("SELECT t.credit_card_id AS cid,c.name,t.date,SUM(t.amount) AS s FROM transactions t JOIN credit_cards c ON c.id=t.credit_card_id WHERE t.account_id=? AND t.deleted_at IS NULL AND t.type='expense' AND t.status='pending' AND t.date BETWEEN ? AND ? GROUP BY t.credit_card_id,c.name,t.date", [$a, $back, $tom]) as $g) {
      [$k, $msg] = $g['date'] === $tom ? ['d1', "A fatura {$g['name']} vence amanhã (" . $money($g['s']) . ').'] : ($g['date'] === $today ? ['d0', "A fatura {$g['name']} vence hoje (" . $money($g['s']) . ').'] : ['late', "A fatura {$g['name']} está vencida desde " . $dm($g['date']) . '.']);
      $n += self::emit($a, 'cards', $msg, "inv:{$g['cid']}:{$g['date']}:$k");
    }
    foreach (Db::all('SELECT id,name,closing_day FROM credit_cards WHERE account_id=? AND deleted_at IS NULL', [$a]) as $c)
      foreach ([0, 1] as $o) { $d = Invoice::addMonths(new D('first day of this month'), $o, (int)$c['closing_day'])->format('Y-m-d'); if ($d === $tom) $n += self::emit($a, 'cards', "Seu cartão {$c['name']} fecha amanhã.", "close:{$c['id']}:$d"); }
    // orçamento (avisa ao cruzar 50%, 80% e 100%, sem repetir)
    $ym = date('Y-m'); $st = (array)Settings::get($a, 'budget_notified', []); $st = array_filter($st, fn($k) => str_ends_with($k, ":$ym"), ARRAY_FILTER_USE_KEY);
    foreach (BudgetController::data($a, $ym)['items'] as $i) {
      $lv = $i['pct'] >= 100 ? 3 : ($i['pct'] >= 80 ? 2 : ($i['pct'] >= 50 ? 1 : 0)); $key = $i['category_id'] . ':' . $ym; if ($lv <= ($st[$key] ?? 0)) continue;
      $msg = [1 => "Você usou 50% do orçamento de {$i['name']}.", 2 => "Você atingiu 80% do orçamento de {$i['name']}.", 3 => "O orçamento de {$i['name']} foi atingido."][$lv]; $n += self::emit($a, 'budget', $msg, "budget:$key:$lv"); $st[$key] = $lv;
    }
    Settings::set($a, 'budget_notified', $st);
    // metas (25%, 50%, 75%, 100%)
    $gs = (array)Settings::get($a, 'goal_notified', []);
    foreach (GoalController::data($a)['goals'] as $g) {
      $lv = $g['progress'] >= 100 ? 4 : (int)floor($g['progress'] / 25); if ($lv < 1 || $lv <= ($gs[$g['id']] ?? 0)) continue;
      $n += self::emit($a, 'goals', $lv === 4 ? "A meta {$g['name']} foi atingida." : "A meta {$g['name']} está " . (int)round($g['progress']) . '% concluída.', "goal:{$g['id']}:$lv"); $gs[$g['id']] = $lv;
    }
    Settings::set($a, 'goal_notified', $gs);
    // parcelas futuras (uma vez por mês)
    $inst = (int)Db::val("SELECT COALESCE(SUM(amount),0) FROM transactions WHERE account_id=? AND deleted_at IS NULL AND installment_id IS NOT NULL AND status='pending'", [$a]);
    if ($inst > 0) $n += self::emit($a, 'installments', 'Você possui ' . $money($inst) . ' em parcelas futuras.', "inst:$ym");
    $n += self::fromActivity($a);
    Db::q('DELETE FROM notifications WHERE account_id=? AND created_at < (NOW() - INTERVAL 90 DAY)', [$a]);
    return $n;
  }

  /** Avisa os outros membros do que alguém fez. O cursor evita reprocessar e ignora o histórico anterior ao primeiro uso. */
  public static function fromActivity(int $a): int {
    $cur = Settings::get($a, 'notif_cursor'); $max = (int)Db::val('SELECT COALESCE(MAX(id),0) FROM activity_logs WHERE account_id=?', [$a]);
    if ($cur === null) { Settings::set($a, 'notif_cursor', $max); return 0; }
    $ok = ['transaction:create', 'purchase:create', 'invoice_payment:create', 'investment_deposit:create', 'investment_withdrawal:create', 'goal:create', 'goal_contribution:update', 'debt_payment:create'];
    $rows = Db::all('SELECT * FROM activity_logs WHERE account_id=? AND id>? AND user_id IS NOT NULL ORDER BY id LIMIT 200', [$a, (int)$cur]); if (!$rows) return 0;
    $lk = ActivityFormatter::lookups($a); $n = 0;
    foreach ($rows as $l) { if (!in_array($l['entity'] . ':' . $l['action'], $ok, true)) continue; $d = ActivityFormatter::describe($l, $lk); if ($d) $n += self::emit($a, 'activity', $d['text'], 'act:' . $l['id'], null, (int)$l['user_id']); }
    Settings::set($a, 'notif_cursor', (int)end($rows)['id']); return $n;
  }
}
