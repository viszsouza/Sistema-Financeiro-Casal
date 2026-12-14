<?php
// Uso (CLI): php database/seeds/demo.php [email] [senha] [--keep]
// --keep: a conta não é apagada pela limpeza automática de demonstrações (24 h).
if (PHP_SAPI !== 'cli') { http_response_code(403); exit; }
require __DIR__ . '/../../src/Core/bootstrap.php';
$keep = in_array('--keep', $argv, true); $args = array_values(array_filter(array_slice($argv, 1), fn($x) => $x !== '--keep'));
$email = $args[0] ?? 'demo@financasadois.app'; $pass = $args[1] ?? 'Demo@1234';
$id = App\Modules\Accounts\DemoSeeder::create($email, $pass);
if ($keep) App\Core\Settings::set($id, 'demo_keep', true);
echo "Conta de demonstração criada (id $id). Login: $email / $pass\n";
