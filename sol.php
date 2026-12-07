<?php
declare(strict_types=1);

require __DIR__ . '/seo.php';
require_once __DIR__ . '/portfolio_core.php';
require_once __DIR__ . '/exhibition_core.php';

// Sidan med alla 100 solar från projektet "100 dagar av sol", i dagordning.
// Varje sol kan beställas som Fine Art Print (upplaga om 20 ex per sol).
// Bilderna byggs av scripts/content/build-sun-images.sh till images/sol/.

$lang = seo_normalize_lang($_GET['lang'] ?? null);
$text = seo_text($lang);
$canonical = seo_canonical_url('sun', $lang);
seo_redirect_explicit_sv_lang_to($canonical);
$baseUrl = seo_base_url();
$robots = seo_is_stage() ? $text['robots_stage'] : $text['robots_live'];
$ogLocale = seo_lang_og_locale($lang);
$ogLocaleAlt = $lang === 'en' ? seo_lang_og_locale('sv') : seo_lang_og_locale('en');
$overridesRev = (int) (@filemtime(__DIR__ . '/overrides.js') ?: 0);
$overridesRevParam = $overridesRev > 0 ? (string) $overridesRev : '0';
$payload = seo_overrides_payload();
$fontStylesheetHref = seo_google_fonts_href($payload);
$publicContactConfig = portfolio_public_contact_config($payload);
$formEnabled = !empty($publicContactConfig['formEnabled']);

$poster = seo_poster_config($payload, $lang);
$posterAvailable = 0;
if ($poster['enabled']) {
  try {
    require_once __DIR__ . '/api/shop_lib.php';
    $posterAvailable = shop_poster_available(api_get_pdo(), $payload);
  } catch (Throwable $error) {
    $posterAvailable = 0;
  }
}

$sunCount = 100;
$sunManifest = json_decode((string) @file_get_contents(__DIR__ . '/images/sol/manifest.json'), true);
if (!is_array($sunManifest)) {
  $sunManifest = [];
}

$projectDescription = seo_localized_payload_string($payload, $lang, ['project', 'description']);
if ($projectDescription === '') {
  $projectDescription = $lang === 'en'
    ? 'During the summer of 2025 I painted the sun every day for 100 days. Each small watercolor (18 × 26 cm) was limited to 20 minutes.'
    : 'Sommaren 2025 målade jag solen varje dag i 100 dagar. Varje liten akvarell (18 × 26 cm) fick ta max 20 minuter.';
}
$printSizes = seo_print_sizes($payload, $lang);
$printFromLabel = seo_print_from_label($printSizes, $lang);

$dayLabel = $lang === 'en' ? 'Day' : 'Dag';
$title = $lang === 'en' ? '100 days of sun – all 100 watercolors | Ola Gustafsson' : '100 dagar av sol – alla 100 akvareller | Ola Gustafsson';
$heading = $lang === 'en' ? '100 days of sun' : '100 dagar av sol';
$description = $lang === 'en'
  ? 'All 100 sun watercolors from Ola Gustafsson\'s project 100 days of sun (summer 2025). Each sun is available as a signed fine art print in an edition of 20.'
  : 'Alla 100 solakvareller från Ola Gustafssons projekt 100 dagar av sol (sommaren 2025). Varje sol finns som signerad fine art print i en upplaga om 20 ex.';
$ogImage = $baseUrl . '/images/monterade-solar.jpg';

$personId = $baseUrl . '/#ola-gustafsson';
$structuredData = [
  [
    '@context' => 'https://schema.org',
    '@type' => 'CollectionPage',
    '@id' => $canonical . '#webpage',
    'url' => $canonical,
    'name' => $heading,
    'description' => $description,
    'inLanguage' => seo_lang_locale($lang),
    'isPartOf' => ['@id' => $baseUrl . '/#website'],
    'about' => ['@id' => $personId],
    'creator' => ['@type' => 'Person', '@id' => $personId, 'name' => 'Ola Gustafsson']
  ],
  [
    '@context' => 'https://schema.org',
    '@type' => 'BreadcrumbList',
    'itemListElement' => [
      ['@type' => 'ListItem', 'position' => 1, 'name' => $lang === 'en' ? 'Home' : 'Hem', 'item' => seo_canonical_url('home', $lang)],
      ['@type' => 'ListItem', 'position' => 2, 'name' => $heading, 'item' => $canonical]
    ]
  ]
];
$structuredJson = json_encode($structuredData, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) ?: '[]';

$h = static fn (string $value): string => htmlspecialchars($value, ENT_QUOTES);
?>
<!DOCTYPE html>
<html lang="<?= $h($lang) ?>">
  <head>
    <meta charset="UTF-8" />
    <meta name="viewport" content="width=device-width, initial-scale=1.0" />
    <base href="/" />
    <title><?= $h($title) ?></title>
    <meta name="description" content="<?= $h($description) ?>" />
    <meta name="robots" content="<?= $h($robots) ?>" />
    <link rel="canonical" href="<?= $h($canonical) ?>" />
    <link rel="alternate" hreflang="sv" href="<?= $h(seo_canonical_url('sun', 'sv')) ?>" />
    <link rel="alternate" hreflang="en" href="<?= $h(seo_canonical_url('sun', 'en')) ?>" />
    <link rel="alternate" hreflang="x-default" href="<?= $h(seo_canonical_url('sun', 'sv')) ?>" />

    <meta property="og:title" content="<?= $h($title) ?>" />
    <meta property="og:description" content="<?= $h($description) ?>" />
    <meta property="og:type" content="website" />
    <meta property="og:url" content="<?= $h($canonical) ?>" />
    <meta property="og:site_name" content="<?= $h($text['site_name']) ?>" />
    <meta property="og:locale" content="<?= $h($ogLocale) ?>" />
    <meta property="og:locale:alternate" content="<?= $h($ogLocaleAlt) ?>" />
    <meta property="og:image" content="<?= $h($ogImage) ?>" />
    <meta name="twitter:card" content="summary_large_image" />
    <meta name="twitter:image" content="<?= $h($ogImage) ?>" />

    <meta name="theme-color" content="#f3efe6" />
    <link rel="icon" type="image/png" sizes="32x32" href="/favicon-light-32x32.png?v=20260317-14" media="(prefers-color-scheme: light)" />
    <link rel="icon" type="image/png" sizes="32x32" href="/favicon-dark-32x32.png?v=20260317-14" media="(prefers-color-scheme: dark)" />
    <link id="favicon-ico" rel="icon" href="/favicon-light.ico?v=20260317-14" sizes="any" />
    <link rel="apple-touch-icon" href="/apple-touch-icon.png?v=20260317-14" />
    <link rel="manifest" href="/site.webmanifest?v=20260317-14" />

    <script type="application/ld+json"><?= $structuredJson ?></script>

    <?php if ($fontStylesheetHref !== ''): ?>
      <link rel="preconnect" href="https://fonts.googleapis.com" />
      <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin />
      <link href="<?= $h($fontStylesheetHref) ?>" rel="stylesheet" media="print" data-deferred-stylesheet="fonts" />
      <noscript><link href="<?= $h($fontStylesheetHref) ?>" rel="stylesheet" /></noscript>
    <?php endif; ?>
    <link rel="stylesheet" href="styles.css?v=20261202-01" />
    <script src="overrides.js?v=<?= $h($overridesRevParam) ?>"></script>
    <script src="content.js?v=20260928-01" defer></script>
    <?= seo_currency_rates_script() ?>
    <script src="script.js?v=20261207-02" defer></script>
    <script src="shop.js?v=20261202-01" defer></script>
    <script src="sol.js?v=20261202-01" defer></script>
  </head>
  <body id="page-top" data-page="sun" data-day-label="<?= $h($dayLabel) ?>" data-remove-label="<?= $h($lang === 'en' ? 'Remove day' : 'Ta bort dag') ?>">
    <header class="site-header" id="top">
      <div class="container header-inner">
        <a class="brand" href="index.html#top" data-lang-link>
          <span class="brand-logo" aria-hidden="true"></span>
          <span class="brand-text">
            <span data-bind="site.brandName">Ola Gustafsson</span>
            <span data-bind="site.brandTag">Akvarell</span>
          </span>
        </a>
        <nav id="main-nav" class="main-nav" aria-label="Huvudmeny" data-bind-aria="ui.navAriaLabel">
          <a href="index.html#hem" data-bind="ui.navHome" data-lang-link>Hem</a>
          <a href="gallery.html" data-bind="ui.navGallery" data-lang-link>Galleri</a>
          <a href="index.html#om" data-bind="ui.navAbout" data-lang-link>Om</a>
          <a href="index.html#kontakt" data-bind="ui.navContact" data-lang-link>Kontakt</a>
        </nav>
        <div class="lang-switch" role="group" aria-label="Välj språk" data-bind-aria="ui.languageSwitcherAria">
          <button type="button" class="lang-switch-btn" data-lang-option="sv" aria-label="Svenska">SV</button>
          <button type="button" class="lang-switch-btn" data-lang-option="en" aria-label="English">EN</button>
        </div>
        <div class="theme-switch" role="group" aria-label="Välj färgläge" data-bind-aria="ui.themeSwitcherAria">
          <button type="button" class="theme-switch-btn" data-theme-option="light" aria-label="Ljus" data-bind="ui.themeOptionLight">Ljus</button>
          <button type="button" class="theme-switch-btn" data-theme-option="dark" aria-label="Mörk" data-bind="ui.themeOptionDark">Mörk</button>
          <button type="button" class="theme-switch-btn" data-theme-option="contrast" aria-label="Hög kontrast">Kontrast</button>
        </div>
        <button class="menu-toggle" aria-expanded="false" aria-controls="main-nav" aria-label="Öppna meny" data-bind="ui.menuButton" data-bind-aria="ui.menuAriaLabel">Meny</button>
      </div>
    </header>

    <main>
      <section class="section sun-page">
        <div class="container">
          <div class="sun-page-head">
            <div>
              <p class="eyebrow"><?= $h($lang === 'en' ? 'Project · Summer 2025' : 'Projekt · Sommaren 2025') ?></p>
              <h1><?= $h($heading) ?></h1>
              <p class="section-lead"><?= seo_render_multiline_html($projectDescription) ?></p>
              <?php if (($sunExhibition = seo_exhibition_find($payload, 'ljusets-aterkomst', $lang)) !== null && !empty($sunExhibition['enabled'])): ?>
                <p class="sun-exhibition-note"><?= $lang === 'en'
                  ? 'The whole series was shown in the exhibition <a href="' . $h(seo_exhibition_url('ljusets-aterkomst', $lang)) . '">' . $h($sunExhibition['title']) . '</a> at Husby konsthall, October 2026.'
                  : 'Hela serien visades i utställningen <a href="' . $h(seo_exhibition_url('ljusets-aterkomst', $lang)) . '">' . $h($sunExhibition['title']) . '</a> i Husby konsthall, oktober 2026.' ?></p>
              <?php endif; ?>
            </div>
            <aside class="sun-print-card surface-soft" aria-labelledby="sun-print-heading">
              <p class="artwork-market-label" id="sun-print-heading">Fine Art Print</p>
              <table class="sun-print-table">
                <caption class="visually-hidden"><?= $h($lang === 'en' ? 'Print sizes and prices per sun' : 'Printformat och pris per sol') ?></caption>
                <tbody>
                  <?php foreach ($printSizes as $size): ?>
                    <?php $imageSize = seo_print_image_size($size['format'], $lang); ?>
                    <tr>
                      <th scope="row"><?= $h($size['format']) ?><?php if ($imageSize !== ''): ?><small><?= $h(($lang === 'en' ? 'image ' : 'bild ') . $imageSize) ?></small><?php endif; ?></th>
                      <td><?= $h($size['price'] !== '' ? $size['price'] : ($lang === 'en' ? 'on request' : 'på förfrågan')) ?></td>
                    </tr>
                  <?php endforeach; ?>
                </tbody>
              </table>
              <p class="sun-print-edition"><?= $h(seo_print_paper_label($lang)) ?>.<br /><?= $h(seo_print_edition_label($lang)) ?><?= $h($lang === 'en' ? ' per sun.' : ' per sol.') ?></p>
              <p class="sun-print-extras"><?= $h($lang === 'en' ? 'Prices include VAT.' : 'Priserna inkluderar moms.') ?> <?= $h(seo_print_mount_label($lang)) ?>. <?= $h(($lang === 'en' ? 'Frame as an option: ' : 'Ram som tillval: ') . seo_frame_price_list(seo_shop_config($payload), $printSizes, $lang)) ?>. <?= $h(seo_print_extras_note($lang)) ?></p>
              <a class="btn btn-primary" href="<?= $h($canonical) ?>#bestall"><?= $h($lang === 'en' ? 'Order prints' : 'Beställ print') ?></a>
              <?php if ($poster['enabled'] && $posterAvailable > 0): ?>
                <a class="sun-print-poster" href="<?= $h($canonical) ?>#poster">
                  <?php if ($poster['src'] !== ''): ?>
                    <img src="<?= $h(seo_image_variant_src($poster['src'], true)) ?>" alt="" width="48" height="67" loading="lazy" decoding="async" />
                  <?php endif; ?>
                  <span><?= $h($lang === 'en' ? 'Or all hundred suns on one poster' : 'Eller alla hundra solar på en poster') ?><strong><?= $h(shop_money_label($poster['price'], $lang)) ?></strong></span>
                </a>
              <?php endif; ?>
            </aside>
          </div>

          <div class="sun-date-search">
            <label for="sun-date-input"><?= $h($lang === 'en' ? 'Find the sun from a day' : 'Hitta solen från en dag') ?></label>
            <div class="sun-date-row">
              <input type="date" id="sun-date-input" min="<?= $h(seo_sun_date_iso(1)) ?>" max="<?= $h(seo_sun_date_iso(SEO_SUN_COUNT)) ?>" value="" />
              <button type="button" class="btn btn-ghost" id="sun-date-go"><?= $h($lang === 'en' ? 'Show' : 'Visa') ?></button>
            </div>
            <p class="field-hint" id="sun-date-status" aria-live="polite"><?= $h($lang === 'en'
              ? 'I painted one sun a day from 12 May to 19 August 2025. Pick a birthday, a wedding day or the day you met.'
              : 'Jag målade en sol om dagen från 12 maj till 19 augusti 2025. Välj en födelsedag, en bröllopsdag eller dagen ni träffades.') ?></p>
          </div>

          <p class="sun-grid-hint"><?= $h($lang === 'en'
            ? 'Click a sun to see it larger. Mark the ones you want and they are added to the order form below.'
            : 'Klicka på en sol för att se den större. Markera de du vill ha så hamnar de i beställningen längst ner.') ?></p>

          <ol class="sun-grid" id="sun-grid">
            <?php for ($day = 1; $day <= $sunCount; $day++):
              $file = sprintf('dag-%03d.jpg', $day);
              $size = isset($sunManifest[(string) $day]) && is_array($sunManifest[(string) $day]) ? $sunManifest[(string) $day] : [330, 520];
              $sunDate = seo_sun_date_label($day, $lang);
              $alt = $lang === 'en'
                ? sprintf('100 days of sun, day %d, %s. Watercolor, 18 × 26 cm.', $day, $sunDate)
                : sprintf('100 dagar av sol, dag %d, %s. Akvarell, 18 × 26 cm.', $day, $sunDate);
            ?>
              <li class="sun-tile" id="dag-<?= $day ?>" data-day="<?= $day ?>" data-date="<?= $h(seo_sun_date_iso($day)) ?>" data-date-label="<?= $h($sunDate) ?>">
                <button type="button" class="sun-tile-open" data-sun-open="<?= $day ?>" data-full="images/sol/<?= $file ?>" aria-label="<?= $h($dayLabel . ' ' . $day) ?>">
                  <img src="images/sol/thumb/<?= $file ?>" alt="<?= $h($alt) ?>" width="<?= (int) $size[0] ?>" height="<?= (int) $size[1] ?>" loading="<?= $day <= 12 ? 'eager' : 'lazy' ?>" decoding="async" />
                </button>
                <span class="sun-tile-day"><?= $h($dayLabel) ?> <?= $day ?><span class="sun-tile-date"><?= $h(seo_sun_date_label($day, $lang, false)) ?></span></span>
                <label class="sun-tile-pick">
                  <input type="checkbox" data-sun-pick="<?= $day ?>" />
                  <span class="visually-hidden"><?= $h(sprintf($lang === 'en' ? 'Add day %d to order' : 'Lägg dag %d i beställningen', $day)) ?></span>
                </label>
              </li>
            <?php endfor; ?>
          </ol>

          <?php if ($poster['enabled']): ?>
            <section id="poster" class="artwork-inquiry-card surface-soft sun-poster">
              <?php if ($poster['src'] !== ''): ?>
                <img class="sun-poster-image" src="<?= $h($poster['src']) ?>" alt="<?= $h($poster['alt'] !== '' ? $poster['alt'] : $poster['title']) ?>" loading="lazy" decoding="async" />
              <?php endif; ?>
              <div class="sun-poster-body">
                <p class="eyebrow"><?= $h($lang === 'en' ? 'Poster' : 'Poster') ?></p>
                <h2><?= $h($poster['title']) ?></h2>
                <?php if ($poster['description'] !== ''): ?><p><?= seo_render_multiline_html($poster['description']) ?></p><?php endif; ?>
                <p class="sun-poster-price"><strong><?= $h(shop_money_label($poster['price'], $lang)) ?></strong> <span class="field-hint"><?= $h(sprintf($lang === 'en' ? 'incl. VAT. Shipping within Sweden %d SEK per order.' : 'inkl. moms. Frakt inom Sverige %d kr per beställning.', seo_shop_config($payload)['shippingPoster'])) ?></span></p>
                <?php if ($posterAvailable > 0): ?>
                  <div class="sun-poster-buy">
                    <label><?= $h($lang === 'en' ? 'Quantity' : 'Antal') ?>
                      <select id="sun-poster-qty">
                        <?php for ($n = 1; $n <= min($poster['maxPerOrder'], $posterAvailable); $n++): ?><option value="<?= $n ?>"><?= $n ?></option><?php endfor; ?>
                      </select>
                    </label>
                    <button type="button" class="btn btn-primary" data-shop-add="poster" data-ref="poster" data-qty-select="sun-poster-qty"><?= $h($lang === 'en' ? 'Add to cart' : 'Lägg i kundvagnen') ?></button>
                    <?php if ($posterAvailable <= 10): ?><span class="field-hint"><?= $h(sprintf($lang === 'en' ? 'Only %d left.' : 'Bara %d kvar.', $posterAvailable)) ?></span><?php endif; ?>
                  </div>
                <?php else: ?>
                  <p class="sun-poster-soldout"><?= $h($lang === 'en' ? 'Sold out.' : 'Slutsåld.') ?></p>
                <?php endif; ?>
              </div>
            </section>
          <?php endif; ?>

          <section id="bestall" class="artwork-inquiry-card surface-soft sun-order">
            <div class="artwork-inquiry-copy">
              <p class="eyebrow"><?= $h($lang === 'en' ? 'Order' : 'Beställning') ?></p>
              <h2><?= $h($lang === 'en' ? 'Order fine art prints' : 'Beställ fine art print') ?></h2>
              <p><?= $h($lang === 'en'
                ? sprintf('Each sun is printed on %s. %s.', seo_print_paper_label($lang), seo_print_edition_label($lang))
                : sprintf('Varje sol trycks på %s. %s.', seo_print_paper_label($lang), seo_print_edition_label($lang))) ?></p>
              <p><?= $h(seo_print_mount_note($lang)) ?></p>
              <p><?= $h(seo_print_frame_offer_note($payload, $printSizes, $lang) . ' ' . seo_print_extras_note($lang)) ?></p>
              <p><?= $h(seo_print_delivery_note($lang)) ?></p>
              <p class="artwork-inquiry-fineprint"><?= $h($lang === 'en'
                ? 'In the checkout you enter the delivery address and get the payment details with a Swish code. The order is confirmed when the payment has arrived.'
                : 'I kassan fyller du i leveransadress och får betalningsuppgifter med Swish-kod. Beställningen bekräftas när betalningen kommit in.') ?> <?= $h(seo_withdrawal_note($lang)) ?></p>
              <?php if (($faqLinkHtml = seo_faq_link_html($payload, $lang)) !== ''): ?>
                <p class="artwork-inquiry-faq"><?= $faqLinkHtml ?></p>
              <?php endif; ?>
            </div>
              <form
                id="sun-order-form"
                class="contact-form artwork-inquiry-form"
                data-artwork-title="<?= $h($heading) ?>"
                novalidate
              >
                <input type="hidden" name="inquirySlug" value="100-dagar-av-sol" />
                <input type="hidden" name="inquiryTitle" value="Fine Art Print – <?= $h($heading) ?>" data-title-base="Fine Art Print – <?= $h($heading) ?>" />
                <input type="hidden" name="inquiryAvailability" value="available" />
                <input type="hidden" name="inquiryPriceLabel" value="" />
                <input type="hidden" name="inquirySourceUrl" value="<?= $h($canonical) ?>" />
                <input type="hidden" name="turnstileToken" value="" />

                <label><?= $h($lang === 'en' ? 'Size (same for all)' : 'Format (samma för alla)') ?>
                  <select id="sun-order-size" name="printSize">
                    <?php foreach ($printSizes as $i => $size): ?>
                      <option value="<?= $h($size['format']) ?>" data-price="<?= $h($size['price']) ?>" data-frame-price="<?= (int) (seo_shop_config($payload)['framePrices'][seo_print_format_key($size['format'])] ?? 0) ?>" <?= $i === 0 ? 'selected' : '' ?>><?php $optionImage = seo_print_image_size($size['format'], $lang); ?><?= $h($size['format'] . ($optionImage !== '' ? ' (' . ($lang === 'en' ? 'image ' : 'bild ') . $optionImage . ')' : '') . ($size['price'] !== '' ? ' – ' . $size['price'] : '')) ?></option>
                    <?php endforeach; ?>
                  </select>
                </label>

                <label><?= $h($lang === 'en' ? 'Frame (same for all)' : 'Ram (samma för alla)') ?>
                  <select id="sun-order-frame" name="printFrame" data-frame-for="sun-order-size">
                    <option value=""><?= $h($lang === 'en' ? 'No frame' : 'Utan ram') ?></option>
                    <?php foreach (array_keys(SEO_FRAME_COLORS) as $frameColor): ?>
                      <option value="<?= $h($frameColor) ?>" data-label="<?= $h(seo_frame_option_label($frameColor, $lang)) ?>"><?= $h(seo_frame_option_label($frameColor, $lang)) ?></option>
                    <?php endforeach; ?>
                  </select>
                  <small class="field-hint"><?= $h(sprintf($lang === 'en' ? '%s with acrylic glazing. Want a different frame? Write it in the message at checkout.' : '%s med akrylglas. Vill du ha en annan ram, skriv det i meddelandet i kassan.', seo_shop_config($payload)['frameModel'])) ?></small>
                </label>

                <label><?= $h($lang === 'en' ? 'Which suns? (day numbers)' : 'Vilka solar? (dagnummer)') ?>
                  <input type="text" id="sun-order-days" name="sunDays" inputmode="numeric" autocomplete="off" placeholder="<?= $h($lang === 'en' ? 'e.g. 12, 37, 88' : 't.ex. 12, 37, 88') ?>" />
                  <small class="field-hint" id="sun-order-summary" aria-live="polite"></small>
                </label>
                <ul class="sun-picked" id="sun-picked-form" aria-label="<?= $h($lang === 'en' ? 'Selected suns' : 'Valda solar') ?>" hidden></ul>
                <p class="field-hint sun-picked-hint"><?= $h($lang === 'en' ? 'Different size for a single sun? Change it under that sun.' : 'Vill du ha ett annat format på en enskild sol? Ändra under den solen.') ?></p>
                <div class="sun-order-total" id="sun-order-total" aria-live="polite" data-shipping="<?= SEO_PRINT_SHIPPING_SEK ?>" data-shipping-framed="<?= (int) seo_shop_config($payload)['shippingFramed'] ?>" hidden>
                  <ul class="sun-order-lines" id="sun-order-lines"></ul>
                  <p class="sun-order-sum sun-order-subtotal"><span><?= $h(($lang === 'en' ? 'Items' : 'Varor') . ' (' . seo_print_vat_label($lang) . ')') ?></span><span id="sun-order-sum"></span></p>
                  <p class="sun-order-sum sun-order-subtotal"><span><?= $h($lang === 'en' ? 'Shipping within Sweden' : 'Frakt inom Sverige') ?></span><span id="sun-order-shipping"><?= $h(number_format(SEO_PRINT_SHIPPING_SEK, 0, ',', ' ') . ($lang === 'en' ? ' SEK' : ' kr')) ?></span></p>
                  <p class="sun-order-sum sun-order-due"><span><?= $h($lang === 'en' ? 'To pay' : 'Att betala') ?></span><strong id="sun-order-due"></strong></p>
                </div>



                <div class="artwork-inquiry-actions">
                  <button class="btn btn-primary" type="submit"><?= $h($lang === 'en' ? 'Go to checkout' : 'Till kassan') ?></button>
                </div>
                <p id="sun-order-status" class="contact-form-status" data-kind="info" aria-live="polite"></p>
              </form>
          </section>

          <div class="gallery-cta-row">
            <a class="btn btn-ghost" href="index.html#galleri" data-lang-link><?= $h($lang === 'en' ? 'Back to the home page' : 'Tillbaka till startsidan') ?></a>
            <a class="btn btn-ghost" href="gallery.html" data-lang-link><?= $h($lang === 'en' ? 'All paintings' : 'Alla målningar') ?></a>
          </div>
        </div>
      </section>
    </main>

    <div class="sun-tray" id="sun-tray" hidden>
      <div class="container sun-tray-inner">
        <ul class="sun-picked" id="sun-picked-tray" aria-label="<?= $h($lang === 'en' ? 'Selected suns' : 'Valda solar') ?>"></ul>
        <a class="btn btn-primary" href="<?= $h($canonical) ?>#bestall"><?= $h($lang === 'en' ? 'Go to order' : 'Till beställningen') ?> (<span id="sun-tray-count">0</span><span id="sun-tray-total"></span>)</a>
      </div>
    </div>

    <dialog id="sun-viewer" class="sun-viewer" aria-label="<?= $h($heading) ?>">
      <div class="sun-viewer-inner">
        <button type="button" class="sun-viewer-close" data-sun-close aria-label="<?= $h($lang === 'en' ? 'Close' : 'Stäng') ?>">✕</button>
        <button type="button" class="sun-viewer-nav sun-viewer-prev" data-sun-step="-1" aria-label="<?= $h($lang === 'en' ? 'Previous day' : 'Föregående dag') ?>">◀</button>
        <figure>
          <img id="sun-viewer-image" src="" alt="" />
          <figcaption>
            <strong id="sun-viewer-day"></strong>
            <span>Fine Art Print <?= $h($printFromLabel) ?> · Hahnemühle Photo Rag · <?= $h(sprintf($lang === 'en' ? 'signed, edition of %d' : 'signerad, upplaga %d ex', SEO_PRINT_EDITION_SIZE)) ?></span>
            <label class="sun-viewer-pick">
              <input type="checkbox" id="sun-viewer-pick" />
              <span><?= $h($lang === 'en' ? 'Add to order' : 'Lägg i beställningen') ?></span>
            </label>
            <a class="btn btn-primary" href="<?= $h($canonical) ?>#bestall" data-sun-order><?= $h($lang === 'en' ? 'Go to order' : 'Till beställningen') ?></a>
          </figcaption>
        </figure>
        <button type="button" class="sun-viewer-nav sun-viewer-next" data-sun-step="1" aria-label="<?= $h($lang === 'en' ? 'Next day' : 'Nästa dag') ?>">▶</button>
      </div>
    </dialog>

    <footer class="site-footer">
      <div class="container footer-inner">
        <div class="footer-brand">
          <span class="footer-logo" aria-hidden="true"></span>
          <p data-bind="site.footerText">© 2026 Ola Gustafsson Akvarell</p>
        </div>
        <div class="footer-tools">
          <a id="studio-footer-link" class="footer-auth-btn" href="/studio.html">Studio</a>
          <button type="button" class="footer-contrast-toggle" data-contrast-toggle aria-pressed="false">Hög kontrast</button>
          <a href="#page-top" data-scroll-top data-bind="ui.scrollTop">Till toppen</a>
        </div>
      </div>
    </footer>
  </body>
</html>
