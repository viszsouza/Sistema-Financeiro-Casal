<?php
namespace App\Core;
class Auth {
  /** Retorna o usuário logado + conta (tenant). O account_id SEMPRE vem daqui, nunca do cliente. */
  public static function require(): array {
    $uid = $_SESSION['uid'] ?? null;
    if (!$uid) throw new HttpError('Faça login para continuar.', 401);
    $u = self::load((int)$uid);
    if (!$u) { Session::destroy(); throw new HttpError('Faça login para continuar.', 401); }
    if (!$u['account_id']) throw new HttpError('Seu usuário não está vinculado a nenhuma conta.', 403);
    return $u;
  }
  public static function load(int $uid): ?array {
    $r = Db::one('SELECT u.id,u.name,u.email,u.phone,u.birth_date,u.avatar_path,u.email_verified_at,
                  a.id AS account_id,m.role,m.color,a.name AS account_name,a.currency,a.members_can_edit_shared,a.photo_path,a.is_demo
                  FROM users u LEFT JOIN account_members m ON m.user_id=u.id
                  LEFT JOIN accounts a ON a.id=m.account_id AND a.deleted_at IS NULL
                  WHERE u.id=? AND u.deleted_at IS NULL', [$uid]);
    return $r ? self::shape($r) : null;
  }
  public static function shape(array $r): array {
    return [
      'id' => (int)$r['id'], 'name' => $r['name'], 'email' => $r['email'], 'phone' => $r['phone'], 'birth_date' => $r['birth_date'],
      'avatar' => $r['avatar_path'] ? 'api/media/user/' . (int)$r['id'] . '?v=' . substr($r['avatar_path'], 0, 8) : null, 'email_verified' => $r['email_verified_at'] !== null,
      'account_id' => $r['account_id'] ? (int)$r['account_id'] : null, 'role' => $r['role'], 'color' => $r['color'], 'demo' => (bool)$r['is_demo'],
      'account' => $r['account_id'] ? ['name' => $r['account_name'], 'currency' => $r['currency'], 'members_can_edit_shared' => (bool)$r['members_can_edit_shared'], 'photo' => $r['photo_path'] ? 'api/media/account?v=' . substr($r['photo_path'], 0, 8) : null] : null,
    ];
  }
  public static function issueToken(int $userId, string $type, int $ttlMinutes): string {
    $raw = bin2hex(random_bytes(32));
    Db::q('UPDATE user_tokens SET used_at=NOW() WHERE user_id=? AND type=? AND used_at IS NULL', [$userId, $type]);
    Db::insert('user_tokens', ['user_id' => $userId, 'type' => $type, 'token_hash' => hash('sha256', $raw), 'expires_at' => date('Y-m-d H:i:s', time() + $ttlMinutes * 60)]);
    return $raw;
  }
  public static function consumeToken(string $raw, string $type): int {
    $t = Db::one('SELECT id,user_id FROM user_tokens WHERE token_hash=? AND type=? AND used_at IS NULL AND expires_at > NOW() FOR UPDATE', [hash('sha256', $raw), $type]);
    if (!$t) throw new HttpError('Link inválido ou expirado. Solicite um novo.', 400);
    Db::q('UPDATE user_tokens SET used_at=NOW() WHERE id=?', [$t['id']]);
    return (int)$t['user_id'];
  }
}
