# Mapa da especificação e decisões técnicas

## Onde cada item da especificação foi implementado

| # | Item da especificação | Situação | Onde |
|---|---|---|---|
| 1 | Conceito: conta principal, até 3 usuários, gastos individuais e compartilhados | ✔ | `accounts`, `account_members`; divisão em `transaction_splits` |
| 2 | Autenticação (cadastro, login, recuperação, e-mail, perfil, avatar, convites) | ✔ | `Auth/AuthController`, `Settings/SettingsController` |
| 3 | Permissões (administrador × membro; membros editam compartilhados se permitido) | ✔ | `Core/Guard::canModify`, flag `members_can_edit_shared` |
| 4 | Dashboard (resumo, comparação do casal, participação %) | ✔ | `Dashboard/DashboardController`, `views/dashboard.js` |
| 5 | Filtro de período (hoje … personalizado) | ✔ | `Dashboard/Periods` |
| 6 | Gráficos (receitas × despesas, categorias, individual, saldo, investimentos, distribuição) | ✔ | `assets/js/charts.js` (SVG próprio) |
| 7 | Lançamentos (todos os campos, anexo/comprovante, recorrência, status, tags) | ✔ | `Transactions/*` |
| 8 | Gasto individual/compartilhado com divisão (50/50, %, valores) | ✔ | `TransactionController::splits` |
| 9–10 | Receitas e despesas recorrentes geradas automaticamente | ✔ | `Recurring/*`, `cron/run.php` |
| 11–12 | Cartões e parcelamentos (fatura, limite, comprometimento futuro) | ✔ | `Cards/*`, `Purchases/*` |
| 13 | Contas bancárias e transferências | ✔ | `Banking/*` |
| 14 | Investimentos (aporte, resgate, rentabilidade, distribuição) | ✔ | `Investments/*` |
| 15 | Metas (progresso, valor mensal necessário) | ✔ | `Goals/*` |
| 16 | Orçamento (50% / 80% / 100%) | ✔ | `Budgets/*` |
| 17 | Planejamento do mês | ✔ | `Planning/*` |
| 18 | Calendário financeiro | ✔ | `Calendar/*` |
| 19 | Contas a pagar | ✔ | `Payables/*` |
| 20 | Dívidas | ✔ | `Debts/*` |
| 21 | Reserva de emergência | ✔ | `Wealth/EmergencyController` |
| 22 | Patrimônio líquido e evolução | ✔ | `Wealth/NetWorthController` |
| 23 | Relatórios com PDF e CSV | ✔ | `Reports/*` |
| 24 | Busca e filtros globais | ✔ | `TransactionController::index`, busca no cabeçalho |
| 25–27 | Notificações, central do casal e atividades recentes | ✔ | `Notifications/*` |
| 28 | Categorias personalizadas | ✔ | `Categories/*` |
| 29 | Configurações do casal | ✔ | `views/settings.js` |
| 30–31 | Experiência mobile first e prioridades no celular | ✔ | `app.css`, ordem das seções do dashboard |
| 32 | Segurança | ✔ | ver "Segurança" abaixo e `tests/regression.py` |
| 33 | Multi-tenant | ✔ | `account_id` em toda tabela financeira, sempre lido da sessão |
| 34 | Banco de dados (21 tabelas mínimas) | ✔ | `database/schema.sql` (todas existem; `couples` = `accounts`) |
| 35 | Auditoria | ✔ | `activity_logs` + tela de auditoria |
| 36 | Insights | ✔ | `Insights/*` |
| 37 | Saúde financeira com critérios visíveis | ✔ | `Dashboard/HealthScore` |
| 38–39 | Comparação mensal e previsão | ✔ | dashboard e `Planning/*` |
| 40 | Onboarding de 8 perguntas com configuração inicial | ✔ | `Onboarding/*`, `views/onboarding.js` |
| 41 | Conta de demonstração | ✔ | botão na tela de entrada; `Accounts/DemoSeeder` |
| 42 | Design | ✔ | identidade verde/âmbar, cards, badges, progress bars, modais, toasts |
| 43 | Arquitetura modular | ✔ | `src/Modules/*` (PHP) e `assets/js/views/*` |
| 44 | API REST | ✔ | `public/index.php` (rotas listadas no README) |
| 45 | Tecnologia | adaptada | ver decisão 1 |
| 46–47 | Acessibilidade e estados (carregando, vazio, erro, sucesso) | ✔ | contraste AA medido, foco, modal, `errorBox`, estados vazios |
| 48 | Sistema real, sem dados fictícios no produto | ✔ | tudo persiste em banco; dados fictícios só na demonstração |
| 49–50 | Fluxo principal e resultado esperado | ✔ | onboarding + checklist "Primeiros passos" |

## Decisões técnicas (e por quê)

1. **PHP 8 + MySQL + JavaScript puro, em vez de React/Next + Node.** A especificação só sugere essa stack "caso nenhuma tecnologia tenha sido definida". PHP/MySQL roda em hospedagem compartilhada comum, sem Node e sem etapa de build, e atende a todos os requisitos de segurança e multi-tenant.
2. **Sessão segura em vez de JWT.** A especificação aceita "JWT ou sessão segura". Cookie `HttpOnly` + `SameSite` + token CSRF evita guardar token em `localStorage`.
3. **Gráficos em SVG próprio.** Sem biblioteca, CDN ou build; cada gráfico traz uma tabela de dados para leitores de tela.
4. **PDF por escritor próprio.** Não exige Composer. Cobre texto e tabelas (o que os relatórios precisam).
5. **Valores em centavos (inteiros).** Evita erro de ponto flutuante; a divisão entre pessoas sempre fecha no centavo.
6. **Em compras de cartão, `date` é o vencimento da fatura e `purchase_date` é a data da compra.** Mantém o fluxo de caixa correto sem contar a despesa duas vezes ao pagar a fatura.
7. **E-mail via `mail()` do PHP.** Simples e universal; em produção, prefira SMTP.
8. **WhatsApp e push:** a estrutura de canais existe (`NotificationService::$channels`), mas não há integração (a especificação diz "futuramente").
9. **Rentabilidade de investimentos informada pelo usuário** (atualização de valor). Não há cotações online, que exigiriam contratos de dados de terceiros.
10. **Moeda:** muda a forma de exibir os valores; não converte.

## Segurança (resumo)

Senhas com `password_hash`; PDO com *prepared statements*; CSRF em toda rota que altera dados; sessão `HttpOnly`/`SameSite`/`Secure` (atrás de HTTPS); limite de tentativas de login, cadastro, recuperação, troca de senha e demonstrações; `account_id` sempre da sessão e todo id vindo do cliente validado contra a conta; permissões por papel; CSP e demais cabeçalhos; interface sem `innerHTML` com dados do usuário e sem `style` inline (CSSOM); uploads validados pelos bytes e guardados fora da pasta pública; CSV protegido contra fórmulas; auditoria de toda alteração; exclusão de conta com senha.

## Limitações conhecidas

- Não há autenticação em dois fatores nem lista de sessões ativas.
- Quem é removido de uma conta fica sem conta (precisa ser convidado de novo).
- Recorrências são geradas para os próximos 90 dias; previsões além disso ficam incompletas.
- O PDF usa fonte padrão (Helvetica) e não inclui gráficos.
- Sem GD no servidor, fotos de perfil são guardadas no tamanho original.
- Backups do banco são responsabilidade da hospedagem.
