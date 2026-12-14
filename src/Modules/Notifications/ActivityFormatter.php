<?php
namespace App\Modules\Notifications;
use App\Core\Db;

/** Transforma um registro de auditoria numa frase legível ("Maria adicionou uma despesa de R$ 89,90 — Alimentação."). */
class ActivityFormatter {
  const TYPE = ['expense' => ['uma despesa', 'a despesa'], 'income' => ['uma receita', 'a receita'], 'transfer' => ['uma transferência', 'a transferência'], 'investment' => ['um investimento', 'o investimento']];
  public static function money($c): string { return 'R$ ' . number_format(((int)$c) / 100, 2, ',', '.'); }
  public static function lookups(int $a): array {
    $u = []; foreach (Db::all('SELECT u.id,u.name FROM account_members m JOIN users u ON u.id=m.user_id WHERE m.account_id=?', [$a]) as $x) $u[(int)$x['id']] = explode(' ', trim($x['name']))[0];
    $c = []; foreach (Db::all('SELECT id,name FROM categories WHERE account_id=?', [$a]) as $x) $c[(int)$x['id']] = $x['name'];
    return ['users' => $u, 'cats' => $c];
  }
  /** @return array{text:string,amount:?int,kind:string}|null  kind: create|update|delete|info */
  public static function describe(array $log, array $lk): ?array {
    $who = $lk['users'][(int)$log['user_id']] ?? 'Alguém'; $old = $log['old_data'] ? json_decode($log['old_data'], true) : []; $new = $log['new_data'] ? json_decode($log['new_data'], true) : [];
    $e = $log['entity']; $a = $log['action']; $m = fn($v) => self::money($v); $T = fn($t) => self::TYPE[$t] ?? ['um lançamento', 'o lançamento'];
    $cat = fn($d) => !empty($d['category_id']) && isset($lk['cats'][(int)$d['category_id']]) ? ' — ' . $lk['cats'][(int)$d['category_id']] : '';
    $r = function (string $t, ?int $amt, string $k) { return ['text' => $t, 'amount' => $amt, 'kind' => $k]; };
    switch ("$e:$a") {
      case 'transaction:create': $t = $T($new['type'] ?? ''); return $r("$who adicionou {$t[0]} de " . $m($new['amount'] ?? 0) . $cat($new) . (!empty($new['description']) ? ' (' . $new['description'] . ')' : '') . '.', (int)($new['amount'] ?? 0), 'create');
      case 'transaction:update':
        if (isset($old['amount'], $new['amount']) && (int)$old['amount'] !== (int)$new['amount']) { $t = $T($new['type'] ?? $old['type'] ?? ''); return $r("$who alterou {$t[1]} " . ($new['description'] ?? '') . ' de ' . $m($old['amount']) . ' para ' . $m($new['amount']) . '.', (int)$new['amount'], 'update'); }
        if (isset($new['status'])) return $r("$who marcou um lançamento como " . ($new['status'] === 'paid' ? 'pago' : 'pendente') . '.', null, 'update');
        $t = $T($new['type'] ?? ''); return $r("$who editou {$t[1]} " . ($new['description'] ?? '') . '.', isset($new['amount']) ? (int)$new['amount'] : null, 'update');
      case 'transaction:delete': $t = $T($old['type'] ?? ''); return $r("$who excluiu {$t[1]} " . ($old['description'] ?? '') . (isset($old['amount']) ? ' (' . $m($old['amount']) . ')' : '') . '.', isset($old['amount']) ? (int)$old['amount'] : null, 'delete');
      case 'purchase:create': $n = (int)($new['installments'] ?? 1); return $r("$who registrou a compra " . ($new['description'] ?? '') . ($n > 1 ? " em {$n}x" : '') . ' de ' . $m($new['total'] ?? 0) . '.', (int)($new['total'] ?? 0), 'create');
      case 'purchase:delete': return $r("$who excluiu a compra " . ($old['description'] ?? '') . '.', isset($old['total']) ? (int)$old['total'] : null, 'delete');
      case 'invoice_payment:create': return $r("$who pagou a fatura " . ($new['card'] ?? '') . ' (' . $m($new['amount'] ?? 0) . ').', (int)($new['amount'] ?? 0), 'create');
      case 'investment_deposit:create': return $r("$who registrou um aporte de " . $m($new['amount'] ?? 0) . '.', (int)($new['amount'] ?? 0), 'create');
      case 'investment_withdrawal:create': return $r("$who registrou um resgate de " . $m($new['amount'] ?? 0) . '.', (int)($new['amount'] ?? 0), 'create');
      case 'investment:create': return $r("$who cadastrou o investimento " . ($new['name'] ?? '') . '.', null, 'create');
      case 'goal:create': return $r("$who criou a meta " . ($new['name'] ?? '') . '.', isset($new['target_amount']) ? (int)$new['target_amount'] : null, 'create');
      case 'goal_contribution:update': $d = (int)($new['current_amount'] ?? 0) - (int)($old['current_amount'] ?? 0); return $r("$who " . ($d >= 0 ? 'guardou ' : 'retirou ') . $m(abs($d)) . ' de uma meta.', abs($d), 'update');
      case 'debt_payment:create': return $r("$who pagou " . $m($new['amount'] ?? 0) . ' de uma dívida.', (int)($new['amount'] ?? 0), 'create');
      case 'debt:create': return $r("$who cadastrou a dívida " . ($new['creditor'] ?? '') . '.', null, 'create');
      case 'budget:create': case 'budget:update': return $r("$who definiu o orçamento de " . ($lk['cats'][(int)$log['entity_id']] ?? 'uma categoria') . ' em ' . $m($new['limit'] ?? 0) . '.', (int)($new['limit'] ?? 0), 'update');
      case 'recurring:create': return $r("$who criou a recorrência " . ($new['description'] ?? '') . '.', isset($new['amount']) ? (int)$new['amount'] : null, 'create');
      case 'member:create': return $r("$who entrou na conta.", null, 'info');
      case 'invitation:create': return $r("$who convidou " . ($new['email'] ?? 'alguém') . '.', null, 'info');
      case 'user:login': return $r("$who entrou no sistema.", null, 'info');
      case 'account:update': return $r("$who atualizou as configurações da conta.", null, 'update');
      case 'account:create': return $r("A conta foi criada por $who.", null, 'create');
    }
    return null;
  }
}
