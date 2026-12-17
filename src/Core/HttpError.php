<?php
namespace App\Core;
class HttpError extends \RuntimeException {
  public function __construct(string $msg, public int $status = 400, public array $fields = [], public string $kind = '') { parent::__construct($msg); }
}
