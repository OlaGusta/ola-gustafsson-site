<?php
declare(strict_types=1);

// Tar emot alla 403- och 404-svar (ErrorDocument i .htaccess).
// Adresser som ser ut som sökningar efter sårbarheter loggas till
// intrångsstatistiken i Studio. Allt annat (gamla bildlänkar, gissade sidor)
// får bara sitt felsvar – då rörs inte databasen.

require __DIR__ . '/intrusion_lib.php';

intrusion_enforce_ban();

$uri = isset($_SERVER['REQUEST_URI']) && is_string($_SERVER['REQUEST_URI']) ? $_SERVER['REQUEST_URI'] : '/';
$path = parse_url($uri, PHP_URL_PATH);
$path = is_string($path) ? $path : '/';
$redirectStatus = (int) ($_SERVER['REDIRECT_STATUS'] ?? 0);
$status = $redirectStatus === 403 ? 403 : 404;
$calledDirectly = rtrim($path, '/') === '/api/trap.php';
if ($calledDirectly) {
  // Vissa servrar lägger den ursprungliga adressen i REDIRECT_-variablerna.
  foreach (['REDIRECT_REQUEST_URI', 'REDIRECT_URL'] as $key) {
    $original = isset($_SERVER[$key]) && is_string($_SERVER[$key]) ? $_SERVER[$key] : '';
    $originalPath = $original !== '' ? parse_url($original, PHP_URL_PATH) : null;
    if (is_string($originalPath) && rtrim($originalPath, '/') !== '/api/trap.php') {
      $uri = $original;
      $path = $originalPath;
      $calledDirectly = false;
      break;
    }
  }
}

$hit = $calledDirectly ? null : intrusion_classify_request($uri);
if ($hit !== null) {
  intrusion_log($hit['category'], $hit['detail'], ['status' => $status]);
}

http_response_code($status);
header('Cache-Control: no-store');
header('X-Robots-Tag: noindex');

$accept = isset($_SERVER['HTTP_ACCEPT']) && is_string($_SERVER['HTTP_ACCEPT']) ? $_SERVER['HTTP_ACCEPT'] : '';
$looksLikePage = $hit === null
  && ($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'GET'
  && strpos($accept, 'text/html') !== false
  && preg_match('#\.[a-z0-9]{1,5}$#i', $path) !== 1;

if (!$looksLikePage) {
  header('Content-Type: text/plain; charset=utf-8');
  echo $status === 403 ? "403 Forbidden\n" : "404 Not Found\n";
  exit;
}

header('Content-Type: text/html; charset=utf-8');
?>
<!doctype html>
<html lang="sv">
  <head>
    <meta charset="utf-8" />
    <meta name="viewport" content="width=device-width, initial-scale=1" />
    <meta name="robots" content="noindex" />
    <title>Sidan finns inte – Ola Gustafsson</title>
    <style>
      body { margin: 0; min-height: 100vh; display: grid; place-items: center; font: 17px/1.6 Georgia, "Times New Roman", serif; background: #f6f3ee; color: #23211e; }
      main { max-width: 32rem; padding: 2rem; }
      h1 { font-size: 1.6rem; font-weight: 400; margin: 0 0 .75rem; }
      p { margin: 0 0 .75rem; }
      a { color: inherit; }
      @media (prefers-color-scheme: dark) { body { background: #10201f; color: #ece7dd; } }
    </style>
  </head>
  <body>
    <main>
      <h1><?= $status === 403 ? 'Sidan är inte öppen' : 'Sidan finns inte' ?></h1>
      <p>Adressen leder ingenstans. <a href="/">Till startsidan</a> · <a href="/gallery.html">Galleriet</a></p>
      <p lang="en">This page does not exist. <a href="/?lang=en">Go to the start page</a>.</p>
    </main>
  </body>
</html>
