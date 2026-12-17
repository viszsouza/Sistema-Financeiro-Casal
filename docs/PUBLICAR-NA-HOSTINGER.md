# Publicar na Hostinger — https://glad-gold-snail-82.hostingersite.com

Este pacote já está configurado para o seu banco (`u175022134_SistemFinanca`) e para o domínio acima (arquivo `config/config.php`).

## 1. Preparar o PHP (uma vez)
hPanel → seu site → **Avançado → Configuração do PHP**:
- Versão: **8.2 ou 8.3** (mínimo 8.1).
- Extensões ligadas: `pdo_mysql` (ou `mysqli`), `mbstring`, `gd`, `fileinfo`, `iconv`.

## 2. Criar as tabelas
hPanel → **Bancos de dados → phpMyAdmin** do banco `u175022134_SistemFinanca` → aba **Importar** → escolha `database/schema.sql` (está dentro do zip) → **Importar**.
Devem aparecer 26 tabelas. (Em atualizações futuras, rode só as migrações novas de `database/migrations/`.)

## 3. Enviar os arquivos
hPanel → **Gerenciador de Arquivos** → pasta `public_html`:
1. apague o `default.php`/`index.html` padrão que a Hostinger criou, se existir;
2. envie `financas-casal-hostinger.zip` e clique em **Extrair** *dentro* de `public_html` (os arquivos devem ficar direto ali: `public_html/.htaccess`, `public_html/public`, `public_html/src`, `public_html/config` …, **sem** uma pasta extra no meio);
3. confira que o `.htaccess` (arquivo oculto) apareceu; ative "mostrar arquivos ocultos" se precisar.

Permissões: pastas 755 e arquivos 644 (padrão). A pasta `storage/` precisa ser gravável pelo PHP (já é por padrão na Hostinger).

## 4. Testar
- Abra https://glad-gold-snail-82.hostingersite.com → deve aparecer a tela de entrada (o HTTPS é forçado).
- Abra `https://glad-gold-snail-82.hostingersite.com/api/auth/session` → deve mostrar um JSON com `"csrf"`.
- Abra `…/config/config.php` e `…/src/Core/Db.php` → devem dar **403 (proibido)**. Se abrirem, o `.htaccess` não foi enviado.
- Clique em **Criar conta**, cadastre-se e siga o assistente de boas-vindas. (O botão "Ver demonstração" também funciona.)

## 5. Tarefa agendada (recorrências, avisos e limpeza)
hPanel → **Avançado → Cron Jobs** → *Comando personalizado*, **uma vez por dia** (ex.: 06:00):

```
php /home/u175022134/domains/glad-gold-snail-82.hostingersite.com/public_html/cron/run.php
```
Confirme o caminho real no Gerenciador de Arquivos (aparece no topo). Sem o cron o sistema ainda gera tudo quando alguém acessa, mas os e-mails de aviso só saem pelo cron.

## 6. E-mails
O sistema usa o `mail()` do PHP, com remetente `nao-responda@glad-gold-snail-82.hostingersite.com`. Em subdomínio gratuito os e-mails (confirmação, recuperação de senha, convites) podem **cair no spam ou não chegar**. Para uso real, crie uma caixa de e-mail em um domínio próprio e troque o envio por SMTP (em `src/Core/Mailer.php`).

## 7. Segurança depois de publicar
- A senha do banco apareceu em uma conversa: **troque-a** (hPanel → Bancos de dados → Gerenciar → alterar senha) e atualize `config/config.php`.
- Não compartilhe nem versione o `config/config.php`.
- Faça backup do banco periodicamente (hPanel → Backups ou phpMyAdmin → Exportar).

## Problemas comuns
| Sintoma | Causa provável |
|---|---|
| Página em branco / erro 500 | versão do PHP abaixo de 8.1 ou extensão faltando (veja "Logs de erro" no hPanel) |
| "Erro interno" ao cadastrar | credenciais do banco erradas ou tabelas não importadas |
| Abre um JSON de erro na página inicial | o `public/.htaccess` não foi enviado |
| `/config/config.php` abre | o `.htaccess` da raiz não foi enviado |
| Upload falha | limite do PHP: aumente `upload_max_filesize` para 6M no hPanel |
