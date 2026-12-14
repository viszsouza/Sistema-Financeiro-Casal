<?php
namespace App\Core;
class Validator {
  private array $err = [];
  public function email(string $k, string $v): static { if (!filter_var($v, FILTER_VALIDATE_EMAIL) || strlen($v) > 190) $this->err[$k] = 'E-mail inválido.'; return $this; }
  public function required(string $k, string $v, string $msg = 'Campo obrigatório.'): static { if ($v === '') $this->err[$k] = $msg; return $this; }
  public function password(string $k, string $v): static {
    if (strlen($v) < 8 || !preg_match('/[A-Za-z]/', $v) || !preg_match('/\d/', $v)) $this->err[$k] = 'Use ao menos 8 caracteres, com letras e números.';
    return $this;
  }
  public function date(string $k, string $v): static { if ($v !== '' && (!($d = \DateTime::createFromFormat('Y-m-d', $v)) || $d->format('Y-m-d') !== $v)) $this->err[$k] = 'Data inválida.'; return $this; }
  public function check(): void { if ($this->err) throw new HttpError('Confira os campos destacados.', 422, $this->err); }
}
