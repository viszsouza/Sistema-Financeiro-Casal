<?php
namespace App\Modules\Transactions;
use App\Core\{Audit, Db, Guard, HttpError, Request, Uploads};

/** Comprovantes dos lançamentos (PDF ou imagem, até 5 MB, no máximo 5 por lançamento). */
class AttachmentController {
  const MAX = 5 * 1048576, LIMIT = 5;
  private static function tx(int $id, array $u, bool $edit): array {
    $t = Db::one('SELECT id,created_by,scope,description FROM transactions WHERE id=? AND account_id=? AND deleted_at IS NULL', [$id, $u['account_id']]); if (!$t) throw new HttpError('Lançamento não encontrado.', 404);
    if ($edit && !Guard::canModify($t, $u)) throw new HttpError('Você só pode anexar a lançamentos que criou.', 403); return $t;
  }
  public static function index(Request $r, array $u): array {
    self::tx((int)$r->params['id'], $u, false);
    return ['attachments' => Db::all('SELECT id,original_name,mime,size_bytes,created_at FROM attachments WHERE account_id=? AND transaction_id=? AND deleted_at IS NULL ORDER BY id', [$u['account_id'], (int)$r->params['id']])];
  }
  public static function store(Request $r, array $u): array {
    Guard::notDemo($u);
    $id = (int)$r->params['id']; $t = self::tx($id, $u, true);
    if ((int)Db::val('SELECT COUNT(*) FROM attachments WHERE account_id=? AND transaction_id=? AND deleted_at IS NULL', [$u['account_id'], $id]) >= self::LIMIT) throw new HttpError('Limite de ' . self::LIMIT . ' anexos por lançamento.', 422);
    $orig = mb_substr(basename((string)($_FILES['file']['name'] ?? 'arquivo')), 0, 190); [$name, $mime, $size] = Uploads::store('file', Uploads::DOC, self::MAX, (string)$u['account_id']);
    $aid = Db::insert('attachments', ['account_id' => $u['account_id'], 'transaction_id' => $id, 'original_name' => $orig, 'stored_name' => $name, 'mime' => $mime, 'size_bytes' => $size, 'uploaded_by' => $u['id']]);
    Audit::log($u['account_id'], $u['id'], 'create', 'attachment', $aid, null, ['transaction_id' => $id, 'name' => $orig]); return self::index($r, $u);
  }
  private static function find(int $id, array $u): array { $x = Db::one('SELECT * FROM attachments WHERE id=? AND account_id=? AND deleted_at IS NULL', [$id, $u['account_id']]); if (!$x) throw new HttpError('Anexo não encontrado.', 404); return $x; }
  public static function download(Request $r, array $u): never { $x = self::find((int)$r->params['id'], $u); Uploads::send(Uploads::dir((string)$u['account_id']) . '/' . $x['stored_name'], $x['mime'], $x['original_name'], $x['mime'] !== 'application/pdf' || empty($r->query['download'])); }
  public static function destroy(Request $r, array $u): array {
    $x = self::find((int)$r->params['id'], $u); self::tx((int)$x['transaction_id'], $u, true);
    Db::q('UPDATE attachments SET deleted_at=NOW() WHERE id=?', [$x['id']]); @unlink(Uploads::dir((string)$u['account_id']) . '/' . $x['stored_name']);
    Audit::log($u['account_id'], $u['id'], 'delete', 'attachment', (int)$x['id'], ['name' => $x['original_name']]); $r->params['id'] = $x['transaction_id']; return self::index($r, $u);
  }
}
