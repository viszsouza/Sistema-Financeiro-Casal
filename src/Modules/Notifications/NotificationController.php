<?php
namespace App\Modules\Notifications;
use App\Core\{Db, Guard, HttpError, Request};

class NotificationController {
  /** Gera os avisos pendentes, no máximo a cada 2 minutos por sessão (o cron faz o mesmo para todas as contas). */
  public static function refresh(int $a, int $maxAge = 120): void {
    if (time() - (int)($_SESSION['notif_at'] ?? 0) < $maxAge) return; $_SESSION['notif_at'] = time(); NotificationService::run($a);
  }
  private static function counts(int $a, int $uid): array {
    $r = Db::one("SELECT COALESCE(SUM(read_at IS NULL),0) AS u,COALESCE(SUM(read_at IS NULL AND type<>'activity'),0) AS al,COALESCE(SUM(read_at IS NULL AND type='activity'),0) AS ac FROM notifications WHERE account_id=? AND user_id=? AND channel='in_app'", [$a, $uid]);
    return ['unread' => (int)$r['u'], 'unread_alerts' => (int)$r['al'], 'unread_activity' => (int)$r['ac']];
  }
  public static function count(Request $r, array $u): array { return self::counts($u['account_id'], $u['id']); }

  public static function index(Request $r, array $u): array {
    $a = $u['account_id']; self::refresh($a); $q = $r->query; $w = ["account_id=?", "user_id=?", "channel='in_app'"]; $p = [$a, $u['id']];
    if (($q['kind'] ?? '') === 'alerts') $w[] = "type<>'activity'"; elseif (($q['kind'] ?? '') === 'activity') $w[] = "type='activity'";
    if (!empty($q['unread'])) $w[] = 'read_at IS NULL'; if (!empty($q['before'])) { $w[] = 'id<?'; $p[] = (int)$q['before']; }
    $lim = max(1, min(100, (int)($q['limit'] ?? 30)));
    $rows = Db::all('SELECT id,type,title,read_at,created_at FROM notifications WHERE ' . implode(' AND ', $w) . " ORDER BY id DESC LIMIT $lim", $p);
    foreach ($rows as &$x) { $x['id'] = (int)$x['id']; $x['route'] = NotificationService::ROUTES[$x['type']] ?? 'inicio'; $x['label'] = NotificationService::TYPES[$x['type']] ?? $x['type']; }
    return ['notifications' => $rows, 'has_more' => count($rows) === $lim] + self::counts($a, $u['id']);
  }
  public static function read(Request $r, array $u): array {
    $a = $u['account_id']; $b = $r->body;
    if (!empty($b['all'])) { $extra = ($b['kind'] ?? '') === 'alerts' ? " AND type<>'activity'" : (($b['kind'] ?? '') === 'activity' ? " AND type='activity'" : ''); Db::q("UPDATE notifications SET read_at=NOW() WHERE account_id=? AND user_id=? AND read_at IS NULL$extra", [$a, $u['id']]); }
    elseif (!empty($b['ids']) && is_array($b['ids'])) { $ids = array_map('intval', array_slice($b['ids'], 0, 200)); Db::q('UPDATE notifications SET read_at=NOW() WHERE account_id=? AND user_id=? AND read_at IS NULL AND id IN (' . implode(',', $ids) . ')', [$a, $u['id']]); }
    return self::counts($a, $u['id']);
  }
  public static function prefs(Request $r, array $u): array { $p = NotificationService::prefs($u['account_id'], $u['id']); return $p + ['labels' => NotificationService::TYPES]; }
  public static function savePrefs(Request $r, array $u): array {
    $t = is_array($r->body['types'] ?? null) ? $r->body['types'] : []; NotificationService::setPrefs($u['account_id'], $u['id'], $t, !empty($r->body['email'])); return self::prefs($r, $u);
  }
}
