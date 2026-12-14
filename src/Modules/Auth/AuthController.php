<?php
namespace App\Modules\Auth;
use App\Core\{Auth, Audit, Csrf, Db, Guard, HttpError, Mailer, RateLimiter, Request, Session, Validator};
use App\Modules\Accounts\DefaultCategories;

class AuthController {
  public static function session(Request $r): array {
    $uid = $_SESSION['uid'] ?? null; $user = $uid ? Auth::load((int)$uid) : null;
    if ($user && $user['account_id'] && ($_SESSION['rec_day'] ?? '') !== date('Y-m-d')) {   // recorrências: 1x por dia por sessão (o cron faz o mesmo)
      \App\Modules\Recurring\RecurringService::generate($user['account_id']); $_SESSION['rec_day'] = date('Y-m-d');
    }
    if ($user && $user['account_id']) { \App\Modules\Notifications\NotificationController::refresh($user['account_id'], 600); $user['unread'] = (int)\App\Core\Db::val("SELECT COUNT(*) FROM notifications WHERE account_id=? AND user_id=? AND channel='in_app' AND read_at IS NULL", [$user['account_id'], $user['id']]); }
    return ['csrf' => Csrf::token(), 'user' => $user];
  }

  public static function register(Request $r): array {
    if (RateLimiter::tooMany('register:' . $r->ip(), (int)(cfg('limits')['register'] ?? 10), 60)) throw new HttpError('Muitas tentativas. Aguarde um pouco.', 429);
    RateLimiter::hit('register:' . $r->ip());
    $name = $r->str('name', 120); $email = strtolower($r->str('email', 190)); $pass = (string)($r->body['password'] ?? '');
    $acc = $r->str('account_name', 120);
    (new Validator)->required('name', $name)->email('email', $email)->password('password', $pass)->check();
    if (Db::val('SELECT id FROM users WHERE email=?', [$email])) throw new HttpError('Este e-mail já está cadastrado.', 422, ['email' => 'Este e-mail já está cadastrado.']);
    $uid = Db::tx(function () use ($name, $email, $pass, $acc) {
      $uid = Db::insert('users', ['name' => $name, 'email' => $email, 'password_hash' => password_hash($pass, PASSWORD_DEFAULT)]);
      $aid = Db::insert('accounts', ['name' => $acc ?: "Casal de $name", 'created_by' => $uid]);
      Db::insert('account_members', ['account_id' => $aid, 'user_id' => $uid, 'role' => 'admin', 'color' => '#0F7B6C']);
      DefaultCategories::seed($aid, $uid);
      Audit::log($aid, $uid, 'create', 'account', $aid, null, ['name' => $acc ?: "Casal de $name"]);
      return $uid;
    });
    self::sendVerification($uid, $email, $name);
    Session::login($uid);
    return ['csrf' => Csrf::token(), 'user' => Auth::load($uid)];
  }

  private static function sendVerification(int $uid, string $email, string $name): void {
    $t = Auth::issueToken($uid, 'verify_email', 60 * 48);
    $url = cfg('app_url') . '/?verify=' . $t;
    Mailer::send($email, 'Confirme seu e-mail', Mailer::layout('Confirme seu e-mail', '<p>Olá, ' . htmlspecialchars($name) . '! Confirme seu e-mail para proteger sua conta.</p><p><a href="' . $url . '">Confirmar e-mail</a></p><p>O link vale por 48 horas.</p>'));
  }

  public static function login(Request $r): array {
    $email = strtolower($r->str('email', 190)); $pass = (string)($r->body['password'] ?? '');
    $b1 = 'login:' . $email . '|' . $r->ip(); $b2 = 'login-ip:' . $r->ip();
    if (RateLimiter::tooMany($b1, 5, 15) || RateLimiter::tooMany($b2, 30, 15)) throw new HttpError('Muitas tentativas de login. Tente novamente em 15 minutos.', 429);
    $u = Db::one('SELECT id,password_hash FROM users WHERE email=? AND deleted_at IS NULL', [$email]);
    $ok = password_verify($pass, $u['password_hash'] ?? '$2y$10$usesomesillystringforsaltuQ8kF0m0f0j8Q3q5r5a5v5v5v5v5v5');
    if (!$u || !$ok) { RateLimiter::hit($b1); RateLimiter::hit($b2); throw new HttpError('E-mail ou senha incorretos.', 401); }
    RateLimiter::clear($b1);
    if (password_needs_rehash($u['password_hash'], PASSWORD_DEFAULT)) Db::q('UPDATE users SET password_hash=? WHERE id=?', [password_hash($pass, PASSWORD_DEFAULT), $u['id']]);
    Db::q('UPDATE users SET last_login_at=NOW() WHERE id=?', [$u['id']]);
    Session::login((int)$u['id']);
    $user = Auth::load((int)$u['id']);
    if ($user['account_id']) Audit::log($user['account_id'], $user['id'], 'login', 'user', $user['id']);
    return ['csrf' => Csrf::token(), 'user' => $user];
  }

  /** Cria um casal fictício descartável (24 h) e entra nele. Limitado por IP. */
  public static function demo(Request $r): array {
    if (RateLimiter::tooMany('demo:' . $r->ip(), (int)(cfg('limits')['demo'] ?? 5), 60)) throw new HttpError('Muitas demonstrações criadas. Tente novamente mais tarde.', 429);
    RateLimiter::hit('demo:' . $r->ip()); \App\Modules\Accounts\DemoSeeder::purge(24);
    $email = 'demo-' . bin2hex(random_bytes(5)) . '@demo.invalid'; \App\Modules\Accounts\DemoSeeder::create($email, bin2hex(random_bytes(12)));
    $uid = (int)Db::val('SELECT id FROM users WHERE email=?', [$email]); Session::login($uid); return ['csrf' => Csrf::token(), 'user' => Auth::load($uid)];
  }

  public static function logout(Request $r, array $u): array { Audit::log($u['account_id'], $u['id'], 'logout', 'user', $u['id']); Session::destroy(); return ['ok' => true]; }

  public static function forgot(Request $r): array {
    $email = strtolower($r->str('email', 190));
    if (RateLimiter::tooMany('forgot:' . $r->ip(), 5, 60)) throw new HttpError('Muitas solicitações. Tente mais tarde.', 429);
    RateLimiter::hit('forgot:' . $r->ip());
    $u = Db::one('SELECT id,name FROM users WHERE email=? AND deleted_at IS NULL', [$email]);
    if ($u) {
      $t = Auth::issueToken((int)$u['id'], 'reset_password', 60);
      Mailer::send($email, 'Redefinição de senha', Mailer::layout('Redefinir senha', '<p>Recebemos um pedido para redefinir sua senha.</p><p><a href="' . cfg('app_url') . '/?reset=' . $t . '">Criar nova senha</a></p><p>O link vale por 1 hora. Se não foi você, ignore este e-mail.</p>'));
    }
    return ['ok' => true, 'message' => 'Se o e-mail estiver cadastrado, enviaremos um link de redefinição.'];   // resposta neutra (anti-enumeração)
  }

  public static function reset(Request $r): array {
    $pass = (string)($r->body['password'] ?? '');
    (new Validator)->password('password', $pass)->check();
    Db::tx(function () use ($r, $pass) {
      $uid = Auth::consumeToken($r->str('token', 100), 'reset_password');
      Db::q('UPDATE users SET password_hash=? WHERE id=?', [password_hash($pass, PASSWORD_DEFAULT), $uid]);
    });
    return ['ok' => true];
  }

  public static function verifyEmail(Request $r): array {
    Db::tx(function () use ($r) {
      $uid = Auth::consumeToken($r->str('token', 100), 'verify_email');
      Db::q('UPDATE users SET email_verified_at=COALESCE(email_verified_at,NOW()) WHERE id=?', [$uid]);
    });
    return ['ok' => true];
  }

  public static function resendVerification(Request $r, array $u): array {
    Guard::notDemo($u);
    if ($u['email_verified']) return ['ok' => true];
    if (RateLimiter::tooMany('resend:' . $u['id'], 3, 60)) throw new HttpError('Aguarde antes de pedir outro e-mail.', 429);
    RateLimiter::hit('resend:' . $u['id']);
    self::sendVerification($u['id'], $u['email'], $u['name']);
    return ['ok' => true];
  }

  public static function changePassword(Request $r, array $u): array {
    Guard::notDemo($u);
    if (RateLimiter::tooMany('pwd:' . $u['id'], 5, 15)) throw new HttpError('Muitas tentativas. Aguarde alguns minutos.', 429);
    $cur = (string)($r->body['current_password'] ?? ''); $new = (string)($r->body['new_password'] ?? '');
    (new Validator)->password('new_password', $new)->check();
    $hash = Db::val('SELECT password_hash FROM users WHERE id=?', [$u['id']]);
    if (!password_verify($cur, $hash)) { RateLimiter::hit('pwd:' . $u['id']); throw new HttpError('Senha atual incorreta.', 422, ['current_password' => 'Senha atual incorreta.']); }
    Db::q('UPDATE users SET password_hash=? WHERE id=?', [password_hash($new, PASSWORD_DEFAULT), $u['id']]);
    Audit::log($u['account_id'], $u['id'], 'update', 'user_password', $u['id']);
    session_regenerate_id(true);
    return ['ok' => true];
  }

  public static function profile(Request $r, array $u): array { return ['user' => $u]; }

  public static function updateProfile(Request $r, array $u): array {
    $name = $r->str('name', 120); $phone = $r->str('phone', 30) ?: null; $bd = $r->str('birth_date', 10) ?: null;
    (new Validator)->required('name', $name)->date('birth_date', (string)$bd)->check();
    Db::q('UPDATE users SET name=?,phone=?,birth_date=? WHERE id=?', [$name, $phone, $bd, $u['id']]);
    Audit::log($u['account_id'], $u['id'], 'update', 'user', $u['id'], ['name' => $u['name'], 'phone' => $u['phone'], 'birth_date' => $u['birth_date']], ['name' => $name, 'phone' => $phone, 'birth_date' => $bd]);
    return ['user' => Auth::load($u['id'])];
  }
}
