<?php
namespace App\Core;
class Router {
  private array $routes = [];
  public function add(string $m, string $path, callable $h, array $opts = []): void {
    $re = '#^' . preg_replace('#\{(\w+)\}#', '(?P<$1>[^/]+)', $path) . '$#';
    $this->routes[] = [$m, $re, $h, $opts];
  }
  public function dispatch(): void {
    $m = $_SERVER['REQUEST_METHOD'];
    $path = '/' . trim(parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH), '/');
    foreach ($this->routes as [$rm, $re, $h, $o]) {
      if ($rm !== $m || !preg_match($re, $path, $mt)) continue;
      $req = new Request($m, $path, $_GET, array_filter($mt, 'is_string', ARRAY_FILTER_USE_KEY));
      if ($m !== 'GET') Csrf::verify();               // CSRF em toda rota que altera estado
      $user = null;
      if (empty($o['public'])) { $user = Auth::require(); }
      if (!empty($o['admin']) && $user['role'] !== 'admin') throw new HttpError('Apenas o administrador pode fazer isso.', 403);
      Response::json($h($req, $user));
    }
    throw new HttpError('Rota não encontrada.', 404);
  }
}
