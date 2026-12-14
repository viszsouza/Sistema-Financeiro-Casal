<?php
namespace App\Core;
/** Garante que ids vindos do cliente pertencem à conta (tenant) e à permissão do usuário. */
class Guard {
  const TABLES = ['categories', 'subcategories', 'bank_accounts', 'credit_cards'];
  public static function ref(string $table, $id, int $aid, string $field, string $label): ?int {
    if ($id === null || $id === '' || $id === 0 || $id === '0') return null;
    if (!in_array($table, self::TABLES, true)) throw new \LogicException('tabela inválida');
    if (!Db::val("SELECT id FROM `$table` WHERE id=? AND account_id=? AND deleted_at IS NULL", [(int)$id, $aid]))
      throw new HttpError("$label não encontrada.", 422, [$field => "$label não encontrada."]);
    return (int)$id;
  }
  public static function member($uid, int $aid, string $field = 'responsible_user_id'): int {
    if (!Db::val('SELECT user_id FROM account_members WHERE user_id=? AND account_id=?', [(int)$uid, $aid]))
      throw new HttpError('Pessoa não pertence a esta conta.', 422, [$field => 'Pessoa não pertence a esta conta.']);
    return (int)$uid;
  }
  /** Admin edita tudo; membro edita o que criou (e o compartilhado, se a conta permitir). */
  public static function canModify(array $row, array $u): bool {
    return $u['role'] === 'admin' || (int)$row['created_by'] === $u['id'] || (($row['scope'] ?? '') === 'shared' && $u['account']['members_can_edit_shared']);
  }
  /** Valor monetário em centavos (inteiro). */
  public static function cents($v, string $field, string $label, bool $allowZero = false): int {
    if (!is_numeric($v) || (int)$v != $v || $v < 0 || (!$allowZero && (int)$v === 0) || $v > 1e12) throw new HttpError("$label inválido.", 422, [$field => "$label inválido."]);
    return (int)$v;
  }
  public static function fail(string $field, string $msg): never { throw new HttpError($msg, 422, [$field => $msg]); }
  /** Bloqueia ações sensíveis na conta de demonstração (e-mails, arquivos, senha, exclusão). */
  public static function notDemo(array $u): void { if (!empty($u['demo'])) throw new HttpError('Indisponível na conta de demonstração.', 403); }
  public static function date(string $v): bool { $d = \DateTime::createFromFormat('Y-m-d', $v); return $d && $d->format('Y-m-d') === $v; }
}
