<?php
/**
 * Канонические URL вместо дублей в меню и ссылках страниц.
 */
function impulse_seo_cannibal_prices_hidden(): bool
{
    return function_exists('impulse_prices_are_hidden') && impulse_prices_are_hidden();
}

function impulse_seo_cannibal_slug_map(): array
{
    $map = [
        'home' => '/',
        'detoksikatsiya' => '/detoksikaciya-posle-upotrebleniya-narkotikov/',
        'programmy-narko' => '/reabilitaciya-narkozavisimyh/',
        'programmy-alkogol' => '/reabilitaciya-alkozavisimyh/',
        'lechenie-zavisimosti-ot-azartnyh-igr' => '/lechenie-igromanii/',
        'socialnaya-adaptaciya' => '/informaciya-dlya-rodstvennikov/socialnaya-adaptaciya/',
        'prise' => '/czeny-na-reabilitacziyu-alko-i-narkozavisimyh/',
    ];

    return $map;
}

function impulse_seo_cannibal_rewrite_href(string $url): string
{
    $url = preg_replace('#/home(?=/|$|\?|#)#', '/', $url) ?? $url;
    $url = str_replace('/detoksikatsiya/', '/detoksikaciya-posle-upotrebleniya-narkotikov/', $url);
    if (strpos($url, '/informaciya-dlya-rodstvennikov/socialnaya-adaptaciya') === false) {
        $url = str_replace('/socialnaya-adaptaciya/', '/informaciya-dlya-rodstvennikov/socialnaya-adaptaciya/', $url);
    }
    $replacements = [
        '/programmy-narko/' => '/reabilitaciya-narkozavisimyh/',
        '/programmy-alkogol/' => '/reabilitaciya-alkozavisimyh/',
        '/lechenie-zavisimosti-ot-azartnyh-igr/' => '/lechenie-igromanii/',
        '/prise/' => '/czeny-na-reabilitacziyu-alko-i-narkozavisimyh/',
    ];
    foreach ($replacements as $from => $to) {
        if (strpos($url, $from) !== false) {
            $url = str_replace($from, $to, $url);
            break;
        }
    }

    return $url;
}

add_filter(
    'page_link',
    static function ($link, $post_id) {
        $front = (int) get_option('page_on_front');
        if ($front > 0 && (int) $post_id === $front) {
            return home_url('/');
        }
        $slug = (string) get_post_field('post_name', $post_id);
        $map = impulse_seo_cannibal_slug_map();
        if (isset($map[$slug])) {
            return home_url($map[$slug]);
        }

        return $link;
    },
    20,
    2
);

add_filter(
    'nav_menu_link_attributes',
    static function ($atts) {
        if (isset($atts['href']) && is_string($atts['href'])) {
            $atts['href'] = impulse_seo_cannibal_rewrite_href($atts['href']);
        }

        return $atts;
    },
    20
);

/**
 * Шапка, крошки и старые URL — правим в HTML.
 *
 * @param string $html
 */
function impulse_seo_cannibal_rewrite_html($html)
{
    if (!is_string($html) || $html === '') {
        return $html;
    }

    $html = preg_replace('#https://www\.narkohelpomsk\.ru/home(?=/|"|\'|\?|#|<|\s|$)#', 'https://www.narkohelpomsk.ru/', $html) ?? $html;
    $html = preg_replace('#href="/home/"#', 'href="/"', $html) ?? $html;
    $html = preg_replace('#href="/home"#', 'href="/"', $html) ?? $html;

    $pairs = [
        'https://www.narkohelpomsk.ru/detoksikatsiya/' => 'https://www.narkohelpomsk.ru/detoksikaciya-posle-upotrebleniya-narkotikov/',
        'https://www.narkohelpomsk.ru/programmy-narko/' => 'https://www.narkohelpomsk.ru/reabilitaciya-narkozavisimyh/',
        'https://www.narkohelpomsk.ru/programmy-alkogol/' => 'https://www.narkohelpomsk.ru/reabilitaciya-alkozavisimyh/',
        'https://www.narkohelpomsk.ru/lechenie-zavisimosti-ot-azartnyh-igr/' => 'https://www.narkohelpomsk.ru/lechenie-igromanii/',
        '/detoksikatsiya/' => '/detoksikaciya-posle-upotrebleniya-narkotikov/',
        '/programmy-narko/' => '/reabilitaciya-narkozavisimyh/',
        '/programmy-alkogol/' => '/reabilitaciya-alkozavisimyh/',
        '/lechenie-zavisimosti-ot-azartnyh-igr/' => '/lechenie-igromanii/',
        'https://www.narkohelpomsk.ru/prise/' => 'https://www.narkohelpomsk.ru/czeny-na-reabilitacziyu-alko-i-narkozavisimyh/',
        'href="https://www.narkohelpomsk.ru/prise"' => 'href="https://www.narkohelpomsk.ru/czeny-na-reabilitacziyu-alko-i-narkozavisimyh/"',
        '/prise/' => '/czeny-na-reabilitacziyu-alko-i-narkozavisimyh/',
    ];
    $html = strtr($html, $pairs);

    $html = preg_replace(
        '#https://www\.narkohelpomsk\.ru/socialnaya-adaptaciya/#',
        'https://www.narkohelpomsk.ru/informaciya-dlya-rodstvennikov/socialnaya-adaptaciya/',
        $html
    ) ?? $html;
    $html = preg_replace(
        '#href="/socialnaya-adaptaciya/"#',
        'href="/informaciya-dlya-rodstvennikov/socialnaya-adaptaciya/"',
        $html
    ) ?? $html;

    return $html;
}

/**
 * HTTP 301 на канон (ссылки в меню уже переписываются выше).
 */
function impulse_seo_cannibal_http_redirects(): void
{
    if (is_admin() || wp_doing_ajax() || wp_doing_cron() || is_feed()) {
        return;
    }
    $path = (string) parse_url((string) ($_SERVER['REQUEST_URI'] ?? ''), PHP_URL_PATH);
    $path = untrailingslashit($path);
    $map = [
        '/programmy-narko' => '/reabilitaciya-narkozavisimyh/',
        '/programmy-alkogol' => '/reabilitaciya-alkozavisimyh/',
        '/prise' => '/czeny-na-reabilitacziyu-alko-i-narkozavisimyh/',
        '/lechenie-zavisimosti-ot-azartnyh-igr' => '/lechenie-igromanii/',
    ];
    if (!isset($map[$path])) {
        return;
    }
    wp_safe_redirect(home_url($map[$path]), 301);
    exit;
}

add_action(
    'template_redirect',
    static function () {
        if (is_admin() || wp_doing_ajax() || wp_doing_cron() || is_feed()) {
            return;
        }
        impulse_seo_cannibal_http_redirects();
        ob_start('impulse_seo_cannibal_rewrite_html');
    },
    0
);
