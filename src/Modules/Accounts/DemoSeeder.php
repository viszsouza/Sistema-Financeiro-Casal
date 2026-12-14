<?php
namespace App\Modules\Accounts;
use App\Core\{Db, Audit};
use App\Modules\Cards\Invoice;
use App\Modules\Transactions\TransactionController as T;
use DateTimeImmutable as D;

/** Cria um casal fictício (João e Maria) com ~7 meses de movimentação, cartão, parcelas e investimentos. Usado na conta de demonstração. */
class DemoSeeder {
  /** Apaga contas de demonstração antigas (e os usuários fictícios delas), exceto as marcadas com --keep. */
  public static function purge(int $hours = 24): int {
    $n = 0; foreach (Db::all('SELECT id FROM accounts WHERE is_demo=1 AND created_at < (NOW() - INTERVAL ? HOUR) AND (settings IS NULL OR JSON_EXTRACT(settings, \'$.demo_keep\') IS NULL)', [$hours]) as $a) {
      $users = array_column(Db::all('SELECT user_id FROM account_members WHERE account_id=?', [$a['id']]), 'user_id');
      Db::q('DELETE FROM accounts WHERE id=?', [$a['id']]); foreach ($users as $uid) Db::q("DELETE FROM users WHERE id=? AND email LIKE '%@demo.invalid'", [$uid]); $n++;
    } return $n;
  }
  public static function create(string $email, string $password): int {
    mt_srand(7); $today = date('Y-m-d');
    return Db::tx(function () use ($email, $password, $today) {
      $joao = Db::insert('users', ['name' => 'João', 'email' => $email, 'password_hash' => password_hash($password, PASSWORD_DEFAULT), 'email_verified_at' => date('Y-m-d H:i:s')]);
      $acc = Db::insert('accounts', ['name' => 'João e Maria (demonstração)', 'created_by' => $joao, 'is_demo' => 1]);
      Db::insert('account_members', ['account_id' => $acc, 'user_id' => $joao, 'role' => 'admin', 'color' => '#0F7B6C']);
      $maria = Db::insert('users', ['name' => 'Maria', 'email' => 'maria.' . $email, 'password_hash' => password_hash(bin2hex(random_bytes(8)), PASSWORD_DEFAULT), 'email_verified_at' => date('Y-m-d H:i:s')]);
      Db::insert('account_members', ['account_id' => $acc, 'user_id' => $maria, 'role' => 'member', 'color' => '#E3A72F']);
      DefaultCategories::seed($acc, $joao);
      $cat = []; foreach (Db::all('SELECT id,name FROM categories WHERE account_id=?', [$acc]) as $c) $cat[$c['name']] = (int)$c['id'];
      $bj = Db::insert('bank_accounts', ['account_id' => $acc, 'name' => 'Nubank João', 'bank' => 'Nubank', 'opening_balance' => 350000, 'owner_user_id' => $joao, 'created_by' => $joao]);
      $bm = Db::insert('bank_accounts', ['account_id' => $acc, 'name' => 'Itaú Maria', 'bank' => 'Itaú', 'opening_balance' => 280000, 'owner_user_id' => $maria, 'created_by' => $maria]);
      $bc = Db::insert('bank_accounts', ['account_id' => $acc, 'name' => 'Conta conjunta', 'type' => 'checking', 'opening_balance' => 150000, 'is_shared' => 1, 'created_by' => $joao]);
      $card = Db::insert('credit_cards', ['account_id' => $acc, 'name' => 'Nubank João', 'bank' => 'Nubank', 'brand' => 'Mastercard', 'credit_limit' => 1200000, 'closing_day' => 10, 'due_day' => 17, 'owner_user_id' => $joao, 'created_by' => $joao]);
      $mk = function (string $type, string $desc, int $amt, string $date, ?string $catName, int $who, string $scope, ?int $bank, array $extra = []) use ($acc, $joao, $today) {
        $id = Db::insert('transactions', array_merge(['account_id' => $acc, 'type' => $type, 'description' => $desc, 'amount' => $amt, 'date' => $date, 'category_id' => $catName ? $GLOBALS['__demo_cat'][$catName] : null, 'responsible_user_id' => $who,
          'scope' => $scope, 'bank_account_id' => $bank, 'status' => $date <= $today ? 'paid' : 'pending', 'created_by' => $who], $extra));
        if ($scope === 'shared') foreach (T::splits($amt, ['mode' => 'equal'], 'shared', $acc) as $s) Db::insert('transaction_splits', ['account_id' => $acc, 'transaction_id' => $id, 'user_id' => $s['user_id'], 'amount' => $s['amount'], 'percent' => $s['percent']]);
        return $id;
      };
      $GLOBALS['__demo_cat'] = $cat; $rnd = fn($a, $b) => mt_rand($a, $b) * 100 + mt_rand(0, 99);
      for ($o = -5; $o <= 1; $o++) {
        $m = (new D('first day of this month'))->modify("$o months"); $d = fn(int $day) => $m->setDate((int)$m->format('Y'), (int)$m->format('n'), min($day, (int)$m->format('t')))->format('Y-m-d');
        $mk('income', 'Salário João', 500000, $d(5), 'Salário', $joao, 'individual', $bj);
        $mk('income', 'Salário Maria', 400000, $d(10), 'Salário', $maria, 'individual', $bm);
        if ($o % 3 === 0) $mk('income', 'Freelance site', $rnd(6, 15) * 10, $d(20), 'Freelance', $joao, 'individual', $bj);
        $mk('expense', 'Aluguel', 180000, $d(8), 'Moradia', $joao, 'shared', $bc);
        $mk('expense', 'Condomínio', 38000, $d(8), 'Moradia', $joao, 'shared', $bc);
        $mk('expense', 'Energia', $rnd(160, 260), $d(12), 'Moradia', $maria, 'shared', $bc);
        $mk('expense', 'Internet', 12000, $d(15), 'Moradia', $joao, 'shared', $bc);
        $mk('expense', 'Streaming', 3990, $d(18), 'Assinaturas', $maria, 'shared', $bm);
        $mk('expense', 'Academia', 9900, $d(6), 'Assinaturas', $joao, 'individual', $bj);
        $mk('expense', 'Plano de saúde', 42000, $d(9), 'Saúde', $maria, 'individual', $bm);
        foreach ([3, 10, 17, 24] as $k) $mk('expense', 'Mercado', $rnd(180, 420), $d($k), 'Alimentação', $k % 2 ? $maria : $joao, 'shared', $bc);
        foreach ([7, 14, 21, 27] as $k) $mk('expense', $k % 2 ? 'Restaurante' : 'Delivery', $rnd(60, 190), $d($k), 'Alimentação', $k % 2 ? $joao : $maria, 'shared', $bj);
        $mk('expense', 'Combustível', $rnd(180, 300), $d(11), 'Transporte', $joao, 'individual', $bj);
        $mk('expense', 'Aplicativos de transporte', $rnd(60, 160), $d(19), 'Transporte', $maria, 'individual', $bm);
        $mk('expense', 'Cinema e lazer', $rnd(80, 240), $d(22), 'Lazer', $maria, 'shared', $bm);
        $mk('expense', 'Compras pessoais', $rnd(90, 350), $d(25), 'Compras', $o % 2 ? $maria : $joao, 'individual', $o % 2 ? $bm : $bj);
        $mk('investment', 'Aporte CDB João', 80000, $d(6), 'Renda fixa', $joao, 'individual', $bj);
        $mk('investment', 'Aporte Tesouro Maria', 70000, $d(11), 'Renda fixa', $maria, 'individual', $bm);
        // cartão: compras do mês (vencimento da fatura calculado pela regra do cartão)
        foreach ([[4, 'Farmácia', 'Saúde', 18000], [13, 'Roupas', 'Compras', $rnd(200, 420)], [23, 'Presentes', 'Compras', $rnd(120, 300)]] as [$day, $desc, $cn, $amt]) {
          $pd = $d($day); $due = Invoice::dueFor($pd, 10, 17)->format('Y-m-d');
          $mk('expense', $desc, $amt, $due, $cn, $joao, 'individual', null, ['purchase_date' => $pd, 'credit_card_id' => $card, 'payment_method' => 'credit', 'status' => $due <= $today ? 'paid' : 'pending']);
        }
      }
      // faturas já vencidas ficam pagas; parcelamento de 12x no cartão (notebook)
      $iid = Db::insert('installments', ['account_id' => $acc, 'description' => 'Notebook', 'total_amount' => 360000, 'total_installments' => 12, 'first_due_date' => (new D('first day of this month'))->modify('-2 months')->format('Y-m-17'), 'credit_card_id' => $card, 'responsible_user_id' => $joao, 'category_id' => $cat['Compras'], 'created_by' => $joao]);
      $first = Invoice::dueFor((new D('first day of this month'))->modify('-3 months')->format('Y-m-12'), 10, 17);
      for ($k = 1; $k <= 12; $k++) { $due = Invoice::addMonths($first, $k - 1, 17)->format('Y-m-d');
        Db::insert('transactions', ['account_id' => $acc, 'type' => 'expense', 'description' => "Notebook ($k/12)", 'amount' => 30000, 'date' => $due, 'purchase_date' => (new D('first day of this month'))->modify('-3 months')->format('Y-m-12'), 'category_id' => $cat['Compras'], 'responsible_user_id' => $joao,
          'scope' => 'individual', 'credit_card_id' => $card, 'payment_method' => 'credit', 'status' => $due <= $today ? 'paid' : 'pending', 'installment_id' => $iid, 'installment_no' => $k, 'created_by' => $joao]); }
      Audit::log($acc, $joao, 'create', 'demo_account', $acc, null, ['demo' => true]);
      unset($GLOBALS['__demo_cat']); return $acc;
    });
  }
}
