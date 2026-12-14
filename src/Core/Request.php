<?php
namespace App\Core;
class Request {
  public array $body = [];
  public function __construct(public string $method, public string $path, public array $query, public array $params = []) {
    if (in_array($method, ['POST', 'PUT', 'PATCH', 'DELETE'], true)) {
      $raw = file_get_contents('php://input');
      $j = $raw !== '' ? json_decode($raw, true) : [];
      if ($raw !== '' && !is_array($j)) throw new HttpError('JSON inválido.', 400);
      $this->body = $j ?: [];
    }
  }
  public function str(string $k, int $max = 255): string { return mb_substr(trim((string)($this->body[$k] ?? '')), 0, $max); }
  public function ip(): string { return $_SERVER['REMOTE_ADDR'] ?? '0.0.0.0'; }
}
