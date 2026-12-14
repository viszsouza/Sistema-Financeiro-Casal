<?php
namespace App\Modules\Reports;

/** Gerador de PDF mínimo (texto e tabelas, Helvetica, Latin-1) sem dependências, para rodar em qualquer hospedagem. */
class SimplePdf {
  const W = [32 => 278, 278, 355, 556, 556, 889, 667, 191, 333, 333, 389, 584, 278, 333, 278, 278, 556, 556, 556, 556, 556, 556, 556, 556, 556, 556, 278, 278, 584, 584, 584, 556, 1015, 667, 667, 722, 722, 667, 611, 778, 722, 278, 500, 667, 556, 833, 722, 778, 667, 778, 722, 667, 611, 722, 667, 944, 667, 667, 611, 278, 278, 278, 469, 556, 333, 556, 556, 500, 556, 556, 278, 556, 556, 222, 222, 500, 222, 833, 556, 556, 556, 556, 333, 500, 278, 556, 500, 722, 500, 500, 500, 334, 260, 334, 584];
  const ACC = ['á' => 'a', 'à' => 'a', 'â' => 'a', 'ã' => 'a', 'ä' => 'a', 'é' => 'e', 'è' => 'e', 'ê' => 'e', 'ë' => 'e', 'í' => 'i', 'ì' => 'i', 'î' => 'i', 'ï' => 'i', 'ó' => 'o', 'ò' => 'o', 'ô' => 'o', 'õ' => 'o', 'ö' => 'o', 'ú' => 'u', 'ù' => 'u', 'û' => 'u', 'ü' => 'u', 'ç' => 'c', 'ñ' => 'n',
    'Á' => 'A', 'À' => 'A', 'Â' => 'A', 'Ã' => 'A', 'Ä' => 'A', 'É' => 'E', 'È' => 'E', 'Ê' => 'E', 'Ë' => 'E', 'Í' => 'I', 'Ì' => 'I', 'Î' => 'I', 'Ï' => 'I', 'Ó' => 'O', 'Ò' => 'O', 'Ô' => 'O', 'Õ' => 'O', 'Ö' => 'O', 'Ú' => 'U', 'Ù' => 'U', 'Û' => 'U', 'Ü' => 'U', 'Ç' => 'C', 'Ñ' => 'N'];
  const SPECIAL = [0x2014 => 0x97, 0x2013 => 0x96, 0x2022 => 0x95, 0x2026 => 0x85, 0x201C => 0x93, 0x201D => 0x94, 0x2018 => 0x91, 0x2019 => 0x92, 0x20AC => 0x80, 0x25B2 => 0x5E, 0x25BC => 0x76];
  public float $pw; public float $ph; private array $pages = []; private string $cur = ''; private float $y; private float $m = 36;
  private string $footerLeft = '';

  public function __construct(bool $landscape = false, string $footerLeft = '') { [$this->pw, $this->ph] = $landscape ? [842, 595] : [595, 842]; $this->footerLeft = $footerLeft; $this->newPage(); }
  private function newPage(): void { if ($this->cur !== '' || $this->pages) $this->pages[] = $this->cur; $this->cur = ''; $this->y = $this->ph - $this->m; }

  /** UTF-8 → bytes CP1252 */
  public static function enc(string $s): string {
    $o = ''; foreach (preg_split('//u', $s, -1, PREG_SPLIT_NO_EMPTY) ?: [] as $ch) { $c = mb_ord_compat($ch); $o .= $c < 128 ? chr($c) : (isset(self::SPECIAL[$c]) ? chr(self::SPECIAL[$c]) : ($c < 256 ? chr($c) : '?')); } return $o;
  }
  public function width(string $s, float $size, bool $bold = false): float {
    $w = 0; foreach (str_split(self::enc(strtr($s, self::ACC))) as $b) { $o = ord($b); $w += self::W[$o] ?? 556; } return $w * $size / 1000 * ($bold ? 1.06 : 1);
  }
  public function fit(string $s, float $max, float $size, bool $bold = false): string {
    if ($this->width($s, $size, $bold) <= $max) return $s; $chars = preg_split('//u', $s, -1, PREG_SPLIT_NO_EMPTY); while ($chars && $this->width(implode('', $chars) . '…', $size, $bold) > $max) array_pop($chars); return implode('', $chars) . '…';
  }
  private function esc(string $b): string { return strtr($b, ['\\' => '\\\\', '(' => '\\(', ')' => '\\)', "\r" => '']); }
  public function text(float $x, float $y, string $s, float $size = 9, bool $bold = false, array $rgb = [0, 0, 0], string $align = 'l', float $boxW = 0): void {
    if ($align === 'r') $x += $boxW - $this->width($s, $size, $bold); elseif ($align === 'c') $x += ($boxW - $this->width($s, $size, $bold)) / 2;
    $this->cur .= sprintf("BT /%s %.1F Tf %.3F %.3F %.3F rg %.2F %.2F Td (%s) Tj ET\n", $bold ? 'F2' : 'F1', $size, $rgb[0], $rgb[1], $rgb[2], $x, $y, $this->esc(self::enc($s)));
  }
  public function rect(float $x, float $y, float $w, float $h, array $rgb): void { $this->cur .= sprintf("%.3F %.3F %.3F rg %.2F %.2F %.2F %.2F re f\n", $rgb[0], $rgb[1], $rgb[2], $x, $y, $w, $h); }
  public function line(float $x1, float $y1, float $x2, float $y2, array $rgb = [0.8, 0.85, 0.83]): void { $this->cur .= sprintf("%.3F %.3F %.3F RG 0.5 w %.2F %.2F m %.2F %.2F l S\n", $rgb[0], $rgb[1], $rgb[2], $x1, $y1, $x2, $y2); }

  public function heading(string $title, string $sub = '', array $meta = []): void {
    $this->rect(0, $this->ph - 70, $this->pw, 70, [0.07, 0.25, 0.22]); $this->text($this->m, $this->ph - 38, $title, 18, true, [1, 1, 1]); if ($sub !== '') $this->text($this->m, $this->ph - 56, $sub, 9.5, false, [0.82, 0.93, 0.9]);
    $this->y = $this->ph - 92; foreach ($meta as $line) { $this->text($this->m, $this->y, $line, 9, false, [0.35, 0.42, 0.4]); $this->y -= 13; } $this->y -= 6;
  }
  /** @param array<int,array{label:string,type:string}> $cols  @param array<int,array<int,string>> $rows já formatadas */
  public function table(array $cols, array $rows, ?array $totals = null): void {
    $avail = $this->pw - 2 * $this->m; $wt = array_map(fn($c) => ['text' => 3.2, 'money' => 1.7, 'date' => 1.2, 'pct' => 1, 'int' => 1][$c['type']] ?? 2, $cols); $sum = array_sum($wt); $cw = array_map(fn($w) => $avail * $w / $sum, $wt); $size = 8.5; $rh = 16;
    $head = function () use ($cols, $cw, $rh) { $x = $this->m; $this->rect($this->m, $this->y - $rh + 4, $this->pw - 2 * $this->m, $rh, [0.9, 0.95, 0.93]);
      foreach ($cols as $i => $c) { $r = $c['type'] !== 'text' && $c['type'] !== 'date'; $this->text($x + 4, $this->y - 7, $this->fit($c['label'], $cw[$i] - 8, 8.5, true), 8.5, true, [0.07, 0.25, 0.22], $r ? 'r' : 'l', $cw[$i] - 8); $x += $cw[$i]; } $this->y -= $rh; };
    $head(); $zebra = false;
    $drawRow = function (array $cells, bool $bold, bool $top) use ($cols, $cw, $size, $rh) {
      if ($this->y - $rh < $this->m + 24) { $this->newPage(); $this->y = $this->ph - $this->m; ($this->headFn)(); }
      if ($top) $this->line($this->m, $this->y + 3, $this->pw - $this->m, $this->y + 3, [0.07, 0.25, 0.22]);
      $x = $this->m; foreach ($cols as $i => $c) { $r = $c['type'] !== 'text' && $c['type'] !== 'date'; $this->text($x + 4, $this->y - 6, $this->fit((string)($cells[$i] ?? ''), $cw[$i] - 8, $size, $bold), $size, $bold, [0.1, 0.13, 0.12], $r ? 'r' : 'l', $cw[$i] - 8); $x += $cw[$i]; } $this->y -= $rh; };
    $this->headFn = $head;
    foreach ($rows as $row) { if ($zebra && $this->y - $rh >= $this->m + 24) $this->rect($this->m, $this->y - $rh + 4, $this->pw - 2 * $this->m, $rh, [0.965, 0.978, 0.972]); $drawRow($row['cells'] ?? $row, !empty($row['bold']), false); $zebra = !$zebra; }
    if ($totals) { $drawRow($totals, true, true); }
  }
  private $headFn;
  public function note(string $s): void { if ($this->y < $this->m + 40) { $this->newPage(); } $this->y -= 8; foreach (explode("\n", wordwrap_u($s, 120)) as $l) { $this->text($this->m, $this->y, $l, 8, false, [0.4, 0.45, 0.43]); $this->y -= 11; } }

  public function output(): string {
    $this->pages[] = $this->cur; $n = count($this->pages); $objs = []; $kids = [];
    $objs[1] = '<< /Type /Catalog /Pages 2 0 R >>'; $objs[3] = '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica /Encoding /WinAnsiEncoding >>'; $objs[4] = '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica-Bold /Encoding /WinAnsiEncoding >>';
    foreach ($this->pages as $i => $content) {
      $foot = ''; $save = $this->cur; $this->cur = ''; $this->line($this->m, 30, $this->pw - $this->m, 30); $this->text($this->m, 18, $this->footerLeft, 7.5, false, [0.45, 0.5, 0.48]); $this->text($this->m, 18, 'Página ' . ($i + 1) . ' de ' . $n, 7.5, false, [0.45, 0.5, 0.48], 'r', $this->pw - 2 * $this->m); $foot = $this->cur; $this->cur = $save;
      $c = $content . $foot; $pid = 5 + $i * 2; $cid = $pid + 1; $kids[] = "$pid 0 R";
      $objs[$pid] = sprintf('<< /Type /Page /Parent 2 0 R /MediaBox [0 0 %d %d] /Resources << /Font << /F1 3 0 R /F2 4 0 R >> >> /Contents %d 0 R >>', $this->pw, $this->ph, $cid); $objs[$cid] = "<< /Length " . strlen($c) . " >>\nstream\n$c\nendstream";
    }
    $objs[2] = '<< /Type /Pages /Kids [' . implode(' ', $kids) . "] /Count $n >>"; ksort($objs);
    $out = "%PDF-1.4\n%\xE2\xE3\xCF\xD3\n"; $off = [];
    foreach ($objs as $id => $body) { $off[$id] = strlen($out); $out .= "$id 0 obj\n$body\nendobj\n"; }
    $x = strlen($out); $max = max(array_keys($objs)); $out .= "xref\n0 " . ($max + 1) . "\n0000000000 65535 f \n"; for ($i = 1; $i <= $max; $i++) $out .= isset($off[$i]) ? sprintf("%010d 00000 n \n", $off[$i]) : "0000000000 65535 f \n";
    return $out . "trailer\n<< /Size " . ($max + 1) . " /Root 1 0 R >>\nstartxref\n$x\n%%EOF";
  }
}
if (!function_exists('mb_ord_compat')) {
  function mb_ord_compat(string $ch): int { $b = array_values(unpack('C*', $ch)); $n = count($b); if ($n === 1) return $b[0]; if ($n === 2) return (($b[0] & 0x1F) << 6) | ($b[1] & 0x3F); if ($n === 3) return (($b[0] & 0x0F) << 12) | (($b[1] & 0x3F) << 6) | ($b[2] & 0x3F); return (($b[0] & 0x07) << 18) | (($b[1] & 0x3F) << 12) | (($b[2] & 0x3F) << 6) | ($b[3] & 0x3F); }
  function wordwrap_u(string $s, int $w): string { return wordwrap($s, $w, "\n", true); }
}
