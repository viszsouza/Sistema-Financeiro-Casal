<?php
namespace App\Modules\Accounts;
use App\Core\Db;
class DefaultCategories {
  const SET = [
    ['Alimentação', 'expense', 'essential', 'utensils', ['Mercado', 'Restaurante', 'Delivery', 'Lanches']],
    ['Moradia', 'expense', 'essential', 'home', ['Aluguel', 'Condomínio', 'Energia', 'Água', 'Internet']],
    ['Transporte', 'expense', 'essential', 'car', ['Combustível', 'Aplicativos', 'Transporte público', 'Manutenção']],
    ['Saúde', 'expense', 'essential', 'heart-pulse', ['Plano de saúde', 'Farmácia', 'Consultas']],
    ['Educação', 'expense', 'essential', 'book', []],
    ['Assinaturas', 'expense', 'personal', 'repeat', ['Streaming', 'Academia', 'Aplicativos']],
    ['Compras', 'expense', 'personal', 'bag', []],
    ['Lazer', 'expense', 'leisure', 'smile', ['Cinema', 'Bares e festas', 'Hobbies']],
    ['Viagens', 'expense', 'leisure', 'plane', []],
    ['Dívidas', 'expense', 'debt', 'receipt', []],
    ['Reserva', 'expense', 'reserve', 'shield', []],
    ['Outros', 'expense', 'personal', 'dots', []],
    ['Salário', 'income', null, 'wallet', []], ['Freelance', 'income', null, 'laptop', []],
    ['Comissão', 'income', null, 'percent', []], ['Renda extra', 'income', null, 'plus', []],
    ['Aluguel recebido', 'income', null, 'key', []], ['Dividendos', 'income', null, 'chart', []], ['Outras receitas', 'income', null, 'dots', []],
    ['Renda fixa', 'investment', 'investment', 'landmark', ['CDB', 'Tesouro Direto', 'Poupança']],
    ['Renda variável', 'investment', 'investment', 'trending-up', ['Ações', 'ETFs', 'Fundos']],
    ['Criptomoedas', 'investment', 'investment', 'coins', []],
  ];
  public static function seed(int $accountId, int $userId): void {
    foreach (self::SET as [$name, $kind, $group, $icon, $subs]) {
      $cid = Db::insert('categories', ['account_id' => $accountId, 'name' => $name, 'kind' => $kind, 'budget_group' => $group, 'icon' => $icon, 'created_by' => $userId]);
      foreach ($subs as $s) Db::insert('subcategories', ['account_id' => $accountId, 'category_id' => $cid, 'name' => $s]);
    }
  }
}
