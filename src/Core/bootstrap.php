<?php
declare(strict_types=1);
define('ROOT', dirname(__DIR__, 2));
spl_autoload_register(function (string $c) {
  $p = ROOT . '/src/' . str_replace(['App\\', '\\'], ['', '/'], $c) . '.php';
  if (is_file($p)) require $p;
});
$GLOBALS['config'] = require ROOT . '/config/config.php';
if (!function_exists('mb_substr')) {   // fallback caso a hospedagem não tenha mbstring
  function mb_substr(string $s, int $start, ?int $len = null): string {
    preg_match_all('/./us', $s, $m); return implode('', array_slice($m[0], $start, $len));
  }
}
if (!function_exists('mb_strtolower')) {
  function mb_strtolower(string $s): string { return strtolower(strtr($s, ['Á' => 'á', 'À' => 'à', 'Â' => 'â', 'Ã' => 'ã', 'Ä' => 'ä', 'É' => 'é', 'È' => 'è', 'Ê' => 'ê', 'Ë' => 'ë', 'Í' => 'í', 'Ì' => 'ì', 'Î' => 'î', 'Ï' => 'ï', 'Ó' => 'ó', 'Ò' => 'ò', 'Ô' => 'ô', 'Õ' => 'õ', 'Ö' => 'ö', 'Ú' => 'ú', 'Ù' => 'ù', 'Û' => 'û', 'Ü' => 'ü', 'Ç' => 'ç', 'Ñ' => 'ñ'])); }
}
if (!function_exists('mb_strlen')) { function mb_strlen(string $s): int { return (int)preg_match_all('/./us', $s); } }
function cfg(string $k, $d = null) { return $GLOBALS['config'][$k] ?? $d; }
date_default_timezone_set('America/Recife');
ini_set('display_errors', cfg('env') === 'dev' ? '1' : '0');
set_exception_handler(function (Throwable $e) {
  if ($e instanceof App\Core\HttpError) { App\Core\Response::json(['error' => $e->getMessage(), 'fields' => $e->fields, 'kind' => $e->kind], $e->status); }
  error_log((string)$e);
  App\Core\Response::json(['error' => 'Erro interno. Tente novamente.'], 500);
});
