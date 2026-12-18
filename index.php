<?php

/**
 * Stérimar Theme - Main Template
 *
 * Automatically handles static HTML templates and resolves assets within WordPress.
 *
 * @package Sterimar
 */

// 0.001 Instant LiteSpeed Cache Purge via Secret Key (Automated Git Deploy Hook)
if (isset($_GET['sterimar_purge_cache']) && $_GET['sterimar_purge_cache'] === 'sterimar2026_purge_secret') {
    status_header(200);
    header('Content-Type: text/plain; charset=UTF-8');
    header('X-LiteSpeed-Cache-Control: no-cache');
    if (function_exists('sterimar_sync_agent_htaccess_rules')) {
        update_option('sterimar_agent_htaccess_ver', '0', true);
        sterimar_sync_agent_htaccess_rules();
    }
    if (function_exists('do_action')) {
        do_action('litespeed_purge_all');
    }
    if (class_exists('\LiteSpeed\Purge') && method_exists('\LiteSpeed\Purge', 'purge_all')) {
        \LiteSpeed\Purge::purge_all();
    }
    echo 'PURGED_OK';
    exit;
}

// 0. Handle Contact Form Submission (Server-side sending to commercial@sterimar.shop)
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['sterimar_contact'])) {
    status_header(200);
    header('Content-Type: application/json; charset=UTF-8');

    $name    = isset($_POST['name']) ? sanitize_text_field(wp_unslash($_POST['name'])) : '';
    $email   = isset($_POST['email']) ? sanitize_email(wp_unslash($_POST['email'])) : '';
    $phone   = isset($_POST['phone']) ? sanitize_text_field(wp_unslash($_POST['phone'])) : '';
    $subject = isset($_POST['subject']) ? sanitize_text_field(wp_unslash($_POST['subject'])) : 'Contact Stérimar';
    $message = isset($_POST['message']) ? sanitize_textarea_field(wp_unslash($_POST['message'])) : '';

    $to = 'commercial@sterimar.shop';
    $email_subject = '[Contact Stérimar] ' . $subject . ' - ' . $name;
    $email_body = "Nouveau message de contact reçu depuis le site Stérimar™ :\n\n";
    $email_body .= "Nom & Prénom : " . $name . "\n";
    $email_body .= "Adresse E-mail : " . $email . "\n";
    $email_body .= "Téléphone : " . ($phone ? $phone : 'Non renseigné') . "\n";
    $email_body .= "Objet : " . $subject . "\n\n";
    $email_body .= "Message :\n" . $message . "\n";

    $headers = array(
        'Content-Type: text/plain; charset=UTF-8',
        'From: Stérimar Contact <commercial@sterimar.shop>',
    );
    if (! empty($email)) {
        $headers[] = 'Reply-To: ' . $name . ' <' . $email . '>';
    }

    $sent = false;
    if (function_exists('wp_mail')) {
        $sent = wp_mail($to, $email_subject, $email_body, $headers);
    } else {
        $sent = @mail($to, $email_subject, $email_body, implode("\r\n", $headers));
    }

    echo json_encode(array('success' => (bool) $sent));
    exit;
}

// 0.05 Handle Express One-Page Order Submission (Landing Page COD)
if (($_SERVER['REQUEST_METHOD'] === 'POST' || $_SERVER['REQUEST_METHOD'] === 'OPTIONS') && isset($_REQUEST['sterimar_express_order'])) {
    if (function_exists('sterimar_handle_express_order')) {
        sterimar_handle_express_order();
    }
}

// 0.1 Handle WooCommerce Cart Sync & Checkout Redirect
if (isset($_POST['sterimar_wc_checkout']) || isset($_GET['sterimar_wc_checkout'])) {
    status_header(200);
    header('Content-Type: application/json; charset=UTF-8');

    $cart_json = isset($_POST['cart']) ? wp_unslash($_POST['cart']) : (isset($_GET['cart']) ? wp_unslash($_GET['cart']) : '');
    $cart_data = json_decode($cart_json, true);

    if (function_exists('WC') && ! empty($cart_data) && is_array($cart_data)) {
        // Initialize WooCommerce Session handler if needed
        if (is_null(WC()->session)) {
            $session_class = apply_filters('woocommerce_session_handler', 'WC_Session_Handler');
            WC()->session = new $session_class();
            WC()->session->init();
        }

        // Set customer session cookie
        if (! WC()->session->has_session()) {
            WC()->session->set_customer_session_cookie(true);
        }

        // Initialize Customer and Cart
        if (is_null(WC()->customer)) {
            WC()->customer = new WC_Customer(get_current_user_id(), true);
        }

        if (is_null(WC()->cart)) {
            wc_load_cart();
        }

        WC()->cart->empty_cart();

        // Exact WooCommerce Product IDs provided by Store Admin
        $wc_id_map = array(
            'Hygiène du Nez'        => 18,
            'Nez sujet aux Rhumes'  => 25,
            'Hygiène du Nez Bébé'   => 32,
            'Nez Bouché Bébé'       => 34,
            'Nez Allergique'        => 35,
            'Nez Bouché'            => 36,
            'Stop & Protect Rhume'  => 25,
            0                       => 18,
            1                       => 25,
            2                       => 36,
            3                       => 35,
            4                       => 32,
            5                       => 34,
            6                       => 25,
        );

        $pack_definitions = array(
            7 => array(
                'name'     => 'Pack Famille',
                'discount' => 0.33,
                'items'    => array(
                    array('id' => 18, 'name' => 'Hygiène du Nez', 'qty' => 1),
                    array('id' => 32, 'name' => 'Hygiène du Nez Bébé', 'qty' => 1),
                ),
            ),
            8 => array(
                'name'     => 'Pack Hiver Serein',
                'discount' => 0.33,
                'items'    => array(
                    array('id' => 18, 'name' => 'Hygiène du Nez', 'qty' => 1),
                    array('id' => 25, 'name' => 'Nez sujet aux Rhumes', 'qty' => 1),
                    array('id' => 34, 'name' => 'Nez Bouché Bébé', 'qty' => 1),
                ),
            ),
            9 => array(
                'name'     => 'Pack Ultime 7 Sprays',
                'discount' => 0.34,
                'items'    => array(
                    array('id' => 18, 'name' => 'Hygiène du Nez', 'qty' => 2),
                    array('id' => 25, 'name' => 'Nez sujet aux Rhumes', 'qty' => 1),
                    array('id' => 36, 'name' => 'Nez Bouché', 'qty' => 1),
                    array('id' => 35, 'name' => 'Nez Allergique', 'qty' => 1),
                    array('id' => 32, 'name' => 'Hygiène du Nez Bébé', 'qty' => 1),
                    array('id' => 34, 'name' => 'Nez Bouché Bébé', 'qty' => 1),
                ),
            ),
        );

        $added_count = 0;
        foreach ($cart_data as $item) {
            $item_id = isset($item['id']) ? $item['id'] : null;
            $item_name = ! empty($item['name']) ? $item['name'] : '';
            $qty = isset($item['quantity']) ? max(1, intval($item['quantity'])) : 1;

            // Check if this item is a recognized Pack
            $matched_pack = null;
            if (isset($pack_definitions[$item_id])) {
                $matched_pack = $pack_definitions[$item_id];
            } elseif (stripos($item_name, 'Pack Famille') !== false) {
                $matched_pack = $pack_definitions[7];
            } elseif (stripos($item_name, 'Hiver Serein') !== false) {
                $matched_pack = $pack_definitions[8];
            } elseif (stripos($item_name, 'Ultime') !== false || stripos($item_name, '7 Sprays') !== false) {
                $matched_pack = $pack_definitions[9];
            }

            if ($matched_pack) {
                $pack_total_price = isset($item['price']) && floatval($item['price']) > 0
                    ? floatval($item['price'])
                    : ($item_id == 7 ? 28.80 : ($item_id == 9 ? 99.00 : 43.20));

                $total_pack_sprays = 0;
                foreach ($matched_pack['items'] as $b_it) {
                    $total_pack_sprays += $b_it['qty'];
                }
                if ($total_pack_sprays <= 0) {
                    $total_pack_sprays = 1;
                }

                $per_spray_price = round($pack_total_price / $total_pack_sprays, 2);

                foreach ($matched_pack['items'] as $bundle_item) {
                    $sub_wc_id   = $bundle_item['id'];
                    $sub_qty     = $bundle_item['qty'] * $qty;
                    $custom_data = array(
                        'exact_price' => $per_spray_price,
                        'pack_name'   => $matched_pack['name'],
                    );
                    $cart_item_key = WC()->cart->add_to_cart($sub_wc_id, $sub_qty, 0, array(), $custom_data);
                    if ($cart_item_key) {
                        $added_count++;
                    }
                }
                continue;
            }

            $wc_product_id = 0;

            // 1. Direct wcId if passed from frontend
            if (! empty($item['wcId']) && intval($item['wcId']) > 0) {
                $wc_product_id = intval($item['wcId']);
            }

            // 2. Map by product numerical index
            if (! $wc_product_id && isset($item['id']) && isset($wc_id_map[$item['id']])) {
                $wc_product_id = $wc_id_map[$item['id']];
            }

            // 3. Map by exact product name
            if (! $wc_product_id && ! empty($item['name']) && isset($wc_id_map[$item['name']])) {
                $wc_product_id = $wc_id_map[$item['name']];
            }

            // 4. Fallback search by title
            if (! $wc_product_id && ! empty($item['name'])) {
                $product_name = sanitize_text_field($item['name']);
                $found_product = get_page_by_title($product_name, OBJECT, 'product');
                if ($found_product) {
                    $wc_product_id = $found_product->ID;
                } else {
                    $args = array(
                        'post_type'      => 'product',
                        'posts_per_page' => 1,
                        's'              => $product_name,
                        'post_status'    => 'publish',
                    );
                    $query = new WP_Query($args);
                    if ($query->have_posts()) {
                        $wc_product_id = $query->posts[0]->ID;
                    }
                }
            }

            $qty = isset($item['quantity']) ? max(1, intval($item['quantity'])) : 1;
            $unit_price = isset($item['price']) && floatval($item['price']) > 0
                ? floatval($item['price'])
                : 16.00;
            $custom_data = array(
                'exact_price' => $unit_price,
            );

            if ($wc_product_id > 0) {
                $cart_item_key = WC()->cart->add_to_cart($wc_product_id, $qty, 0, array(), $custom_data);
                if ($cart_item_key) {
                    $added_count++;
                }
            }
        }

        // Recalculate totals and persist to WooCommerce session & database
        WC()->cart->calculate_totals();
        WC()->cart->set_session();
        WC()->cart->maybe_set_cart_cookies();

        if (is_object(WC()->session) && method_exists(WC()->session, 'save_data')) {
            WC()->session->save_data();
        }

        $checkout_url = wc_get_checkout_url();
        echo json_encode(array(
            'success'      => true,
            'woocommerce'  => true,
            'added_count'  => $added_count,
            'cart_count'   => WC()->cart->get_cart_contents_count(),
            'checkout_url' => $checkout_url,
        ));
        exit;
    }

    echo json_encode(array(
        'success'     => true,
        'woocommerce' => false,
        'message'     => 'WooCommerce standalone mode',
    ));
    exit;
}

$theme_uri = untrailingslashit(get_template_directory_uri());
$theme_uri = str_replace('://sterimar.shop/', '://www.sterimar.shop/', $theme_uri);
$theme_dir = get_template_directory();

// Enable output compression (GZIP) if supported by client and not already started
if (! ini_get('zlib.output_compression') && ! ob_get_level()) {
    @ob_start('ob_gzhandler');
}

// 301 Permanent Redirect for any old URLs with ?page_file=*.html
if (isset($_GET['page_file'])) {
    $clean_page = basename(sanitize_file_name($_GET['page_file']));
    $clean_slug = preg_replace('/\.html$/i', '', $clean_page);
    if ($clean_slug === 'index' || empty($clean_slug)) {
        wp_safe_redirect(home_url('/'), 301);
        exit;
    }
    wp_safe_redirect(trailingslashit(home_url()) . $clean_slug . '/', 301);
    exit;
}

// 301 Permanent Redirect for any direct URLs containing .html (e.g. /boutique.html or /boutique.html/)
$raw_req_path = isset($_SERVER['REQUEST_URI']) ? (string) parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH) : '';
if (preg_match('/\.html(\/.*)?$/i', $raw_req_path)) {
    $clean_path = preg_replace('/\.html(\/.*)?$/i', '', $raw_req_path);
    $clean_path = trim($clean_path, '/');
    if ($clean_path === 'index' || empty($clean_path)) {
        $target = home_url('/');
    } else {
        $target = trailingslashit(home_url()) . $clean_path . '/';
    }
    if (! empty($_SERVER['QUERY_STRING'])) {
        $target .= '?' . $_SERVER['QUERY_STRING'];
    }
    wp_safe_redirect($target, 301);
    exit;
}

// 1. Determine which page to display (Static HTML Template vs Native WooCommerce / WordPress Page)
$is_native_wp = false;
$page_file = 'index.html';

// Extract requested path from URL
$request_uri = isset($_SERVER['REQUEST_URI']) ? trim((string) parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH), '/') : '';
$resolved_static = function_exists('sterimar_resolve_static_template') ? sterimar_resolve_static_template($request_uri) : '';

// Check for static template or alias (/boutique/, /pricing/, /about/, /legal/, /privacy/, /terms/, etc.)
if ((function_exists('is_checkout') && is_checkout()) ||
    (function_exists('is_cart') && is_cart() && $resolved_static === '') ||
    (function_exists('is_account_page') && is_account_page())
) {
    $is_native_wp = true;
} elseif ($resolved_static !== '') {
    $page_file = $resolved_static;
    $is_native_wp = false;
    status_header(200);
    global $wp_query;
    if (isset($wp_query)) {
        $wp_query->is_404 = false;
    }
} elseif (function_exists('is_shop') && is_shop()) {
    $page_file = 'boutique.html';
    $is_native_wp = false;
    status_header(200);
    global $wp_query;
    if (isset($wp_query)) {
        $wp_query->is_404 = false;
    }
} else {
    // Check if this is a known WordPress/WooCommerce native route that matched a real query
    $native_slugs = array('panier', 'commander', 'mon-compte', 'wp-admin', 'wp-login.php', 'wp-json', 'wc-api');
    $is_native_route = false;
    foreach ($native_slugs as $ns) {
        if (strpos($request_uri, $ns) === 0) {
            $is_native_route = true;
            break;
        }
    }
    if (defined('REST_REQUEST') || defined('DOING_AJAX') || is_admin()) {
        $is_native_route = true;
    }

    if ($is_native_route && ! is_404()) {
        $is_native_wp = true;
    } else {
        // Genuine HTTP 404 Not Found for missing pages (AI Agent & SEO compliant)
        require $theme_dir . '/404.php';
        exit;
    }
}

// If it's a native WooCommerce or WordPress page, render the branded WordPress template
if ($is_native_wp) {
    $home_url = home_url();
?>
    <!DOCTYPE html>
    <html <?php language_attributes(); ?>>

    <head>
        <meta charset="<?php bloginfo('charset'); ?>">
        <meta name="viewport" content="width=device-width, initial-scale=1.0">
        <link rel="preconnect" href="https://fonts.googleapis.com">
        <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
        <link href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700;800;900&family=Outfit:wght@300;400;500;600;700;800&display=swap" rel="stylesheet">
        <link rel="stylesheet" href="<?php echo esc_url($theme_uri . '/style.min.css?v=38'); ?>">
        <link rel="icon" href="<?php echo esc_url($theme_uri . '/favicon-32x32.png'); ?>" sizes="32x32">
        <?php wp_head(); ?>
    </head>

    <body <?php body_class('sterimar-wc-page'); ?>>
        <!-- Navigation -->
        <nav class="navbar" id="navbar">
            <div class="nav-container">
                <a href="<?php echo esc_url(home_url('/')); ?>" class="nav-logo" id="nav-logo" aria-label="Stérimar Tunisie - Accueil">
                    <img src="<?php echo esc_url($theme_uri . '/logo.png'); ?>" alt="Stérimar Logo" class="logo-img">
                    <span class="logo-slogan">Mieux respirer, c'est mieux vivre</span>
                </a>
                <div class="nav-links" id="nav-links">
                    <a href="<?php echo esc_url(home_url('/')); ?>" class="nav-link">Accueil</a>
                    <a href="<?php echo esc_url(trailingslashit($home_url) . 'boutique/'); ?>" class="nav-link">Boutique</a>
                    <a href="<?php echo esc_url(trailingslashit($home_url) . 'offre-speciale/'); ?>" class="nav-link">Offre Spéciale</a>
                    <a href="<?php echo esc_url(trailingslashit($home_url) . 'blog/'); ?>" class="nav-link">Blog</a>
                    <a href="<?php echo esc_url(trailingslashit($home_url) . 'qui-sommes-nous/'); ?>" class="nav-link">Qui sommes-nous</a>
                    <a href="<?php echo esc_url(trailingslashit($home_url) . 'contact/'); ?>" class="nav-link">Contact</a>
                    <a href="<?php echo esc_url(trailingslashit($home_url) . 'creation-compte/'); ?>" class="nav-link nav-account" id="nav-account" aria-label="Mon compte">
                        <svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                            <path d="M20 21v-2a4 4 0 0 0-4-4H8a4 4 0 0 0-4 4v2" />
                            <circle cx="12" cy="7" r="4" />
                        </svg>
                        <span id="nav-account-label">Compte</span>
                    </a>
                    <a href="<?php echo esc_url(trailingslashit($home_url) . 'panier/'); ?>" class="nav-link nav-cart" aria-label="Voir mon panier">
                        <svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                            <circle cx="9" cy="21" r="1" />
                            <circle cx="20" cy="21" r="1" />
                            <path d="m1 1 4 0 2.68 13.39a2 2 0 0 0 2 1.61h9.72a2 2 0 0 0 2-1.61L23 6H6" />
                        </svg>
                        <span class="cart-count" id="cart-count">0</span>
                        Panier
                    </a>
                </div>
                <button class="nav-toggle" id="nav-toggle" aria-label="Menu de navigation" aria-expanded="false">
                    <span></span><span></span><span></span>
                </button>
            </div>
        </nav>

        <!-- Header -->
        <section class="shop-header" style="background: linear-gradient(135deg, #0077B6 0%, #00B8E5 100%);">
            <div class="container">
                <span class="section-tag" style="background: rgba(255,255,255,0.2); color:#fff; border:1px solid rgba(255,255,255,0.3);">Paiement Sécurisé</span>
                <h1 class="page-title" style="color: #fff;">Finaliser ma Commande</h1>
                <p class="page-subtitle" style="color: rgba(255,255,255,0.9);">Veuillez renseigner vos coordonnées de livraison et confirmer votre paiement.</p>
            </div>
        </section>

        <!-- Main Native Content -->
        <main class="wc-main-wrapper">
            <div class="container wc-main-container">
                <?php
                if (have_posts()) {
                    while (have_posts()) {
                        the_post();
                        the_content();
                    }
                }
                ?>
            </div>
        </main>

        <!-- Footer -->
        <footer class="footer" id="footer">
            <div class="container">
                <div class="footer-grid">
                    <div class="footer-brand">
                        <a href="<?php echo esc_url(home_url('/')); ?>" aria-label="Stérimar Accueil">
                            <img src="<?php echo esc_url($theme_uri . '/logo.png'); ?>" alt="Stérimar Logo" class="footer-logo" style="height: 144px; margin-bottom: 1rem; cursor: pointer;">
                        </a>
                        <p>50 ans d'innovation naturellement efficace pour votre bien-être nasal.</p>
                    </div>
                    <div class="footer-links">
                        <h4>Navigation</h4>
                        <a href="<?php echo esc_url(home_url('/')); ?>">Accueil</a>
                        <a href="<?php echo esc_url(trailingslashit($home_url) . 'boutique/'); ?>">Boutique</a>
                        <a href="<?php echo esc_url(trailingslashit($home_url) . 'offre-speciale/'); ?>">Offre Spéciale</a>
                        <a href="<?php echo esc_url(trailingslashit($home_url) . 'blog/'); ?>">Blog</a>
                        <a href="<?php echo esc_url(trailingslashit($home_url) . 'qui-sommes-nous/'); ?>">Qui sommes-nous</a>
                        <a href="<?php echo esc_url(trailingslashit($home_url) . 'contact/'); ?>">Contact</a>
                        <a href="<?php echo esc_url(trailingslashit($home_url) . 'creation-compte/'); ?>">Mon Compte</a>
                        <a href="<?php echo esc_url(trailingslashit($home_url) . 'panier/'); ?>">Panier</a>
                    </div>
                    <div class="footer-links">
                        <h4>Informations</h4>
                        <a href="<?php echo esc_url(trailingslashit($home_url) . 'mentions-legales/'); ?>">Mentions légales</a>
                        <a href="<?php echo esc_url(trailingslashit($home_url) . 'politique-confidentialite/'); ?>">Politique de confidentialité</a>
                        <a href="<?php echo esc_url(trailingslashit($home_url) . 'conditions-generales/'); ?>">Conditions générales</a>
                    </div>
                </div>
                <div class="footer-bottom">
                    <p>© 2026 Stérimar™ — Tous droits réservés. Dispositif médical.</p>
                </div>
            </div>
        </footer>

        <?php wp_footer(); ?>
        <script src="<?php echo esc_url($theme_uri . '/app.js?v=31'); ?>"></script>
    </body>

    </html>
<?php
    exit;
}

if (! file_exists($theme_dir . '/' . $page_file)) {
    $page_file = 'index.html';
}

$html = file_get_contents($theme_dir . '/' . $page_file);

// Prevent duplicate Meta Pixel injection if HTML template already contains fbq('init')
if (stripos($html, "fbq('init'") !== false) {
    remove_action('wp_head', 'sterimar_add_meta_pixel', 1);
}

// 2. Rewrite relative CSS files: href="style.css..." -> href="THEME_URI/style.css..."
$html = preg_replace('/href=["\'](style(?:\.min)?\.css[^"\']*)["\']/i', 'href="' . $theme_uri . '/$1"', $html);

// 2.1 Rewrite Swiper CSS to local theme copy with 1-year cache
$html = preg_replace('/href=["\'](?:https?:\/\/cdn\.jsdelivr\.net\/npm\/swiper@[^\/]+\/swiper-bundle\.min\.css|swiper-bundle(?:\.min)?\.css[^"\']*)["\']/i', 'href="' . $theme_uri . '/swiper-bundle.min.css?v=11"', $html);

// 3. Rewrite relative JS files: src="app.js..." -> src="THEME_URI/app.js..." (exclude from LiteSpeed JS Delay so mobile menu & cart work immediately)
$html = preg_replace('/src=["\'](app(?:\.min)?\.js[^"\']*)["\']/i', 'data-no-optimize="1" src="' . $theme_uri . '/$1"', $html);

// 3.1 Rewrite Swiper JS to local theme copy with 1-year cache
$html = preg_replace('/src=["\'](?:https?:\/\/cdn\.jsdelivr\.net\/npm\/swiper@[^\/]+\/swiper-bundle\.min\.js|swiper-bundle(?:\.min)?\.js[^"\']*)["\']/i', 'data-no-optimize="1" src="' . $theme_uri . '/swiper-bundle.min.js?v=11"', $html);

// Inject WordPress standard hooks (required by Google Site Kit, Analytics, Tag Manager, SEO plugins)
wp_dequeue_script('sterimar-app');
wp_dequeue_style('sterimar-style');

ob_start();
wp_head();
$wp_head_output = ob_get_clean();

$wp_body_open_output = '';
if (function_exists('wp_body_open')) {
    ob_start();
    wp_body_open();
    $wp_body_open_output = ob_get_clean();
}

ob_start();
wp_footer();
$wp_footer_output = ob_get_clean();

// Strip duplicate AIOSEO title, canonical, and incomplete default Organization schema on static HTML templates (each HTML file defines its own authoritative title, canonical, and rich @graph JSON-LD)
$wp_head_output = preg_replace('/<title[^>]*>.*?<\/title>/is', '', $wp_head_output);
$wp_head_output = preg_replace('/<link[^>]*rel=["\']canonical["\'][^>]*\/?>/is', '', $wp_head_output);
$wp_head_output = preg_replace('/<script[^>]*class=["\'][^"\']*aioseo-schema[^"\']*["\'][^>]*>.*?<\/script>/is', '', $wp_head_output);

// Strip conflicting external chatbot plugin (e.g. Rapls AI Chatbot)
$wp_head_output = preg_replace('/<link[^>]*href=["\'][^"\']*rapls-ai-chatbot[^"\']*["\'][^>]*\/?>/is', '', $wp_head_output);
$wp_head_output = preg_replace('/<link[^>]*id=["\']sterimar-style-css["\'][^>]*\/?>/is', '', $wp_head_output);
$wp_footer_output = preg_replace('/<script[^>]*id=["\']sterimar-app-js["\'][^>]*>.*?<\/script>/is', '', $wp_footer_output);
$wp_footer_output = preg_replace('/<div[^>]*id=["\']wp-ai-chatbot["\'][^>]*>.*?<\/div>/is', '', $wp_footer_output);
$wp_footer_output = preg_replace('/<script[^>]*src=["\'][^"\']*rapls-ai-chatbot[^"\']*["\'][^>]*>.*?<\/script>/is', '', $wp_footer_output);
$wp_footer_output = preg_replace('/<script[^>]*id=["\']raplsaich-[^"\']*["\'][^>]*>.*?<\/script>/is', '', $wp_footer_output);

// Remove jQuery and heavy WooCommerce scripts from static pages (all static pages use pure Vanilla JS)
$wp_head_output = preg_replace('/<script[^>]*src=["\'][^"\']*(?:jquery|woocommerce|blockUI|sourcebuster)[^"\']*["\'][^>]*>.*?<\/script>/is', '', $wp_head_output);
$wp_head_output = preg_replace('/<script[^>]*src=["\'][^"\']*(?:reddit|snapchat)[^"\']*["\'][^>]*>.*?<\/script>/is', '', $wp_head_output);
$wp_footer_output = preg_replace('/<script[^>]*src=["\'][^"\']*(?:jquery|woocommerce|blockUI|sourcebuster)[^"\']*["\'][^>]*>.*?<\/script>/is', '', $wp_footer_output);
$wp_footer_output = preg_replace('/<script[^>]*src=["\'][^"\']*(?:reddit|snapchat)[^"\']*["\'][^>]*>.*?<\/script>/is', '', $wp_footer_output);

// Strip speculation rules to avoid bandwidth & CPU contention on mobile
$wp_head_output = preg_replace('/<script[^>]*type=["\']speculationrules["\'][^>]*>.*?<\/script>/is', '', $wp_head_output);
$wp_footer_output = preg_replace('/<script[^>]*type=["\']speculationrules["\'][^>]*>.*?<\/script>/is', '', $wp_footer_output);
$html = preg_replace('/<script[^>]*type=["\']speculationrules["\'][^>]*>.*?<\/script>/is', '', $html);

// Normalize any apex sterimar.shop plugin/cache asset URLs to www.sterimar.shop to avoid extra DNS/TLS connection chains
$wp_head_output = str_replace('://sterimar.shop/', '://www.sterimar.shop/', $wp_head_output);
$wp_footer_output = str_replace('://sterimar.shop/', '://www.sterimar.shop/', $wp_footer_output);

// Defer any remaining third-party scripts so they never block HTML parsing or initial render
$wp_head_output = preg_replace('/<script(?![^>]*(?:defer|async))([^>]*src=[^>]+)>/i', '<script defer$1>', $wp_head_output);
$wp_footer_output = preg_replace('/<script(?![^>]*(?:defer|async))([^>]*src=[^>]+)>/i', '<script defer$1>', $wp_footer_output);

// Inject window.STERIMAR_THEME_URI, LiteSpeed headless reload guard, and wp_head before </head>
$injected_head = '<script data-no-optimize="1">try{sessionStorage.setItem("litespeed_reloaded","1");}catch(e){}window.STERIMAR_THEME_URI = "' . esc_js($theme_uri) . '";</script>' . "\n" . $wp_head_output;
if (stripos($html, '</head>') !== false) {
    $html = str_ireplace('</head>', $injected_head . '</head>', $html);
} else {
    $html = $injected_head . $html;
}

// Inject wp_body_open right after <body ...>
if (! empty($wp_body_open_output) && preg_match('/<body[^>]*>/i', $html)) {
    $html = preg_replace('/(<body[^>]*>)/i', '$1' . $wp_body_open_output, $html, 1);
}

// Inject wp_footer before </body>
if (stripos($html, '</body>') !== false) {
    $html = str_ireplace('</body>', $wp_footer_output . '</body>', $html);
} else {
    $html = $html . $wp_footer_output;
}

// 4. Rewrite relative image/media src and srcset
$html = preg_replace_callback('/(src|srcset)=["\']([^"\']+)["\']/i', function ($matches) use ($theme_uri) {
    $attr = $matches[1];
    $val = $matches[2];

    // Ignore external URLs or data URIs
    if (preg_match('/^(https?:\/\/|\/\/|data:)/i', $val)) {
        return $matches[0];
    }

    // Handle srcset attributes with multiple values
    if (strtolower($attr) === 'srcset') {
        $parts = explode(',', $val);
        $new_parts = array();
        foreach ($parts as $part) {
            $part = trim($part);
            if (preg_match('/^([^\s]+)(\s+.*)?$/', $part, $pmatches)) {
                $img_url = $pmatches[1];
                $descriptor = isset($pmatches[2]) ? $pmatches[2] : '';
                if (! preg_match('/^(https?:\/\/|\/\/|data:)/i', $img_url)) {
                    $img_url = $theme_uri . '/' . ltrim($img_url, '/');
                }
                $new_parts[] = $img_url . $descriptor;
            } else {
                $new_parts[] = $part;
            }
        }
        return 'srcset="' . implode(', ', $new_parts) . '"';
    }

    return $attr . '="' . $theme_uri . '/' . ltrim($val, '/') . '"';
}, $html);

// 4.1 Rewrite relative image preload and favicon links: <link ... href="banner-*.webp" ...>
$html = preg_replace_callback('/<link\s+([^>]*href=["\'])([^"\']+\.(?:webp|jpg|jpeg|png|svg|ico))(["\'][^>]*)>/i', function ($matches) use ($theme_uri) {
    $before = $matches[1];
    $val = $matches[2];
    $after = $matches[3];
    if (preg_match('/^(https?:\/\/|\/\/|data:)/i', $val)) {
        return $matches[0];
    }
    return '<link ' . $before . $theme_uri . '/' . ltrim($val, '/') . $after . '>';
}, $html);

// 5. Rewrite inline style url('...') for local files
$html = preg_replace_callback('/url\(\s*[\'"]?([^\'")]+)[\'"]?\s*\)/i', function ($matches) use ($theme_uri) {
    $url = trim($matches[1]);
    if (preg_match('/^(https?:\/\/|\/\/|data:)/i', $url)) {
        return $matches[0];
    }
    return "url('" . $theme_uri . '/' . ltrim($url, '/') . "')";
}, $html);

// 6. Rewrite relative HTML page links in <a> tags to clean URLs: <a href="boutique.html#rhume"> -> <a href="SITE_URL/boutique/#rhume">
$home_url = home_url();
$html = preg_replace_callback('/(<a\s+[^>]*?)href=["\']([a-zA-Z0-9_\-]+)(?:\.html)?(#[^"\']*)?["\']/i', function ($matches) use ($home_url, $theme_dir) {
    $prefix = $matches[1];
    $slug = basename($matches[2]);
    $hash = isset($matches[3]) ? $matches[3] : '';
    if ($slug === 'index') {
        return $prefix . 'href="' . esc_url(trailingslashit($home_url)) . $hash . '"';
    }
    if (file_exists($theme_dir . '/' . $slug . '.html') || $slug === 'boutique' || (function_exists('sterimar_resolve_static_template') && sterimar_resolve_static_template($slug) !== '')) {
        return $prefix . 'href="' . esc_url(trailingslashit($home_url) . $slug . '/') . $hash . '"';
    }
    return $matches[0];
}, $html);

// 7. Output page with RFC 8288 Agent Discovery Link headers, Content-Signal, Vary, and fresh cache control
if (function_exists('sterimar_emit_agent_discovery_headers')) {
    sterimar_emit_agent_discovery_headers($page_file);
}
header('Cache-Control: public, max-age=300, s-maxage=300, stale-while-revalidate=600');
echo $html;
