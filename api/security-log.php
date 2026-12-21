<?php
declare(strict_types=1);

// Studio: statistik över intrångsförsök (visas under besöksstatistiken).
// POST {days: 7|28|90}. Kräver inloggning.

require __DIR__ . '/bootstrap.php';

api_require_method('POST');
api_require_authenticated_user();

$body = api_decode_request_json();
$days = isset($body['days']) ? (int) $body['days'] : 28;
if (!in_array($days, [7, 28, 90], true)) {
  $days = 28;
}

$pdo = api_get_pdo();
try {
  $stats = intrusion_stats($pdo, intrusion_site(), $days);
} catch (Throwable $error) {
  api_respond_json(500, [
    'ok' => false,
    'error' => 'security_log_failed',
    'message' => 'Kunde inte läsa loggen över intrångsförsök.'
  ]);
}

api_respond_json(200, ['ok' => true, 'retentionDays' => INTRUSION_RETENTION_DAYS] + $stats);
