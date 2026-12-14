<?php
namespace App\Core;

/** Upload seguro: o tipo é decidido pelos bytes do arquivo (não pelo nome nem pelo cabeçalho do cliente). */
class Uploads {
  const IMG = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp'];
  const DOC = ['application/pdf' => 'pdf', 'image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp'];

  public static function incoming(string $field): array {
    $f = $_FILES[$field] ?? null;
    if (!$f || $f['error'] === UPLOAD_ERR_NO_FILE) throw new HttpError('Selecione um arquivo.', 422, [$field => 'Selecione um arquivo.']);
    if ($f['error'] === UPLOAD_ERR_INI_SIZE || $f['error'] === UPLOAD_ERR_FORM_SIZE) throw new HttpError('O arquivo é maior que o limite do servidor.', 413);
    if ($f['error'] !== UPLOAD_ERR_OK || !is_uploaded_file($f['tmp_name'])) throw new HttpError('Falha no envio do arquivo. Tente novamente.', 400);
    return $f;
  }
  public static function sniff(string $path): ?string {
    $h = (string)file_get_contents($path, false, null, 0, 16);
    if (str_starts_with($h, '%PDF-')) return 'application/pdf'; if (str_starts_with($h, "\xFF\xD8\xFF")) return 'image/jpeg'; if (str_starts_with($h, "\x89PNG\r\n\x1a\n")) return 'image/png';
    if (str_starts_with($h, 'RIFF') && substr($h, 8, 4) === 'WEBP') return 'image/webp'; return null;
  }
  public static function dir(string $sub): string {
    $d = ROOT . '/storage/uploads/' . $sub; if (!is_dir($d) && !mkdir($d, 0750, true) && !is_dir($d)) throw new HttpError('Não foi possível gravar o arquivo.', 500); return $d;
  }
  /** Valida e grava. @return array{0:string,1:string,2:int} [nome armazenado, mime, bytes] */
  public static function store(string $field, array $allowed, int $maxBytes, string $sub): array {
    $f = self::incoming($field); if ($f['size'] > $maxBytes) throw new HttpError('O arquivo passa de ' . round($maxBytes / 1048576) . ' MB.', 413, [$field => 'Arquivo grande demais.']);
    $mime = self::sniff($f['tmp_name']); if (!$mime || !isset($allowed[$mime])) throw new HttpError('Tipo de arquivo não permitido. Envie ' . implode(', ', array_map('strtoupper', array_values($allowed))) . '.', 422, [$field => 'Tipo de arquivo não permitido.']);
    $name = bin2hex(random_bytes(20)); $dest = self::dir($sub) . '/' . $name;
    if (!move_uploaded_file($f['tmp_name'], $dest)) throw new HttpError('Não foi possível gravar o arquivo.', 500);
    @chmod($dest, 0640); return [$name, $mime, (int)filesize($dest)];
  }
  /** Foto de perfil: reduz para um quadrado de 256 px (GD, se existir) e descarta metadados. */
  public static function avatar(string $field, string $sub): string {
    [$name, $mime] = self::store($field, self::IMG, 3 * 1048576, $sub); $path = self::dir($sub) . '/' . $name;
    if (function_exists('imagecreatefromstring')) {
      $src = @imagecreatefromstring((string)file_get_contents($path));
      if ($src) { $w = imagesx($src); $h = imagesy($src); $s = min($w, $h); $dst = imagecreatetruecolor(256, 256); imagecopyresampled($dst, $src, 0, 0, intdiv($w - $s, 2), intdiv($h - $s, 2), 256, 256, $s, $s); imagejpeg($dst, $path, 85); }
    }
    return $name;
  }
  public static function send(string $path, string $mime, string $filename, bool $inline = true): never {
    if (!is_file($path)) throw new HttpError('Arquivo não encontrado.', 404);
    header('Content-Type: ' . $mime); header('Content-Length: ' . filesize($path)); header('X-Content-Type-Options: nosniff'); header('Cache-Control: private, max-age=3600');
    header('Content-Disposition: ' . ($inline ? 'inline' : 'attachment') . '; filename="' . preg_replace('/[^\w.\- ]+/u', '_', $filename) . '"'); readfile($path); exit;
  }
}
