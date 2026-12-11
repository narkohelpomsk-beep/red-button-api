<?php
/**
 * Техническое SEO без влияния на вёрстку: robots, sitemap, кэш, JSON-LD в <head>.
 * Не подключает CSS/JS и не меняет шаблоны страниц.
 */

/**
 * Запрос XML-карты сайта (Yoast).
 */
function impulse_is_sitemap_http_request(): bool
{
    if (is_admin()) {
        return false;
    }
    $uri = (string) ($_SERVER['REQUEST_URI'] ?? '');
    if ($uri === '') {
        return false;
    }

    return (bool) preg_match('#/([a-z0-9_-]+-)?sitemap([a-z0-9_-]*)?\.xml#i', $uri);
}

/**
 * Sitemap: не кешировать WP Rocket (частая причина 500 / битого XML).
 */
function impulse_sitemap_request_bootstrap(): void
{
    if (!impulse_is_sitemap_http_request()) {
        return;
    }
    if (!defined('DONOTCACHEPAGE')) {
        define('DONOTCACHEPAGE', true);
    }
    if (!defined('DONOTROCKETOPTIMIZE')) {
        define('DONOTROCKETOPTIMIZE', true);
    }
}

add_action('plugins_loaded', 'impulse_sitemap_request_bootstrap', 0);

/**
 * @param list<string> $uris
 * @return list<string>
 */
function impulse_rocket_cache_reject_sitemap_uris(array $uris): array
{
    $uris[] = '/sitemap(.*).xml';
    $uris[] = '(.*)sitemap(.*).xml';
    $uris[] = '/wp-sitemap(.*).xml';

    return array_values(array_unique($uris));
}

add_filter('rocket_cache_reject_uri', 'impulse_rocket_cache_reject_sitemap_uris');
add_filter('rocket_cache_reject_uri_force', 'impulse_rocket_cache_reject_sitemap_uris');

function impulse_rocket_force_donotcache_sitemap(bool $donotcache): bool
{
    return impulse_is_sitemap_http_request() ? true : $donotcache;
}

add_filter('rocket_override_donotcachepage', 'impulse_rocket_force_donotcache_sitemap');

function impulse_public_document_cache_headers_skip_sitemap(array $headers): array
{
    if (impulse_is_sitemap_http_request()) {
        $headers['Cache-Control'] = 'no-cache, must-revalidate, max-age=0';
    }

    return $headers;
}

add_filter('wp_headers', 'impulse_public_document_cache_headers_skip_sitemap', 5);

/**
 * Sitemap: больше памяти/времени (тяжёлые карты Yoast на shared-хостинге).
 */
function impulse_sitemap_raise_php_limits(): void
{
    if (!impulse_is_sitemap_http_request()) {
        return;
    }
    if (function_exists('wp_raise_memory_limit')) {
        wp_raise_memory_limit('admin');
    }
    if (function_exists('set_time_limit')) {
        @set_time_limit(120);
    }
}

add_action('init', 'impulse_sitemap_raise_php_limits', 0);

/**
 * WP Rocket: не прогревать sitemap при preload.
 *
 * Некоторые версии/сценарии фильтра могут передать false вместо массива.
 *
 * @param mixed $urls
 * @return list<string>
 */
function impulse_rocket_preload_exclude_sitemap($urls): array
{
    if (!is_array($urls)) {
        $urls = [];
    }

    $urls[] = trailingslashit(home_url('/sitemap_index.xml'));
    $urls[] = trailingslashit(home_url('/sitemap.xml'));

    return array_values(array_unique($urls));
}

add_filter('rocket_preload_exclude', 'impulse_rocket_preload_exclude_sitemap');

/**
 * Yoast robots.txt: убираем правила, мешающие индексации (контент на сайте не меняется).
 */
function impulse_yoast_robots_txt_content(string $content): string
{
    $lines = preg_split('/\r\n|\r|\n/', $content) ?: [];
    $out = [];
    foreach ($lines as $line) {
        $trim = trim($line);
        if ($trim === 'Disallow: /*?') {
            continue;
        }
        if ($trim === 'Disallow: /wp-content/uploads') {
            continue;
        }
        $out[] = $line;
    }

    return implode("\n", $out);
}

add_filter('wpseo_robots_txt_content', 'impulse_yoast_robots_txt_content', 99);

/**
 * Служебные CPT не попадают в sitemap (меньше шума в выдаче).
 *
 * @param bool   $exclude
 * @param string $post_type
 */
function impulse_yoast_sitemap_exclude_internal_post_types(bool $exclude, string $post_type): bool
{
    if (in_array($post_type, ['specialists', 'reviews', 'attachment'], true)) {
        return true;
    }

    return $exclude;
}

add_filter('wpseo_sitemap_exclude_post_type', 'impulse_yoast_sitemap_exclude_internal_post_types', 10, 2);


/**
 * Служебный режим: закрыть сайт от индексации (только для тестового стенда).
 * В wp-config.php: define( 'IMPULSE_STAGING_NOINDEX', true );
 */
function impulse_staging_noindex_is_enabled(): bool
{
    return defined('IMPULSE_STAGING_NOINDEX') && IMPULSE_STAGING_NOINDEX;
}

/**
 * Принудительно закрываем сайт от индексации (служебный режим).
 * Делает защиту устойчивой даже при случайной смене настроек в админке.
 */
function impulse_force_noindex_sitewide_meta(): void
{
    if (!impulse_staging_noindex_is_enabled()) {
        return;
    }
    if (is_admin() || wp_doing_ajax() || (defined('REST_REQUEST') && REST_REQUEST)) {
        return;
    }

    echo "<meta name=\"robots\" content=\"noindex, nofollow, noarchive, nosnippet, noimageindex\" />\n";
    echo "<meta name=\"googlebot\" content=\"noindex, nofollow, noarchive, nosnippet, noimageindex\" />\n";
}

add_action('wp_head', 'impulse_force_noindex_sitewide_meta', 1);

/**
 * Заголовок на уровне HTTP (более надёжный, чем только meta).
 */
function impulse_force_noindex_sitewide_headers(): void
{
    if (!impulse_staging_noindex_is_enabled()) {
        return;
    }
    if (is_admin() || wp_doing_ajax() || (defined('REST_REQUEST') && REST_REQUEST)) {
        return;
    }

    header('X-Robots-Tag: noindex, nofollow, noarchive, nosnippet, noimageindex', true);
}

add_action('send_headers', 'impulse_force_noindex_sitewide_headers', 1);

/**
 * robots.txt — полный запрет обхода.
 */
function impulse_force_private_robots_txt(string $output, bool $public): string
{
    if (!impulse_staging_noindex_is_enabled()) {
        return $output;
    }
    return "User-agent: *\nDisallow: /\n";
}

add_filter('robots_txt', 'impulse_force_private_robots_txt', 999, 2);

/**
 * Отключаем XML sitemap в WP и Yoast.
 */
add_filter('wp_sitemaps_enabled', static function ($enabled) {
    return impulse_staging_noindex_is_enabled() ? false : $enabled;
}, 999);
add_filter('wpseo_enable_xml_sitemap', static function ($enabled) {
    return impulse_staging_noindex_is_enabled() ? false : $enabled;
}, 999);

/**
 * Честная идентичность АНО: NGO + LocalBusiness, не MedicalClinic.
 * 1 декабря 2026: повторно накатываем сентябрьские правки после отката темы.
 */
if (!defined('IMPULSE_SEO_ORG_DESC')) {
    define('IMPULSE_SEO_ORG_DESC', 'АНО «ЦСП «Импульс»»: социальная реабилитация зависимости в Омске от 45 000 ₽/мес. Консультации 24/7, анонимно. Медицинские услуги оказывает лицензированный партнёр.');
}
if (!defined('IMPULSE_SEO_PAGE_TITLE')) {
    define('IMPULSE_SEO_PAGE_TITLE', 'Реабилитационный центр «Импульс» в Омске — помощь при зависимости');
}
if (!defined('IMPULSE_SEO_2GIS')) {
    define('IMPULSE_SEO_2GIS', 'https://2gis.ru/omsk/firm/70000001033512039');
}
if (!defined('IMPULSE_SEO_YANDEX_MAPS')) {
    define('IMPULSE_SEO_YANDEX_MAPS', 'https://yandex.ru/maps/org/impuls/199394486863/');
}
if (!defined('IMPULSE_SEO_YANDEX_SPRAV')) {
    define('IMPULSE_SEO_YANDEX_SPRAV', 'https://yandex.ru/sprav/199394486863');
}
if (!defined('IMPULSE_SEO_GOOGLE_MAPS')) {
    define('IMPULSE_SEO_GOOGLE_MAPS', 'https://www.google.com/maps?cid=15314458287710222197');
}

/**
 * @return list<string>
 */
function impulse_seo_same_as_urls(): array
{
    return [
        IMPULSE_SEO_2GIS,
        IMPULSE_SEO_YANDEX_MAPS,
        IMPULSE_SEO_YANDEX_SPRAV,
        IMPULSE_SEO_GOOGLE_MAPS,
        'https://vk.com/impuls_omsk',
        'https://t.me/impuls_red_bot',
        'https://impulsplus55.ru/',
    ];
}

/**
 * @return array<string, mixed>
 */
function impulse_seo_org_schema_array(): array
{
    $home = trailingslashit(home_url('/'));

    return [
        '@context' => 'https://schema.org',
        '@type' => ['NGO', 'LocalBusiness'],
        '@id' => $home . '#organization',
        'name' => 'АНО «ЦСП «Импульс»»',
        'alternateName' => [
            'Реабилитационный центр «Импульс»',
            'Центр социальной помощи «Импульс»',
        ],
        'legalName' => 'Автономная некоммерческая организация «Центр социальной помощи «Импульс»»',
        'url' => $home,
        'logo' => [
            '@type' => 'ImageObject',
            '@id' => $home . '#/schema/logo/image/',
            'url' => home_url('/wp-content/uploads/2024/01/logo-2.svg'),
            'contentUrl' => home_url('/wp-content/uploads/2024/01/logo-2.svg'),
            'caption' => 'АНО «ЦСП «Импульс»»',
        ],
        'image' => [
            '@id' => $home . '#/schema/logo/image/',
        ],
        'email' => 'rc-impuls@yandex.ru',
        'telephone' => ['+7-3812-387-927', '+7-909-535-40-90'],
        'taxID' => '5504151921',
        'foundingDate' => '2017-12-15',
        'identifier' => [
            ['@type' => 'PropertyValue', 'name' => 'ОГРН', 'value' => '1175543039913'],
            ['@type' => 'PropertyValue', 'name' => 'ИНН', 'value' => '5504151921'],
            ['@type' => 'PropertyValue', 'name' => 'ОКВЭД', 'value' => '87.90'],
        ],
        'address' => [
            '@type' => 'PostalAddress',
            'streetAddress' => 'ул. Декабристов, 37, оф. 25',
            'addressLocality' => 'Омск',
            'addressRegion' => 'Омская область',
            'postalCode' => '644070',
            'addressCountry' => 'RU',
        ],
        'geo' => [
            '@type' => 'GeoCoordinates',
            'latitude' => '54.9827326',
            'longitude' => '73.3928691',
        ],
        'openingHoursSpecification' => [
            '@type' => 'OpeningHoursSpecification',
            'dayOfWeek' => ['Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday', 'Sunday'],
            'opens' => '00:00',
            'closes' => '23:59',
        ],
        'areaServed' => [
            '@type' => 'City',
            'name' => 'Омск',
        ],
        'priceRange' => 'от 45000 RUB/мес',
        'currenciesAccepted' => 'RUB',
        'description' => 'Автономная некоммерческая организация. Социальная реабилитация и консультации при зависимости в Омске. Медицинские услуги (в том числе детоксикацию) оказывает лицензированный партнёр, не АНО «Импульс».',
        'knowsAbout' => [
            'социальная реабилитация зависимости',
            'помощь родственникам зависимого',
            'программа 12 шагов',
        ],
        'sameAs' => impulse_seo_same_as_urls(),
        'hasMap' => IMPULSE_SEO_YANDEX_MAPS,
        'department' => [
            '@type' => 'MedicalOrganization',
            'name' => 'ООО «ДА-компани»',
            'description' => 'Лицензированный медицинский партнёр. Медицинские услуги, включая детоксикацию, оказывает партнёр, а не АНО «ЦСП «Импульс»». Подробности: ' . home_url('/licenziya/'),
        ],
    ];
}

function impulse_seo_echo_jsonld(array $schema): void
{
    echo '<script type="application/ld+json">' . wp_json_encode($schema, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) . "</script>\n";
}

/**
 * JSON-LD NGO + LocalBusiness на главной — не MedicalClinic.
 */
function impulse_print_homepage_local_business_schema(): void
{
    if (is_admin() || is_feed() || impulse_is_sitemap_http_request()) {
        return;
    }
    if (!function_exists('is_front_page') || !is_front_page()) {
        return;
    }

    impulse_seo_echo_jsonld(impulse_seo_org_schema_array());
}

add_action('wp_head', 'impulse_print_homepage_local_business_schema', 6);

/**
 * @return list<array{q: string, a: string}>
 */
function impulse_seo_homepage_faq_pairs(): array
{
    $front_id = (int) get_option('page_on_front');
    $pairs = [];
    if ($front_id > 0 && function_exists('get_field')) {
        $rows = get_field('home_faq_cards', $front_id);
        if (is_array($rows)) {
            foreach (array_slice($rows, 0, 7) as $row) {
                if (!is_array($row)) {
                    continue;
                }
                $q = trim(wp_strip_all_tags((string) ($row['home_faq_card_title'] ?? $row['title'] ?? '')));
                $a = trim(wp_strip_all_tags((string) ($row['home_faq_card_text'] ?? $row['text'] ?? '')));
                if ($q !== '' && $a !== '') {
                    $pairs[] = ['q' => $q, 'a' => $a];
                }
            }
        }
    }
    if ($pairs) {
        return $pairs;
    }

    return [
        [
            'q' => 'Можно ли пройти лечение анонимно?',
            'a' => 'Да. Консультация и подбор формата помощи возможны без передачи данных третьим лицам. На очном этапе нужны документы по требованию закона — заранее объясним, что именно и зачем. Подробнее — на странице FAQ или по телефону 24/7.',
        ],
        [
            'q' => 'Что делать, если человек отказывается лечиться?',
            'a' => 'Давление обычно ухудшает ситуацию. Начните с бесплатной консультации для родственников: разберём безопасную тактику разговора и первые шаги. При необходимости подключим мотивационную работу специалистов.',
        ],
        [
            'q' => 'Сколько длится реабилитация?',
            'a' => 'Ориентир — от 6 месяцев; точный срок зависит от диагноза, срывов и динамики. На консультации озвучим прогноз и этапы без навязанных обещаний «лечения за 2 дня».',
        ],
        [
            'q' => 'Можно ли навещать родственника во время программы?',
            'a' => 'Правила визитов и звонков зависят от этапа программы и состояния человека — их согласовываем индивидуально с куратором, чтобы не мешать восстановлению.',
        ],
        [
            'q' => 'Что входит в стоимость?',
            'a' => 'В стоимость входят программа проживания/наблюдения по выбранному формату, работа специалистов и базовый набор процедур по плану. Детали и исключения фиксируем до старта — без скрытых пунктов.',
        ],
        [
            'q' => 'Есть ли помощь после выписки?',
            'a' => 'Да, доступно постреабилитационное сопровождение: закрепление навыков, профилактика срывов, контакт с куратором по договорённости.',
        ],
        [
            'q' => 'Как быстро можно начать лечение?',
            'a' => 'Первичная консультация — в день обращения. Сроки поступления в программу зависят от заполненности мест и медицинских показаний; срочные случаи обсуждаем в первом звонке.',
        ],
    ];
}

/**
 * @return list<array{q: string, a: string}>
 */
function impulse_seo_prices_faq_pairs(): array
{
    return [
        [
            'q' => 'Сколько стоит реабилитация в Омске у «Импульса»?',
            'a' => 'Ориентир: стационар от 40 000 ₽/мес., интенсив от 50 000, амбулаторно от 40 000. Итог — после короткой консультации.',
        ],
        [
            'q' => 'Почему не «от 3 500» как у других?',
            'a' => 'Разовые процедуры клиник — другой продукт. У нас — программа на месяц и дольше: проживание (при стационаре), режим, куратор, группы, работа с семьёй.',
        ],
        [
            'q' => 'Что не входит в цену?',
            'a' => 'Кодирование мы не оказываем. Вывод из запоя и снятие ломки — медуслуги партнёра с лицензией.',
        ],
        [
            'q' => 'Можно ли узнать цену без обязательств?',
            'a' => 'Да. Звонок 24/7: +7 (909) 535-40-90. Если близкий пока не готов — консультация родственников.',
        ],
    ];
}

/**
 * @param list<array{q: string, a: string}> $pairs
 * @return array<string, mixed>
 */
function impulse_seo_faqpage_schema(array $pairs, string $id_suffix = '#faq'): array
{
    if (function_exists('is_front_page') && is_front_page()) {
        $url = trailingslashit(home_url('/'));
    } elseif (is_singular()) {
        $permalink = get_permalink();
        $url = trailingslashit(is_string($permalink) && $permalink !== '' ? $permalink : home_url('/'));
    } else {
        $url = trailingslashit(home_url('/'));
    }
    $entities = [];
    foreach ($pairs as $pair) {
        $entities[] = [
            '@type' => 'Question',
            'name' => $pair['q'],
            'acceptedAnswer' => [
                '@type' => 'Answer',
                'text' => $pair['a'],
            ],
        ];
    }

    return [
        '@context' => 'https://schema.org',
        '@type' => 'FAQPage',
        '@id' => $url . $id_suffix,
        'url' => $url,
        'inLanguage' => 'ru-RU',
        'mainEntity' => $entities,
    ];
}

function impulse_print_faqpage_jsonld(): void
{
    if (is_admin() || is_feed() || impulse_is_sitemap_http_request()) {
        return;
    }
    if (function_exists('is_front_page') && is_front_page()) {
        impulse_seo_echo_jsonld(impulse_seo_faqpage_schema(impulse_seo_homepage_faq_pairs(), '#faq'));
        return;
    }
    if (is_page('czeny-na-reabilitacziyu-alko-i-narkozavisimyh') || is_page('prise') || is_page('price')) {
        impulse_seo_echo_jsonld(impulse_seo_faqpage_schema(impulse_seo_prices_faq_pairs(), '#faq'));
    }
}

add_action('wp_head', 'impulse_print_faqpage_jsonld', 7);

/**
 * Yoast: поиск закрыт в robots.txt (Disallow: /?s=) — SearchAction убираем.
 *
 * @param array<string, mixed> $data
 * @return array<string, mixed>
 */
function impulse_seo_wpseo_schema_website($data)
{
    if (is_array($data) && isset($data['potentialAction'])) {
        unset($data['potentialAction']);
    }
    if (is_array($data)) {
        $data['description'] = 'Социальная реабилитация и консультации при зависимости. АНО, Омск. Медицинские услуги — у лицензированного партнёра.';
    }

    return $data;
}

add_filter('wpseo_schema_website', 'impulse_seo_wpseo_schema_website', 1000);

/**
 * Yoast WebPage: без «медикаментозного лечения».
 *
 * @param array<string, mixed> $data
 * @return array<string, mixed>
 */
function impulse_seo_wpseo_schema_webpage($data)
{
    if (!is_array($data)) {
        return $data;
    }
    if (function_exists('is_front_page') && is_front_page()) {
        $data['name'] = IMPULSE_SEO_PAGE_TITLE;
        $data['description'] = IMPULSE_SEO_ORG_DESC;
    } elseif (isset($data['description']) && is_string($data['description'])) {
        $data['description'] = str_replace('медикаментозное лечение', 'социальную реабилитацию', $data['description']);
        $data['description'] = str_replace('медикаментозного лечения', 'социальной реабилитации', $data['description']);
    }

    return $data;
}

add_filter('wpseo_schema_webpage', 'impulse_seo_wpseo_schema_webpage', 1000);

/**
 * Yoast Organization: NGO + LocalBusiness, публичные карты, geo маркера.
 *
 * @param array<string, mixed> $data
 * @return array<string, mixed>
 */
function impulse_seo_wpseo_schema_organization($data)
{
    if (!is_array($data)) {
        return $data;
    }
    $data['@type'] = ['NGO', 'LocalBusiness'];
    $data['name'] = 'АНО «ЦСП «Импульс»»';
    $data['legalName'] = 'Автономная некоммерческая организация «Центр социальной помощи «Импульс»»';
    $data['taxID'] = '5504151921';
    $data['description'] = IMPULSE_SEO_ORG_DESC;
    $data['sameAs'] = impulse_seo_same_as_urls();
    $data['address'] = [
        '@type' => 'PostalAddress',
        'streetAddress' => 'ул. Декабристов, 37, оф. 25',
        'addressLocality' => 'Омск',
        'addressRegion' => 'Омская область',
        'postalCode' => '644070',
        'addressCountry' => 'RU',
    ];
    $data['geo'] = [
        '@type' => 'GeoCoordinates',
        'latitude' => '54.9827326',
        'longitude' => '73.3928691',
    ];
    $data['hasMap'] = IMPULSE_SEO_YANDEX_MAPS;

    return $data;
}

add_filter('wpseo_schema_organization', 'impulse_seo_wpseo_schema_organization', 1000);

/**
 * Запасной слой: вычистить MedicalClinic / кабинет 2ГИС / SearchAction из HTML.
 *
 * @param string $html
 */
function impulse_seo_rewrite_schema_html($html)
{
    if (!is_string($html) || $html === '') {
        return $html;
    }

    $html = str_replace('"@type":"MedicalClinic"', '"@type":["NGO","LocalBusiness"]', $html);
    $html = str_replace('"@type": "MedicalClinic"', '"@type": ["NGO","LocalBusiness"]', $html);
    $html = str_replace('https://account.2gis.com/orgs/70000001033512038', IMPULSE_SEO_2GIS, $html);
    $html = str_replace('70000001033512038', '70000001033512039', $html);
    $html = str_replace('"latitude":"54.989347"', '"latitude":"54.9827326"', $html);
    $html = str_replace('"longitude":"73.368221"', '"longitude":"73.3928691"', $html);
    $html = str_replace('"postalCode":"644000"', '"postalCode":"644070"', $html);
    $html = str_replace('"postalCode": "644000"', '"postalCode": "644070"', $html);
    $html = str_replace('медикаментозное лечение', 'социальную реабилитацию', $html);
    $html = str_replace('медикаментозного лечения', 'социальной реабилитации', $html);

    $html = preg_replace(
        '/,"potentialAction":\[\{"@type":"SearchAction"[^]]*\]/',
        '',
        $html
    ) ?? $html;

    return $html;
}

add_action(
    'template_redirect',
    static function () {
        if (is_admin() || wp_doing_ajax() || wp_doing_cron() || is_feed()) {
            return;
        }
        ob_start('impulse_seo_rewrite_schema_html');
    },
    1
);
