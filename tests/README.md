# Testes de regressão e segurança

Só precisam de Python 3 (biblioteca padrão). Com o servidor e o banco de **teste** no ar e `'env' => 'dev'` no `config/config.php`
(os e-mails de convite vão para `storage/logs/mail.log`):

```
python3 tests/regression.py                    # BASE_URL=http://127.0.0.1:8080/api por padrão
DEMO_RATE_TEST=1 python3 tests/regression.py   # inclui o teste do limite de demonstrações por IP
```

No `config/config.php` de **teste**, eleve o limite de cadastros por IP (a suíte cria ~15 contas): `'limits' => ['register' => 300, 'demo' => 5]`.

Cobrem: autenticação, CSRF, cabeçalhos e cookie, limite de tentativas, isolamento entre casais (30 operações), permissões
administrador × membro, limite de 3 usuários, injeção SQL/XSS, uploads hostis, mass assignment, onboarding, conta excluída,
conta de demonstração e invariantes entre módulos (saldos, dashboard, relatórios, patrimônio e parcelamentos sempre fecham).
**Não rode contra produção:** os testes criam contas e lançamentos.
