<?php
declare(strict_types=1);

require_once __DIR__ . '/portfolio_core.php';
require_once __DIR__ . '/api/intrusion_lib.php';

// Spärrade adresser och adresser med injektionsmönster får 403 (loggas till Studio).
// Filkontrollen körs högst en gång per dygn, efter att sidan har skickats.
intrusion_enforce_ban();
intrusion_inspect_request();
intrusion_daily_tick();

function seo_normalize_lang(?string $lang): string
{
  $lang = strtolower(trim((string) $lang));
  return $lang === 'en' ? 'en' : 'sv';
}

function seo_host(): string
{
  return (string) ($_SERVER['HTTP_HOST'] ?? 'localhost');
}

function seo_is_stage(): bool
{
  $host = seo_host();
  return preg_match('/^stage\\./i', $host) === 1;
}

function seo_base_url(): string
{
  // The site enforces HTTPS via .htaccess, so canonicalize to https://.
  return 'https://' . seo_host();
}

function seo_lang_locale(string $lang): string
{
  return $lang === 'en' ? 'en-US' : 'sv-SE';
}

function seo_lang_og_locale(string $lang): string
{
  return $lang === 'en' ? 'en_US' : 'sv_SE';
}

function seo_text(string $lang): array
{
  $lang = seo_normalize_lang($lang);
  if ($lang === 'en') {
    return [
      'site_name' => 'Ola Gustafsson Watercolor Gallery',
      'home_title' => 'Ola Gustafsson | Watercolor Gallery',
      'home_description' =>
        'Online gallery for Ola Gustafsson: watercolor paintings focused on light, mood, nature, and Nordic landscapes.',
      'gallery_title' => 'Gallery | Ola Gustafsson Watercolor Gallery',
      'gallery_description' => "Complete gallery of Ola Gustafsson's watercolor paintings.",
      'og_image' => '/images/ola-02.jpg',
      'og_image_alt' => 'Watercolor painting by Ola Gustafsson',
      'robots_live' => 'index,follow',
      'robots_stage' => 'noindex,nofollow',
    ];
  }

  return [
    'site_name' => 'Ola Gustafsson Akvarellgalleri',
    'home_title' => 'Ola Gustafsson | Akvarellkonstnär',
    'home_description' =>
      'Ola Gustafsson är akvarellkonstnär. Online-galleri med akvarellmålningar i nordiskt ljus: landskap, natur och stadsvyer.',
    'gallery_title' => 'Galleri | Ola Gustafsson Akvarellkonstnär',
    'gallery_description' => 'Hela galleriet med akvarellmålningar av akvarellkonstnären Ola Gustafsson.',
    'og_image' => '/images/ola-02.jpg',
    'og_image_alt' => 'Akvarellmålning av Ola Gustafsson',
    'robots_live' => 'index,follow',
    'robots_stage' => 'noindex,nofollow',
  ];
}

function seo_overrides_payload(): array
{
  static $payload = null;
  if (is_array($payload)) {
    return $payload;
  }

  if (function_exists('portfolio_load_overrides')) {
    $loaded = portfolio_load_overrides();
    $payload = is_array($loaded) ? $loaded : [];
    return $payload;
  }

  $payload = [];
  return $payload;
}

function seo_google_font_family_query(string $fontKey): string
{
  switch (strtolower(trim($fontKey))) {
    case 'fraunces':
      return 'family=Fraunces:ital,opsz,wght@0,9..144,300..800;1,9..144,300..800';
    case 'playfair':
      return 'family=Playfair+Display:ital,wght@0,400;0,500;0,600;0,700;0,800;1,400;1,500;1,600;1,700;1,800';
    case 'cormorant':
      return 'family=Cormorant+Garamond:ital,wght@0,300;0,400;0,500;0,600;0,700;1,300;1,400;1,500;1,600;1,700';
    case 'jakarta':
      return 'family=Plus+Jakarta+Sans:ital,wght@0,300;0,400;0,500;0,600;0,700;0,800;1,300;1,400;1,500;1,600;1,700;1,800';
    case 'plexmono':
      return 'family=IBM+Plex+Mono:ital,wght@0,300;0,400;0,500;0,600;0,700;1,300;1,400;1,500;1,600;1,700';
    case 'sourcesans':
      return 'family=Source+Sans+3:ital,wght@0,300;0,400;0,500;0,600;0,700;0,800;1,300;1,400;1,500;1,600;1,700;1,800';
    case 'lora':
      return 'family=Lora:ital,wght@0,300;0,400;0,500;0,600;0,700;1,300;1,400;1,500;1,600;1,700';
    default:
      return '';
  }
}

function seo_google_fonts_href(array $payload): string
{
  $displayKey = seo_array_get_path($payload, ['theme', 'fontDisplay']);
  $bodyKey = seo_array_get_path($payload, ['theme', 'fontBody']);
  $displayKey = is_string($displayKey) && trim($displayKey) !== '' ? $displayKey : 'fraunces';
  $bodyKey = is_string($bodyKey) && trim($bodyKey) !== '' ? $bodyKey : 'jakarta';
  $queries = [];

  foreach ([$displayKey, $bodyKey] as $fontKey) {
    $query = seo_google_font_family_query($fontKey);
    if ($query !== '') {
      $queries[$query] = true;
    }
  }

  if ($queries === []) {
    return '';
  }

  return 'https://fonts.googleapis.com/css2?' . implode('&', array_keys($queries)) . '&display=optional';
}

function seo_array_get_path(array $data, array $path)
{
  $cursor = $data;
  foreach ($path as $segment) {
    if (!is_array($cursor) || !array_key_exists($segment, $cursor)) {
      return null;
    }
    $cursor = $cursor[$segment];
  }
  return $cursor;
}

function seo_localized_payload_string(array $payload, string $lang, array $path): string
{
  if ($lang !== 'sv') {
    $translatedPath = array_merge(['translations', $lang], $path);
    $translated = seo_array_get_path($payload, $translatedPath);
    if (is_string($translated) && trim($translated) !== '') {
      return trim($translated);
    }
  }

  $base = seo_array_get_path($payload, $path);
  if (is_string($base) && trim($base) !== '') {
    return trim($base);
  }

  return '';
}

function seo_localized_payload_array(array $payload, string $lang, array $path): array
{
  if ($lang !== 'sv') {
    $translatedPath = array_merge(['translations', $lang], $path);
    $translated = seo_array_get_path($payload, $translatedPath);
    if (is_array($translated) && $translated !== []) {
      return $translated;
    }
  }

  $base = seo_array_get_path($payload, $path);
  return is_array($base) ? $base : [];
}

function seo_escape_html(string $value): string
{
  return htmlspecialchars($value, ENT_QUOTES);
}

// Rubriker och etiketter får markeringarna <i>, <em>, <n> och <normal> i Studio (samma som
// appendInlineFormattedText i script.js). Utan detta ser sökmotorer och AI-läsare, som inte
// kör JavaScript, taggarna som bokstavlig text.
function seo_inline_html(string $value): string
{
  $escaped = seo_escape_html($value);
  return preg_replace_callback(
    '/&lt;(i|em|n|normal)&gt;([\s\S]*?)&lt;\/\1&gt;/i',
    static function (array $m): string {
      $tag = strtolower($m[1]);
      if ($tag === 'i' || $tag === 'em') {
        return '<' . $tag . ' class="inline-italic">' . $m[2] . '</' . $tag . '>';
      }
      return '<span class="inline-normal">' . $m[2] . '</span>';
    },
    $escaped
  ) ?? $escaped;
}

function seo_image_dimensions(string $imageValue): array
{
  $normalized = seo_normalize_image_value($imageValue);
  if ($normalized === '' || preg_match('/^https?:\/\//i', $normalized) === 1) {
    return [];
  }

  $filePath = seo_local_file_path_from_web_path($normalized);
  if ($filePath === '' || !is_file($filePath)) {
    return [];
  }

  $meta = @getimagesize($filePath);
  if (!is_array($meta)) {
    return [];
  }

  $width = isset($meta[0]) ? (int) $meta[0] : 0;
  $height = isset($meta[1]) ? (int) $meta[1] : 0;
  if ($width <= 0 || $height <= 0) {
    return [];
  }

  return [
    'width' => $width,
    'height' => $height,
  ];
}

function seo_base_image_source(string $imageValue): string
{
  $normalized = seo_normalize_image_value($imageValue);
  if ($normalized === '' || preg_match('/^https?:\/\//i', $normalized) === 1) {
    return $normalized;
  }

  if (preg_match('#^/images/thumbs/([^/]+)$#i', $normalized, $matches) === 1) {
    return '/images/' . $matches[1];
  }

  if (preg_match('#^/images/web/(.+)-hero(\.[^/.]+)$#i', $normalized, $matches) === 1) {
    return '/images/' . $matches[1] . $matches[2];
  }

  if (preg_match('#^/images/web/([^/]+)$#i', $normalized, $matches) === 1) {
    return '/images/' . $matches[1];
  }

  return $normalized;
}

function seo_local_variant_exists(string $imageValue): bool
{
  $normalized = seo_normalize_image_value($imageValue);
  if ($normalized === '' || preg_match('/^https?:\/\//i', $normalized) === 1) {
    return false;
  }

  $filePath = seo_local_file_path_from_web_path($normalized);
  return $filePath !== '' && is_file($filePath);
}

function seo_named_image_variant_src(string $src, string $variant): string
{
  $trimmed = trim($src);
  $variantName = trim($variant);
  if ($trimmed === '' || $variantName === '') {
    return '';
  }

  if (
    preg_match('/^(data:|blob:)/i', $trimmed) === 1 ||
    preg_match('/^https?:\/\//i', $trimmed) === 1 ||
    preg_match('#^images/#', $trimmed) !== 1
  ) {
    return $trimmed;
  }

  $base = ltrim(seo_base_image_source($trimmed), '/');
  $fileName = basename($base);
  if ($fileName === '') {
    return $trimmed;
  }

  if ($variantName === 'hero' || $variantName === 'xl') {
    $pathInfo = pathinfo($fileName);
    $name = isset($pathInfo['filename']) ? trim((string) $pathInfo['filename']) : '';
    $extension = isset($pathInfo['extension']) ? trim((string) $pathInfo['extension']) : '';
    if ($name === '' || $extension === '') {
      return $trimmed;
    }

    return 'images/web/' . $name . '-' . $variantName . '.' . $extension;
  }

  return 'images/' . trim($variantName, '/') . '/' . $fileName;
}

function seo_hero_src_key(string $src): string
{
  return ltrim(trim($src), '/');
}

// Fokuspunkt för en bild i startsidans hero (Studio → Hero → Slides), lagrad som
// hero.slideFocus[src] = {x, y} i procent. Gäller bilden oavsett språk och om den
// är slide eller stillbild. Ger CSS-variablerna som styles.css läser, tomt = centrerat.
function seo_hero_focus_style(array $payload, string $src): string
{
  $focusMap = seo_array_get_path($payload, ['hero', 'slideFocus']);
  $key = seo_hero_src_key($src);
  if (!is_array($focusMap) || $key === '') {
    return '';
  }

  foreach ($focusMap as $focusSrc => $focus) {
    if (!is_string($focusSrc) || seo_hero_src_key($focusSrc) !== $key || !is_array($focus)) {
      continue;
    }
    $x = $focus['x'] ?? null;
    $y = $focus['y'] ?? null;
    if (!is_numeric($x) || !is_numeric($y)) {
      return '';
    }
    $percent = static fn ($value): string => rtrim(rtrim(number_format(max(0.0, min(100.0, (float) $value)), 1, '.', ''), '0'), '.') . '%';
    return '--hero-focus-x: ' . $percent($x) . '; --hero-focus-y: ' . $percent($y);
  }

  return '';
}

// Första bilden i bildspelet, så att sidan ritas med samma bild som script.js
// sedan visar (i stället för stillbilden). Samma urval som renderHeroImage i script.js:
// manuella slides, utan verk som är undantagna från hero. Tom array = använd stillbilden.
function seo_hero_first_slide(array $payload, string $lang): array
{
  $hero = seo_array_get_path($payload, ['hero']);
  if (!is_array($hero) || ($hero['mode'] ?? '') !== 'slideshow') {
    return [];
  }
  if (is_array($hero['autoSlides'] ?? null) && ($hero['autoSlides']['enabled'] ?? false) === true) {
    return [];
  }

  // Bilder och ordning från de svenska slidesen; på andra språk bara alt-texten
  // (språkpaketets slide med samma src, annars verkets översatta titel), som i script.js.
  $slides = seo_array_get_path($payload, ['hero', 'slides']);
  foreach (is_array($slides) ? $slides : [] as $slide) {
    $src = is_array($slide) && is_string($slide['src'] ?? null) ? trim($slide['src']) : '';
    // Handvalda slides visas alltid; "undantagen från hero" gäller bara automatiska bildspel.
    if ($src === '') {
      continue;
    }
    $alt = '';
    if ($lang !== 'sv') {
      foreach ((array) (seo_array_get_path($payload, ['translations', $lang, 'hero', 'slides']) ?? []) as $packSlide) {
        if (is_array($packSlide) && is_string($packSlide['src'] ?? null) && trim($packSlide['src']) === $src
          && is_string($packSlide['alt'] ?? null) && trim($packSlide['alt']) !== '') {
          $alt = trim($packSlide['alt']);
          break;
        }
      }
      if ($alt === '') {
        $artworkTitle = seo_array_get_path($payload, ['translations', $lang, 'gallery', 'artworkTextBySrc', $src, 'title']);
        $alt = is_string($artworkTitle) ? trim($artworkTitle) : '';
      }
    }
    if ($alt === '') {
      $alt = is_string($slide['alt'] ?? null) ? trim($slide['alt']) : '';
    }
    return ['src' => $src, 'alt' => $alt];
  }

  return [];
}

function seo_preferred_hero_image_src(string $src): string
{
  $hero = seo_named_image_variant_src($src, 'hero');
  if ($hero !== '' && seo_local_variant_exists($hero)) {
    return $hero;
  }

  $web = seo_image_variant_src($src, false);
  if ($web !== '' && seo_local_variant_exists($web)) {
    return $web;
  }

  $thumb = seo_image_variant_src($src, true);
  if ($thumb !== '' && seo_local_variant_exists($thumb)) {
    return $thumb;
  }

  return trim($src);
}

function seo_responsive_image_sources(string $imageValue): array
{
  $normalized = seo_base_image_source($imageValue);
  if ($normalized === '' || preg_match('/^https?:\/\//i', $normalized) === 1) {
    return [];
  }

  $sources = [];
  $variantBase = ltrim($normalized, '/');
  $thumb = seo_image_variant_src($variantBase, true);
  $hero = seo_named_image_variant_src($variantBase, 'hero');
  $web = seo_image_variant_src($variantBase, false);
  // Störst: xl-versionen (upp till 2 880 px) om den finns, annars originalet när det
  // är måttligt stort (högst 2 400 px), så att skärmar med hög upplösning får skarpa bilder.
  $xl = seo_named_image_variant_src($variantBase, 'xl');
  $largest = seo_local_variant_exists($xl) ? $xl : '';
  if ($largest === '') {
    $masterSize = seo_image_dimensions($variantBase);
    if (max((int) ($masterSize['width'] ?? 0), (int) ($masterSize['height'] ?? 0)) <= 2400) {
      $largest = $variantBase;
    }
  }

  foreach ([$thumb, $hero, $web, $largest] as $candidate) {
    $candidate = seo_normalize_image_value($candidate);
    if ($candidate === '' || isset($sources[$candidate])) {
      continue;
    }
    if (!seo_local_variant_exists($candidate)) {
      continue;
    }

    $dimensions = seo_image_dimensions($candidate);
    $width = isset($dimensions['width']) ? (int) $dimensions['width'] : 0;
    $height = isset($dimensions['height']) ? (int) $dimensions['height'] : 0;
    if ($width <= 0 || $height <= 0) {
      continue;
    }
    $sources[$candidate] = [
      'src' => $candidate,
      'width' => $width,
      'height' => $height,
    ];
  }

  return array_values($sources);
}

function seo_render_multiline_html(string $value): string
{
  $trimmed = trim($value);
  if ($trimmed === '') {
    return '';
  }

  return nl2br(seo_escape_html($trimmed), false);
}

function seo_render_inline_formatted_html(string $value): string
{
  $input = trim($value);
  if ($input === '') {
    return '';
  }

  $pattern = '/<(i|em|n|normal)>([\s\S]*?)<\/\1>/i';
  $offset = 0;
  $output = '';

  if (preg_match_all($pattern, $input, $matches, PREG_OFFSET_CAPTURE) !== false) {
    foreach ($matches[0] as $index => $fullMatch) {
      [$matchedText, $matchOffset] = $fullMatch;
      $matchOffset = (int) $matchOffset;
      if ($matchOffset > $offset) {
        $output .= seo_escape_html(substr($input, $offset, $matchOffset - $offset));
      }

      $tagName = strtolower((string) ($matches[1][$index][0] ?? ''));
      $innerText = (string) ($matches[2][$index][0] ?? '');
      $safeInnerText = seo_escape_html($innerText);
      if ($tagName === 'em') {
        $output .= '<em class="inline-italic">' . $safeInnerText . '</em>';
      } elseif ($tagName === 'i') {
        $output .= '<i class="inline-italic">' . $safeInnerText . '</i>';
      } elseif ($tagName === 'n' || $tagName === 'normal') {
        $output .= '<span class="inline-normal">' . $safeInnerText . '</span>';
      } else {
        $output .= seo_escape_html($matchedText);
      }

      $offset = $matchOffset + strlen($matchedText);
    }
  }

  if ($offset < strlen($input)) {
    $output .= seo_escape_html(substr($input, $offset));
  }

  return $output;
}

function seo_render_linkified_html(string $value): string
{
  $input = trim($value);
  if ($input === '') {
    return '';
  }

  $pattern = '/\[([^\]]+)\]\s*\((https?:\/\/[^\s)]+)\)(\{nofollow\})?/i';
  $offset = 0;
  $output = '';

  if (preg_match_all($pattern, $input, $matches, PREG_OFFSET_CAPTURE) !== false) {
    foreach ($matches[0] as $index => $fullMatch) {
      [$matchedText, $matchOffset] = $fullMatch;
      $matchOffset = (int) $matchOffset;
      if ($matchOffset > $offset) {
        $output .= seo_escape_html(substr($input, $offset, $matchOffset - $offset));
      }

      $label = isset($matches[1][$index][0]) ? trim((string) $matches[1][$index][0]) : '';
      $href = isset($matches[2][$index][0]) ? trim((string) $matches[2][$index][0]) : '';
      $nofollow = isset($matches[3][$index][0]) && $matches[3][$index][0] !== '';
      $safeHref = '';
      if ($href !== '') {
        $validated = filter_var($href, FILTER_VALIDATE_URL);
        if (is_string($validated) && preg_match('/^https?:\/\//i', $validated) === 1) {
          $safeHref = $validated;
        }
      }

      if ($label !== '' && $safeHref !== '') {
        // Länkar till den egna sajten öppnas i samma flik, externa i en ny.
        $host = strtolower((string) parse_url($safeHref, PHP_URL_HOST));
        $internal = preg_match('/(^|\.)olagustafsson\.com$/', $host) === 1;
        $rel = $internal ? ($nofollow ? 'nofollow' : '') : 'noopener noreferrer' . ($nofollow ? ' nofollow' : '');
        $output .= '<a href="' . seo_escape_html($safeHref) . '"'
          . ($internal ? '' : ' target="_blank"')
          . ($rel !== '' ? ' rel="' . seo_escape_html($rel) . '"' : '') . '>'
          . seo_escape_html($label)
          . '</a>';
      } else {
        $output .= seo_escape_html($matchedText);
      }

      $offset = $matchOffset + strlen($matchedText);
    }
  }

  if ($offset < strlen($input)) {
    $output .= seo_escape_html(substr($input, $offset));
  }

  return $output;
}

function seo_image_variant_src(string $src, bool $preferThumb = false): string
{
  $trimmed = trim($src);
  if ($trimmed === '') {
    return '';
  }

  if (
    preg_match('/^(data:|blob:)/i', $trimmed) === 1 ||
    preg_match('/^https?:\/\//i', $trimmed) === 1 ||
    preg_match('#^images/#', $trimmed) !== 1
  ) {
    return $trimmed;
  }

  return seo_named_image_variant_src($trimmed, $preferThumb ? 'thumbs' : 'web');
}

function seo_normalize_artwork_category(string $value): string
{
  $normalized = strtolower(trim($value));
  if ($normalized === '' || $normalized === 'all') {
    return 'nature';
  }
  return $normalized === 'forest' ? 'nature' : $normalized;
}

function seo_normalize_artwork_availability(?string $value): string
{
  $normalized = strtolower(trim((string) $value));
  return in_array($normalized, ['available', 'reserved', 'sold', 'nfs'], true) ? $normalized : '';
}

function seo_artwork_availability_meta(string $lang, string $key): array
{
  $key = seo_normalize_artwork_availability($key);
  if ($key === '') {
    return ['label' => '', 'tone' => 'default'];
  }

  $labels = $lang === 'en'
    ? [
        'available' => 'Available',
        'reserved' => 'Reserved',
        'sold' => 'Sold',
        'nfs' => 'Not for sale',
      ]
    : [
        'available' => 'Tillgänglig',
        'reserved' => 'Reserverad',
        'sold' => 'Såld',
        'nfs' => 'Ej till salu',
      ];

  return [
    'label' => $labels[$key] ?? '',
    'tone' => $key,
  ];
}

// Vanliga frågor: en rad per fråga, "Fråga? Svar." (frågan slutar vid första
// frågetecknet) eller "Fråga | Svar". Rader utan svar hoppas över.
function seo_parse_faq_items(array $lines): array
{
  $items = [];
  foreach ($lines as $line) {
    if (!is_string($line)) {
      continue;
    }
    $line = trim($line);
    $question = '';
    $answer = '';
    $pipe = strpos($line, '|');
    if ($pipe !== false) {
      $question = trim(substr($line, 0, $pipe));
      $answer = trim(substr($line, $pipe + 1));
    } else {
      $mark = strpos($line, '?');
      if ($mark !== false) {
        $question = trim(substr($line, 0, $mark + 1));
        $answer = trim(substr($line, $mark + 1));
      }
    }
    if ($question !== '' && $answer !== '') {
      $items[] = ['q' => $question, 'a' => $answer];
    }
  }
  return $items;
}

// Svarstext utan länkmarkeringar, för schema.org och llms.txt: "[text](url)" -> "text".
function seo_strip_link_markup(string $value): string
{
  return trim((string) preg_replace('/\[([^\]]+)\]\s*\((https?:\/\/[^\s)]+)\)(\{nofollow\})?/i', '$1', $value));
}

function seo_normalize_string_list(array $value): array
{
  $output = [];
  foreach ($value as $entry) {
    if (!is_string($entry)) {
      continue;
    }
    $trimmed = trim($entry);
    if ($trimmed !== '') {
      $output[] = $trimmed;
    }
  }
  return $output;
}

function seo_localized_image_entries(array $payload, string $lang, array $path): array
{
  $baseEntries = seo_localized_payload_array($payload, 'sv', $path);
  if ($baseEntries === []) {
    return [];
  }

  $output = [];
  $localizedAltBySrc = [];
  if ($lang !== 'sv') {
    $translatedEntries = seo_localized_payload_array($payload, $lang, $path);
    foreach ($translatedEntries as $entry) {
      if (!is_array($entry)) {
        continue;
      }
      $src = isset($entry['src']) && is_string($entry['src']) ? trim($entry['src']) : '';
      $alt = isset($entry['alt']) && is_string($entry['alt']) ? trim($entry['alt']) : '';
      if ($src !== '' && $alt !== '') {
        $localizedAltBySrc[$src] = $alt;
      }
    }
  }

  foreach ($baseEntries as $entry) {
    if (!is_array($entry)) {
      continue;
    }
    $src = isset($entry['src']) && is_string($entry['src']) ? trim($entry['src']) : '';
    if ($src === '') {
      continue;
    }
    $alt = isset($entry['alt']) && is_string($entry['alt']) ? trim($entry['alt']) : '';
    if (isset($localizedAltBySrc[$src])) {
      $alt = $localizedAltBySrc[$src];
    }
    $output[] = ['src' => $src, 'alt' => $alt];
  }

  return $output;
}

function seo_gallery_items(array $payload, string $lang): array
{
  $gallery = isset($payload['gallery']) && is_array($payload['gallery']) ? $payload['gallery'] : [];
  $artworks = isset($gallery['artworks']) && is_array($gallery['artworks']) ? $gallery['artworks'] : [];
  $items = [];

  foreach ($artworks as $index => $item) {
    if (!is_array($item)) {
      continue;
    }

    $src = isset($item['src']) && is_string($item['src']) ? trim($item['src']) : '';
    if ($src === '') {
      continue;
    }

    $textOverride = portfolio_artwork_translation($payload, $lang, $src);
    $title = isset($textOverride['title']) && is_string($textOverride['title']) && trim($textOverride['title']) !== ''
      ? trim($textOverride['title'])
      : (isset($item['title']) && is_string($item['title']) ? trim($item['title']) : '');
    if ($title === '') {
      $title = $lang === 'en' ? 'Artwork' : 'Verk';
    }

    $rawSlug = isset($item['slug']) && is_string($item['slug']) ? trim($item['slug']) : '';
    $slug = $rawSlug !== '' ? portfolio_slugify($rawSlug) : portfolio_slugify($title);
    if ($slug === '') {
      $slug = portfolio_slugify(pathinfo($src, PATHINFO_FILENAME));
    }

    $format = isset($textOverride['format']) && is_string($textOverride['format']) && trim($textOverride['format']) !== ''
      ? trim($textOverride['format'])
      : (isset($item['format']) && is_string($item['format']) ? trim($item['format']) : '');
    $alt = isset($textOverride['alt']) && is_string($textOverride['alt']) && trim($textOverride['alt']) !== ''
      ? trim($textOverride['alt'])
      : (isset($item['alt']) && is_string($item['alt']) ? trim($item['alt']) : $title);
    $priceLabel = isset($textOverride['priceLabel']) && is_string($textOverride['priceLabel']) && trim($textOverride['priceLabel']) !== ''
      ? trim($textOverride['priceLabel'])
      : (isset($item['priceLabel']) && is_string($item['priceLabel']) ? trim($item['priceLabel']) : '');
    if (seo_artwork_is_print_only($item)) {
      // Samma kort som i script.js (normalizeArtwork): "Fine Art Print" och printens från-pris.
      $format = 'Fine Art Print';
      $printSizes = seo_artwork_print_sizes($payload, $item, $lang);
      $priceLabel = $printSizes !== [] ? seo_print_from_label($printSizes, $lang) : '';
    }
    $categoryKey = seo_normalize_artwork_category(isset($item['category']) && is_string($item['category']) ? $item['category'] : '');
    $categoryLabel = portfolio_category_label($payload, $lang, $categoryKey);
    $availabilityKey = seo_normalize_artwork_availability(isset($item['availability']) && is_string($item['availability']) ? $item['availability'] : '');
    $availabilityMeta = seo_artwork_availability_meta($lang, $availabilityKey);
    if ($priceLabel !== '' && $availabilityMeta['label'] !== '' && $priceLabel === $availabilityMeta['label']) {
      $priceLabel = '';
    }

    $year = isset($item['year']) && is_numeric($item['year']) ? (int) $item['year'] : 0;
    $order = isset($item['order']) && is_numeric($item['order']) ? (int) $item['order'] : ($index + 1);
    $metaParts = [];
    if ($format !== '') {
      $metaParts[] = $format;
    }
    if ($categoryLabel !== '') {
      $metaParts[] = $categoryLabel;
    }
    if ($year > 0) {
      $metaParts[] = (string) $year;
    }

    $items[] = [
      'slug' => $slug,
      'href' => seo_artwork_url($slug, $lang),
      'src' => seo_image_variant_src($src, true),
      'title' => $title,
      'alt' => $alt,
      'meta_line' => implode(' · ', $metaParts),
      'price_label' => $priceLabel,
      // Designbeslut 2026-09-28: priset står utan "Pris:" och i nedtonad stil.
      'price_prefix' => '',
      'featured' => !empty($item['featured']),
      'order' => $order,
      'year' => $year,
      'availability_label' => $availabilityMeta['label'],
      'availability_tone' => $availabilityMeta['tone'],
    ];
  }

  usort(
    $items,
    static function (array $a, array $b): int {
      return ($a['order'] <=> $b['order']);
    }
  );

  return $items;
}

function seo_home_gallery_items(array $payload, string $lang): array
{
  $items = seo_gallery_items($payload, $lang);
  $featured = array_values(array_filter($items, static fn(array $item): bool => $item['featured'] === true));
  if ($featured !== []) {
    return $featured;
  }

  return array_slice($items, 0, 6);
}

function seo_sorted_gallery_page_items(array $payload, string $lang): array
{
  $items = seo_gallery_items($payload, $lang);
  usort(
    $items,
    static function (array $a, array $b): int {
      $yearDiff = ($b['year'] <=> $a['year']);
      if ($yearDiff !== 0) {
        return $yearDiff;
      }
      $orderDiff = ($a['order'] <=> $b['order']);
      if ($orderDiff !== 0) {
        return $orderDiff;
      }
      return strcmp($a['title'], $b['title']);
    }
  );

  return $items;
}

function seo_gallery_year_key(array $item): string
{
  $year = isset($item['year']) && is_numeric($item['year']) ? (int) $item['year'] : 0;
  return $year > 0 ? (string) $year : 'undated';
}

function seo_gallery_year_counts(array $items): array
{
  $counts = [];
  foreach ($items as $item) {
    if (!is_array($item)) {
      continue;
    }
    $yearKey = seo_gallery_year_key($item);
    $counts[$yearKey] = ($counts[$yearKey] ?? 0) + 1;
  }

  return $counts;
}

function seo_render_gallery_year_divider_html(string $yearKey, int $count, string $lang): string
{
  $yearLabel = preg_match('/^\d{3,4}$/', $yearKey) === 1
    ? $yearKey
    : ($lang === 'en' ? 'Undated' : 'Utan år');
  if ($lang === 'en') {
    $countLabel = $count === 1 ? '1 work' : $count . ' works';
  } else {
    $countLabel = $count === 1 ? '1 verk' : $count . ' verk';
  }

  return '<div class="gallery-year-divider" data-gallery-year="' . seo_escape_html($yearKey) . '">'
    . '<h2 class="gallery-year-label">' . seo_escape_html($yearLabel) . '</h2>'
    . '<span class="gallery-year-count">' . seo_escape_html($countLabel) . '</span>'
    . '</div>';
}

function seo_render_gallery_card_html(array $item, int $index = 0, string $pageType = 'gallery'): string
{
  $title = seo_escape_html((string) ($item['title'] ?? ''));
  $href = seo_escape_html((string) ($item['href'] ?? '#'));
  $src = seo_escape_html((string) ($item['src'] ?? ''));
  $alt = seo_escape_html((string) ($item['alt'] ?? ''));
  $metaLine = seo_escape_html((string) ($item['meta_line'] ?? ''));
  $priceLabel = seo_escape_html((string) ($item['price_label'] ?? ''));
  $pricePrefix = seo_escape_html((string) ($item['price_prefix'] ?? ''));
  $availabilityLabel = seo_escape_html((string) ($item['availability_label'] ?? ''));
  $availabilityTone = preg_replace('/[^a-z-]/', '', (string) ($item['availability_tone'] ?? 'default')) ?: 'default';
  $pageType = strtolower(trim($pageType));
  $eagerLimit = $pageType === 'home' ? 0 : 2;
  $loading = $index < $eagerLimit ? 'eager' : 'lazy';
  $fetchPriority = $pageType !== 'home' && $index === 0 ? 'high' : 'auto';

  $badgeHtml = $availabilityLabel !== ''
    ? '<span class="artwork-status-badge is-' . seo_escape_html($availabilityTone) . '">' . $availabilityLabel . '</span>'
    : '';
  $metaHtml = $metaLine !== ''
    ? '<p>' . $metaLine . '</p>'
    : '';
  $priceHtml = $priceLabel !== ''
    ? '<p class="work-price">' . ($pricePrefix !== '' ? $pricePrefix . ' ' : '') . $priceLabel . '</p>'
    : '';

  // Bildens proportion (bredd/höjd) styr kortets bredd i de justerade raderna
  // (styles.css, "Justerade rader"). Läses från den lokala miniatyrfilen.
  $aspect = seo_local_image_aspect((string) ($item['src'] ?? ''));
  $styleAttr = $aspect > 0 ? ' style="--ar: ' . number_format($aspect, 4, '.', '') . '"' : '';

  return '<a class="work-card" href="' . $href . '"' . $styleAttr . '>'
    . '<figure class="work-image">'
    . '<img class="artwork-photo" src="' . $src . '" alt="' . $alt . '" loading="' . $loading . '" fetchpriority="' . $fetchPriority . '" decoding="async" />'
    . $badgeHtml
    . '</figure>'
    . '<div class="work-meta">'
    . '<h3>' . $title . '</h3>'
    . $metaHtml
    . $priceHtml
    . '</div>'
    . '</a>';
}

function seo_normalize_image_value(string $value): string
{
  $value = trim($value);
  if ($value === '') {
    return '';
  }
  if (preg_match('/^https?:\\/\\//i', $value) === 1) {
    return $value;
  }
  if (preg_match('/^(data:|blob:)/i', $value) === 1) {
    return '';
  }
  return '/' . ltrim($value, '/');
}

function seo_strip_query_fragment(string $value): string
{
  $value = trim($value);
  if ($value === '') {
    return '';
  }
  $parts = preg_split('/[?#]/', $value, 2);
  return is_array($parts) && isset($parts[0]) ? trim((string) $parts[0]) : $value;
}

function seo_local_file_path_from_web_path(string $webPath): string
{
  $normalized = '/' . ltrim(seo_strip_query_fragment($webPath), '/');
  if ($normalized === '/') {
    return '';
  }
  return dirname(__FILE__) . $normalized;
}

function seo_choose_share_image(
  string $imageValue,
  string $fallbackPath = '/images/ola-portrait.jpg',
  bool $preferThumb = false
): string
{
  $normalized = seo_normalize_image_value($imageValue);
  if ($normalized === '') {
    $normalized = seo_normalize_image_value($fallbackPath);
  }
  if ($normalized === '') {
    return '/images/ola-portrait.jpg';
  }

  // Keep externally hosted images unchanged.
  if (preg_match('/^https?:\\/\\//i', $normalized) === 1) {
    return $normalized;
  }

  $webPath = '/' . ltrim(seo_strip_query_fragment($normalized), '/');
  $filePath = seo_local_file_path_from_web_path($webPath);

  $candidateThumb = '';
  if (preg_match('#^/images/#i', $webPath) === 1 && preg_match('#^/images/thumbs/#i', $webPath) !== 1) {
    $baseName = basename($webPath);
    $candidateThumb = '/images/thumbs/' . $baseName;
    $candidateThumbPath = seo_local_file_path_from_web_path($candidateThumb);
    if ($preferThumb && is_file($candidateThumbPath)) {
      return $candidateThumb;
    }
  }

  // If chosen image is very large, use a safe fallback for social crawlers.
  if ($filePath !== '' && is_file($filePath)) {
    $size = @filesize($filePath);
    if (is_int($size) && $size > 7_500_000) {
      if ($candidateThumb !== '') {
        $candidateThumbPath = seo_local_file_path_from_web_path($candidateThumb);
        if (is_file($candidateThumbPath)) {
          return $candidateThumb;
        }
      }
      return '/images/ola-portrait.jpg';
    }
    return $webPath;
  }

  return seo_normalize_image_value($fallbackPath) ?: '/images/ola-portrait.jpg';
}

function seo_choose_feed_share_image(string $imageValue, string $fallbackPath = '/images/ola-02.jpg'): string
{
  $primary = seo_choose_share_image($imageValue, $fallbackPath, false);

  // Keep externally hosted images unchanged.
  if (preg_match('/^https?:\\/\\//i', $primary) === 1) {
    return $primary;
  }

  $pickIfLandscape = static function (string $path): string {
    $meta = seo_local_image_meta($path);
    if (!isset($meta['width'], $meta['height'])) {
      return '';
    }
    $width = (int) $meta['width'];
    $height = (int) $meta['height'];
    if ($width <= 0 || $height <= 0) {
      return '';
    }
    $ratio = $width / $height;
    if ($ratio >= 1.2 && $width >= 600) {
      return $path;
    }
    return '';
  };

  $normalizedPrimary = '/' . ltrim(seo_strip_query_fragment($primary), '/');
  // Prefer the optimized thumb variant for social crawlers when available.
  if (preg_match('#^/images/#i', $normalizedPrimary) === 1 && preg_match('#^/images/thumbs/#i', $normalizedPrimary) !== 1) {
    $thumbPath = '/images/thumbs/' . basename($normalizedPrimary);
    $landscapeThumb = $pickIfLandscape($thumbPath);
    if ($landscapeThumb !== '') {
      return $landscapeThumb;
    }
  }

  $landscapePrimary = $pickIfLandscape($normalizedPrimary);
  if ($landscapePrimary !== '') {
    return $landscapePrimary;
  }

  $fallbackCandidates = [
    '/images/thumbs/ola-02.jpg',
    '/images/ola-02.jpg',
    '/images/thumbs/ola-12.jpg',
    '/images/ola-12.jpg',
    '/images/ola-portrait.jpg'
  ];
  foreach ($fallbackCandidates as $candidate) {
    $landscapeCandidate = $pickIfLandscape($candidate);
    if ($landscapeCandidate !== '') {
      return $landscapeCandidate;
    }
  }

  return $normalizedPrimary;
}

function seo_page_meta(string $pageType, string $lang): array
{
  $lang = seo_normalize_lang($lang);
  $t = seo_text($lang);
  $payload = seo_overrides_payload();

  $pageType = strtolower(trim($pageType));
  $meta = [];
  if ($pageType === 'gallery') {
    $meta = [
      'title' => $t['gallery_title'],
      'description' => $t['gallery_description'],
      'og_image' => $t['og_image'],
      'og_image_alt' => $t['og_image_alt'],
    ];
  } else {
    $meta = [
      'title' => $t['home_title'],
      'description' => $t['home_description'],
      'og_image' => $t['og_image'],
      'og_image_alt' => $t['og_image_alt'],
    ];
  }

  if (!is_array($payload) || $payload === []) {
    return $meta;
  }

  if ($pageType === 'home') {
    $siteTitle = seo_localized_payload_string($payload, $lang, ['site', 'title']);
    if ($siteTitle !== '') {
      $meta['title'] = $siteTitle;
    }
    $siteDescription = seo_localized_payload_string($payload, $lang, ['site', 'metaDescription']);
    if ($siteDescription !== '') {
      $meta['description'] = $siteDescription;
    }

    $seoTitle = seo_localized_payload_string($payload, $lang, ['seo', 'home', 'title']);
    if ($seoTitle !== '') {
      $meta['title'] = $seoTitle;
    }
    $seoDescription = seo_localized_payload_string($payload, $lang, ['seo', 'home', 'description']);
    if ($seoDescription !== '') {
      $meta['description'] = $seoDescription;
    }

    $seoImage = seo_localized_payload_string($payload, $lang, ['seo', 'home', 'image']);
    if ($seoImage === '') {
      $seoImage = seo_localized_payload_string($payload, $lang, ['hero', 'image']);
    }
    $normalizedImage = $seoImage !== '' ? seo_normalize_image_value($seoImage) : '';
    if ($normalizedImage !== '') {
      $meta['og_image'] = $normalizedImage;
    }

    $seoImageAlt = seo_localized_payload_string($payload, $lang, ['seo', 'home', 'imageAlt']);
    if ($seoImageAlt === '') {
      $seoImageAlt = seo_localized_payload_string($payload, $lang, ['hero', 'imageAlt']);
    }
    if ($seoImageAlt !== '') {
      $meta['og_image_alt'] = $seoImageAlt;
    }
  }

  if ($pageType === 'gallery') {
    $seoTitle = seo_localized_payload_string($payload, $lang, ['seo', 'gallery', 'title']);
    $seoDescription = seo_localized_payload_string($payload, $lang, ['seo', 'gallery', 'description']);
    $seoImage = seo_localized_payload_string($payload, $lang, ['seo', 'gallery', 'image']);
    $seoImageAlt = seo_localized_payload_string($payload, $lang, ['seo', 'gallery', 'imageAlt']);

    if ($seoTitle !== '') {
      $meta['title'] = $seoTitle;
    }
    if ($seoDescription !== '') {
      $meta['description'] = $seoDescription;
    }
    if ($seoImage !== '') {
      $normalizedImage = seo_normalize_image_value($seoImage);
      if ($normalizedImage !== '') {
        $meta['og_image'] = $normalizedImage;
      }
    }
    if ($seoImageAlt !== '') {
      $meta['og_image_alt'] = $seoImageAlt;
    }
  }

  $rawOgImage = isset($meta['og_image']) && is_string($meta['og_image']) && trim($meta['og_image']) !== ''
    ? $meta['og_image']
    : $t['og_image'];
  if ($pageType === 'home' || $pageType === 'gallery') {
    $meta['og_image'] = seo_choose_feed_share_image($rawOgImage, '/images/ola-02.jpg');
  } else {
    $meta['og_image'] = seo_choose_share_image($rawOgImage, '/images/ola-02.jpg', false);
  }

  return $meta;
}

function seo_canonical_url(string $pageType, string $lang): string
{
  $base = seo_base_url();
  $lang = seo_normalize_lang($lang);

  $path = '/';
  if (strtolower(trim($pageType)) === 'gallery') {
    $path = '/gallery.html';
  } elseif (strtolower(trim($pageType)) === 'sun') {
    $path = '/100-dagar-av-sol';
  } elseif (strtolower(trim($pageType)) === 'checkout') {
    $path = '/kassa';
  } elseif (strtolower(trim($pageType)) === 'giftcard') {
    $path = '/presentkort';
  } elseif (strtolower(trim($pageType)) === 'newsletter') {
    $path = '/ateljebrev';
  }

  // Keep Swedish/default canonical URLs clean (no lang query) for better social share consistency.
  if ($lang === 'sv') {
    return $base . $path;
  }

  return $base . $path . '?lang=' . rawurlencode($lang);
}

function seo_request_has_explicit_sv_lang(): bool
{
  $queryString = isset($_SERVER['QUERY_STRING']) && is_string($_SERVER['QUERY_STRING'])
    ? $_SERVER['QUERY_STRING']
    : '';
  if ($queryString === '') {
    return false;
  }

  parse_str($queryString, $params);
  $lang = isset($params['lang']) && is_string($params['lang']) ? $params['lang'] : null;
  return $lang !== null && seo_normalize_lang($lang) === 'sv';
}

function seo_redirect_explicit_sv_lang_to(string $canonicalUrl): void
{
  if ($canonicalUrl === '' || !seo_request_has_explicit_sv_lang()) {
    return;
  }

  header('Location: ' . seo_url_with_request_params($canonicalUrl), true, 301);
  exit;
}

// Adressen med besökarens övriga parametrar (t.ex. ?filter=, ?for=); lang och slug tas bort.
// REQUEST_URI är adressen före omskrivningen i .htaccess.
function seo_url_with_request_params(string $url): string
{
  parse_str((string) parse_url((string) ($_SERVER['REQUEST_URI'] ?? ''), PHP_URL_QUERY), $params);
  unset($params['lang'], $params['slug']);
  $query = http_build_query($params, '', '&', PHP_QUERY_RFC3986);
  return $url . ($query !== '' ? (str_contains($url, '?') ? '&' : '?') . $query : '');
}

function seo_artwork_url(string $slug, string $lang): string
{
  $base = seo_base_url();
  $lang = seo_normalize_lang($lang);
  $slug = trim($slug);
  $slug = $slug !== '' ? $slug : 'verk';

  $url = $base . '/verk/' . rawurlencode($slug);
  if ($lang === 'sv') {
    return $url;
  }
  return $url . '?lang=' . rawurlencode($lang);
}

function seo_local_image_meta(string $path): array
{
  $path = '/' . ltrim(seo_strip_query_fragment(trim($path)), '/');
  if ($path === '/') {
    return [];
  }

  $filePath = dirname(__FILE__) . $path;
  if (!is_file($filePath)) {
    return [];
  }

  $size = @getimagesize($filePath);
  if (!is_array($size)) {
    return [];
  }

  $width = isset($size[0]) ? (int) $size[0] : 0;
  $height = isset($size[1]) ? (int) $size[1] : 0;
  $mime = isset($size['mime']) && is_string($size['mime']) ? $size['mime'] : '';

  if ($width <= 0 || $height <= 0) {
    return [];
  }

  return [
    'width' => $width,
    'height' => $height,
    'mime' => $mime,
  ];
}

// Fine Art Print: Olas regel är högst 20 signerade och numrerade ex per motiv.
const SEO_PRINT_EDITION_SIZE = 20;

function seo_print_edition_label(string $lang): string
{
  return $lang === 'en'
    ? sprintf('Signed and numbered by the artist, edition of %d', SEO_PRINT_EDITION_SIZE)
    : sprintf('Signerad och numrerad av konstnären, upplaga om %d ex', SEO_PRINT_EDITION_SIZE);
}

// Tryckpapper för alla prints (Olas val sep 2026).
function seo_print_paper_label(string $lang): string
{
  return 'Hahnemühle Photo Rag';
}

// "Bara print" (Studio → verket: artwork.printOnly): motivet säljs bara som Fine Art Print.
// Verkssidan, galleriets kort och kassan visar printen (25 % moms, upplaga) i stället för
// ett original. Förr låg printposter som original: 0 % moms och "Såld" efter första köpet.
function seo_artwork_is_print_only(array $artwork): bool
{
  return !empty($artwork['printOnly']) && !empty($artwork['fineArtPrint']);
}

function seo_print_only_medium_label(string $lang): string
{
  return ($lang === 'en' ? 'Fine art print on ' : 'Fine Art Print på ') . seo_print_paper_label($lang);
}

// Tilläggskostnader som ska synas vid varje beställning/intresseanmälan (original och print).
// ---------------------------------------------------------------------------
// Kassan (beslut 2026-10-13): fasta priser så att en beställning inte kräver
// korrespondens. Allt kan skrivas över i Studio via payload.shop.
// ---------------------------------------------------------------------------
// Säljarens uppgifter på kvitton (samma som på fakturorna i ~/Documents/Claude/fakturor/avsandare.json).
function seo_receipt_sender(): array
{
  return [
    'name' => 'Ola Gustafsson',
    'address' => 'Olaus Magnus väg 21, 121 45 Stockholm',
    'phone' => '070-433 36 74',
    'email' => 'ola@olagustafsson.com',
    'orgnr' => '700501-5131',
    'vatNo' => 'SE700501513101',
    'fTax' => 'Godkänd för F-skatt'
  ];
}

// Postern "100 dagar av sol": tryckt upplaga som säljs från lager (inte print on demand).
// Innehållet ligger i project.poster (Studio → Projekt). Antal kvar räknas i shop_lib
// som lager minus sålda i ordrar som inte avbrutits.
// Julsektionen på startsidan: syns till och med julafton. Sista beställningsdag per
// vara för leverans före jul inom Sverige (beställt och betalt senast den dagen).
// Datumen är uppskattningar mot PostNords julschema; ändra här vid behov.
function seo_christmas_config(): array
{
  $year = (int) date('Y');
  return [
    'showUntil' => "{$year}-12-24",
    'deadlines' => [
      'printFramed' => "{$year}-12-10",
      'print' => "{$year}-12-15",
      'original' => "{$year}-12-16",
      'poster' => "{$year}-12-16",
      'giftcard' => "{$year}-12-23"
    ]
  ];
}

function seo_christmas_active(): bool
{
  $cfg = seo_christmas_config();
  $today = (new DateTimeImmutable('now', new DateTimeZone('Europe/Stockholm')))->format('Y-m-d');
  return $today >= date('Y') . '-11-01' && $today <= $cfg['showUntil'];
}

// "15 december" / "15 December", eller '' om dagen passerat.
function seo_christmas_deadline_label(string $date, string $lang): string
{
  $today = (new DateTimeImmutable('now', new DateTimeZone('Europe/Stockholm')))->format('Y-m-d');
  if ($date < $today) {
    return '';
  }
  $day = (int) substr($date, 8, 2);
  return $lang === 'en' ? $day . ' December' : $day . ' december';
}

// 100 dagar av sol: en sol om dagen från 12 maj 2025, utan uppehåll (dag 100 = 19 augusti 2025).
const SEO_SUN_START = '2025-05-12';
const SEO_SUN_COUNT = 100;

function seo_sun_date_iso(int $day): string
{
  return (new DateTimeImmutable(SEO_SUN_START))->modify('+' . max(0, $day - 1) . ' days')->format('Y-m-d');
}

// "1 juli 2025" / "1 July 2025"; utan år: "1 juli".
function seo_sun_date_label(int $day, string $lang, bool $withYear = true): string
{
  $date = new DateTimeImmutable(seo_sun_date_iso($day));
  $months = $lang === 'en'
    ? ['January', 'February', 'March', 'April', 'May', 'June', 'July', 'August', 'September', 'October', 'November', 'December']
    : ['januari', 'februari', 'mars', 'april', 'maj', 'juni', 'juli', 'augusti', 'september', 'oktober', 'november', 'december'];
  return (int) $date->format('j') . ' ' . $months[(int) $date->format('n') - 1] . ($withYear ? ' ' . $date->format('Y') : '');
}

function seo_poster_config(array $payload, string $lang = 'sv'): array
{
  $raw = isset($payload['project']['poster']) && is_array($payload['project']['poster']) ? $payload['project']['poster'] : [];
  $title = seo_localized_payload_string($payload, $lang, ['project', 'poster', 'title']);
  $description = seo_localized_payload_string($payload, $lang, ['project', 'poster', 'description']);
  return [
    'enabled' => !empty($raw['enabled']),
    'price' => isset($raw['price']) && is_numeric($raw['price']) ? (int) $raw['price'] : 350,
    'stock' => isset($raw['stock']) && is_numeric($raw['stock']) ? max(0, (int) $raw['stock']) : 0,
    'title' => $title !== '' ? $title : ($lang === 'en' ? 'Poster – 100 days of sun' : 'Poster – 100 dagar av sol'),
    'description' => $description,
    'src' => isset($raw['src']) && is_string($raw['src']) ? trim($raw['src']) : '',
    'alt' => isset($raw['alt']) && is_string($raw['alt']) ? trim($raw['alt']) : '',
    'maxPerOrder' => 10,
  ];
}

function seo_shop_config(array $payload): array
{
  $defaults = [
    // Passepartout med bakstycke till original, per ramformat. Inkl. 300 kr serviceavgift
    // och moms. Materialet från BGA: 50×70 ≈ 395 + bakstycke 180 + frakt 60 kr.
    'matPrices' => ['30x40' => 600, '40x50' => 700, '50x70' => 950, '70x100' => 1500],
    // Frakt: 150 kr per beställning oavsett storlek (beslut 2026-10-13; paket.se
    // ligger på 62–300 kr beroende på fraktbolag, 150 täcker normalfallet).
    'shippingOriginalSmall' => 150,
    'shippingOriginalLarge' => 150,
    'shippingPrint' => SEO_PRINT_SHIPPING_SEK,
    'shippingPoster' => SEO_POSTER_SHIPPING_SEK,
    'editionSize' => SEO_PRINT_EDITION_SIZE,
    'largeSideCm' => 60,
    'reservationDays' => 7,
    'deliveryNoteOriginal' => ['sv' => 'Original skickas inom en vecka efter betalning.', 'en' => 'Originals ship within a week of payment.'],
    // Ram till print (beslut 2026-10-26): BGA Classic i svart, vit eller ek, akrylglas.
    // Pris inkl. moms = BGA:s pris + 300 kr serviceavgift, avrundat uppåt (BGA ordinarie
    // okt 2026: 30×40 180–200, 40×60 300, 50×70 350–380 kr). Annan ram: kunden skriver
    // i meddelandet i kassan.
    'framePrices' => ['30x40' => 500, '40x60' => 600, '50x70' => 700],
    'frameModel' => 'BGA Classic',
    // Frakt när ordern innehåller en ram (större och tyngre paket).
    'shippingFramed' => 250,
  ];
  $shop = isset($payload['shop']) && is_array($payload['shop']) ? $payload['shop'] : [];
  foreach (['shippingOriginalSmall', 'shippingOriginalLarge', 'shippingPrint', 'shippingPoster', 'shippingFramed', 'editionSize', 'largeSideCm', 'reservationDays'] as $key) {
    if (isset($shop[$key]) && is_numeric($shop[$key]) && (int) $shop[$key] >= 0) {
      $defaults[$key] = (int) $shop[$key];
    }
  }
  if (isset($shop['framePrices']) && is_array($shop['framePrices'])) {
    foreach ($shop['framePrices'] as $format => $price) {
      if (is_string($format) && is_numeric($price) && (int) $price >= 0) {
        $defaults['framePrices'][seo_print_format_key($format) ?: $format] = (int) $price;
      }
    }
  }
  if (isset($shop['matPrices']) && is_array($shop['matPrices'])) {
    foreach ($shop['matPrices'] as $class => $price) {
      if (is_string($class) && is_numeric($price) && (int) $price > 0) {
        $defaults['matPrices'][seo_print_format_key($class) ?: $class] = (int) $price;
      }
    }
  }
  return $defaults;
}

// Ramfärgerna som går att välja till print (nyckel => [svenska, engelska]).
const SEO_FRAME_COLORS = [
  'svart' => ['svart', 'black'],
  'vit' => ['vit', 'white'],
  'ek' => ['ek', 'oak'],
];

function seo_frame_color_key($value): string
{
  $key = is_string($value) ? strtolower(trim($value)) : '';
  return isset(SEO_FRAME_COLORS[$key]) ? $key : '';
}

// Valet i listan: "Svart ram", "Ekram" / "Black frame", "Oak frame".
function seo_frame_option_label(string $color, string $lang): string
{
  if ($lang === 'en') {
    return ucfirst(SEO_FRAME_COLORS[$color][1] ?? $color) . ' frame';
  }
  return $color === 'ek' ? 'Ekram' : ucfirst(SEO_FRAME_COLORS[$color][0] ?? $color) . ' ram';
}

// Orderraden: "Ram BGA Classic, ek" / "Frame BGA Classic, oak".
function seo_frame_line_title(array $cfg, string $color, string $lang): string
{
  return ($lang === 'en' ? 'Frame ' : 'Ram ') . $cfg['frameModel'] . ', ' . (SEO_FRAME_COLORS[$color][$lang === 'en' ? 1 : 0] ?? $color);
}

// "+500 kr (30 × 40), +600 kr (40 × 60) …" för de format som har rampris.
function seo_frame_price_list(array $cfg, array $sizes, string $lang): string
{
  $parts = [];
  foreach ($sizes as $size) {
    $price = (int) ($cfg['framePrices'][seo_print_format_key((string) $size['format'])] ?? 0);
    if ($price > 0) {
      $parts[] = shop_money_label($price, $lang) . ' (' . preg_replace('/\s*cm$/u', '', (string) $size['format']) . ')';
    }
  }
  return implode(', ', $parts);
}

// Hela texten om ram till print, för verkssidan, solsidan och llms.txt.
function seo_print_frame_offer_note(array $payload, array $sizes, string $lang): string
{
  $cfg = seo_shop_config($payload);
  $prices = seo_frame_price_list($cfg, $sizes, $lang);
  if ($prices === '') {
    return '';
  }
  return $lang === 'en'
    ? sprintf('Frame as an option: %s in black, white or oak with acrylic glazing, %s. Want a different frame? Write it in the message at checkout.', $cfg['frameModel'], $prices)
    : sprintf('Ram som tillval: %s i svart, vit eller ek med akrylglas, %s. Vill du ha en annan ram, skriv det i meddelandet i kassan.', $cfg['frameModel'], $prices);
}

// "38 × 56 cm" -> [38.0, 56.0] (bredd, höjd). Tom array om måttet inte går att läsa.
function seo_format_dims(string $format): array
{
  if (preg_match('/(\d+(?:[.,]\d+)?)\s*[×x]\s*(\d+(?:[.,]\d+)?)/u', $format, $m) !== 1) {
    return [];
  }
  return [(float) str_replace(',', '.', $m[1]), (float) str_replace(',', '.', $m[2])];
}

// Ramformat för passepartout till ett original, utifrån bildmåttet: bilden plus
// minst 5 cm kant runt om ska rymmas i standardformatet.
function seo_mat_frame_class(array $dims): string
{
  if (count($dims) !== 2) {
    return '';
  }
  $short = min($dims);
  $long = max($dims);
  foreach ([[30, 40], [40, 50], [50, 70], [70, 100]] as [$fs, $fl]) {
    if ($short + 10 <= $fs && $long + 10 <= $fl) {
      return $fs . 'x' . $fl;
    }
  }
  return '';
}

function shop_money_label(int $amount, string $lang = 'sv'): string
{
  return number_format($amount, 0, ',', "\u{00a0}") . ($lang === 'en' ? ' SEK' : ' kr');
}

function seo_price_amount(string $label): int
{
  if (preg_match('/[0-9]/', $label) !== 1 || preg_match('/förfrågan|request/i', $label) === 1) {
    return 0;
  }
  return (int) preg_replace('/[^0-9]/', '', $label);
}

// Frakt för ett original utifrån formatet.
function seo_original_shipping(array $payload, string $format): int
{
  $cfg = seo_shop_config($payload);
  $dims = seo_format_dims($format);
  $long = $dims !== [] ? max($dims) : 0;
  return $long > $cfg['largeSideCm'] ? $cfg['shippingOriginalLarge'] : $cfg['shippingOriginalSmall'];
}

// Bildmåttet utan "ca"/"approx." ("15 × 23 cm"), så att katalogen är språkneutral.
function seo_print_image_dims(string $image): string
{
  return (string) preg_replace('/^(ca|approx\.)\s+/u', '', trim($image));
}

// " (bild ca 15 × 23 cm)" / " (image approx. 15 × 23 cm)" efter ett printformat.
function seo_print_image_note(string $dims, string $lang): string
{
  return $dims !== '' ? ' (' . ($lang === 'en' ? 'image approx. ' : 'bild ca ') . $dims . ')' : '';
}

// Katalogen kassan räknar mot: samma data för JS (kundvagn) och för api/shop.php
// (kontroll av priser på servern). Priser i hela kronor inkl. moms.
function seo_shop_catalog(array $payload): array
{
  $cfg = seo_shop_config($payload);
  $slugMap = portfolio_build_artwork_slug_map($payload);
  $artworks = isset($payload['gallery']['artworks']) && is_array($payload['gallery']['artworks']) ? $payload['gallery']['artworks'] : [];
  $items = [];
  foreach ($slugMap as $slug => $index) {
    $artwork = $artworks[$index] ?? null;
    if (!is_array($artwork)) {
      continue;
    }
    $title = isset($artwork['title']) && is_string($artwork['title']) ? trim($artwork['title']) : $slug;
    $format = isset($artwork['format']) && is_string($artwork['format']) ? trim($artwork['format']) : '';
    $availability = isset($artwork['availability']) && is_string($artwork['availability']) ? $artwork['availability'] : '';
    $printOnly = seo_artwork_is_print_only($artwork);
    $price = !$printOnly && isset($artwork['priceLabel']) && is_string($artwork['priceLabel']) ? seo_price_amount($artwork['priceLabel']) : 0;
    $matClass = $printOnly ? '' : seo_mat_frame_class(seo_format_dims($format));
    $printSizes = !empty($artwork['fineArtPrint']) ? seo_artwork_print_sizes($payload, $artwork, 'sv') : [];
    $items[(string) $slug] = [
      'title' => $title,
      'format' => $format,
      'src' => isset($artwork['src']) && is_string($artwork['src']) ? $artwork['src'] : '',
      'originalForSale' => $price > 0 && !in_array($availability, ['sold', 'nfs', 'reserved'], true),
      'availability' => $availability,
      'price' => $price,
      'shipping' => seo_original_shipping($payload, $format),
      'matClass' => $matClass,
      'matPrice' => $matClass !== '' && isset($cfg['matPrices'][$matClass]) ? (int) $cfg['matPrices'][$matClass] : 0,
      'prints' => array_values(array_map(static fn (array $size): array => [
        'format' => $size['format'],
        'price' => seo_price_amount($size['price']),
        'image' => seo_print_image_dims($size['image'] ?? ''),
        'framePrice' => (int) ($cfg['framePrices'][seo_print_format_key($size['format'])] ?? 0)
      ], $printSizes)),
    ];
  }
  return [
    'artworks' => $items,
    'sunPrints' => array_values(array_map(static fn (array $size): array => [
      'format' => $size['format'],
      'price' => seo_price_amount($size['price']),
      'image' => seo_print_image_dims(seo_print_image_size($size['format'], 'sv')),
      'framePrice' => (int) ($cfg['framePrices'][seo_print_format_key($size['format'])] ?? 0)
    ], seo_print_sizes($payload, 'sv'))),
    'frames' => array_map(static fn (string $key): array => ['key' => $key, 'sv' => seo_frame_option_label($key, 'sv'), 'en' => seo_frame_option_label($key, 'en'), 'titleSv' => seo_frame_line_title($cfg, $key, 'sv'), 'titleEn' => seo_frame_line_title($cfg, $key, 'en')], array_keys(SEO_FRAME_COLORS)),
    'shippingFramed' => $cfg['shippingFramed'],
    'shippingPrint' => $cfg['shippingPrint'],
    'shippingPoster' => $cfg['shippingPoster'],
    'editionSize' => $cfg['editionSize'],
    'poster' => seo_poster_config($payload, 'sv'),
  ];
}

function seo_order_extras_note(string $lang): string
{
  return $lang === 'en'
    ? 'Shipping is added (within Sweden usually 150–250 SEK).'
    : 'Frakt tillkommer (inom Sverige normalt 150–250 kr).';
}

// Ram eller passepartout på beställning: materialkostnad + serviceavgift per verk
// (beslut 2026-10-03, ersätter "passepartout från 300 kr" och "ram till självkostnad").
// Gäller både original och print. Beloppet är slutpris till kund, inklusive moms.
const SEO_FRAMING_SERVICE_FEE_SEK = 300;

function seo_framing_service_note(string $lang): string
{
  return $lang === 'en'
    ? sprintf('If you would like the work framed or matted, I can arrange it. The cost of materials and a service fee of %d SEK per work are then added.', SEO_FRAMING_SERVICE_FEE_SEK)
    : sprintf('Vill du ha verket inramat eller i passepartout kan jag ordna det. Då tillkommer materialkostnaden och en serviceavgift på %d kr per verk.', SEO_FRAMING_SERVICE_FEE_SEK);
}

// Länk till Vanliga frågor på startsidan, för beställnings-/intresserutorna.
// Tom sträng om inga frågor är inlagda.
function seo_faq_link_html(array $payload, string $lang): string
{
  if (seo_parse_faq_items(seo_localized_payload_array($payload, $lang, ['about', 'faqItems'])) === []) {
    return '';
  }
  $label = $lang === 'en' ? 'Common questions about buying, prints and shipping' : 'Vanliga frågor om köp, print och frakt';
  return '<a class="artwork-inquiry-faq-link" href="/#faq" data-lang-link>' . seo_escape_html($label) . '</a>';
}

// Printprislista per format. Gäller alla Fine Art Prints (solar och galleriverk).
// Redigeras i Studio (Projekt → "Printprislista"); lagras som project.printSizes.
// Standardstegen (beslut 2026-09-28): 50×70 = 3 800 kr, övriga skalade med
// yta^0,70 (samma kurva som originalprislistan), avrundat till hundratal.
// Formatet = RAMENS yttermått (passepartoutens yttermått). 40×50 ersattes av 40×60
// 2026-09-28: 40×50 är för brett för solarnas förhållande (se seo_print_image_size).
function seo_print_sizes(array $payload, string $lang): array
{
  $raw = $payload['project']['printSizes'] ?? null;
  $sizes = [];
  if (is_array($raw)) {
    foreach ($raw as $row) {
      $format = is_array($row) && isset($row['format']) && is_string($row['format']) ? trim($row['format']) : '';
      $price = is_array($row) && isset($row['price']) && is_string($row['price']) ? trim($row['price']) : '';
      if ($format !== '') {
        $sizes[] = ['format' => $format, 'price' => $price];
      }
    }
  }
  if ($sizes === []) {
    $sizes = [
      ['format' => '30 × 40 cm', 'price' => '1 800 kr'],
      ['format' => '40 × 60 cm', 'price' => '2 900 kr'],
      ['format' => '50 × 70 cm', 'price' => '3 800 kr'],
    ];
  }
  if ($lang === 'en') {
    foreach ($sizes as &$size) {
      $size['price'] = (string) preg_replace('/\s*kr\s*$/u', ' SEK', $size['price']);
    }
    unset($size);
  }
  return $sizes;
}

// Så levereras en print (beslut 2026-10-03, samma metod som Jenny): bilden renskuren,
// limmad på en syrafri kapaskiva i ramens format. Skivans vita yta är kanten runt
// bilden, så arket har ingen egen marginal. Upplaga och signatur skrivs i bildens
// nederkant (vänster/höger). Ingen passepartout ingår; ram eller passepartout ordnas
// på begäran mot serviceavgift (seo_framing_service_note).
function seo_print_mount_label(string $lang): string
{
  return $lang === 'en' ? 'Mounted on acid-free board, unframed' : 'Monterad på syrafri skiva, utan ram';
}

function seo_print_mount_note(string $lang): string
{
  return $lang === 'en'
    ? 'The print comes mounted on an acid-free board, without frame or glass. The board is the size you choose and fits a frame of the same size.'
    : 'Printen levereras monterad på en syrafri skiva, utan ram och glas. Skivan har det format du väljer och passar i en ram i samma storlek.';
}

// Fast frakt för print (beslut 2026-10-04): ett belopp per beställning inom Sverige,
// så att kunden kan betala direkt. Original har rörlig frakt (seo_order_extras_note).
const SEO_PRINT_SHIPPING_SEK = 150;
// Ordrar med bara postrar (beslut 2026-10-26): en tub går som brev, porto 66–88 kr
// plus tub. 99 kr ger 79 kr efter moms, alltså något under självkostnad, medvetet.
const SEO_POSTER_SHIPPING_SEK = 99;

function seo_print_extras_note(string $lang): string
{
  return $lang === 'en'
    ? sprintf('Shipping within Sweden is %d SEK per order, %d SEK with a frame. Outside Sweden: price on request.', SEO_PRINT_SHIPPING_SEK, seo_shop_config([])['shippingFramed'])
    : sprintf('Frakt inom Sverige %d kr per beställning, %d kr med ram. Utanför Sverige: pris på förfrågan.', SEO_PRINT_SHIPPING_SEK, seo_shop_config([])['shippingFramed']);
}

// Leveranstid för print: görs på beställning, klar inom några timmar; ram beställs
// separat och tar 4–5 dagar extra plus leverans.
function seo_print_delivery_note(string $lang): string
{
  return $lang === 'en'
    ? 'Prints are made to order and usually ship within a few days. Framed, it takes about a week longer.'
    : 'Printen görs på beställning och skickas normalt inom några dagar. Med ram tar det cirka en vecka till.';
}

// Betalningsuppgifter från Studio (Kontakt → Swish-nummer / Bankkonto / IBAN / BIC). Tomma = ingen text.
// IBAN och BIC gäller betalning från utlandet (beslut 2026-11-02); visas bara när båda finns.
function seo_payment_details(array $payload): array
{
  $contact = isset($payload['contact']) && is_array($payload['contact']) ? $payload['contact'] : [];
  $value = static fn (string $key): string => isset($contact[$key]) && is_string($contact[$key]) ? trim($contact[$key]) : '';
  $iban = $value('iban');
  $bic = $value('bic');
  return [
    'swish' => $value('swishNumber'),
    'bank' => $value('bankAccount'),
    'iban' => $iban !== '' && $bic !== '' ? $iban : '',
    'bic' => $iban !== '' && $bic !== '' ? $bic : '',
  ];
}

// "Från utlandet: IBAN …, BIC …." / "From abroad: IBAN …, BIC …." Tomt utan IBAN.
function seo_payment_abroad_note(array $payload, string $lang): string
{
  $details = seo_payment_details($payload);
  if ($details['iban'] === '') {
    return '';
  }
  return sprintf($lang === 'en' ? 'From abroad: IBAN %s, BIC %s.' : 'Från utlandet: IBAN %s, BIC %s.', $details['iban'], $details['bic']);
}

// Växelkurser för ca-belopp i € och $ (beslut 2026-11-02: bara visning, betalningen sker i
// kronor). Dagens kurser från Europeiska centralbanken (bas euro), sparade i
// cache/currency-rates.json och hämtade på nytt efter 12 timmar; misslyckas hämtningen används
// senaste sparade kurs och nytt försök görs om en timme. Kronor per enhet:
// ['EUR' => 11.12, 'USD' => 10.27, 'date' => '2026-10-31'], tom array om ingen kurs finns.
function seo_currency_rates(): array
{
  static $rates = null;
  if (is_array($rates)) {
    return $rates;
  }
  $file = __DIR__ . '/cache/currency-rates.json';
  $cached = is_file($file) ? json_decode((string) @file_get_contents($file), true) : null;
  $cached = is_array($cached) && isset($cached['EUR'], $cached['USD'], $cached['retryAt']) ? $cached : null;
  if ($cached !== null && time() < (int) $cached['retryAt']) {
    return $rates = ['EUR' => (float) $cached['EUR'], 'USD' => (float) $cached['USD'], 'date' => (string) ($cached['date'] ?? '')];
  }

  $xml = '';
  if (function_exists('curl_init')) {
    $ch = curl_init('https://www.ecb.europa.eu/stats/eurofxref/eurofxref-daily.xml');
    curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_CONNECTTIMEOUT => 3, CURLOPT_TIMEOUT => 4, CURLOPT_FOLLOWLOCATION => true]);
    $body = curl_exec($ch);
    $xml = is_string($body) && (int) curl_getinfo($ch, CURLINFO_HTTP_CODE) === 200 ? $body : '';
  }
  $rate = static function (string $currency) use ($xml): float {
    return preg_match("/currency=['\"]" . $currency . "['\"]\s+rate=['\"]([0-9.]+)['\"]/", $xml, $m) === 1 ? (float) $m[1] : 0.0;
  };
  $sekPerEur = $rate('SEK');
  $usdPerEur = $rate('USD');
  if ($sekPerEur > 0 && $usdPerEur > 0) {
    $date = preg_match("/time=['\"]([0-9-]{10})['\"]/", $xml, $m) === 1 ? $m[1] : date('Y-m-d');
    $fresh = ['EUR' => round($sekPerEur, 4), 'USD' => round($sekPerEur / $usdPerEur, 4), 'date' => $date, 'retryAt' => time() + 12 * 3600];
    if (!is_dir(dirname($file))) {
      @mkdir(dirname($file), 0755, true);
    }
    @file_put_contents($file, json_encode($fresh), LOCK_EX);
    return $rates = ['EUR' => $fresh['EUR'], 'USD' => $fresh['USD'], 'date' => $date];
  }
  if ($cached !== null) {
    $cached['retryAt'] = time() + 3600;
    @file_put_contents($file, json_encode($cached), LOCK_EX);
    return $rates = ['EUR' => (float) $cached['EUR'], 'USD' => (float) $cached['USD'], 'date' => (string) ($cached['date'] ?? '')];
  }
  return $rates = [];
}

// Kurserna som JSON i sidan, för valutaväljaren i script.js. Tomt utan kurs.
function seo_currency_rates_script(): string
{
  $rates = seo_currency_rates();
  return $rates === [] ? '' : '<script type="application/json" id="currency-rates">' . json_encode($rates) . '</script>';
}

// "Betala med Swish till … eller till bankkonto …. Skriv ditt namn och {referens} som meddelande."
function seo_payment_note(array $payload, string $lang, string $reference = ''): string
{
  $details = seo_payment_details($payload);
  $ways = [];
  if ($details['swish'] !== '') {
    $ways[] = ($lang === 'en' ? 'Swish to ' : 'Swish till ') . $details['swish'];
  }
  if ($details['bank'] !== '') {
    $ways[] = ($lang === 'en' ? 'bank transfer to ' : 'bankkonto ') . $details['bank'];
  }
  if ($ways === []) {
    return '';
  }
  $joined = implode($lang === 'en' ? ' or ' : ' eller ', $ways);
  $ref = $reference !== '' ? $reference : ($lang === 'en' ? 'the title of the work' : 'verkets titel');
  $abroad = seo_payment_abroad_note($payload, $lang);
  return ($lang === 'en'
    ? sprintf('Pay by %s. Write your name and %s as the message.', $joined, $ref)
    : sprintf('Betala med %s. Skriv ditt namn och %s som meddelande.', $joined, $ref)) . ($abroad !== '' ? ' ' . $abroad : '');
}

// Ångerrätt vid distansköp (konsument): 14 dagar från mottagandet.
function seo_withdrawal_note(string $lang): string
{
  return $lang === 'en'
    ? 'As a private customer you have a 14-day right of withdrawal from the day you receive the work. Let me know within that time and return the work undamaged; you pay the return shipping.'
    : 'Som privatperson har du 14 dagars ångerrätt från att du tagit emot verket. Meddela mig inom den tiden och skicka tillbaka verket oskadat; returfrakten betalar du själv.';
}

// Printar är reproduktioner och säljs med 25 % moms (originalen är momsfria konstverk).
// Priserna i listan är slutpris till kund, så momsen ingår.
function seo_print_vat_label(string $lang): string
{
  return $lang === 'en' ? 'incl. VAT' : 'inkl. moms';
}

function seo_print_from_label(array $sizes, string $lang): string
{
  $first = $sizes[0]['price'] ?? '';
  if ($first === '') {
    return $lang === 'en' ? 'price on request' : 'pris på förfrågan';
  }
  return ($lang === 'en' ? 'from ' : 'från ') . $first;
}

// Proportion (bredd/höjd) för en lokal bild, t.ex. "images/thumbs/x.webp?v=1".
// 0 om filen saknas eller inte går att läsa. Cachas per anrop.
function seo_local_image_aspect(string $src): float
{
  static $cache = [];
  $path = (string) preg_replace('/[?#].*$/', '', trim($src));
  if ($path === '' || preg_match('/^(https?:|data:|blob:)/i', $path) === 1) {
    return 0.0;
  }
  if (array_key_exists($path, $cache)) {
    return $cache[$path];
  }
  $file = __DIR__ . '/' . ltrim($path, '/');
  $size = is_file($file) ? @getimagesize($file) : false;
  $aspect = is_array($size) && $size[0] > 0 && $size[1] > 0 ? $size[0] / $size[1] : 0.0;
  return $cache[$path] = $aspect;
}

// "30 × 40 cm, utan ram" – formatet är skivans mått (= ramens yttermått). Printen säljs
// alltid på skiva utan ram; förr stod "Ram 30 × 40 cm", vilket lästes som att man
// beställde en ram (Ola, okt 2026). Samma text i shop.js och sol.js.
function seo_print_frame_label(string $format, string $lang): string
{
  return $format . ($lang === 'en' ? ', unframed' : ', utan ram');
}

// "30 × 40 – 50 × 70 cm" för hela listan (verkssidan).
function seo_print_frame_range_label(array $sizes, string $lang): string
{
  if ($sizes === []) {
    return '';
  }
  $first = (string) preg_replace('/\s*cm$/u', '', $sizes[0]['format']);
  $last = (string) $sizes[count($sizes) - 1]['format'];
  $range = count($sizes) > 1 ? $first . ' – ' . $last : $last;
  return $range;
}

// Ungefärligt bildmått för en print i en given ram, t.ex. "ca 15 × 23 cm".
// Regler (lathunden): bilden sitter på en skiva i ramens format. Måtten kommer från
// den tidigare passepartoutmodellen (bild + 0,8 cm upptill/på sidorna och 1,5 cm
// nedtill inom en tänkt öppning) och behålls så att bildstorlekarna är desamma; lika kant upptill
// och på sidorna med 1–1,5 cm bredare nederkant om det ger kanter på 5–10 cm, annars
// fast sidkant och överskottet vertikalt. Tomt om ramen inte passar förhållandet.
// Standardförhållande = solarnas bildruta 14,5 × 22,5 (målad yta 14,2 × 22,2 på arket
// 18 × 26 med 1,9 cm marginal, plus ~1,5 mm papper runt om). Printarna räknas på rutan.
function seo_print_image_size(string $format, string $lang, float $ratio = 14.5 / 22.5): string
{
  // Liggande bild (bredd/höjd > 1): räkna som stående i en vriden ram och vänd svaret.
  $landscape = $ratio > 1;
  if ($landscape) {
    $ratio = 1 / $ratio;
  }
  if (preg_match('/(\d+(?:[.,]\d+)?)\s*[×x]\s*(\d+(?:[.,]\d+)?)/u', $format, $m) !== 1) {
    return '';
  }
  $fw = (float) str_replace(',', '.', $m[1]);
  $fh = (float) str_replace(',', '.', $m[2]);
  if ($fw > $fh) {
    [$fw, $fh] = [$fh, $fw];
  }
  $reveal = 0.8;
  $revealBottom = 1.5;
  $bottomExtra = $fh <= 40 ? 1.0 : ($fh <= 60 ? 1.2 : 1.5);
  // Kvadratisk bild: lika kanter går inte att lösa (nämnaren blir 0), använd fast sidkant.
  $equal = $ratio > 0.99
    ? -1.0
    : ($fw - 2 * $reveal - $ratio * ($fh - $bottomExtra - $reveal - $revealBottom)) / (2 * (1 - $ratio));
  if ($equal >= 5 && $equal <= 10) {
    $imageW = $fw - 2 * $equal - 2 * $reveal;
  } else {
    $side = $fw >= 40 ? 6.5 : 5.5;
    $imageW = $fw - 2 * $side - 2 * $reveal;
    $top = ($fh - ($imageW / $ratio + $reveal + $revealBottom) - $bottomExtra) / 2;
    if ($top < 4) {
      return '';
    }
  }
  $imageH = $imageW / $ratio;
  if ($imageW <= 0) {
    return '';
  }
  [$outW, $outH] = $landscape ? [$imageH, $imageW] : [$imageW, $imageH];
  return sprintf('%s %d × %d cm', $lang === 'en' ? 'approx.' : 'ca', (int) round($outW), (int) round($outH));
}

// "30 × 40 cm" -> "30x40", så att format i verket matchar prislistan oavsett skrivsätt.
function seo_print_format_key(string $format): string
{
  if (preg_match('/(\d+(?:[.,]\d+)?)\s*[×x]\s*(\d+(?:[.,]\d+)?)/u', $format, $m) !== 1) {
    return '';
  }
  $a = (float) str_replace(',', '.', $m[1]);
  $b = (float) str_replace(',', '.', $m[2]);
  return rtrim(rtrim(number_format(min($a, $b), 1, '.', ''), '0'), '.') . 'x'
    . rtrim(rtrim(number_format(max($a, $b), 1, '.', ''), '0'), '.');
}

// Printformat för ett enskilt verk: prislistan filtrerad på verkets printFormats
// (tomt = alla), med ungefärligt bildmått utifrån bildens proportioner. Format där
// bilden inte får plats i ramen tas bort när proportionen är känd.
function seo_artwork_print_sizes(array $payload, array $artwork, string $lang): array
{
  $sizes = seo_print_sizes($payload, $lang);
  $chosen = [];
  if (isset($artwork['printFormats']) && is_array($artwork['printFormats'])) {
    foreach ($artwork['printFormats'] as $format) {
      $key = is_string($format) ? seo_print_format_key($format) : '';
      if ($key !== '') {
        $chosen[$key] = true;
      }
    }
  }
  $src = isset($artwork['src']) && is_string($artwork['src']) ? $artwork['src'] : '';
  $aspect = $src !== '' ? seo_local_image_aspect($src) : 0.0;
  $result = [];
  foreach ($sizes as $size) {
    if ($chosen !== [] && !isset($chosen[seo_print_format_key($size['format'])])) {
      continue;
    }
    $image = $aspect > 0 ? seo_print_image_size($size['format'], $lang, $aspect) : '';
    if ($aspect > 0 && $image === '') {
      continue;
    }
    $size['image'] = $image;
    $result[] = $size;
  }
  return $result;
}
