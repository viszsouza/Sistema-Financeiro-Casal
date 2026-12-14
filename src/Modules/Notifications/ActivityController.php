<?php
namespace App\Modules\Notifications;
use App\Core\{Db, Request};

class ActivityController {
  /** Linha do tempo: quem fez o quê, quando e quanto. */
  public static function index(Request $r, array $u): array {
    $a = $u['account_id']; $lk = ActivityFormatter::lookups($a); $lim = max(1, min(60, (int)($r->query['limit'] ?? 30))); $before = (int)($r->query['before'] ?? 0); $user = (int)($r->query['user'] ?? 0); $out = []; $last = $before; $more = false;
    for ($round = 0; $round < 6 && count($out) < $lim; $round++) {
      $w = ['account_id=?']; $p = [$a]; if ($last) { $w[] = 'id<?'; $p[] = $last; } if ($user) { $w[] = 'user_id=?'; $p[] = $user; }
      $rows = Db::all('SELECT * FROM activity_logs WHERE ' . implode(' AND ', $w) . ' ORDER BY id DESC LIMIT 100', $p); if (!$rows) { $more = false; break; }
      foreach ($rows as $l) { $last = (int)$l['id']; $more = true; if ($l['action'] === 'login') continue; $d = ActivityFormatter::describe($l, $lk); if (!$d || $d['kind'] === 'info') continue;
        $out[] = ['id' => (int)$l['id'], 'text' => $d['text'], 'amount' => $d['amount'], 'kind' => $d['kind'], 'user_id' => (int)$l['user_id'], 'user_name' => $lk['users'][(int)$l['user_id']] ?? null, 'created_at' => $l['created_at']]; if (count($out) >= $lim) break; }
      if (count($rows) < 100) { $more = count($out) >= $lim && $last > 0; if (count($rows) < 100 && count($out) < $lim) $more = false; break; }
    }
    return ['activities' => $out, 'next_before' => $more && $out ? $last : null, 'members' => array_map(fn($id, $n) => ['id' => $id, 'name' => $n], array_keys($lk['users']), $lk['users'])];
  }
  /** Auditoria completa (administrador): inclui valores anteriores e novos. */
  public static function audit(Request $r, array $u): array {
    $a = $u['account_id']; $q = $r->query; $w = ['l.account_id=?']; $p = [$a]; $lim = max(1, min(100, (int)($q['limit'] ?? 50)));
    foreach (['entity' => 'l.entity', 'action' => 'l.action'] as $k => $col) if (!empty($q[$k]) && preg_match('/^[a-z_]{1,40}$/', $q[$k])) { $w[] = "$col=?"; $p[] = $q[$k]; }
    if (!empty($q['user'])) { $w[] = 'l.user_id=?'; $p[] = (int)$q['user']; } if (!empty($q['before'])) { $w[] = 'l.id<?'; $p[] = (int)$q['before']; }
    $rows = Db::all('SELECT l.id,l.action,l.entity,l.entity_id,l.old_data,l.new_data,l.ip,l.created_at,u.name AS user_name FROM activity_logs l LEFT JOIN users u ON u.id=l.user_id WHERE ' . implode(' AND ', $w) . " ORDER BY l.id DESC LIMIT $lim", $p);
    foreach ($rows as &$x) { $x['id'] = (int)$x['id']; $x['old_data'] = $x['old_data'] ? json_decode($x['old_data'], true) : null; $x['new_data'] = $x['new_data'] ? json_decode($x['new_data'], true) : null; }
    return ['logs' => $rows, 'next_before' => count($rows) === $lim ? (int)end($rows)['id'] : null];
  }
}
