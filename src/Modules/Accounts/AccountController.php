<?php
namespace App\Modules\Accounts;
use App\Core\{Audit, Auth, Db, Guard, HttpError, Mailer, Request, Session, Validator, Csrf};

class AccountController {
  const COLORS = ['#0F7B6C', '#E3A72F', '#7A5CC8'];

  public static function show(Request $r, array $u): array {
    return ['account' => $u['account'] + ['id' => $u['account_id']], 'members' => self::members($u['account_id'])];
  }

  public static function update(Request $r, array $u): array {
    $name = $r->str('name', 120); $cur = strtoupper($r->str('currency', 3)) ?: 'BRL';
    $can = !empty($r->body['members_can_edit_shared']) ? 1 : 0;
    (new Validator)->required('name', $name)->check();
    if (!in_array($cur, ['BRL', 'USD', 'EUR'], true)) throw new HttpError('Moeda não suportada.', 422, ['currency' => 'Moeda não suportada.']);
    Db::q('UPDATE accounts SET name=?,currency=?,members_can_edit_shared=? WHERE id=?', [$name, $cur, $can, $u['account_id']]);
    Audit::log($u['account_id'], $u['id'], 'update', 'account', $u['account_id'], $u['account'], ['name' => $name, 'currency' => $cur, 'members_can_edit_shared' => (bool)$can]);
    return ['account' => Auth::load($u['id'])['account']];
  }

  private static function members(int $aid): array {
    $rows = Db::all('SELECT u.id,u.name,u.email,u.avatar_path,m.role,m.color,m.joined_at FROM account_members m JOIN users u ON u.id=m.user_id WHERE m.account_id=? ORDER BY m.id', [$aid]);
    foreach ($rows as &$x) { $x['avatar'] = $x['avatar_path'] ? 'api/media/user/' . $x['id'] . '?v=' . substr($x['avatar_path'], 0, 8) : null; unset($x['avatar_path']); } return $rows;
  }
  public static function listMembers(Request $r, array $u): array { return ['members' => self::members($u['account_id'])]; }

  public static function setRole(Request $r, array $u): array {
    $id = (int)$r->params['id']; $role = $r->str('role', 10);
    if (!in_array($role, ['admin', 'member'], true)) throw new HttpError('Papel inválido.', 422);
    $m = Db::one('SELECT user_id,role FROM account_members WHERE user_id=? AND account_id=?', [$id, $u['account_id']]);   // tenant
    if (!$m) throw new HttpError('Membro não encontrado.', 404);
    if ($m['role'] === 'admin' && $role === 'member' && (int)Db::val("SELECT COUNT(*) FROM account_members WHERE account_id=? AND role='admin'", [$u['account_id']]) < 2)
      throw new HttpError('A conta precisa ter ao menos um administrador.', 409);
    Db::q('UPDATE account_members SET role=? WHERE user_id=? AND account_id=?', [$role, $id, $u['account_id']]);
    Audit::log($u['account_id'], $u['id'], 'update', 'member', $id, ['role' => $m['role']], ['role' => $role]);
    return ['members' => self::members($u['account_id'])];
  }

  public static function removeMember(Request $r, array $u): array {
    $id = (int)$r->params['id'];
    if ($id === $u['id']) throw new HttpError('Você não pode remover a si mesmo.', 409);
    $m = Db::one('SELECT user_id FROM account_members WHERE user_id=? AND account_id=?', [$id, $u['account_id']]);
    if (!$m) throw new HttpError('Membro não encontrado.', 404);
    Db::q('DELETE FROM account_members WHERE user_id=? AND account_id=?', [$id, $u['account_id']]);
    Audit::log($u['account_id'], $u['id'], 'delete', 'member', $id);
    return ['members' => self::members($u['account_id'])];
  }

  /* ---------- Convites ---------- */
  public static function listInvites(Request $r, array $u): array {
    return ['invitations' => Db::all('SELECT id,email,expires_at,created_at FROM invitations WHERE account_id=? AND accepted_at IS NULL AND expires_at>NOW() ORDER BY id DESC', [$u['account_id']])];
  }

  public static function invite(Request $r, array $u): array {
    Guard::notDemo($u);
    $email = strtolower($r->str('email', 190));
    (new Validator)->email('email', $email)->check();
    if (Db::val('SELECT id FROM users WHERE email=?', [$email])) throw new HttpError('Este e-mail já possui cadastro.', 409, ['email' => 'Este e-mail já possui cadastro.']);
    $raw = bin2hex(random_bytes(32));
    Db::tx(function () use ($u, $email, $raw) {
      Db::q('SELECT id FROM accounts WHERE id=? FOR UPDATE', [$u['account_id']]);                    // serializa convites concorrentes
      Db::q('DELETE FROM invitations WHERE account_id=? AND email=? AND accepted_at IS NULL', [$u['account_id'], $email]);
      $used = (int)Db::val('SELECT COUNT(*) FROM account_members WHERE account_id=?', [$u['account_id']])
            + (int)Db::val('SELECT COUNT(*) FROM invitations WHERE account_id=? AND accepted_at IS NULL AND expires_at>NOW()', [$u['account_id']]);
      if ($used >= cfg('max_members', 3)) throw new HttpError('A conta já atingiu o limite de 3 usuários (1 administrador + 2 convidados).', 409);
      $id = Db::insert('invitations', ['account_id' => $u['account_id'], 'email' => $email, 'token_hash' => hash('sha256', $raw), 'invited_by' => $u['id'],
        'expires_at' => date('Y-m-d H:i:s', time() + cfg('invite_ttl_days', 7) * 86400)]);
      Audit::log($u['account_id'], $u['id'], 'create', 'invitation', $id, null, ['email' => $email]);
    });
    $acc = htmlspecialchars($u['account']['name']); $who = htmlspecialchars($u['name']);
    Mailer::send($email, "$who convidou você para $acc", Mailer::layout('Você foi convidado(a)', "<p>$who convidou você para organizar as finanças em <b>$acc</b>.</p><p><a href=\"" . cfg('app_url') . "/?invite=$raw\">Aceitar convite</a></p><p>O convite vale por " . cfg('invite_ttl_days', 7) . ' dias.</p>'));
    return self::listInvites($r, $u);
  }

  public static function revoke(Request $r, array $u): array {
    $n = Db::q('DELETE FROM invitations WHERE id=? AND account_id=? AND accepted_at IS NULL', [(int)$r->params['id'], $u['account_id']])->rowCount();
    if (!$n) throw new HttpError('Convite não encontrado.', 404);
    Audit::log($u['account_id'], $u['id'], 'delete', 'invitation', (int)$r->params['id']);
    return self::listInvites($r, $u);
  }

  private static function findInvite(string $raw, bool $lock = false): array {
    $i = Db::one('SELECT i.*,a.name AS account_name FROM invitations i JOIN accounts a ON a.id=i.account_id WHERE i.token_hash=? AND i.accepted_at IS NULL AND i.expires_at>NOW()' . ($lock ? ' FOR UPDATE' : ''), [hash('sha256', $raw)]);
    if (!$i) throw new HttpError('Convite inválido ou expirado.', 404);
    return $i;
  }

  public static function previewInvite(Request $r): array {
    $i = self::findInvite((string)($r->query['token'] ?? ''));
    return ['account_name' => $i['account_name'], 'email' => $i['email']];
  }

  public static function acceptInvite(Request $r): array {
    $name = $r->str('name', 120); $pass = (string)($r->body['password'] ?? '');
    (new Validator)->required('name', $name)->password('password', $pass)->check();
    $uid = Db::tx(function () use ($r, $name, $pass) {
      $i = self::findInvite($r->str('token', 100), true);
      $aid = (int)$i['account_id'];
      Db::q('SELECT id FROM accounts WHERE id=? FOR UPDATE', [$aid]);
      $n = (int)Db::val('SELECT COUNT(*) FROM account_members WHERE account_id=?', [$aid]);
      if ($n >= cfg('max_members', 3)) throw new HttpError('Esta conta já atingiu o limite de usuários.', 409);
      if (Db::val('SELECT id FROM users WHERE email=?', [$i['email']])) throw new HttpError('Este e-mail já possui cadastro.', 409);
      $uid = Db::insert('users', ['name' => $name, 'email' => $i['email'], 'password_hash' => password_hash($pass, PASSWORD_DEFAULT), 'email_verified_at' => date('Y-m-d H:i:s')]);
      Db::insert('account_members', ['account_id' => $aid, 'user_id' => $uid, 'role' => 'member', 'color' => self::COLORS[$n] ?? '#5B6B8C']);
      Db::q('UPDATE invitations SET accepted_at=NOW() WHERE id=?', [$i['id']]);
      Audit::log($aid, $uid, 'create', 'member', $uid, null, ['via' => 'invitation']);
      return $uid;
    });
    Session::login($uid);
    return ['csrf' => Csrf::token(), 'user' => Auth::load($uid)];
  }
}
