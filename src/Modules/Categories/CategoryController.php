<?php
namespace App\Modules\Categories;
use App\Core\{Audit, Db, Guard, HttpError, Request, Validator};

class CategoryController {
  const KINDS = ['expense', 'income', 'investment'];
  const GROUPS = ['essential', 'personal', 'leisure', 'investment', 'reserve', 'debt'];

  public static function index(Request $r, array $u): array {
    $cats = Db::all('SELECT id,name,kind,budget_group,icon FROM categories WHERE account_id=? AND deleted_at IS NULL ORDER BY kind,name', [$u['account_id']]);
    $subs = Db::all('SELECT id,category_id,name FROM subcategories WHERE account_id=? AND deleted_at IS NULL ORDER BY name', [$u['account_id']]);
    foreach ($cats as &$c) $c['subcategories'] = array_values(array_filter($subs, fn($s) => $s['category_id'] == $c['id']));
    return ['categories' => $cats];
  }

  private static function data(Request $r): array {
    $name = $r->str('name', 80); $kind = $r->str('kind', 12) ?: 'expense'; $g = $r->str('budget_group', 12) ?: null; $icon = $r->str('icon', 40) ?: null;
    (new Validator)->required('name', $name)->check();
    if (!in_array($kind, self::KINDS, true)) throw new HttpError('Tipo inválido.', 422, ['kind' => 'Tipo inválido.']);
    if ($g !== null && !in_array($g, self::GROUPS, true)) throw new HttpError('Grupo inválido.', 422, ['budget_group' => 'Grupo inválido.']);
    return ['name' => $name, 'kind' => $kind, 'budget_group' => $g, 'icon' => $icon];
  }

  public static function store(Request $r, array $u): array {
    $d = self::data($r);
    $id = Db::insert('categories', $d + ['account_id' => $u['account_id'], 'created_by' => $u['id']]);
    Audit::log($u['account_id'], $u['id'], 'create', 'category', $id, null, $d);
    return self::index($r, $u);
  }

  public static function update(Request $r, array $u): array {
    $id = (int)$r->params['id'];
    $old = Db::one('SELECT name,kind,budget_group,icon FROM categories WHERE id=? AND account_id=? AND deleted_at IS NULL', [$id, $u['account_id']]);
    if (!$old) throw new HttpError('Categoria não encontrada.', 404);
    $d = self::data($r);
    Db::q('UPDATE categories SET name=?,kind=?,budget_group=?,icon=?,updated_by=? WHERE id=? AND account_id=?', [$d['name'], $d['kind'], $d['budget_group'], $d['icon'], $u['id'], $id, $u['account_id']]);
    Audit::log($u['account_id'], $u['id'], 'update', 'category', $id, $old, $d);
    return self::index($r, $u);
  }

  public static function destroy(Request $r, array $u): array {
    $id = (int)$r->params['id'];
    $n = Db::q('UPDATE categories SET deleted_at=NOW(),updated_by=? WHERE id=? AND account_id=? AND deleted_at IS NULL', [$u['id'], $id, $u['account_id']])->rowCount();
    if (!$n) throw new HttpError('Categoria não encontrada.', 404);
    Db::q('UPDATE subcategories SET deleted_at=NOW() WHERE category_id=? AND account_id=?', [$id, $u['account_id']]);
    Audit::log($u['account_id'], $u['id'], 'delete', 'category', $id);   // lançamentos antigos mantêm o vínculo (histórico)
    return self::index($r, $u);
  }

  public static function storeSub(Request $r, array $u): array {
    $cid = Guard::ref('categories', $r->params['id'], $u['account_id'], 'category_id', 'Categoria');
    $name = $r->str('name', 80); (new Validator)->required('name', $name)->check();
    $id = Db::insert('subcategories', ['account_id' => $u['account_id'], 'category_id' => $cid, 'name' => $name]);
    Audit::log($u['account_id'], $u['id'], 'create', 'subcategory', $id, null, ['name' => $name, 'category_id' => $cid]);
    return self::index($r, $u);
  }

  public static function updateSub(Request $r, array $u): array {
    $id = (int)$r->params['id']; $name = $r->str('name', 80); (new Validator)->required('name', $name)->check();
    $old = Db::val('SELECT name FROM subcategories WHERE id=? AND account_id=? AND deleted_at IS NULL', [$id, $u['account_id']]);
    if ($old === null) throw new HttpError('Subcategoria não encontrada.', 404);
    Db::q('UPDATE subcategories SET name=? WHERE id=? AND account_id=?', [$name, $id, $u['account_id']]);
    Audit::log($u['account_id'], $u['id'], 'update', 'subcategory', $id, ['name' => $old], ['name' => $name]);
    return self::index($r, $u);
  }

  public static function destroySub(Request $r, array $u): array {
    $id = (int)$r->params['id'];
    if (!Db::q('UPDATE subcategories SET deleted_at=NOW() WHERE id=? AND account_id=? AND deleted_at IS NULL', [$id, $u['account_id']])->rowCount()) throw new HttpError('Subcategoria não encontrada.', 404);
    Audit::log($u['account_id'], $u['id'], 'delete', 'subcategory', $id);
    return self::index($r, $u);
  }
}
