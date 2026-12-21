<?php
declare(strict_types=1);

// Filkontroll: jämför sajtens kodfiler med ett godkänt läge.
//
// Ett lyckat intrång lämnar nästan alltid spår i filerna: en ny PHP-fil, en
// ändrad .htaccess, ett skript bland bilderna. Kontrollen räknar SHA-1 på alla
// kodfiler och jämför med det läge som senast godkändes i Studio
// (Översikt → Intrångsförsök → Filkontroll). Avvikelser visas där, och på
// live går ett mejl till admin när listan över avvikelser ändras.
//
// Körs från två håll:
//   api/security-log.php   varje gång panelen i Studio laddas
//   intrusion_daily_tick() högst en gång per dygn, efter en vanlig sidvisning
//
// Begränsning: den som kan skriva filer kan också ändra den här filen, och den
// som når databasen kan ändra det godkända läget. Kontrollen fångar det
// vanliga fallet (automatiska bakdörrar), inte en angripare som känner till den.
//
// Efter en utläggning: godkänn det nya läget i Studio.

require_once __DIR__ . '/intrusion_lib.php';

const INTEGRITY_MAX_FILES = 5000;
const INTEGRITY_MAX_LISTED = 40;

function integrity_is_code_file(string $name): bool
{
  $lower = strtolower($name);
  if ($lower === '.htaccess' || $lower === '.user.ini' || $lower === 'php.ini') {
    return true;
  }
  return preg_match('/\.(php\d?|phtml|pht|phar|inc|html?|shtml|js|mjs|css|cgi|pl|py|sh)$/', $lower) === 1;
}

/**
 * Alla kodfiler under sajtens rot: ['files' => [sökväg => [hash, size, mtime]], 'truncated' => bool].
 * overrides.js skrivs av Studio vid varje publicering och räknas inte.
 */
function integrity_scan(?string $root = null): array
{
  $root = rtrim($root ?? dirname(__DIR__), '/');
  $skipDirs = ['.git', 'node_modules'];
  $skipFiles = ['overrides.js'];
  $files = [];
  $truncated = false;

  $filter = new RecursiveCallbackFilterIterator(
    new RecursiveDirectoryIterator($root, FilesystemIterator::SKIP_DOTS),
    static fn (SplFileInfo $current): bool => !($current->isDir() && in_array($current->getFilename(), $skipDirs, true))
  );
  $iterator = new RecursiveIteratorIterator($filter, RecursiveIteratorIterator::LEAVES_ONLY, RecursiveIteratorIterator::CATCH_GET_CHILD);
  foreach ($iterator as $file) {
    if (!$file instanceof SplFileInfo || $file->isLink() || !$file->isFile() || !integrity_is_code_file($file->getFilename())) {
      continue;
    }
    $relative = substr($file->getPathname(), strlen($root) + 1);
    if (in_array($relative, $skipFiles, true)) {
      continue;
    }
    if (count($files) >= INTEGRITY_MAX_FILES) {
      $truncated = true;
      break;
    }
    $hash = @sha1_file($file->getPathname());
    if (!is_string($hash)) {
      continue;
    }
    $files[$relative] = ['hash' => $hash, 'size' => (int) $file->getSize(), 'mtime' => (int) $file->getMTime()];
  }
  ksort($files);
  return ['files' => $files, 'truncated' => $truncated];
}

function integrity_ensure_schema(PDO $pdo): void
{
  $pdo->exec(
    "CREATE TABLE IF NOT EXISTS security_file_baseline (
      site VARCHAR(10) NOT NULL,
      path_hash CHAR(40) NOT NULL,
      path VARCHAR(600) NOT NULL,
      hash CHAR(40) NOT NULL,
      size INT UNSIGNED NOT NULL DEFAULT 0,
      approved_at DATETIME NOT NULL,
      PRIMARY KEY (site, path_hash)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4"
  );
}

/** Det godkända läget: ['files' => [sökväg => hash], 'approvedAt' => 'Y-m-d H:i:s' eller null]. */
function integrity_baseline(PDO $pdo, string $site): array
{
  try {
    $stmt = $pdo->prepare('SELECT path, hash, approved_at FROM security_file_baseline WHERE site = :site');
    $stmt->execute([':site' => $site]);
    $rows = $stmt->fetchAll();
  } catch (PDOException $error) {
    if ($error->getCode() !== '42S02') {
      throw $error;
    }
    return ['files' => [], 'approvedAt' => null];
  }
  $files = [];
  $approvedAt = null;
  foreach ($rows as $row) {
    $files[(string) $row['path']] = (string) $row['hash'];
    if ($approvedAt === null || (string) $row['approved_at'] > $approvedAt) {
      $approvedAt = (string) $row['approved_at'];
    }
  }
  return ['files' => $files, 'approvedAt' => $approvedAt];
}

/** Gör filerna som de ser ut just nu till godkänt läge. Returnerar antalet filer. */
function integrity_approve(PDO $pdo, string $site, ?array $scan = null): int
{
  $scan ??= integrity_scan();
  integrity_ensure_schema($pdo);
  $now = gmdate('Y-m-d H:i:s');
  $pdo->beginTransaction();
  try {
    $pdo->prepare('DELETE FROM security_file_baseline WHERE site = :site')->execute([':site' => $site]);
    $insert = $pdo->prepare(
      'INSERT INTO security_file_baseline (site, path_hash, path, hash, size, approved_at) VALUES (:site, :path_hash, :path, :hash, :size, :at)'
    );
    foreach ($scan['files'] as $path => $info) {
      $insert->execute([
        ':site' => $site,
        ':path_hash' => sha1((string) $path),
        ':path' => intrusion_clip((string) $path, 600),
        ':hash' => $info['hash'],
        ':size' => $info['size'],
        ':at' => $now
      ]);
    }
    $pdo->commit();
  } catch (Throwable $error) {
    $pdo->rollBack();
    throw $error;
  }
  return count($scan['files']);
}

/**
 * Jämförelsen som Studio visar. kind: added (ny fil), changed, removed.
 * signature ändras när listan över avvikelser ändras (styr mejllarmet).
 */
function integrity_report(PDO $pdo, string $site, ?array $scan = null): array
{
  $scan ??= integrity_scan();
  $baseline = integrity_baseline($pdo, $site);
  $hasBaseline = $baseline['approvedAt'] !== null;
  $changes = [];
  if ($hasBaseline) {
    foreach ($scan['files'] as $path => $info) {
      $known = $baseline['files'][$path] ?? null;
      if ($known === null) {
        $changes[] = ['path' => (string) $path, 'kind' => 'added', 'mtime' => $info['mtime'], 'hash' => $info['hash']];
      } elseif ($known !== $info['hash']) {
        $changes[] = ['path' => (string) $path, 'kind' => 'changed', 'mtime' => $info['mtime'], 'hash' => $info['hash']];
      }
    }
    if (!$scan['truncated']) {
      foreach ($baseline['files'] as $path => $hash) {
        if (!isset($scan['files'][$path])) {
          $changes[] = ['path' => (string) $path, 'kind' => 'removed', 'mtime' => 0, 'hash' => ''];
        }
      }
    }
  }
  $order = ['added' => 0, 'changed' => 1, 'removed' => 2];
  usort($changes, static fn (array $a, array $b): int => [$order[$a['kind']], -$a['mtime'], $a['path']] <=> [$order[$b['kind']], -$b['mtime'], $b['path']]);
  $signature = $changes === [] ? '' : sha1(json_encode(array_map(static fn (array $c): array => [$c['path'], $c['kind'], $c['hash']], $changes)) ?: '');

  return [
    'hasBaseline' => $hasBaseline,
    'approvedAt' => $hasBaseline ? str_replace(' ', 'T', (string) $baseline['approvedAt']) . 'Z' : null,
    'fileCount' => count($scan['files']),
    'truncated' => $scan['truncated'],
    'changeCount' => count($changes),
    'changes' => array_map(static fn (array $c): array => [
      'path' => $c['path'],
      'kind' => $c['kind'],
      'modifiedAt' => $c['mtime'] > 0 ? gmdate('Y-m-d\TH:i:s\Z', $c['mtime']) : null
    ], array_slice($changes, 0, INTEGRITY_MAX_LISTED)),
    'signature' => $signature
  ];
}

/**
 * Dygnskontrollen. Första gången finns inget godkänt läge: då sparas nuläget.
 * Mejl går bara från live och bara när listan över avvikelser har ändrats.
 */
function integrity_daily_check(string $stampFile, string $previousSignature): void
{
  $pdo = intrusion_pdo();
  if (!$pdo instanceof PDO) {
    return;
  }
  $site = intrusion_site();
  $scan = integrity_scan();
  $report = integrity_report($pdo, $site, $scan);
  if (!$report['hasBaseline']) {
    integrity_approve($pdo, $site, $scan);
    return;
  }
  @file_put_contents($stampFile, $report['signature'], LOCK_EX);
  if ($report['signature'] === '' || $report['signature'] === $previousSignature || $site !== 'live') {
    return;
  }
  if (!function_exists('api_security_send_mail') || !function_exists('api_security_contact_recipient')) {
    return;
  }
  $to = api_security_contact_recipient();
  if ($to === '') {
    return;
  }
  $labels = ['added' => 'NY', 'changed' => 'ÄNDRAD', 'removed' => 'BORTTAGEN'];
  $lines = [];
  foreach ($report['changes'] as $change) {
    $when = $change['modifiedAt'] !== null
      ? (new DateTimeImmutable($change['modifiedAt']))->setTimezone(new DateTimeZone('Europe/Stockholm'))->format('Y-m-d H:i')
      : '';
    $label = $labels[$change['kind']] ?? $change['kind'];
    $lines[] = $label . ': ' . $change['path'] . ($when !== '' ? " ({$when})" : '');
  }
  $more = $report['changeCount'] - count($report['changes']);
  $host = isset($_SERVER['HTTP_HOST']) && is_string($_SERVER['HTTP_HOST']) ? intrusion_clip($_SERVER['HTTP_HOST'], 80) : 'sajten';
  $body = "Filkontrollen på {$host} hittade {$report['changeCount']} "
    . ($report['changeCount'] === 1 ? 'fil som skiljer sig' : 'filer som skiljer sig') . " från det godkända läget:\n\n"
    . implode("\n", $lines) . "\n"
    . ($more > 0 ? "… och {$more} till.\n" : '')
    . "\nHar du just lagt ut en ny version är det väntat. Godkänn då det nya läget i Studio:\n"
    . "Översikt → Intrångsförsök → Filkontroll → Godkänn nuläget.\n\n"
    . "Känner du inte igen ändringarna kan någon ha tagit sig in. Byt lösenord till FTP, databasen och Studio,\n"
    . "och lägg ut en ren kopia av sajten.\n";
  api_security_send_mail($to, 'Filer har ändrats på ' . $host, $body);
}
