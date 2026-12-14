<?php
namespace App\Modules\Reports;
use App\Core\{Audit, Db, Guard, HttpError, Request};

class ReportController {
  public static function kinds(Request $r, array $u): array {
    $o = []; foreach (ReportService::KINDS as $k => [$t, $d, $p, $us]) $o[] = ['key' => $k, 'title' => $t, 'description' => $d, 'period' => $p, 'user' => $us]; return ['reports' => $o];
  }
  private static function csvCell(string $s): string { if ($s !== '' && strpbrk($s[0], "=+-@\t\r")) $s = "'" . $s; return '"' . str_replace('"', '""', $s) . '"'; }   // evita injeção de fórmulas no Excel

  public static function show(Request $r, array $u): array {
    $a = $u['account_id']; $kind = (string)$r->params['kind']; if (!isset(ReportService::KINDS[$kind])) throw new HttpError('Relatório não encontrado.', 404);
    $from = (string)($r->query['from'] ?? date('Y-m-01')); $to = (string)($r->query['to'] ?? date('Y-m-t'));
    if (!Guard::date($from) || !Guard::date($to) || $from > $to) throw new HttpError('Informe um período válido.', 422); if ((strtotime($to) - strtotime($from)) / 86400 > 1830) throw new HttpError('O período máximo é de 5 anos.', 422);
    $user = !empty($r->query['user']) ? Guard::member($r->query['user'], $a, 'user') : null; $fmt = (string)($r->query['format'] ?? 'json'); $cur = $u['account']['currency'];
    $rep = ReportService::build($a, $kind, $from, $to, $user); $usesPeriod = ReportService::KINDS[$kind][2];
    $rep['period'] = $usesPeriod ? ['from' => $from, 'to' => $to] : null; $rep['currency'] = $cur;
    if ($fmt === 'json') return $rep;
    if (!in_array($fmt, ['csv', 'pdf'], true)) throw new HttpError('Formato inválido.', 422);
    Db::insert('financial_reports', ['account_id' => $a, 'kind' => $kind, 'params' => json_encode(['from' => $from, 'to' => $to, 'user' => $user]), 'format' => $fmt, 'generated_by' => $u['id']]);
    Audit::log($a, $u['id'], 'create', 'report_export', null, null, ['kind' => $kind, 'format' => $fmt]);
    $file = 'relatorio-' . $kind . ($usesPeriod ? "-{$from}_{$to}" : '-' . date('Y-m-d'));
    $all = $rep['rows']; if ($rep['totals']) $all[] = $rep['totals'] + ['_total' => true];
    if ($fmt === 'csv') {
      header('Content-Type: text/csv; charset=utf-8'); header("Content-Disposition: attachment; filename=\"$file.csv\""); header('Cache-Control: no-store'); echo "\xEF\xBB\xBF";
      echo implode(';', array_map(fn($c) => self::csvCell($c['label']), $rep['columns'])) . "\r\n";
      foreach ($all as $row) echo implode(';', array_map(fn($c) => self::csvCell(ReportService::fmt($row[$c['key']] ?? null, $c['type'], $cur, 'csv')), $rep['columns'])) . "\r\n"; exit;
    }
    $land = count($rep['columns']) > 5; $pdf = new SimplePdf($land, ($u['account']['name']) . ' · Finanças a Dois');
    $meta = [$u['account']['name']]; if ($usesPeriod) $meta[] = 'Período: ' . ReportService::fmt($from, 'date', $cur, 'pdf') . ' a ' . ReportService::fmt($to, 'date', $cur, 'pdf'); if ($user) $meta[] = 'Pessoa: ' . Db::val('SELECT name FROM users WHERE id=?', [$user]);
    $meta[] = 'Gerado em ' . date('d/m/Y H:i') . ' por ' . $u['name']; $pdf->heading($rep['title'], 'Finanças a Dois', $meta);
    $cells = fn($row) => ['cells' => array_map(fn($c) => ReportService::fmt($row[$c['key']] ?? null, $c['type'], $cur, 'pdf'), $rep['columns']), 'bold' => !empty($row['bold'])];
    $pdf->table($rep['columns'], array_map($cells, $rep['rows']), $rep['totals'] ? $cells($rep['totals'])['cells'] : null); foreach ($rep['notes'] as $n) $pdf->note($n);
    header('Content-Type: application/pdf'); header("Content-Disposition: attachment; filename=\"$file.pdf\""); header('Cache-Control: no-store'); echo $pdf->output(); exit;
  }
}
