<?php
namespace App\Core;
class Audit {
  public static function log(int $accountId, ?int $userId, string $action, string $entity, ?int $entityId, ?array $old = null, ?array $new = null): void {
    foreach (['password_hash'] as $secret) { unset($old[$secret], $new[$secret]); }
    Db::insert('activity_logs', [
      'account_id' => $accountId, 'user_id' => $userId, 'action' => $action, 'entity' => $entity, 'entity_id' => $entityId,
      'old_data' => $old ? json_encode($old, JSON_UNESCAPED_UNICODE) : null,
      'new_data' => $new ? json_encode($new, JSON_UNESCAPED_UNICODE) : null,
      'ip' => $_SERVER['REMOTE_ADDR'] ?? null,
    ]);
  }
}
