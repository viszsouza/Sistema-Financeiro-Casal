<?php
// Copie para config/config.php e ajuste. Nunca versione o config.php.
return [
  'env'      => 'production',            // 'dev' grava e-mails em storage/logs/mail.log
  'app_url'  => 'https://seudominio.com.br',
  'app_name' => 'Finanças a Dois',
  'db' => ['host' => 'localhost', 'name' => 'financas', 'user' => 'root', 'pass' => '', 'charset' => 'utf8mb4'],
  'mail' => ['from' => 'nao-responda@seudominio.com.br', 'from_name' => 'Finanças a Dois'],
  'limits' => ['register' => 10, 'demo' => 5],   // por IP, por hora
  'max_members' => 3,                    // 1 admin + 2 convidados
  'invite_ttl_days' => 7,
];
