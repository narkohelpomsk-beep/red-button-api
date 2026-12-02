<?php
/**
 * Данные об отзывах с 2ГИС: рейтинг и тексты.
 *
 * Без платного ключа API тексты подтягиваются с публичной страницы 2gis.ru (бесплатно).
 * С ключом dev.2gis.ru — через public-api.reviews.2gis.com (удобнее для больших объёмов).
 *
 * Настройка:
 * — Внешний вид → «Отзывы 2ГИС»: ID филиала, город (slug), опционально ключ API и URL карточки.
 * — Либо в wp-config.php: IMPULSE_2GIS_BRANCH_ID, IMPULSE_2GIS_API_KEY, IMPULSE_2GIS_CITY_SLUG, IMPULSE_2GIS_FIRM_URL.
 */

if (!defined('ABSPATH')) {
    exit;
}

/**
 * ID филиала в Каталоге (достаточно числового, например 70000001033512039).
 */
function impulse_2gis_config_branch_id(): string
{
    if (defined('IMPULSE_2GIS_BRANCH_ID') && (string) IMPULSE_2GIS_BRANCH_ID !== '') {
        return (string) IMPULSE_2GIS_BRANCH_ID;
    }

    return (string) get_theme_mod('impulse_2gis_branch_id', '');
}

function impulse_2gis_effective_branch_id(): string
{
    $branch_id = trim(impulse_2gis_config_branch_id());

    return $branch_id !== '' ? $branch_id : '70000001033512039';
}

function impulse_2gis_config_api_key(): string
{
    if (defined('IMPULSE_2GIS_API_KEY') && (string) IMPULSE_2GIS_API_KEY !== '') {
        return (string) IMPULSE_2GIS_API_KEY;
    }

    $k = (string) get_theme_mod('impulse_2gis_api_key', '');
    if ($k !== '') {
        return $k;
    }

    return 'demo';
}

/** Есть ли свой ключ API (не demo и не пусто). */
function impulse_2gis_has_api_key(): bool
{
    if (defined('IMPULSE_2GIS_API_KEY')) {
        $k = trim((string) IMPULSE_2GIS_API_KEY);

        return $k !== '' && $k !== 'demo';
    }

    $k = trim((string) get_theme_mod('impulse_2gis_api_key', ''));

    return $k !== '' && $k !== 'demo';
}

function impulse_2gis_reviews_cache_mode(): string
{
    $json_mtime = 0;
    $json_path = impulse_2gis_json_data_path();
    if (is_readable($json_path)) {
        $json_mtime = (int) filemtime($json_path);
    }

    $mode = impulse_2gis_has_api_key() ? 'api:' . impulse_2gis_config_api_key() : 'html-v5';
    if ($json_mtime > 0) {
        $mode .= ':json' . $json_mtime;
    }

    return $mode;
}

function impulse_2gis_json_data_path(): string
{
    return get_template_directory() . '/library/2gis-reviews-data.json';
}

/**
 * @return array<string, mixed>|null
 */
function impulse_2gis_load_json_data(): ?array
{
    static $cached = null;
    static $loaded = false;

    if ($loaded) {
        return is_array($cached) ? $cached : null;
    }

    $loaded = true;
    $path = impulse_2gis_json_data_path();
    if (!is_readable($path)) {
        $cached = null;

        return null;
    }

    $raw = file_get_contents($path);
    if ($raw === false || $raw === '') {
        $cached = null;

        return null;
    }

    $data = json_decode($raw, true);
    if (!is_array($data) || empty($data['reviews']) || !is_array($data['reviews'])) {
        $cached = null;

        return null;
    }

    $cached = $data;

    return $cached;
}

/**
 * @param array<string, mixed> $data
 * @return array<string, mixed>|null
 */
function impulse_2gis_meta_from_json_data(array $data): ?array
{
    $meta = isset($data['meta']) && is_array($data['meta']) ? $data['meta'] : [];
    $rating = isset($meta['rating']) ? (float) $meta['rating'] : null;
    if ($rating === null) {
        return null;
    }

    $count = isset($meta['review_count']) ? (int) $meta['review_count'] : 0;
    $count_stars = isset($meta['review_count_with_stars']) ? (int) $meta['review_count_with_stars'] : $count;

    return [
        'name' => '',
        'rating' => $rating,
        'review_count' => $count,
        'review_count_with_stars' => $count_stars,
        'org_rating' => $rating,
        'org_review_count' => $count,
    ];
}

/**
 * @param array<string, mixed> $data
 * @return array<int, array<string, mixed>>
 */
function impulse_2gis_review_items_from_json_data(array $data, string $branch_id, int $max_items = 100): array
{
    $items = [];
    foreach ($data['reviews'] as $review) {
        if (!is_array($review)) {
            continue;
        }

        $normalized = impulse_2gis_normalize_review_item(
            [
                'id' => (string) ($review['id'] ?? ''),
                'text' => (string) ($review['text'] ?? ''),
                'rating' => (int) ($review['rating'] ?? 5),
                'date_created' => (string) ($review['date_created'] ?? ''),
                'user' => ['name' => (string) ($review['user_name'] ?? 'Гость 2ГИС')],
            ],
            $branch_id
        );

        if ($normalized !== null) {
            $items[] = $normalized;
        }
    }

    usort(
        $items,
        static function (array $a, array $b): int {
            return ((int) ($b['timestamp'] ?? 0)) <=> ((int) ($a['timestamp'] ?? 0));
        }
    );

    if ($max_items > 0 && count($items) > $max_items) {
        $items = array_slice($items, 0, $max_items);
    }

    return $items;
}

function impulse_2gis_clear_review_caches(): void
{
    global $wpdb;

    $wpdb->query(
        "DELETE FROM {$wpdb->options}
        WHERE option_name LIKE '_transient_impulse_2gis_%'
           OR option_name LIKE '_transient_timeout_impulse_2gis_%'"
    );
}

add_action('init', 'impulse_2gis_maybe_flush_review_caches', 5);
function impulse_2gis_maybe_flush_review_caches(): void
{
    $version = '6';
    if (get_option('impulse_2gis_cache_ver') === $version) {
        return;
    }

    impulse_2gis_clear_review_caches();
    update_option('impulse_2gis_cache_ver', $version, false);
}

/**
 * @return string|null
 */
function impulse_2gis_http_get(string $url): ?string
{
    $res = wp_remote_get(
        $url,
        [
            'timeout' => 25,
            'redirection' => 5,
            'headers' => [
                'User-Agent' => 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/120.0.0.0 Safari/537.36',
                'Accept' => 'text/html,application/xhtml+xml;q=0.9,*/*;q=0.8',
                'Accept-Language' => 'ru-RU,ru;q=0.9',
                'Referer' => 'https://2gis.ru/',
            ],
        ]
    );

    if (is_wp_error($res)) {
        return null;
    }

    $code = (int) wp_remote_retrieve_response_code($res);
    $body = (string) wp_remote_retrieve_body($res);
    if ($code !== 200 || $body === '') {
        return null;
    }

    return $body;
}

function impulse_2gis_public_html_looks_valid(string $html, string $branch_id): bool
{
    return strlen($html) > 100000 && strpos($html, $branch_id) !== false;
}

/**
 * @return string|null
 */
function impulse_2gis_get_public_page_html(string $branch_id): ?string
{
    static $request_cache = [];

    if (isset($request_cache[$branch_id])) {
        return $request_cache[$branch_id];
    }

    $urls = [];
    $reviews_url = impulse_2gis_build_firm_reviews_url($branch_id);
    if ($reviews_url !== '') {
        $urls[] = $reviews_url;
    }

    $firm_url = impulse_2gis_build_firm_url($branch_id);
    if ($firm_url !== '' && !in_array($firm_url, $urls, true)) {
        $urls[] = $firm_url;
    }

    foreach ($urls as $url) {
        $html = impulse_2gis_http_get($url);
        if ($html !== null && impulse_2gis_public_html_looks_valid($html, $branch_id)) {
            $request_cache[$branch_id] = $html;

            return $html;
        }
    }

    $request_cache[$branch_id] = null;

    return null;
}

function impulse_2gis_build_firm_reviews_url(string $branch_id): string
{
    $firm_url = impulse_2gis_build_firm_url($branch_id);

    return $firm_url !== '' ? trailingslashit($firm_url) . 'tab/reviews' : '';
}

/**
 * @return string|null
 */
function impulse_2gis_fetch_public_reviews_html(string $branch_id): ?string
{
    return impulse_2gis_get_public_page_html($branch_id);
}

function impulse_2gis_decode_json_string_fragment(string $fragment): string
{
    $decoded = json_decode('"' . $fragment . '"');

    return is_string($decoded) ? $decoded : $fragment;
}

/**
 * Рейтинг и счётчик с публичной страницы 2ГИС (без API-ключа).
 *
 * @return array<string, mixed>|null
 */
function impulse_2gis_parse_public_html_meta(string $html): ?array
{
    if ($html === '') {
        return null;
    }

    $rating = null;
    if (preg_match('/"general_rating"\s*:\s*([0-9.]+)/', $html, $m)) {
        $rating = (float) $m[1];
    }

    $count = 0;
    if (preg_match('/"general_review_count"\s*:\s*(\d+)/', $html, $m)) {
        $count = (int) $m[1];
    }

    $count_stars = $count;
    if (preg_match('/"general_review_count_with_stars"\s*:\s*(\d+)/', $html, $m)) {
        $count_stars = (int) $m[1];
    }

    if ($rating === null) {
        return null;
    }

    return [
        'name' => '',
        'rating' => $rating,
        'review_count' => $count,
        'review_count_with_stars' => $count_stars,
        'org_rating' => $rating,
        'org_review_count' => $count,
    ];
}

/**
 * Тексты отзывов из HTML публичной вкладки «Отзывы» на 2gis.ru.
 *
 * @return array<int, array<string, mixed>>
 */
function impulse_2gis_parse_public_html_reviews(string $html, string $branch_id, int $max_items = 100): array
{
    $branch_id = trim($branch_id);
    if ($html === '' || $branch_id === '') {
        return [];
    }

    $object_needle = '"object":{"id":"' . $branch_id . '"';
    $items = [];
    $seen = [];
    $needle = '"date_created":"';
    $offset = 0;
    $html_len = strlen($html);

    while ($offset < $html_len) {
        $pos = strpos($html, $needle, $offset);
        if ($pos === false) {
            break;
        }

        $offset = $pos + strlen($needle);
        $start = max(0, $pos - 500);
        $window = substr($html, $start, 2200);

        if (strpos($window, $object_needle) === false) {
            continue;
        }
        if (strpos($window, '"is_hidden":false') === false) {
            continue;
        }

        $review_id = '';
        if (preg_match('/"id"\s*:\s*"(\d+)"/', $window, $id_m)) {
            $review_id = $id_m[1];
        }
        if ($review_id === '' || isset($seen[$review_id])) {
            continue;
        }

        $date_raw = '';
        if (preg_match('/"date_created"\s*:\s*"([^"]+)"/', $window, $date_m)) {
            $date_raw = $date_m[1];
        }

        $text = '';
        $rating = 5;
        if ($review_id !== '' && preg_match(
            '/"id"\s*:\s*"' . preg_quote($review_id, '/') . '".*?"rating"\s*:\s*(\d)\s*,.*?"text"\s*:\s*"((?:\\\\.|[^"\\\\])*)"/s',
            $window,
            $review_m
        )) {
            $rating = max(1, min(5, (int) $review_m[1]));
            $text = trim(impulse_2gis_decode_json_string_fragment($review_m[2]));
        } elseif (preg_match('/"rating"\s*:\s*(\d)\s*,.*?"text"\s*:\s*"((?:\\\\.|[^"\\\\])*)"/s', $window, $review_m)) {
            $rating = max(1, min(5, (int) $review_m[1]));
            $text = trim(impulse_2gis_decode_json_string_fragment($review_m[2]));
        }

        if ($text === '' || preg_match('/\[(?:video|embed)\b/iu', $text)) {
            continue;
        }

        $name = 'Гость 2ГИС';
        if (preg_match('/"first_name"\s*:\s*"((?:\\\\.|[^"\\\\])*)"/', $window, $fn_m)) {
            $parsed_name = trim(impulse_2gis_decode_json_string_fragment($fn_m[1]));
            if ($parsed_name !== '') {
                $name = $parsed_name;
            }
        } elseif (preg_match('/"user"\s*:\s*\{.*?"name"\s*:\s*"((?:\\\\.|[^"\\\\])*)"/s', $window, $name_m)) {
            $parsed_name = trim(impulse_2gis_decode_json_string_fragment($name_m[1]));
            if ($parsed_name !== '') {
                $name = $parsed_name;
            }
        }

        $seen[$review_id] = true;
        $normalized = impulse_2gis_normalize_review_item(
            [
                'id' => $review_id,
                'text' => $text,
                'rating' => $rating,
                'date_created' => $date_raw,
                'user' => ['name' => $name],
            ],
            $branch_id
        );

        if ($normalized !== null) {
            $items[] = $normalized;
        }
    }

    usort(
        $items,
        static function (array $a, array $b): int {
            return ((int) ($b['timestamp'] ?? 0)) <=> ((int) ($a['timestamp'] ?? 0));
        }
    );

    if ($max_items > 0 && count($items) > $max_items) {
        $items = array_slice($items, 0, $max_items);
    }

    return $items;
}

/**
 * @return array<int, array<string, mixed>>
 */
function impulse_2gis_fetch_review_items_from_public_page(string $branch_id, int $max_items = 100): array
{
    $html = impulse_2gis_get_public_page_html($branch_id);
    if ($html === null) {
        return [];
    }

    return impulse_2gis_parse_public_html_reviews($html, $branch_id, $max_items);
}

/** Slug города для ссылки 2gis.ru/{slug}/firm/{id} */
function impulse_2gis_config_city_slug(): string
{
    if (defined('IMPULSE_2GIS_CITY_SLUG') && (string) IMPULSE_2GIS_CITY_SLUG !== '') {
        return sanitize_title((string) IMPULSE_2GIS_CITY_SLUG);
    }

    $s = (string) get_theme_mod('impulse_2gis_city_slug', 'omsk');
    $s = $s !== '' ? sanitize_title($s) : 'omsk';

    return $s !== '' ? $s : 'omsk';
}

function impulse_2gis_config_firm_url_override(): string
{
    if (defined('IMPULSE_2GIS_FIRM_URL') && (string) IMPULSE_2GIS_FIRM_URL !== '') {
        return esc_url_raw((string) IMPULSE_2GIS_FIRM_URL);
    }

    return esc_url_raw((string) get_theme_mod('impulse_2gis_firm_url', ''));
}

/**
 * Числовой id организации/филиала для URL (первые цифры до «_» или вся строка, если только цифры).
 */
function impulse_2gis_numeric_firm_id(string $branch_id): string
{
    $branch_id = trim($branch_id);
    if ($branch_id === '') {
        return '';
    }
    if (preg_match('/^(\d+)/', $branch_id, $m)) {
        return $m[1];
    }

    return '';
}

function impulse_2gis_build_firm_url(string $branch_id): string
{
    $override = impulse_2gis_config_firm_url_override();
    if ($override !== '') {
        return $override;
    }

    $num = impulse_2gis_numeric_firm_id($branch_id);
    if ($num === '') {
        return '';
    }

    $city = impulse_2gis_config_city_slug();

    return sprintf('https://2gis.ru/%s/firm/%s', rawurlencode($city), rawurlencode($num));
}

/**
 * Запрос к Каталогу 2ГИС и разбор поля items.reviews.
 *
 * @return array<string, mixed>|null
 */
function impulse_2gis_fetch_branch_reviews_meta(string $branch_id, string $api_key): ?array
{
    $branch_id = trim($branch_id);
    if ($branch_id === '' || $api_key === '') {
        return null;
    }

    $url = add_query_arg(
        [
            'id' => $branch_id,
            'key' => $api_key,
            'fields' => 'items.reviews,items.name',
        ],
        'https://catalog.api.2gis.ru/3.0/items/byid'
    );

    $res = wp_remote_get(
        $url,
        [
            'timeout' => 12,
            'headers' => [
                'Accept' => 'application/json',
            ],
        ]
    );

    if (is_wp_error($res)) {
        return null;
    }

    $code = (int) wp_remote_retrieve_response_code($res);
    $body = (string) wp_remote_retrieve_body($res);
    if ($code !== 200 || $body === '') {
        return null;
    }

    $json = json_decode($body, true);
    if (!is_array($json) || empty($json['result']['items'][0]) || !is_array($json['result']['items'][0])) {
        return null;
    }

    $item = $json['result']['items'][0];
    $reviews = isset($item['reviews']) && is_array($item['reviews']) ? $item['reviews'] : [];

    $rating = isset($reviews['general_rating']) ? (float) $reviews['general_rating'] : null;
    if ($rating === null && isset($reviews['org_rating'])) {
        $rating = (float) $reviews['org_rating'];
    }

    $count_text = isset($reviews['general_review_count']) ? (int) $reviews['general_review_count'] : 0;
    $count_stars = isset($reviews['general_review_count_with_stars']) ? (int) $reviews['general_review_count_with_stars'] : 0;

    return [
        'name' => isset($item['name']) ? (string) $item['name'] : '',
        'rating' => $rating,
        'review_count' => $count_text,
        'review_count_with_stars' => $count_stars,
        'org_rating' => isset($reviews['org_rating']) ? (float) $reviews['org_rating'] : null,
        'org_review_count' => isset($reviews['org_review_count']) ? (int) $reviews['org_review_count'] : 0,
    ];
}

/**
 * Кэшированные данные для блока отзывов на главной.
 *
 * @return array<string, mixed>|null
 */
function impulse_get_2gis_reviews_block(): ?array
{
    $branch_id = impulse_2gis_effective_branch_id();
    if ($branch_id === '') {
        return null;
    }

    $cache_key = 'impulse_2gis_rev_' . md5($branch_id . '|' . impulse_2gis_reviews_cache_mode());
    $cached = get_transient($cache_key);
    if (is_array($cached) && isset($cached['_empty'])) {
        return null;
    }
    if (is_array($cached)) {
        return $cached;
    }

    $meta = null;
    $json_data = impulse_2gis_load_json_data();

    // Сначала живая карточка 2ГИС (рейтинг/счётчик), JSON — только запас, если запрос не удался.
    if (impulse_2gis_has_api_key()) {
        $meta = impulse_2gis_fetch_branch_reviews_meta($branch_id, impulse_2gis_config_api_key());
    }

    if ($meta === null || $meta['rating'] === null) {
        $html = impulse_2gis_get_public_page_html($branch_id);
        if ($html !== null) {
            $meta = impulse_2gis_parse_public_html_meta($html);
        }
    }

    if (($meta === null || $meta['rating'] === null) && $json_data !== null) {
        $meta = impulse_2gis_meta_from_json_data($json_data);
    }

    $firm_url = impulse_2gis_build_firm_url($branch_id);
    if ($firm_url === '' && is_array($json_data) && !empty($json_data['firm_url'])) {
        $firm_url = esc_url_raw((string) $json_data['firm_url']);
    }

    if ($meta === null || $meta['rating'] === null) {
        if ($firm_url === '') {
            set_transient($cache_key, ['_empty' => true], 15 * MINUTE_IN_SECONDS);

            return null;
        }

        $out = [
            'rating' => 5.0,
            'rating_label' => '5.0',
            'subtitle' => 'Отзывы и рейтинг на 2ГИС',
            'firm_url' => $firm_url,
            'branch_name' => '',
        ];
        set_transient($cache_key, $out, 6 * HOUR_IN_SECONDS);

        return $out;
    }

    $rating = (float) $meta['rating'];
    $label = number_format($rating, 1, '.', '');
    $n = (int) $meta['review_count'];
    $ns = (int) $meta['review_count_with_stars'];
    // На карточке 2ГИС у рейтинга стоит general_review_count_with_stars («N оценок»).
    $shown = $ns > 0 ? $ns : $n;
    $subtitle = $shown > 0
        ? sprintf('Средняя оценка на 2ГИС по %d отзывам', $shown)
        : 'Данные об оценках с 2ГИС';

    $out = [
        'rating' => $rating,
        'rating_label' => $label,
        'subtitle' => $subtitle,
        'firm_url' => impulse_2gis_build_firm_url($branch_id),
        'branch_name' => (string) ($meta['name'] ?? ''),
    ];

    set_transient($cache_key, $out, 6 * HOUR_IN_SECONDS);

    return $out;
}

/**
 * @return array<string, mixed>|null
 */
function impulse_2gis_fetch_reviews_page(string $branch_id, string $api_key, int $offset = 0, int $limit = 50): ?array
{
    $branch_id = trim($branch_id);
    $api_key = trim($api_key);
    if ($branch_id === '' || $api_key === '' || $api_key === 'demo') {
        return null;
    }

    $url = add_query_arg(
        [
            'limit' => max(1, min(50, $limit)),
            'offset' => max(0, $offset),
            'is_advertiser' => 'false',
            'fields' => 'meta.providers,meta.branch_rating,meta.branch_reviews_count,meta.total_count,reviews.hiding_reason,reviews.emojis,reviews.trust_factors',
            'without_my_first_review' => 'false',
            'rated' => 'true',
            'sort_by' => 'friends',
            'key' => $api_key,
            'locale' => 'ru_RU',
        ],
        'https://public-api.reviews.2gis.com/3.0/branches/' . rawurlencode($branch_id) . '/reviews'
    );

    $res = wp_remote_get(
        $url,
        [
            'timeout' => 15,
            'headers' => [
                'Accept' => 'application/json, text/plain, */*',
                'Origin' => 'https://2gis.ru',
                'Referer' => 'https://2gis.ru/',
            ],
        ]
    );

    if (is_wp_error($res)) {
        return null;
    }

    $code = (int) wp_remote_retrieve_response_code($res);
    $body = (string) wp_remote_retrieve_body($res);
    if ($code !== 200 || $body === '') {
        return null;
    }

    $json = json_decode($body, true);

    return is_array($json) ? $json : null;
}

/**
 * @param array<string, mixed> $review
 * @return array<string, mixed>|null
 */
function impulse_2gis_normalize_review_item(array $review, string $branch_id): ?array
{
    $text = trim((string) ($review['text'] ?? ''));
    if ($text === '') {
        return null;
    }

    $user = is_array($review['user'] ?? null) ? $review['user'] : [];
    $name = trim((string) ($user['name'] ?? ''));
    if ($name === '') {
        $first = trim((string) ($user['first_name'] ?? ''));
        $last = trim((string) ($user['last_name'] ?? ''));
        $name = trim($first . ' ' . $last);
    }
    if ($name === '') {
        $name = 'Гость 2ГИС';
    }

    $date_raw = (string) ($review['date_created'] ?? '');
    $timestamp = $date_raw !== '' ? (int) strtotime($date_raw) : 0;
    $review_id = isset($review['id']) ? (string) $review['id'] : md5($text . $date_raw);
    $firm_url = impulse_2gis_build_firm_url($branch_id);
    $source_url = $firm_url;
    if ($firm_url !== '' && $review_id !== '') {
        $source_url = trailingslashit($firm_url) . 'tab/reviews/review/' . rawurlencode($review_id);
    }

    return [
        'id' => '2gis-' . $review_id,
        'title' => $name,
        'timestamp' => $timestamp,
        'date_label' => $timestamp > 0 ? wp_date('d.m.Y', $timestamp) : '',
        'content' => wpautop(esc_html($text)),
        'content_plain' => $text,
        'excerpt' => wp_trim_words(wp_strip_all_tags($text), 28, '…'),
        'rating' => max(1, min(5, (int) round((float) ($review['rating'] ?? 5)))),
        'source' => '2gis',
        'source_label' => '2ГИС',
        'source_url' => $source_url,
        'post' => null,
    ];
}

/**
 * @return array<int, array<string, mixed>>
 */
function impulse_2gis_fetch_review_items(string $branch_id, string $api_key, int $max_items = 50): array
{
    $items = [];
    $offset = 0;
    $page_size = 50;
    $total_count = null;

    while (count($items) < $max_items) {
        $page = impulse_2gis_fetch_reviews_page($branch_id, $api_key, $offset, $page_size);
        if ($page === null) {
            break;
        }

        if ($total_count === null) {
            $total_count = (int) ($page['meta']['total_count'] ?? 0);
        }

        $chunk = [];
        if (!empty($page['reviews']) && is_array($page['reviews'])) {
            foreach ($page['reviews'] as $review) {
                if (!is_array($review)) {
                    continue;
                }
                $normalized = impulse_2gis_normalize_review_item($review, $branch_id);
                if ($normalized !== null) {
                    $chunk[] = $normalized;
                }
            }
        }

        if ($chunk === []) {
            break;
        }

        $items = array_merge($items, $chunk);
        $offset += count($chunk);

        if ($total_count > 0 && $offset >= $total_count) {
            break;
        }
        if (count($chunk) < $page_size) {
            break;
        }
    }

    usort(
        $items,
        static function (array $a, array $b): int {
            return ((int) ($b['timestamp'] ?? 0)) <=> ((int) ($a['timestamp'] ?? 0));
        }
    );

    if ($max_items > 0 && count($items) > $max_items) {
        $items = array_slice($items, 0, $max_items);
    }

    return $items;
}

/**
 * Кэшированные отзывы 2ГИС для вывода на сайте.
 *
 * @return array<int, array<string, mixed>>
 */
function impulse_get_2gis_review_items(int $max_items = 100): array
{
    $branch_id = impulse_2gis_effective_branch_id();
    if ($branch_id === '') {
        return [];
    }

    $cache_key = 'impulse_2gis_items_' . md5($branch_id . '|' . impulse_2gis_reviews_cache_mode() . '|' . $max_items);
    $cached = get_transient($cache_key);
    if (is_array($cached)) {
        if (isset($cached['_empty'])) {
            return [];
        }

        return $cached;
    }

    $items = [];
    $json_data = impulse_2gis_load_json_data();
    if ($json_data !== null) {
        $items = impulse_2gis_review_items_from_json_data($json_data, $branch_id, $max_items);
    }

    if ($items === [] && impulse_2gis_has_api_key()) {
        $items = impulse_2gis_fetch_review_items($branch_id, impulse_2gis_config_api_key(), $max_items);
    }

    if ($items === []) {
        $html = impulse_2gis_get_public_page_html($branch_id);
        if ($html !== null) {
            $items = impulse_2gis_parse_public_html_reviews($html, $branch_id, $max_items);
        }
    }

    set_transient(
        $cache_key,
        $items !== [] ? $items : ['_empty' => true],
        $items !== [] ? 6 * HOUR_IN_SECONDS : 5 * MINUTE_IN_SECONDS
    );

    return $items;
}

add_action('customize_register', 'impulse_2gis_customize_register');
function impulse_2gis_customize_register($wp_customize)
{
    $wp_customize->add_section(
        'impulse_2gis_reviews',
        [
            'title' => 'Главная: отзывы (2ГИС)',
            'description' => 'Рейтинг, тексты отзывов и ссылка на карточку в 2ГИС. ID филиала — число из URL карточки (…/firm/7000…). Ключ API не обязателен: без него отзывы подтягиваются с публичной страницы 2gis.ru бесплатно. С ключом dev.2gis.ru — через официальный API.',
            'priority' => 37,
        ]
    );

    $wp_customize->add_setting(
        'impulse_2gis_branch_id',
        [
            'default' => '70000001033512039',
            'sanitize_callback' => 'sanitize_text_field',
        ]
    );
    $wp_customize->add_control(
        'impulse_2gis_branch_id',
        [
            'label' => 'ID филиала в 2ГИС',
            'section' => 'impulse_2gis_reviews',
            'type' => 'text',
        ]
    );

    $wp_customize->add_setting(
        'impulse_2gis_api_key',
        [
            'default' => '',
            'sanitize_callback' => 'sanitize_text_field',
        ]
    );
    $wp_customize->add_control(
        'impulse_2gis_api_key',
        [
            'label' => 'Ключ API 2ГИС (необязательно; без ключа работает бесплатная синхронизация с 2gis.ru)',
            'section' => 'impulse_2gis_reviews',
            'type' => 'text',
        ]
    );

    $wp_customize->add_setting(
        'impulse_2gis_city_slug',
        [
            'default' => 'omsk',
            'sanitize_callback' => 'sanitize_title',
        ]
    );
    $wp_customize->add_control(
        'impulse_2gis_city_slug',
        [
            'label' => 'Город (slug для ссылки), например omsk',
            'section' => 'impulse_2gis_reviews',
            'type' => 'text',
        ]
    );

    $wp_customize->add_setting(
        'impulse_2gis_firm_url',
        [
            'default' => '',
            'sanitize_callback' => 'esc_url_raw',
        ]
    );
    $wp_customize->add_control(
        'impulse_2gis_firm_url',
        [
            'label' => 'Прямая ссылка на карточку в 2ГИС (необязательно)',
            'section' => 'impulse_2gis_reviews',
            'type' => 'url',
        ]
    );
}
