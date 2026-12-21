<?php
declare(strict_types=1);

// Studio: intrångsförsök, spärrade adresser och filkontroll (under besöksstatistiken).
// POST {days: 7|28|90, action?: 'ban'|'unban'|'approve-files', ip?: string}. Kräver inloggning.

require __DIR__ . '/bootstrap.php';
require_once __DIR__ . '/integrity_lib.php';

api_require_method('POST');
api_require_authenticated_user();

$body = api_decode_request_json();
$days = isset($body['days']) ? (int) $body['days'] : 28;
if (!in_array($days, [7, 28, 90], true)) {
  $days = 28;
}
$action = isset($body['action']) && is_string($body['action']) ? $body['action'] : '';

$pdo = api_get_pdo();
$site = intrusion_site();

if ($action === 'ban' || $action === 'unban') {
  $ip = isset($body['ip']) && is_string($body['ip']) ? trim($body['ip']) : '';
  if (filter_var($ip, FILTER_VALIDATE_IP) === false) {
    api_respond_json(422, ['ok' => false, 'error' => 'invalid_ip', 'message' => 'Ogiltig IP-adress.']);
  }
  if ($action === 'ban' && $ip === api_security_client_ip()) {
    api_respond_json(422, ['ok' => false, 'error' => 'own_address', 'message' => 'Det är adressen du själv sitter på.']);
  }
  if ($action === 'ban' && intrusion_login_address_known($pdo, $ip)) {
    api_respond_json(422, ['ok' => false, 'error' => 'login_address', 'message' => 'Adressen har använts för att logga in i Studio och spärras inte.']);
  }
}

try {
  if ($action === 'ban') {
    intrusion_ban($pdo, $site, $ip, null, 'Spärrad i Studio', 0, INTRUSION_BAN_REPEAT_SECONDS);
  } elseif ($action === 'unban') {
    intrusion_unban($pdo, $site, $ip);
  } elseif ($action === 'approve-files') {
    integrity_approve($pdo, $site);
  }
  $stats = intrusion_stats($pdo, $site, $days);
} catch (Throwable $error) {
  api_respond_json(500, [
    'ok' => false,
    'error' => 'security_log_failed',
    'message' => 'Kunde inte läsa loggen över intrångsförsök.'
  ]);
}

// Filkontrollen får inte fälla hela panelen om en mapp inte går att läsa.
try {
  $files = integrity_report($pdo, $site);
  unset($files['signature']);
} catch (Throwable $error) {
  $files = null;
}

api_respond_json(200, ['ok' => true, 'retentionDays' => INTRUSION_RETENTION_DAYS, 'files' => $files] + $stats);
