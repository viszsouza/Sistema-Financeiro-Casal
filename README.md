# Finanças a Dois — sistema completo (Fases 1 a 7)

Sistema web multi-tenant de finanças para casais. PHP 8.1+ · MySQL/MariaDB · JS vanilla (sem build).

## Instalação
1. Crie um banco MySQL (utf8mb4) e importe `database/schema.sql`.
2. Copie `config/config.example.php` para `config/config.php` e preencha banco, `app_url` e e-mail remetente.
3. Aponte o domínio para a pasta `public/` (ou envie o projeto inteiro: o `.htaccess` da raiz já redireciona para `public/` e bloqueia `config/`, `src/`, `database/`, `storage/`).
4. Garanta escrita em `storage/`. Em desenvolvimento, use `'env' => 'dev'`: os e-mails ficam em `storage/logs/mail.log`.
5. Teste local: `php -S localhost:8080 -t public public/index.php`.

## Publicar na Hostinger
Veja `docs/PUBLICAR-NA-HOSTINGER.md` (passo a passo, cron e solução de problemas).

## Atualizando de uma versão anterior
Rode, em ordem, as migrações que faltam no banco existente e substitua os arquivos: `database/migrations/002_phase2.sql` (Fase 2) e `003_phase3.sql` (Fase 3: colunas `purchase_date` e `invoice_payment_id`) `004_phase5.sql` (Fase 5: tabela `goal_contributions` e coluna `debt_payments.transaction_id`) e `005_phase7.sql` (Fase 7: chave do cartão em `installments`). Em banco novo, `schema.sql` já traz tudo.

## Agendamento (recorrências e avisos)
No cPanel, crie um Cron Job diário: `php /caminho/do/projeto/cron/run.php`. Ele gera as recorrências e os avisos (vencimentos, cartões, orçamento, metas) de todas as contas e envia os e-mails de quem ativou. Sem cron, o sistema faz o mesmo quando alguém acessa.

## Uploads
Comprovantes (PDF/JPG/PNG/WebP até 5 MB, máx. 5 por lançamento) e fotos (até 3 MB) ficam em `storage/uploads/`, **fora da área pública**, e só saem por rotas autenticadas. O tipo é validado pelos bytes do arquivo, não pelo nome. Os limites do PHP estão em `public/.user.ini` e `public/.htaccess` (6 MB / 8 MB). Se a hospedagem tiver a extensão GD, as fotos são reduzidas para 256 px e perdem os metadados; sem GD, o arquivo original é guardado.

## Fase 2 — o que entrou
- **Lançamentos** (receita, despesa, transferência, investimento) com busca e filtros (período, pessoa, categoria, conta, situação, valor, individual/compartilhado), paginação e totais.
- **Divisão do casal**: igual, por percentual ou por valor; a soma sempre fecha no centavo. Atrasados são calculados na leitura (pendente + vencido).
- **Contas bancárias** com saldo calculado (saldo inicial + movimentos pagos ± transferências).
- **Categorias e subcategorias** editáveis (administrador).
- **Recorrências** mensais/semanais/anuais: geram 3 meses à frente como *pendentes*; editar refaz só as futuras pendentes.
- **Permissões**: membro edita o que criou; administrador edita tudo; “membros editam compartilhados” respeitado.
- Todas as referências (categoria, conta, pessoa) são validadas contra a conta do usuário (anti-IDOR); toda alteração vai para a auditoria.

## Fase 3 — o que entrou
- **Cartões**: limite usado/disponível (soma das compras ainda não pagas), fechamento e vencimento, próxima fatura.
- **Regra de fatura**: compra até o dia de fechamento (inclusive) entra na fatura do mês; senão, na seguinte. O vencimento cai no mesmo mês do fechamento se o dia de vencimento for maior que o de fechamento; senão, no mês seguinte. Dias inexistentes (31 em fevereiro) viram o último dia do mês.
- **Convenção de dados**: em compras de cartão, `transactions.date` é o **vencimento da fatura** e `purchase_date` é a data real da compra.
- **Pagar fatura**: gera um lançamento de transferência (conta → fatura), marca as cobranças como pagas e **não duplica a despesa** (ela já foi contada na compra). Dá para desfazer.
- **Parcelamentos** com ou sem cartão: valor total, parcela, pagas, restantes, próxima parcela e comprometimento futuro por mês. Os centavos que sobram vão para as primeiras parcelas.
- **Contas a pagar**: vencidas, hoje, 7 dias, 30 dias e pagas; faturas aparecem agrupadas por vencimento.
- **Calendário** mensal com receitas, despesas, parcelas, faturas, fechamentos, investimentos e prazos de metas.
- Cobranças de cartão e parcelas só são alteradas pelas telas de Cartões/Parcelas (a edição genérica é bloqueada para a fatura não desalinhar). Cancelar uma compra remove só as parcelas ainda pendentes; as pagas ficam no histórico.

## Fase 4 — o que entrou
- **Dashboard** (tela Início) com filtro de período: hoje, semana (segunda a domingo), mês, mês anterior, próximo mês, ano e personalizado (até 5 anos). Tudo recalcula pelo período.
- **Resumo**: saldo atual, disponível (saldo − contas a pagar até o fim do período), receitas, despesas, investimentos, resultado, total investido e parcelas futuras. Receitas e despesas incluem lançamentos pendentes (previstos) e mostram quanto já foi recebido/pago.
- **Comparação do casal**: por pessoa (receitas, gastos, investimentos, economizou), participação nas despesas e nas receitas e total conjunto. Gastos compartilhados entram pela divisão (splits); os lançamentos individuais, pelo responsável. As somas por pessoa sempre fecham com o total.
- **Gráficos em SVG próprio** (sem biblioteca, CDN ou build): receitas × despesas, despesas por categoria, despesas por pessoa, evolução do saldo, evolução dos aportes e para onde vai a renda. Cada gráfico tem uma tabela de dados acessível.
- **Este período × anterior** (e por categoria), com a variação percentual.
- **Planejamento do mês** (receitas − despesas − parcelamentos − investimentos = saldo previsto, quanto dá para gastar e por dia) e **previsão de 3 meses**, baseados no que já está lançado.
- **Saúde financeira**: nota de 0 a 100 com nove critérios (receita × despesa, % investido, parcelas, limite do cartão, contas em dia, reserva, dívidas, metas e evolução patrimonial), regra linear e pesos explícitos na tela; critérios sem dados saem do cálculo e os pesos são reajustados. Sem receitas lançadas, mostra "Sem dados".
- **Conta de demonstração**: `php database/seeds/demo.php [email] [senha]` cria um casal fictício com ~7 meses de movimentação, cartão, parcelamento e investimentos (`src/Modules/Accounts/DemoSeeder.php`).

## API da Fase 4
`GET /api/dashboard?period=today|week|month|prev_month|next_month|year|custom&from=&to=` · `GET /api/planning?month=AAAA-MM`

## Fase 5 — o que entrou
- **Investimentos**: valor investido × valor atual, rentabilidade (R$ e %), distribuição por tipo e evolução do patrimônio. **Aporte** vira lançamento de investimento (entra no dashboard e debita a conta, se informada); **resgate** reduz o valor e o custo proporcionalmente (a rentabilidade do que fica não muda) e credita a conta; **atualizar valor** registra a marcação a mercado. Esses lançamentos só se alteram pela tela Investimentos.
- **Metas**: barra de progresso, prazo, quanto guardar por mês para chegar no prazo e comparação com o ritmo dos últimos 3 meses. O valor guardado é uma reserva "virtual" (não mexe nos saldos).
- **Orçamento mensal por categoria**: aviso aos 50%, alerta aos 80% e "atingido" aos 100%; copiar limites do mês anterior; resumo no dashboard.
- **Dívidas**: total, pago, restante e juros estimados (tabela Price com a taxa informada; é estimativa). Pagar abate o saldo e gera despesa no grupo Dívidas; dá para desfazer o último pagamento.
- **Reserva de emergência**: meses cobertos = reserva ÷ custo mensal (informado ou média das despesas dos últimos 3 meses), com a meta de meses.
- **Patrimônio líquido**: ativos (contas, dinheiro, investimentos, outros ativos informados) − passivos (dívidas, parcelas a pagar, faturas em aberto). Guarda uma foto por dia para formar a evolução.
- Menu reorganizado: abas principais + botão "Mais".

## API da Fase 5
`/api/investments` (+ `/{id}/aporte|resgate|valuation`) · `/api/goals` (+ `/{id}/contribute`) · `/api/budgets` (GET ?month, PUT, POST /copy, DELETE /{id}) · `/api/debts` (+ `/{id}/pay|undo`) · `/api/emergency-fund` (GET, PUT) · `/api/net-worth` (GET, PUT /other-assets)

## Fase 6 — o que entrou
- **Relatórios** (tela e exportação **PDF** e **CSV**): gastos por categoria, por usuário, receitas, despesas, investimentos, patrimônio, parcelamentos, cartões, dívidas, metas e evolução mensal. O PDF é gerado por um escritor próprio (`src/Modules/Reports/SimplePdf.php`), sem Composer. O CSV usa `;`, vírgula decimal e BOM (abre direto no Excel em português) e neutraliza injeção de fórmulas.
- **Notificações** no sistema (sino com contador): conta vence amanhã/hoje/vencida, fatura e fechamento do cartão, orçamento (50/80/100%), metas (25/50/75/100%) e parcelas futuras. Cada aviso é gerado uma única vez. Cada pessoa escolhe os tipos que quer e se também quer por **e-mail**; a estrutura de canais já aceita push e WhatsApp (`NotificationService::$channels`).
- **Central do casal**: avisos do que o outro fez ("João adicionou uma despesa de R$ 77,70 — Lazer"). Quem fez a ação não recebe o próprio aviso.
- **Atividades recentes** (timeline com filtro por pessoa) e **Auditoria** completa para o administrador, com valor anterior e novo.
- **Insights financeiros** determinísticos (categorias que subiram, comparação com o mês anterior, parcelamentos, projeção de metas, poupança, orçamento perto do limite), sempre com o aviso de que não são recomendação de investimento. Os 3 principais aparecem no dashboard.
- **Busca global** no cabeçalho e filtros avançados em Lançamentos (período, pessoa, categoria, conta, cartão, tipo, situação, valor mínimo/máximo, individual/compartilhado).
- **Comprovantes** anexados aos lançamentos.
- **Configurações**: perfil (foto, telefone, nascimento, senha), conta do casal (nome, foto, moeda, permissão de edição), preferências de notificação, segurança (acessos recentes), exportação completa em JSON e exclusão da conta (senha + digitar EXCLUIR).
- **Segurança**: o estilo dos elementos é aplicado pelo CSSOM porque a CSP do `.htaccess` não permite `style` inline.

## API da Fase 6
`/api/reports` (+ `/{kind}?from&to&user&format=json|csv|pdf`) · `/api/notifications` (+ `/count`, `/read`) · `/api/settings/notifications` · `/api/activities` · `/api/audit` · `/api/insights` · `/api/transactions/{id}/attachments` · `/api/attachments/{id}` · `/api/profile/avatar` · `/api/account/photo` · `/api/media/user/{id}` · `/api/media/account` · `/api/settings/security` · `/api/export` · `POST /api/account/delete`

## Fase 7 — o que entrou
- **Onboarding** de primeiro acesso (8 perguntas, uma por tela, com revisão): vira a configuração inicial — salário como receita recorrente, limites sugeridos no Orçamento (% da renda por categoria, ajustáveis), metas, reserva de emergência e convite do parceiro. Depois, um checklist **"Primeiros passos"** no painel acompanha o que falta (contas, receitas, cartões, recorrentes, dívidas, investimentos, metas, convite).
- **Demonstração pela interface**: botão "Ver demonstração com dados fictícios" na tela de entrada cria um casal descartável (apagado após 24 h pela limpeza automática). Na demonstração ficam bloqueados convite, senha, exclusão da conta, fotos e anexos. `php database/seeds/demo.php [email] [senha] --keep` cria uma conta de demonstração permanente.
- **Acessibilidade**: contraste medido (WCAG AA) nos temas claro e escuro, bordas de campo ≥ 3:1, link "Pular para o conteúdo", foco no título a cada tela, modais com foco preso e fundo inerte, rótulos em todos os campos, estados de carregamento, vazio, erro (com "Tentar novamente") e sucesso.
- **Revisão de segurança** com suíte de regressão (`tests/`, 88 verificações) e correções: conta excluída não dá mais acesso após novo login, limite de tentativas na troca de senha, cabeçalhos (HSTS atrás de HTTPS, Permissions-Policy, COOP), limites de cadastro/demonstração configuráveis (`limits` no `config.php`) e chave do cartão que impedia apagar uma conta inteira.
- **Correção na tela Pessoas**, que falhava ao abrir por falta de um import (detectado pela varredura de todas as telas).
- Documentação: `docs/ESPECIFICACAO.md` (mapa da especificação, decisões técnicas, segurança e limitações).

## Testes
`python3 tests/regression.py` (veja `tests/README.md`): autenticação, CSRF, cabeçalhos, isolamento entre casais, permissões, injeção/XSS, uploads, onboarding, demonstração e invariantes entre módulos.

## O que está pronto (Fase 1)
- Cadastro, login, logout, recuperação e alteração de senha, confirmação de e-mail, perfil.
- Conta do casal (tenant), administrador/membro, convite por link (até 3 usuários), remoção e troca de papel.
- Segurança: `password_hash`, PDO com prepared statements, CSRF em toda rota que altera estado, sessão `HttpOnly`/`SameSite`, rate limit de login/cadastro/recuperação, CSP, DOM sem `innerHTML` com dados do usuário, `account_id` sempre extraído da sessão.
- Auditoria (`activity_logs`), categorias padrão por conta e **schema completo** das 50 áreas da especificação.

## Estrutura
`public/` (index.php = API, index.html = app) · `src/Core` (router, db, auth, csrf, rate limit, audit, mailer) · `src/Modules/*` · `database/schema.sql` · `cron/` (Fase 2+)

## API da Fase 1
`GET /api/auth/session` · `POST /api/auth/{register,login,logout,forgot,reset,verify,resend-verification,password}` · `GET|PUT /api/profile` · `GET|PUT /api/account` · `GET /api/members` · `PUT /api/members/{id}/role` · `DELETE /api/members/{id}` · `GET|POST /api/invitations` · `DELETE /api/invitations/{id}` · `GET /api/invitations/preview` · `POST /api/invitations/accept`

## API da Fase 2
`GET|POST /api/transactions` · `PUT|DELETE /api/transactions/{id}` · `POST /api/transactions/{id}/status` · `GET|POST /api/bank-accounts` · `PUT|DELETE /api/bank-accounts/{id}` · `GET|POST /api/categories` · `PUT|DELETE /api/categories/{id}` · `POST /api/categories/{id}/subcategories` · `PUT|DELETE /api/subcategories/{id}` · `GET|POST /api/recurring` · `PUT|DELETE /api/recurring/{id}`
Valores sempre em **centavos** (inteiro).

## API da Fase 3
`GET|POST /api/cards` · `PUT|DELETE /api/cards/{id}` · `GET /api/cards/{id}/invoice?month=AAAA-MM` · `POST /api/cards/{id}/invoice/pay` · `POST /api/cards/{id}/invoice/undo` · `POST /api/purchases` · `DELETE /api/purchases/{id}` · `GET /api/installments` · `GET /api/payables` · `GET /api/calendar?month=AAAA-MM`

## Ideias para o futuro
Autenticação em dois fatores, lista de sessões ativas, SMTP/PHPMailer, avisos por WhatsApp/push (a estrutura de canais já existe), cotações automáticas de investimentos e gráficos no PDF.
