<?php
namespace App\Core;
class Mailer {
  public static function send(string $to, string $subject, string $html): void {
    if (str_ends_with(strtolower($to), '.invalid')) return;   // contas de demonstração
    if (cfg('env') === 'dev') { file_put_contents(ROOT . '/storage/logs/mail.log', "[" . date('c') . "] TO $to | $subject\n$html\n\n", FILE_APPEND); return; }
    $m = cfg('mail');
    $headers = "MIME-Version: 1.0\r\nContent-Type: text/html; charset=UTF-8\r\nFrom: =?UTF-8?B?" . base64_encode($m['from_name']) . "?= <{$m['from']}>\r\n";
    @mail($to, '=?UTF-8?B?' . base64_encode($subject) . '?=', $html, $headers);   // troque por SMTP/PHPMailer se preferir
  }
  public static function layout(string $title, string $body): string {
    $t = htmlspecialchars($title); $n = htmlspecialchars(cfg('app_name'));
    return "<div style='font-family:Arial,sans-serif;max-width:520px;margin:auto;padding:24px;color:#12211E'><h2 style='color:#0F5A4E'>$t</h2>$body<hr style='border:none;border-top:1px solid #dde6e3;margin:24px 0'><small style='color:#6b7b77'>$n</small></div>";
  }
}
