<?php
declare(strict_types=1);

// Logg över intrångsförsök (visas i Studio under besöksstatistiken).
//
// Skrivs från tre håll:
//   api/trap.php      – 403/404 som ser ut som sökningar efter sårbarheter
//   api/*.php         – misslyckade inloggningar, spärrar, formulärrobotar
//   seo.php           – injektionsmönster i adressen till en riktig sida
//
// Regel: loggningen får aldrig störa en vanlig sidvisning. Alla fel sväljs och
// databasen rörs bara när något ska loggas. Skriptet avslutas bara i två fall:
// adressen är spärrad (intrusion_enforce_ban) eller adressen till en riktig
// sida innehåller ett injektionsmönster (intrusion_inspect_request). Båda ger 403.
//
// Spärr: fem försök inom ett dygn i kategorierna i intrusion_ban_categories()
// spärrar adressen ett dygn, vid återfall en vecka. Spärren ligger som en fil
// i cache/security (en stat per sidvisning, ingen databas) och som en rad i
// security_ip_bans (för Studio). Statiska filer går inte via PHP och spärras inte.
//
// Tabeller:
//   security_event_counts  exakt antal per dag och kategori
//   security_ip_counts     exakt antal per dag och IP-adress
//   security_events        detaljrader (högst 40 per IP och dag)
//   security_ip_bans       spärrade adresser
// Stage och live delar databas, därför kolumnen site.

const INTRUSION_RETENTION_DAYS = 90;
const INTRUSION_DETAIL_ROWS_PER_IP_PER_DAY = 40;
const INTRUSION_BAN_THRESHOLD = 5;
const INTRUSION_BAN_WINDOW_SECONDS = 86400;
const INTRUSION_BAN_SECONDS = 86400;
const INTRUSION_BAN_REPEAT_SECONDS = 604800;
const INTRUSION_FILE_CHECK_INTERVAL_SECONDS = 86400;

/** Kategorier som räknas som försök, med etikett för Studio. */
function intrusion_categories(): array
{
  return [
    'login' => 'Inloggningsförsök i Studio',
    'login2fa' => 'Rätt lösenord, fel 2FA-kod',
    'blocked' => 'Stoppade av hastighetsspärren',
    'api' => 'Anrop mot Studio utan inloggning',
    'wordpress' => 'Letar efter WordPress',
    'config' => 'Letar efter lösenords- och backupfiler',
    'admin' => 'Letar efter adminpaneler',
    'shell' => 'Letar efter bakdörrar och skript',
    'injection' => 'Injektionsförsök',
    'spam' => 'Formulärrobotar'
  ];
}

function intrusion_site(): string
{
  $host = isset($_SERVER['HTTP_HOST']) && is_string($_SERVER['HTTP_HOST']) ? strtolower(trim($_SERVER['HTTP_HOST'])) : '';
  $host = preg_replace('/:\d+$/', '', $host) ?? '';
  if ($host === '' || $host === 'localhost' || $host === '127.0.0.1' || $host === '[::1]'
    || str_ends_with($host, '.localhost') || str_ends_with($host, '.test')) {
    return 'local';
  }
  return str_starts_with($host, 'stage.') ? 'stage' : 'live';
}

function intrusion_clip(string $value, int $max): string
{
  $value = preg_replace('/[\x00-\x1F\x7F]+/', ' ', $value) ?? '';
  if (function_exists('mb_substr')) {
    $value = mb_substr(mb_scrub($value, 'UTF-8'), 0, $max, 'UTF-8');
  } else {
    $value = substr($value, 0, $max);
  }
  return trim($value);
}

/**
 * Injektionsmönster i en adress. Används både för 403/404 och för riktiga sidor.
 * Returnerar en kort beskrivning eller null.
 */
function intrusion_match_injection(string $uri): ?string
{
  $decoded = strtolower(rawurldecode(str_replace('+', ' ', $uri)));
  if (strpos($decoded, '%') !== false) {
    $decoded = strtolower(rawurldecode($decoded)); // dubbelkodat
  }
  $rules = [
    'Katalogklättring' => '#\.\./|\.\.\\\\|/etc/passwd|/proc/self|win\.ini|boot\.ini#',
    'SQL-injektion' => '#union[\s/*]+(all[\s/*]+)?select|information_schema|\bsleep\s*\(|benchmark\s*\(|\bor\s+1\s*=\s*1|\'\s*or\s*\'|;\s*drop\s+table|waitfor\s+delay|extractvalue\s*\(|updatexml\s*\(#',
    'Skriptinjektion' => '#<script|javascript:|onerror\s*=|onload\s*=|<svg[^>]*on\w+\s*=|<iframe#',
    'Kodkörning' => '#php://|data://text|expect://|phar://|\$\{jndi:|base64_decode\s*\(|\beval\s*\(|\bsystem\s*\(|passthru\s*\(|shell_exec\s*\(|allow_url_include|auto_prepend_file|\bcmd\.exe|/bin/(ba)?sh|\bwget\s+http|\bcurl\s+http|\{\{.*\}\}#',
    'Nollbyte' => '#\x00#'
  ];
  foreach ($rules as $label => $pattern) {
    if (preg_match($pattern, $decoded) === 1) {
      return $label;
    }
  }
  return null;
}

/**
 * Bedömer en adress som gav 403 eller 404.
 * Returnerar ['category' => ..., 'detail' => ...] eller null om det inte ser
 * ut som ett intrångsförsök (gamla bildlänkar, gissade sidor, robots m.m.).
 */
function intrusion_classify_request(string $uri): ?array
{
  $injection = intrusion_match_injection($uri);
  if ($injection !== null) {
    return ['category' => 'injection', 'detail' => $injection];
  }

  $path = parse_url($uri, PHP_URL_PATH);
  if (!is_string($path) || $path === '') {
    $path = '/';
  }
  $path = strtolower(rawurldecode($path));
  $path = preg_replace('#/+#', '/', $path) ?? $path;
  $query = strtolower((string) (parse_url($uri, PHP_URL_QUERY) ?? ''));
  $name = basename($path);

  // WordPress. Gamla bildlänkar under /wp-content/uploads räknas inte.
  if (preg_match('#(^|/)(wp-login\.php|xmlrpc\.php|wp-cron\.php|wp-config[^/]*|wp-signup\.php|wp-activate\.php|wp-load\.php|wp-settings\.php|wp-mail\.php|wp-trackback\.php|wp-comments-post\.php|wlwmanifest\.xml|wp-blog-header\.php|wp-links-opml\.php)$#', $path, $m) === 1) {
    return ['category' => 'wordpress', 'detail' => $m[2]];
  }
  if (preg_match('#(^|/)(wp-admin|wp-json|wp-includes)(/|$)#', $path, $m) === 1) {
    return ['category' => 'wordpress', 'detail' => $m[2]];
  }
  if (preg_match('#(^|/)wp-content/(plugins|themes|mu-plugins|upgrade|cache|languages)(/|$)#', $path, $m) === 1) {
    return ['category' => 'wordpress', 'detail' => 'wp-content/' . $m[2]];
  }
  if (preg_match('#(^|/)wp-content/uploads/.*\.(php\d?|phtml|phar)$#', $path) === 1) {
    return ['category' => 'shell', 'detail' => 'Skript i uploads'];
  }
  if (preg_match('#^/(wp|wp\d|wordpress|wp-old|wordpress-old|blog/wp-[a-z]+)(/|$)#', $path, $m) === 1) {
    return ['category' => 'wordpress', 'detail' => '/' . $m[1]];
  }
  if (strpos($query, 'rest_route=') !== false || preg_match('#(^|&)author=\d#', $query) === 1) {
    return ['category' => 'wordpress', 'detail' => 'Användaruppräkning'];
  }

  // Dolda filer och kataloger (.env, .git, .aws …) utom .well-known.
  if (preg_match('#(^|/)\.(?!well-known(/|$))([a-z0-9_][^/]*)#', $path, $m) === 1) {
    return ['category' => 'config', 'detail' => '.' . intrusion_clip($m[3], 40)];
  }

  // Adminpaneler och kända sårbara tjänster.
  if (preg_match('#(^|/)(phpmyadmin|pma|myadmin|mysqladmin|adminer(-[\d.]+)?(\.php)?|cpanel|whm|enhancecp|administrator|server-status|server-info|cgi-bin|hnap1|boaform|actuator|solr|jenkins|_profiler|telescope|autodiscover|owa|ecp|druid|geoserver|console|webui|vendor/phpunit|manager/html|remote/login|sdk|evox|nmaplowercheck\d*)(/|$)#', $path, $m) === 1) {
    return ['category' => 'admin', 'detail' => $m[2]];
  }
  if (preg_match('#^/(admin|adm|backend|controlpanel|siteadmin)(/|\.php|\.html?|$)#', $path, $m) === 1) {
    return ['category' => 'admin', 'detail' => '/' . $m[1]];
  }

  // Konfigurations-, nyckel- och backupfiler.
  if (preg_match('#^(config|configuration|settings|secrets?|credentials?|env|runtime-config|app-config|appsettings|meta|parameters|database|db|local|production|firebase|aws-exports|swagger|openapi)(\.[a-z0-9_-]+)?\.(json|js|ya?ml|ini|inc|php|xml|toml|properties|env|txt)$#', $name) === 1
    || in_array($name, ['phpinfo.php', 'info.php', 'php.ini', 'web.config', 'composer.json', 'composer.lock', 'package.json', 'package-lock.json', 'yarn.lock', 'docker-compose.yml', 'dockerfile', 'error_log', 'debug.log', 'access.log', 'error.log', 'id_rsa', 'id_ed25519', 'authorized_keys', 'server.key', 'privkey.pem', 'readme.html', 'license.txt', 'sftp-config.json', 'filezilla.xml', 'wordfence-waf.php', 'adm.php'], true)) {
    return ['category' => 'config', 'detail' => intrusion_clip($name, 60)];
  }
  if (preg_match('#\.(sql|sqlite3?|db|mdb|bak|backup|old|orig|save|swp|zip|rar|7z|tar|tgz|bz2|pem|key|p12|pfx|kdbx|log|env)$#', $name, $m) === 1
    || preg_match('#\.(sql|tar)\.(gz|bz2|xz|zip)$#', $name, $m) === 1) {
    return ['category' => 'config', 'detail' => 'Backup/dump (.' . $m[1] . ')'];
  }
  if (preg_match('#^/(old|new|backup|backups|bak|bk|bc|dump|dumps|sql|db|database|temp|tmp|test|testing|staging|dev|demo|archive|wc-logs|private|secret)(/|$)#', $path, $m) === 1) {
    return ['category' => 'config', 'detail' => '/' . $m[1]];
  }

  // Skript som inte finns på sajten: sökningar efter bakdörrar och sårbar kod.
  if (preg_match('#\.(php\d?|phtml|phar|asp|aspx|ashx|jsp|jspx|cgi|pl|py|sh|cfm|do|action|exe|dll)$#', $name, $m) === 1) {
    return ['category' => 'shell', 'detail' => intrusion_clip($name, 60)];
  }

  return null;
}

function intrusion_pdo(): ?PDO
{
  static $pdo = null;
  static $tried = false;
  if ($tried) {
    return $pdo;
  }
  $tried = true;
  try {
    $path = dirname(__DIR__) . '/.db-config.php';
    if (!is_file($path)) {
      return null;
    }
    $cfg = require $path;
    if (!is_array($cfg) || !isset($cfg['host'], $cfg['database'], $cfg['username'])) {
      return null;
    }
    $dsn = sprintf('mysql:host=%s;dbname=%s;charset=%s', $cfg['host'], $cfg['database'], $cfg['charset'] ?? 'utf8mb4');
    $pdo = new PDO($dsn, (string) $cfg['username'], (string) ($cfg['password'] ?? ''), [
      PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
      PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
      PDO::ATTR_EMULATE_PREPARES => false,
      PDO::ATTR_TIMEOUT => 3
    ]);
  } catch (Throwable $error) {
    $pdo = null;
  }
  return $pdo;
}

function intrusion_ensure_schema(PDO $pdo): void
{
  $pdo->exec(
    "CREATE TABLE IF NOT EXISTS security_event_counts (
      day DATE NOT NULL,
      site VARCHAR(10) NOT NULL,
      category VARCHAR(20) NOT NULL,
      hits INT UNSIGNED NOT NULL DEFAULT 0,
      PRIMARY KEY (day, site, category)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4"
  );
  $pdo->exec(
    "CREATE TABLE IF NOT EXISTS security_ip_counts (
      day DATE NOT NULL,
      site VARCHAR(10) NOT NULL,
      ip VARCHAR(64) NOT NULL,
      country CHAR(2) NULL,
      hits INT UNSIGNED NOT NULL DEFAULT 0,
      last_seen DATETIME NOT NULL,
      PRIMARY KEY (day, site, ip)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4"
  );
  $pdo->exec(
    "CREATE TABLE IF NOT EXISTS security_events (
      id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
      created_at DATETIME NOT NULL,
      day DATE NOT NULL,
      site VARCHAR(10) NOT NULL,
      category VARCHAR(20) NOT NULL,
      ip VARCHAR(64) NOT NULL,
      country CHAR(2) NULL,
      method VARCHAR(10) NOT NULL DEFAULT '',
      path VARCHAR(255) NOT NULL DEFAULT '',
      detail VARCHAR(255) NOT NULL DEFAULT '',
      user_agent VARCHAR(255) NOT NULL DEFAULT '',
      status SMALLINT UNSIGNED NOT NULL DEFAULT 0,
      KEY idx_site_id (site, id),
      KEY idx_site_category (site, category, id),
      KEY idx_created (created_at)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4"
  );
}

function intrusion_today(): string
{
  return (new DateTimeImmutable('now', new DateTimeZone('Europe/Stockholm')))->format('Y-m-d');
}

/** Kategorier som bara en angripare ger upphov till. Formulär och inloggning har egna spärrar. */
function intrusion_ban_categories(): array
{
  return ['wordpress', 'config', 'admin', 'shell', 'injection'];
}

function intrusion_client_ip(): string
{
  $ip = isset($_SERVER['REMOTE_ADDR']) && is_string($_SERVER['REMOTE_ADDR']) ? trim($_SERVER['REMOTE_ADDR']) : '';
  return $ip !== '' && filter_var($ip, FILTER_VALIDATE_IP) !== false ? $ip : '';
}

/** Mapp för spärrfiler och tidsstämplar. cache/.htaccess stänger den utifrån. */
function intrusion_state_dir(bool $create = false): string
{
  $dir = dirname(__DIR__) . '/cache/security';
  if ($create && !is_dir($dir)) {
    @mkdir($dir, 0755, true);
  }
  return $dir;
}

function intrusion_ban_path(string $ip): string
{
  return intrusion_state_dir() . '/' . sha1('ban|' . $ip) . '.ban';
}

/** Sekunder kvar av spärren, 0 om adressen inte är spärrad. */
function intrusion_ban_remaining(string $ip): int
{
  $file = intrusion_ban_path($ip);
  if (!is_file($file)) {
    return 0;
  }
  $left = (int) @file_get_contents($file) - time();
  if ($left <= 0) {
    @unlink($file);
    return 0;
  }
  return $left;
}

function intrusion_deny(int $retryAfterSeconds = 0): never
{
  http_response_code(403);
  if ($retryAfterSeconds > 0) {
    header('Retry-After: ' . $retryAfterSeconds);
  }
  header('Cache-Control: no-store');
  header('X-Robots-Tag: noindex');
  header('Content-Type: text/plain; charset=utf-8');
  echo "403 Forbidden\n";
  exit;
}

/** Först i varje sida och API-anrop: en spärrad adress får 403 och inget mer. */
function intrusion_enforce_ban(): void
{
  if (PHP_SAPI === 'cli') {
    return;
  }
  $ip = intrusion_client_ip();
  if ($ip === '') {
    return;
  }
  $left = intrusion_ban_remaining($ip);
  if ($left > 0) {
    intrusion_deny($left);
  }
}

function intrusion_ensure_ban_schema(PDO $pdo): void
{
  $pdo->exec(
    "CREATE TABLE IF NOT EXISTS security_ip_bans (
      site VARCHAR(10) NOT NULL,
      ip VARCHAR(64) NOT NULL,
      country CHAR(2) NULL,
      reason VARCHAR(255) NOT NULL DEFAULT '',
      hits INT UNSIGNED NOT NULL DEFAULT 0,
      times INT UNSIGNED NOT NULL DEFAULT 1,
      banned_at DATETIME NOT NULL,
      banned_until DATETIME NOT NULL,
      PRIMARY KEY (site, ip),
      KEY idx_until (banned_until)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4"
  );
}

/** Kör $work och skapar spärrtabellen om den saknas. */
function intrusion_with_ban_schema(PDO $pdo, callable $work)
{
  try {
    return $work();
  } catch (PDOException $error) {
    if ($error->getCode() !== '42S02') {
      throw $error;
    }
    intrusion_ensure_ban_schema($pdo);
    return $work();
  }
}

function intrusion_ban_write_file(string $ip, int $until): void
{
  intrusion_state_dir(true);
  @file_put_contents(intrusion_ban_path($ip), (string) $until, LOCK_EX);
}

/** Googlebot, Bingbot m.fl. bekräftade med omvänd och framåtriktad DNS. */
function intrusion_is_verified_crawler(string $ip): bool
{
  $host = @gethostbyaddr($ip);
  if (!is_string($host) || $host === '' || $host === $ip) {
    return false;
  }
  $host = strtolower($host);
  if (preg_match('/\.(googlebot\.com|google\.com|search\.msn\.com|applebot\.apple\.com|yandex\.(ru|net|com))$/', $host) !== 1) {
    return false;
  }
  $forward = @gethostbynamel($host);
  if (is_array($forward) && in_array($ip, $forward, true)) {
    return true;
  }
  $packed = @inet_pton($ip);
  foreach ((array) @dns_get_record($host, DNS_AAAA) as $record) {
    if (isset($record['ipv6']) && $packed !== false && @inet_pton((string) $record['ipv6']) === $packed) {
      return true;
    }
  }
  return false;
}

/** Har någon loggat in i Studio från adressen (inom loggens 90 dagar)? */
function intrusion_login_address_known(PDO $pdo, string $ip): bool
{
  try {
    $stmt = $pdo->prepare("SELECT 1 FROM security_events WHERE category = 'login_ok' AND ip = :ip LIMIT 1");
    $stmt->execute([':ip' => $ip]);
    return $stmt->fetchColumn() !== false;
  } catch (PDOException $error) {
    return false;
  }
}

/** Adresser som aldrig spärras: de som har loggat in i Studio och bekräftade sökrobotar. */
function intrusion_ip_exempt(PDO $pdo, string $ip): bool
{
  if (intrusion_login_address_known($pdo, $ip)) {
    return true;
  }
  if (PHP_SAPI === 'cli' || intrusion_site() === 'local') {
    return false; // inga DNS-uppslag i test
  }
  $marker = intrusion_state_dir() . '/' . sha1('crawler|' . $ip) . '.ok';
  $mtime = @filemtime($marker);
  if ($mtime !== false && time() - $mtime < 7 * 86400) {
    return true;
  }
  if (intrusion_is_verified_crawler($ip)) {
    intrusion_state_dir(true);
    @touch($marker);
    return true;
  }
  return false;
}

/** Spärrar adressen och returnerar tidpunkten (epoch) då spärren går ut. */
function intrusion_ban(PDO $pdo, string $site, string $ip, ?string $country, string $reason, int $hits, ?int $seconds = null): int
{
  return intrusion_with_ban_schema($pdo, static function () use ($pdo, $site, $ip, $country, $reason, $hits, $seconds): int {
    $stmt = $pdo->prepare('SELECT times FROM security_ip_bans WHERE site = :site AND ip = :ip');
    $stmt->execute([':site' => $site, ':ip' => $ip]);
    $previous = $stmt->fetchColumn();
    $times = $previous === false ? 1 : (int) $previous + 1;
    $length = $seconds ?? ($times > 1 ? INTRUSION_BAN_REPEAT_SECONDS : INTRUSION_BAN_SECONDS);
    $now = time();
    $until = $now + $length;
    if ($country === null) {
      $stmt = $pdo->prepare('SELECT MAX(country) FROM security_ip_counts WHERE ip = :ip');
      $stmt->execute([':ip' => $ip]);
      $found = $stmt->fetchColumn();
      $country = is_string($found) && $found !== '' ? $found : null;
    }
    $pdo->prepare(
      'INSERT INTO security_ip_bans (site, ip, country, reason, hits, times, banned_at, banned_until)
       VALUES (:site, :ip, :country, :reason, :hits, 1, :at, :until)
       ON DUPLICATE KEY UPDATE country = VALUES(country), reason = VALUES(reason), hits = VALUES(hits),
         times = times + 1, banned_at = VALUES(banned_at), banned_until = VALUES(banned_until)'
    )->execute([
      ':site' => $site,
      ':ip' => $ip,
      ':country' => $country,
      ':reason' => intrusion_clip($reason, 255),
      ':hits' => max(0, $hits),
      ':at' => gmdate('Y-m-d H:i:s', $now),
      ':until' => gmdate('Y-m-d H:i:s', $until)
    ]);
    intrusion_ban_write_file($ip, $until);
    return $until;
  });
}

function intrusion_unban(PDO $pdo, string $site, string $ip): void
{
  @unlink(intrusion_ban_path($ip));
  intrusion_with_ban_schema($pdo, static function () use ($pdo, $site, $ip): bool {
    return $pdo->prepare('UPDATE security_ip_bans SET banned_until = :now WHERE site = :site AND ip = :ip AND banned_until > :now2')
      ->execute([':now' => gmdate('Y-m-d H:i:s'), ':now2' => gmdate('Y-m-d H:i:s'), ':site' => $site, ':ip' => $ip]);
  });
}

/** Efter en loggad händelse: spärra adressen om den har nått gränsen. */
function intrusion_maybe_ban(PDO $pdo, string $site, string $ip, ?string $country, string $category, string $detail, string $createdAt): void
{
  if ($ip === '0.0.0.0' || !in_array($category, intrusion_ban_categories(), true) || intrusion_ban_remaining($ip) > 0) {
    return;
  }
  $since = gmdate('Y-m-d H:i:s', (int) strtotime($createdAt . ' UTC') - INTRUSION_BAN_WINDOW_SECONDS);
  $in = "'" . implode("','", intrusion_ban_categories()) . "'"; // fasta värden, inget utifrån
  $stmt = $pdo->prepare("SELECT COUNT(*) FROM security_events WHERE created_at >= :since AND site = :site AND ip = :ip AND category IN ($in)");
  $stmt->execute([':since' => $since, ':site' => $site, ':ip' => $ip]);
  $hits = (int) $stmt->fetchColumn();
  if ($hits < INTRUSION_BAN_THRESHOLD || intrusion_ip_exempt($pdo, $ip)) {
    return;
  }
  $label = intrusion_categories()[$category] ?? $category;
  intrusion_ban($pdo, $site, $ip, $country, $detail !== '' ? $label . ': ' . $detail : $label, $hits);
}

/**
 * Larm till admin när någon loggar in i Studio från en adress som inte har
 * använts förut. Anropas från api/auth/login.php före loggningen av inloggningen.
 */
function intrusion_notify_new_login(string $to, bool $usedRecovery): void
{
  try {
    if (!function_exists('api_security_send_mail') || filter_var($to, FILTER_VALIDATE_EMAIL) === false || intrusion_site() === 'local') {
      return;
    }
    $host = isset($_SERVER['HTTP_HOST']) && is_string($_SERVER['HTTP_HOST']) ? intrusion_clip($_SERVER['HTTP_HOST'], 80) : 'sajten';
    $country = isset($_SERVER['GEOIP_COUNTRY_CODE']) && is_string($_SERVER['GEOIP_COUNTRY_CODE'])
      && preg_match('/^[A-Za-z]{2}$/', $_SERVER['GEOIP_COUNTRY_CODE']) === 1 ? strtoupper($_SERVER['GEOIP_COUNTRY_CODE']) : 'okänt';
    $when = (new DateTimeImmutable('now', new DateTimeZone('Europe/Stockholm')))->format('Y-m-d H:i');
    $body = "Någon loggade just in i Studio på {$host} från en adress som inte har använts förut.\n\n"
      . "Tid: {$when}\n"
      . 'IP-adress: ' . (intrusion_client_ip() ?: 'okänd') . "\n"
      . "Land: {$country}\n"
      . 'Webbläsare: ' . intrusion_clip((string) ($_SERVER['HTTP_USER_AGENT'] ?? ''), 200) . "\n"
      . ($usedRecovery ? "Inloggningen gjordes med en återställningskod.\n" : '')
      . "\nVar det du behöver du inte göra något.\n"
      . "Var det inte du: byt lösenordet till Studio direkt och skapa en ny 2FA-nyckel.\n";
    api_security_send_mail($to, 'Ny inloggning i Studio från en ny adress', $body);
  } catch (Throwable $error) {
    // Larmet får aldrig stoppa inloggningen.
  }
}

/**
 * Filkontrollen körs högst en gång per dygn, efter att sidan har skickats.
 * Kostnad övriga sidvisningar: en filemtime. Se api/integrity_lib.php.
 */
function intrusion_daily_tick(): void
{
  try {
    if (PHP_SAPI === 'cli' || intrusion_site() === 'local') {
      return;
    }
    $stamp = intrusion_state_dir() . '/file-check.stamp';
    $mtime = @filemtime($stamp);
    if ($mtime !== false && time() - $mtime < INTRUSION_FILE_CHECK_INTERVAL_SECONDS) {
      return;
    }
    intrusion_state_dir(true);
    $previous = $mtime !== false ? trim((string) @file_get_contents($stamp)) : '';
    if (@file_put_contents($stamp, $previous, LOCK_EX) === false) {
      return; // går inte att skriva: försök inte igen vid varje sidvisning
    }
    require_once __DIR__ . '/bootstrap.php'; // mejlfunktionerna, laddas innan sidan skrivs
    register_shutdown_function(static function () use ($stamp, $previous): void {
      try {
        if (function_exists('fastcgi_finish_request')) {
          fastcgi_finish_request();
        } elseif (function_exists('litespeed_finish_request')) {
          litespeed_finish_request();
        }
        require_once __DIR__ . '/integrity_lib.php';
        integrity_daily_check($stamp, $previous);
      } catch (Throwable $error) {
        // tyst
      }
    });
  } catch (Throwable $error) {
    // tyst
  }
}

/**
 * Loggar en händelse. $options: status (int), path (string), pdo (PDO),
 * method (string), ip (string), userAgent (string), at (DateTimeImmutable, för test).
 * Kategorin 'login_ok' sparas som detaljrad men räknas inte som försök.
 */
function intrusion_log(string $category, string $detail = '', array $options = []): void
{
  static $loggedThisRequest = 0;
  if (PHP_SAPI !== 'cli' && $loggedThisRequest >= 2) {
    return; // en förfrågan ska aldrig ge fler än ett par rader
  }
  $loggedThisRequest++;

  try {
    $counts = $category !== 'login_ok';
    if ($counts && !isset(intrusion_categories()[$category])) {
      return;
    }
    $pdo = isset($options['pdo']) && $options['pdo'] instanceof PDO ? $options['pdo'] : intrusion_pdo();
    if (!$pdo instanceof PDO) {
      return;
    }

    $at = isset($options['at']) && $options['at'] instanceof DateTimeImmutable
      ? $options['at']
      : new DateTimeImmutable('now', new DateTimeZone('UTC'));
    $createdAt = $at->setTimezone(new DateTimeZone('UTC'))->format('Y-m-d H:i:s');
    $day = $at->setTimezone(new DateTimeZone('Europe/Stockholm'))->format('Y-m-d');

    $site = isset($options['site']) && is_string($options['site']) ? $options['site'] : intrusion_site();
    $ip = isset($options['ip']) && is_string($options['ip'])
      ? $options['ip']
      : (isset($_SERVER['REMOTE_ADDR']) && is_string($_SERVER['REMOTE_ADDR']) ? $_SERVER['REMOTE_ADDR'] : '');
    $ip = substr(trim($ip), 0, 64);
    if ($ip === '' || filter_var($ip, FILTER_VALIDATE_IP) === false) {
      $ip = '0.0.0.0';
    }
    $country = isset($_SERVER['GEOIP_COUNTRY_CODE']) && is_string($_SERVER['GEOIP_COUNTRY_CODE'])
      && preg_match('/^[A-Za-z]{2}$/', $_SERVER['GEOIP_COUNTRY_CODE']) === 1
      ? strtoupper($_SERVER['GEOIP_COUNTRY_CODE'])
      : null;
    $method = isset($options['method']) && is_string($options['method'])
      ? $options['method']
      : (string) ($_SERVER['REQUEST_METHOD'] ?? '');
    $method = substr(preg_replace('/[^A-Za-z]/', '', $method) ?? '', 0, 10);
    $path = isset($options['path']) && is_string($options['path'])
      ? $options['path']
      : (string) ($_SERVER['REQUEST_URI'] ?? '');
    $userAgent = isset($options['userAgent']) && is_string($options['userAgent'])
      ? $options['userAgent']
      : (string) ($_SERVER['HTTP_USER_AGENT'] ?? '');
    $status = isset($options['status']) ? max(0, min(999, (int) $options['status'])) : 0;

    $write = static function () use ($pdo, $counts, $day, $site, $category, $ip, $country, $createdAt, $method, $path, $detail, $userAgent, $status): void {
      $rowsToday = 0;
      if ($counts) {
        $pdo->prepare(
          'INSERT INTO security_event_counts (day, site, category, hits) VALUES (:day, :site, :category, 1)
           ON DUPLICATE KEY UPDATE hits = hits + 1'
        )->execute([':day' => $day, ':site' => $site, ':category' => $category]);
        $pdo->prepare(
          'INSERT INTO security_ip_counts (day, site, ip, country, hits, last_seen) VALUES (:day, :site, :ip, :country, 1, :seen)
           ON DUPLICATE KEY UPDATE hits = hits + 1, last_seen = VALUES(last_seen)'
        )->execute([':day' => $day, ':site' => $site, ':ip' => $ip, ':country' => $country, ':seen' => $createdAt]);
        $stmt = $pdo->prepare('SELECT hits FROM security_ip_counts WHERE day = :day AND site = :site AND ip = :ip');
        $stmt->execute([':day' => $day, ':site' => $site, ':ip' => $ip]);
        $rowsToday = (int) $stmt->fetchColumn();
      }
      if ($rowsToday <= INTRUSION_DETAIL_ROWS_PER_IP_PER_DAY) {
        $pdo->prepare(
          'INSERT INTO security_events (created_at, day, site, category, ip, country, method, path, detail, user_agent, status)
           VALUES (:created, :day, :site, :category, :ip, :country, :method, :path, :detail, :ua, :status)'
        )->execute([
          ':created' => $createdAt,
          ':day' => $day,
          ':site' => $site,
          ':category' => $category,
          ':ip' => $ip,
          ':country' => $country,
          ':method' => $method,
          ':path' => intrusion_clip($path, 255),
          ':detail' => intrusion_clip($detail, 255),
          ':ua' => intrusion_clip($userAgent, 255),
          ':status' => $status
        ]);
      }
    };

    try {
      $write();
    } catch (PDOException $error) {
      if ($error->getCode() !== '42S02') {
        return;
      }
      intrusion_ensure_schema($pdo); // första händelsen: skapa tabellerna
      $write();
    }

    if ($counts) {
      intrusion_maybe_ban($pdo, $site, $ip, $country, $category, $detail, $createdAt);
    }

    if (random_int(1, 200) === 1) {
      $cutoffDay = (new DateTimeImmutable($day))->modify('-' . INTRUSION_RETENTION_DAYS . ' days')->format('Y-m-d');
      $pdo->prepare('DELETE FROM security_events WHERE day < :day')->execute([':day' => $cutoffDay]);
      $pdo->prepare('DELETE FROM security_ip_counts WHERE day < :day')->execute([':day' => $cutoffDay]);
      intrusion_with_ban_schema($pdo, static fn (): bool => $pdo->prepare('DELETE FROM security_ip_bans WHERE banned_until < :cutoff')
        ->execute([':cutoff' => $cutoffDay . ' 00:00:00']));
    }
  } catch (Throwable $error) {
    // Loggningen får aldrig påverka svaret.
  }
}

/**
 * Riktiga sidor och API-anrop: adresser med injektionsmönster eller
 * WordPress-uppräkning loggas och får 403. Anropas från seo.php och bootstrap.php.
 */
function intrusion_inspect_request(): void
{
  try {
    $uri = isset($_SERVER['REQUEST_URI']) && is_string($_SERVER['REQUEST_URI']) ? $_SERVER['REQUEST_URI'] : '';
    if ($uri === '' || strpos($uri, '?') === false && strpos($uri, '%') === false && strpos($uri, '..') === false && strpos($uri, '<') === false) {
      return; // vanligaste fallet: ren adress, inget att titta på
    }
    $injection = intrusion_match_injection($uri);
    $query = strtolower((string) (parse_url($uri, PHP_URL_QUERY) ?? ''));
    if ($injection !== null) {
      intrusion_log('injection', $injection, ['status' => 403]);
    } elseif (strpos($query, 'rest_route=') !== false || preg_match('#(^|&)author=\d#', $query) === 1) {
      intrusion_log('wordpress', 'Användaruppräkning', ['status' => 403]);
    } else {
      return;
    }
  } catch (Throwable $error) {
    return; // kunde inte bedöma adressen: släpp igenom
  }
  if (PHP_SAPI !== 'cli') {
    intrusion_deny();
  }
}

/** Sammanställning till Studio. $days = 7, 28 eller 90. */
function intrusion_stats(PDO $pdo, string $site, int $days): array
{
  $labels = intrusion_categories();
  $today = new DateTimeImmutable(intrusion_today());
  $from = $today->modify('-' . ($days - 1) . ' days');
  $prevTo = $from->modify('-1 day');
  $prevFrom = $prevTo->modify('-' . ($days - 1) . ' days');
  $range = [':site' => $site, ':from' => $from->format('Y-m-d'), ':to' => $today->format('Y-m-d')];

  $empty = [
    'days' => $days,
    'from' => $from->format('Y-m-d'),
    'to' => $today->format('Y-m-d'),
    'firstDay' => null,
    'summary' => ['total' => 0, 'previousTotal' => 0, 'uniqueIps' => 0, 'countries' => 0, 'loginAttempts' => 0, 'today' => 0],
    'trend' => [],
    'categories' => [],
    'countries' => [],
    'topIps' => [],
    'recent' => [],
    'logins' => [],
    'bans' => [],
    'banRule' => ['attempts' => INTRUSION_BAN_THRESHOLD, 'hours' => (int) (INTRUSION_BAN_SECONDS / 3600), 'repeatDays' => (int) (INTRUSION_BAN_REPEAT_SECONDS / 86400)],
    'wrongSecondFactor' => 0
  ];

  try {
    $stmt = $pdo->prepare('SELECT MIN(day) FROM security_event_counts WHERE site = :site');
    $stmt->execute([':site' => $site]);
    $firstDay = $stmt->fetchColumn();
  } catch (PDOException $error) {
    if ($error->getCode() === '42S02') {
      return $empty; // inget loggat än
    }
    throw $error;
  }
  $empty['firstDay'] = is_string($firstDay) ? $firstDay : null;

  $stmt = $pdo->prepare('SELECT day, SUM(hits) AS hits FROM security_event_counts WHERE site = :site AND day BETWEEN :from AND :to GROUP BY day');
  $stmt->execute($range);
  $perDay = [];
  foreach ($stmt->fetchAll() as $row) {
    $perDay[(string) $row['day']] = (int) $row['hits'];
  }
  $trend = [];
  $total = 0;
  for ($cursor = $from; $cursor <= $today; $cursor = $cursor->modify('+1 day')) {
    $key = $cursor->format('Y-m-d');
    $hits = $perDay[$key] ?? 0;
    $total += $hits;
    $trend[] = ['day' => $key, 'hits' => $hits];
  }

  $stmt = $pdo->prepare('SELECT category, SUM(hits) AS hits FROM security_event_counts WHERE site = :site AND day BETWEEN :from AND :to GROUP BY category ORDER BY hits DESC');
  $stmt->execute($range);
  $categories = [];
  $loginAttempts = 0;
  $wrongSecondFactor = 0;
  foreach ($stmt->fetchAll() as $row) {
    $key = (string) $row['category'];
    $hits = (int) $row['hits'];
    if ($key === 'login' || $key === 'login2fa') {
      $loginAttempts += $hits;
    }
    if ($key === 'login2fa') {
      $wrongSecondFactor = $hits;
    }
    $categories[] = ['key' => $key, 'label' => $labels[$key] ?? $key, 'hits' => $hits];
  }

  $stmt = $pdo->prepare('SELECT COALESCE(SUM(hits), 0) FROM security_event_counts WHERE site = :site AND day BETWEEN :from AND :to');
  $stmt->execute([':site' => $site, ':from' => $prevFrom->format('Y-m-d'), ':to' => $prevTo->format('Y-m-d')]);
  $previousTotal = (int) $stmt->fetchColumn();

  $stmt = $pdo->prepare('SELECT COUNT(DISTINCT ip) FROM security_ip_counts WHERE site = :site AND day BETWEEN :from AND :to');
  $stmt->execute($range);
  $uniqueIps = (int) $stmt->fetchColumn();

  // Länder: landskoden kommer från serverns GeoIP. Adresser utan land räknas som okända ('').
  $stmt = $pdo->prepare(
    "SELECT COALESCE(country, '') AS code, SUM(hits) AS hits, COUNT(DISTINCT ip) AS ips
     FROM security_ip_counts WHERE site = :site AND day BETWEEN :from AND :to
     GROUP BY code ORDER BY hits DESC, code ASC"
  );
  $stmt->execute($range);
  $countryRows = array_map(static fn (array $row): array => [
    'country' => (string) $row['code'],
    'hits' => (int) $row['hits'],
    'ips' => (int) $row['ips']
  ], $stmt->fetchAll());
  $countryCount = count(array_filter($countryRows, static fn (array $row): bool => $row['country'] !== ''));
  $countries = array_slice($countryRows, 0, 8);

  $stmt = $pdo->prepare(
    'SELECT ip, MAX(country) AS country, SUM(hits) AS hits, MAX(last_seen) AS last_seen
     FROM security_ip_counts WHERE site = :site AND day BETWEEN :from AND :to
     GROUP BY ip ORDER BY hits DESC, last_seen DESC LIMIT 8'
  );
  $stmt->execute($range);
  $topIps = array_map(static fn (array $row): array => [
    'ip' => (string) $row['ip'],
    'country' => $row['country'] !== null ? (string) $row['country'] : '',
    'hits' => (int) $row['hits'],
    'lastSeen' => str_replace(' ', 'T', (string) $row['last_seen']) . 'Z'
  ], $stmt->fetchAll());

  $stmt = $pdo->prepare(
    "SELECT created_at, category, ip, country, method, path, detail, user_agent, status
     FROM security_events WHERE site = :site AND category <> 'login_ok' ORDER BY id DESC LIMIT 30"
  );
  $stmt->execute([':site' => $site]);
  $recent = array_map(static fn (array $row): array => [
    'at' => str_replace(' ', 'T', (string) $row['created_at']) . 'Z',
    'category' => (string) $row['category'],
    'label' => $labels[(string) $row['category']] ?? (string) $row['category'],
    'ip' => (string) $row['ip'],
    'country' => $row['country'] !== null ? (string) $row['country'] : '',
    'method' => (string) $row['method'],
    'path' => (string) $row['path'],
    'detail' => (string) $row['detail'],
    'userAgent' => (string) $row['user_agent'],
    'status' => (int) $row['status']
  ], $stmt->fetchAll());

  $stmt = $pdo->prepare(
    "SELECT e.created_at, e.ip, e.country, e.user_agent,
       (SELECT COUNT(*) FROM security_events p WHERE p.category = 'login_ok' AND p.ip = e.ip AND p.id < e.id) AS earlier
     FROM security_events e
     WHERE e.site = :site AND e.category = 'login_ok' ORDER BY e.id DESC LIMIT 5"
  );
  $stmt->execute([':site' => $site]);
  $logins = array_map(static fn (array $row): array => [
    'at' => str_replace(' ', 'T', (string) $row['created_at']) . 'Z',
    'ip' => (string) $row['ip'],
    'country' => $row['country'] !== null ? (string) $row['country'] : '',
    'userAgent' => (string) $row['user_agent'],
    'firstFromAddress' => (int) $row['earlier'] === 0
  ], $stmt->fetchAll());

  // Spärrade adresser. Saknas spärrfilen (t.ex. efter en utläggning) skrivs den om.
  $bans = [];
  try {
    $stmt = $pdo->prepare(
      'SELECT ip, country, reason, hits, times, banned_at, banned_until FROM security_ip_bans
       WHERE site = :site AND banned_until > :now ORDER BY banned_at DESC LIMIT 30'
    );
    $stmt->execute([':site' => $site, ':now' => gmdate('Y-m-d H:i:s')]);
    foreach ($stmt->fetchAll() as $row) {
      $until = (int) strtotime((string) $row['banned_until'] . ' UTC');
      if ($site === intrusion_site() && intrusion_ban_remaining((string) $row['ip']) === 0 && $until > time()) {
        intrusion_ban_write_file((string) $row['ip'], $until);
      }
      $bans[] = [
        'ip' => (string) $row['ip'],
        'country' => $row['country'] !== null ? (string) $row['country'] : '',
        'reason' => (string) $row['reason'],
        'hits' => (int) $row['hits'],
        'times' => (int) $row['times'],
        'at' => str_replace(' ', 'T', (string) $row['banned_at']) . 'Z',
        'until' => str_replace(' ', 'T', (string) $row['banned_until']) . 'Z'
      ];
    }
  } catch (PDOException $error) {
    if ($error->getCode() !== '42S02') {
      throw $error;
    }
  }

  return [
    'days' => $days,
    'from' => $from->format('Y-m-d'),
    'to' => $today->format('Y-m-d'),
    'firstDay' => $empty['firstDay'],
    'summary' => [
      'total' => $total,
      'previousTotal' => $previousTotal,
      'uniqueIps' => $uniqueIps,
      'countries' => $countryCount,
      'loginAttempts' => $loginAttempts,
      'today' => $perDay[$today->format('Y-m-d')] ?? 0
    ],
    'trend' => $trend,
    'categories' => $categories,
    'countries' => $countries,
    'topIps' => $topIps,
    'recent' => $recent,
    'logins' => $logins,
    'bans' => $bans,
    'banRule' => ['attempts' => INTRUSION_BAN_THRESHOLD, 'hours' => (int) (INTRUSION_BAN_SECONDS / 3600), 'repeatDays' => (int) (INTRUSION_BAN_REPEAT_SECONDS / 86400)],
    'wrongSecondFactor' => $wrongSecondFactor
  ];
}
