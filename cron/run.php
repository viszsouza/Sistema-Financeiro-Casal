<?php
// Agende no cPanel (1x ao dia):  php /caminho/do/projeto/cron/run.php
if (PHP_SAPI !== 'cli') { http_response_code(403); exit; }
require __DIR__ . '/../src/Core/bootstrap.php';
use App\Core\Db;
use App\Modules\Recurring\RecurringService;
$purged = App\Modules\Accounts\DemoSeeder::purge(24);
$n = 0;
foreach (Db::all('SELECT id FROM accounts WHERE deleted_at IS NULL') as $a) $n += RecurringService::generate((int)$a['id']);
$k = 0; foreach (Db::all('SELECT id FROM accounts WHERE deleted_at IS NULL') as $a) $k += App\Modules\Notifications\NotificationService::run((int)$a['id']);
echo date('c') . " — $n lançamento(s) recorrente(s) gerado(s); $k aviso(s) enviado(s); $purged demonstração(ões) antiga(s) removida(s)\n";
