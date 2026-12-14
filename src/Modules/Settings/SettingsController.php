<?php
namespace App\Modules\Settings;
use App\Core\{Audit, Auth, Db, Guard, HttpError, Request, Session, Uploads};

class SettingsController {
  /* ---------- Fotos (usuário e casal) ---------- */
  private static function media(string $col, string $table, int $id): ?string { $n = Db::val("SELECT $col FROM $table WHERE id=?", [$id]); return $n ?: null; }
  public static function mediaUser(Request $r, array $u): never {
    $id = (int)$r->params['id']; Guard::member($id, $u['account_id'], 'id');
    $n = self::media('avatar_path', 'users', $id); if (!$n) throw new HttpError('Sem foto.', 404); Uploads::send(Uploads::dir('avatars') . '/' . $n, 'image/jpeg', 'avatar.jpg');
  }
  public static function mediaAccount(Request $r, array $u): never {
    $n = self::media('photo_path', 'accounts', $u['account_id']); if (!$n) throw new HttpError('Sem foto.', 404); Uploads::send(Uploads::dir('avatars') . '/' . $n, 'image/jpeg', 'casal.jpg');
  }
  private static function replace(string $table, string $col, int $id, ?string $new): void {
    $old = self::media($col, $table, $id); Db::q("UPDATE `$table` SET `$col`=? WHERE id=?", [$new, $id]); if ($old && is_file($p = Uploads::dir('avatars') . '/' . $old)) @unlink($p);
  }
  public static function setAvatar(Request $r, array $u): array { Guard::notDemo($u); $n = Uploads::avatar('file', 'avatars'); self::replace('users', 'avatar_path', $u['id'], $n); Audit::log($u['account_id'], $u['id'], 'update', 'user', $u['id'], null, ['avatar' => true]); return ['user' => Auth::load($u['id'])]; }
  public static function delAvatar(Request $r, array $u): array { self::replace('users', 'avatar_path', $u['id'], null); return ['user' => Auth::load($u['id'])]; }
  public static function setPhoto(Request $r, array $u): array { Guard::notDemo($u); $n = Uploads::avatar('file', 'avatars'); self::replace('accounts', 'photo_path', $u['account_id'], $n); Audit::log($u['account_id'], $u['id'], 'update', 'account', $u['account_id'], null, ['photo' => true]); return ['user' => Auth::load($u['id'])]; }
  public static function delPhoto(Request $r, array $u): array { self::replace('accounts', 'photo_path', $u['account_id'], null); return ['user' => Auth::load($u['id'])]; }

  /* ---------- Segurança ---------- */
  public static function security(Request $r, array $u): array {
    $logins = Db::all("SELECT ip,created_at FROM activity_logs WHERE account_id=? AND user_id=? AND action='login' ORDER BY id DESC LIMIT 8", [$u['account_id'], $u['id']]);
    return ['email' => $u['email'], 'email_verified' => $u['email_verified'], 'last_login_at' => Db::val('SELECT last_login_at FROM users WHERE id=?', [$u['id']]), 'recent_logins' => $logins];
  }

  /* ---------- Dados financeiros: exportar tudo e excluir a conta ---------- */
  public static function export(Request $r, array $u): never {
    $a = $u['account_id']; $t = fn($sql) => Db::all($sql, [$a]);
    $data = ['exported_at' => date('c'), 'account' => Db::one('SELECT id,name,currency,created_at FROM accounts WHERE id=?', [$a]),
      'members' => $t('SELECT u.name,u.email,m.role FROM account_members m JOIN users u ON u.id=m.user_id WHERE m.account_id=?'),
      'categories' => $t('SELECT * FROM categories WHERE account_id=?'), 'subcategories' => $t('SELECT * FROM subcategories WHERE account_id=?'), 'bank_accounts' => $t('SELECT * FROM bank_accounts WHERE account_id=?'),
      'credit_cards' => $t('SELECT * FROM credit_cards WHERE account_id=?'), 'transactions' => $t('SELECT * FROM transactions WHERE account_id=?'), 'transaction_splits' => $t('SELECT * FROM transaction_splits WHERE account_id=?'),
      'installments' => $t('SELECT * FROM installments WHERE account_id=?'), 'recurring' => $t('SELECT * FROM recurring_transactions WHERE account_id=?'), 'investments' => $t('SELECT * FROM investments WHERE account_id=?'),
      'investment_transactions' => $t('SELECT * FROM investment_transactions WHERE account_id=?'), 'goals' => $t('SELECT * FROM goals WHERE account_id=?'), 'goal_contributions' => $t('SELECT * FROM goal_contributions WHERE account_id=?'),
      'budgets' => $t('SELECT * FROM budgets WHERE account_id=?'), 'debts' => $t('SELECT * FROM debts WHERE account_id=?'), 'debt_payments' => $t('SELECT * FROM debt_payments WHERE account_id=?')];
    Audit::log($a, $u['id'], 'create', 'data_export', null, null, ['rows' => array_sum(array_map(fn($v) => is_array($v) ? count($v) : 0, $data))]);
    header('Content-Type: application/json; charset=utf-8'); header('Content-Disposition: attachment; filename="financas-a-dois-' . date('Y-m-d') . '.json"'); header('Cache-Control: no-store');
    echo json_encode($data, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT); exit;
  }
  /** Exclusão da conta do casal (administrador): exige a senha e a palavra EXCLUIR. Os dados ficam marcados como excluídos. */
  public static function deleteAccount(Request $r, array $u): array {
    Guard::notDemo($u);
    if (!password_verify((string)($r->body['password'] ?? ''), (string)Db::val('SELECT password_hash FROM users WHERE id=?', [$u['id']]))) throw new HttpError('Senha incorreta.', 422, ['password' => 'Senha incorreta.']);
    if (trim((string)($r->body['confirm'] ?? '')) !== 'EXCLUIR') throw new HttpError('Digite EXCLUIR para confirmar.', 422, ['confirm' => 'Digite EXCLUIR para confirmar.']);
    Audit::log($u['account_id'], $u['id'], 'delete', 'account', $u['account_id'], ['name' => $u['account']['name']]);
    Db::q('UPDATE accounts SET deleted_at=NOW() WHERE id=?', [$u['account_id']]); Session::destroy(); return ['ok' => true];
  }
}
