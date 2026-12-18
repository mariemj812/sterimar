<?php
/**
 * Stérimar Theme Functions & WooCommerce Support
 *
 * @package Sterimar
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

/**
 * Forcer le domaine canonique vers https://www.sterimar.shop (avec www)
 * Override les options WordPress pour empêcher la redirection vers www
 */
add_filter( 'option_home', function( $url ) {
    return 'https://www.sterimar.shop';
}, 1 );

add_filter( 'option_siteurl', function( $url ) {
    return 'https://www.sterimar.shop';
}, 1 );

/**
 * Express One-Page Order Submission (Landing Page COD)
 * Hooks to 'init' with priority 1 so it executes before any WordPress canonical redirects.
 */
function sterimar_handle_express_order() {
    if ( ( $_SERVER['REQUEST_METHOD'] === 'POST' || $_SERVER['REQUEST_METHOD'] === 'OPTIONS' ) && isset( $_REQUEST['sterimar_express_order'] ) ) {
        header( 'Access-Control-Allow-Origin: *' );
        header( 'Access-Control-Allow-Methods: POST, OPTIONS' );
        header( 'Access-Control-Allow-Headers: Content-Type' );
        if ( $_SERVER['REQUEST_METHOD'] === 'OPTIONS' ) {
            status_header( 200 );
            exit;
        }

        status_header( 200 );
        header( 'Content-Type: application/json; charset=UTF-8' );

        $name     = isset( $_POST['name'] ) ? sanitize_text_field( wp_unslash( $_POST['name'] ) ) : '';
        $phone    = isset( $_POST['phone'] ) ? sanitize_text_field( wp_unslash( $_POST['phone'] ) ) : '';
        $address  = isset( $_POST['address'] ) ? sanitize_textarea_field( wp_unslash( $_POST['address'] ) ) : '';
        $pack_id  = isset( $_POST['pack_id'] ) ? intval( $_POST['pack_id'] ) : 8;
        $pack_qty = isset( $_POST['pack_qty'] ) ? max( 1, intval( $_POST['pack_qty'] ) ) : 1;

        if ( empty( $name ) || empty( $phone ) || empty( $address ) ) {
            echo json_encode( array(
                'success' => false,
                'message' => 'الرجاء إدخال الاسم ورقم الهاتف والعنوان لتأكيد الطلب.',
            ) );
            exit;
        }

        $packs_info = array(
            7 => array(
                'name'     => 'Pack Famille (Adulte + Bébé)',
                'name_ar'  => 'باقة العائلة (كبار + رضع)',
                'price'    => 28.80,
                'shipping' => 7.00,
                'wc_items' => array( array( 'id' => 18, 'qty' => 1 ), array( 'id' => 32, 'qty' => 1 ) ),
            ),
            8 => array(
                'name'     => 'Pack Hiver Serein (Trio 3-en-1)',
                'name_ar'  => 'باقة الشتاء الهادئ (3 في 1 - الأكثر طلباً)',
                'price'    => 43.20,
                'shipping' => 7.00,
                'wc_items' => array( array( 'id' => 18, 'qty' => 1 ), array( 'id' => 25, 'qty' => 1 ), array( 'id' => 34, 'qty' => 1 ) ),
            ),
            9 => array(
                'name'     => 'Pack Ultime 7 Sprays (Gamme Complète)',
                'name_ar'  => 'المجموعة الكاملة 7 بخاخات (شاملة كل الحالات)',
                'price'    => 99.00,
                'shipping' => 0.00,
                'wc_items' => array(
                    array( 'id' => 18, 'qty' => 2 ),
                    array( 'id' => 25, 'qty' => 1 ),
                    array( 'id' => 36, 'qty' => 1 ),
                    array( 'id' => 35, 'qty' => 1 ),
                    array( 'id' => 32, 'qty' => 1 ),
                    array( 'id' => 34, 'qty' => 1 ),
                ),
            ),
        );

        $selected_pack = isset( $packs_info[ $pack_id ] ) ? $packs_info[ $pack_id ] : $packs_info[8];
        $unit_price    = $selected_pack['price'];
        $shipping_fee  = ( ( $unit_price * $pack_qty ) >= 100 || $pack_id == 9 ) ? 0.00 : $selected_pack['shipping'];
        $total_amount  = ( $unit_price * $pack_qty ) + $shipping_fee;

        $order_id = 0;

        if ( function_exists( 'wc_create_order' ) ) {
            try {
                $order = wc_create_order();

                $total_sprays = 0;
                foreach ( $selected_pack['wc_items'] as $item ) {
                    $total_sprays += $item['qty'];
                }
                if ( $total_sprays <= 0 ) {
                    $total_sprays = 1;
                }

                $target_products_total = round( $unit_price * $pack_qty, 2 );
                $running_allocated     = 0.00;
                $items_count           = count( $selected_pack['wc_items'] );
                $current_idx           = 0;

                foreach ( $selected_pack['wc_items'] as $item ) {
                    $current_idx++;
                    $product_obj = wc_get_product( $item['id'] );
                    if ( $product_obj ) {
                        $item_qty = $item['qty'] * $pack_qty;
                        if ( $current_idx === $items_count ) {
                            $line_total = round( $target_products_total - $running_allocated, 2 );
                        } else {
                            $line_total = round( $target_products_total * ( $item['qty'] / $total_sprays ), 2 );
                            $running_allocated += $line_total;
                        }

                        $order->add_product( $product_obj, $item_qty, array(
                            'subtotal' => $line_total,
                            'total'    => $line_total,
                        ) );
                    }
                }

                if ( $shipping_fee > 0 ) {
                    $shipping_item = new WC_Order_Item_Shipping();
                    $shipping_item->set_method_title( 'Livraison Standard Tunisie (24-48h)' );
                    $shipping_item->set_total( $shipping_fee );
                    $order->add_item( $shipping_item );
                }

                $clean_phone = preg_replace( '/\D/', '', $phone );
                $address_data = array(
                    'first_name' => $name,
                    'last_name'  => '',
                    'phone'      => $phone,
                    'email'      => 'client-' . $clean_phone . '@sterimar.shop',
                    'address_1'  => $address,
                    'city'       => 'Tunisie',
                    'state'      => '',
                    'postcode'   => '1000',
                    'country'    => 'TN',
                );

                $order->set_address( $address_data, 'billing' );
                $order->set_address( $address_data, 'shipping' );
                $order->set_payment_method( 'cod' );
                $order->set_payment_method_title( 'Paiement à la livraison (Espèces)' );

                $order->add_order_note( 'Commande express générée depuis la Landing Page (' . $selected_pack['name'] . ')' );

                $order->calculate_totals();
                $order->set_status( 'wc-processing', 'Commande express confirmée via Landing Page.' );
                $order->save();
                $order_id = $order->get_id();

                // Fire WooCommerce hooks so Intigo Parcels, emails, and extensions process the order
                do_action( 'woocommerce_new_order', $order_id, $order );
                do_action( 'woocommerce_order_status_processing', $order_id, $order );
            } catch ( Exception $e ) {
                error_log( 'Erreur création commande WC express : ' . $e->getMessage() );
            }
        }

        // Notification Email
        $to = 'commercial@sterimar.shop';
        $subject = 'Nouvelle Commande Express #' . ( $order_id ? $order_id : 'WEB' ) . ' - ' . $name . ' (' . $selected_pack['name'] . ')';
        $body = "Nouvelle commande express reçue depuis la Landing Page Stérimar™ :\n\n";
        $body .= "Numéro Commande : #" . ( $order_id ? $order_id : 'N/A' ) . "\n";
        $body .= "Nom et Prénom : " . $name . "\n";
        $body .= "Téléphone : " . $phone . "\n";
        $body .= "Adresse de livraison : " . $address . "\n";
        $body .= "Produit commandé : " . $selected_pack['name'] . " (Qté: " . $pack_qty . ")\n";
        $body .= "Frais de livraison : " . ( $shipping_fee == 0 ? "GRATUITE (0,00 DT)" : number_format( $shipping_fee, 2 ) . " DT" ) . "\n";
        $body .= "Total à encaisser : " . number_format( $total_amount, 2 ) . " DT (Paiement à la livraison)\n";

        $headers = array( 'Content-Type: text/plain; charset=UTF-8', 'From: Stérimar Express <commercial@sterimar.shop>' );
        if ( function_exists( 'wp_mail' ) ) {
            wp_mail( $to, $subject, $body, $headers );
        } else {
            @mail( $to, $subject, $body, implode( "\r\n", $headers ) );
        }

        $parts = preg_split( '/\s+/', trim( $name ), 2 );
        $fn = ! empty( $parts[0] ) ? mb_strtolower( $parts[0], 'UTF-8' ) : '';
        $ln = ! empty( $parts[1] ) ? mb_strtolower( $parts[1], 'UTF-8' ) : $fn;
        $clean_phone = preg_replace( '/\D+/', '', $phone );
        if ( strlen( $clean_phone ) === 8 ) {
            $clean_phone = '216' . $clean_phone;
        }

        echo json_encode( array(
            'success'      => true,
            'order_id'     => $order_id ? $order_id : time(),
            'pack_name'    => $selected_pack['name'],
            'pack_name_ar' => isset( $selected_pack['name_ar'] ) ? $selected_pack['name_ar'] : $selected_pack['name'],
            'total'        => number_format( $total_amount, 2 ) . ' DT',
            'customer'     => $name,
            'phone'        => $phone,
            'user_data'    => array(
                'fn'      => $fn,
                'ln'      => $ln,
                'ph'      => $clean_phone,
                'country' => 'tn',
            ),
        ) );
        exit;
    }
}
add_action( 'init', 'sterimar_handle_express_order', 20 );

/**
 * Setup Theme Support
 */
function sterimar_setup_theme() {
    add_theme_support( 'title-tag' );
    add_theme_support( 'post-thumbnails' );
    add_theme_support( 'woocommerce' );
    add_theme_support( 'wc-product-gallery-zoom' );
    add_theme_support( 'wc-product-gallery-lightbox' );
    add_theme_support( 'wc-product-gallery-slider' );
}
add_action( 'after_setup_theme', 'sterimar_setup_theme' );

/**
 * Enqueue Theme Assets
 * Only for native WooCommerce / WordPress pages (Checkout, Cart, Account).
 * Static HTML pages already include their own optimized stylesheets and deferred scripts.
 */
function sterimar_enqueue_assets() {
    if ( is_admin() ) {
        return;
    }

    $is_native = false;
    if ( ( function_exists( 'is_woocommerce' ) && is_woocommerce() ) ||
         ( function_exists( 'is_checkout' ) && is_checkout() ) ||
         ( function_exists( 'is_cart' ) && is_cart() ) ||
         ( function_exists( 'is_account_page' ) && is_account_page() ) ) {
        $is_native = true;
    }

    if ( $is_native ) {
        $theme_uri = untrailingslashit( get_template_directory_uri() );
        wp_enqueue_style( 'google-fonts', 'https://fonts.googleapis.com/css2?family=Caveat:wght@700&family=Inter:wght@400;500;600;700&family=Outfit:wght@600;700&display=swap', array(), null );
        wp_enqueue_style( 'sterimar-style', $theme_uri . '/style.min.css', array(), '38' );
        wp_enqueue_script( 'sterimar-app', $theme_uri . '/app.js', array(), '9', array( 'strategy' => 'defer', 'in_footer' => true ) );
    }

    // Remove Gutenberg Block CSS for non-post pages to improve performance
    if ( ! is_singular( 'post' ) ) {
        wp_dequeue_style( 'wp-block-library' );
        wp_dequeue_style( 'wp-block-library-theme' );
        wp_dequeue_style( 'wc-blocks-style' );
        wp_dequeue_style( 'classic-theme-styles' );
    }

    // On static HTML pages (home, shop, blog, about, contact), dequeue heavy unused WooCommerce & jQuery scripts
    if ( ! $is_native ) {
        wp_dequeue_style( 'woocommerce-layout' );
        wp_dequeue_style( 'woocommerce-smallscreen' );
        wp_dequeue_style( 'woocommerce-general' );
        wp_dequeue_style( 'woocommerce-inline' );

        wp_dequeue_script( 'jquery' );
        wp_dequeue_script( 'jquery-core' );
        wp_dequeue_script( 'jquery-migrate' );
        wp_dequeue_script( 'jquery-blockui' );
        wp_dequeue_script( 'woocommerce' );
        wp_dequeue_script( 'wc-add-to-cart' );
        wp_dequeue_script( 'wc-cart-fragments' );
        wp_dequeue_script( 'sourcebuster-js' );
        wp_dequeue_script( 'wc-order-attribution' );
        wp_dequeue_script( 'js-cookie' );
        wp_dequeue_script( 'reddit-for-woocommerce-tracking' );
        wp_dequeue_script( 'snapchat-for-woocommerce-tracking' );
        wp_dequeue_script( 'google-sign-in-button' );
    }
}
add_action( 'wp_enqueue_scripts', 'sterimar_enqueue_assets', 100 );

/**
 * Meta Pixel Advanced Matching: build normalised customer data.
 * Values are hashed (SHA-256) automatically by the pixel in the browser.
 * Format rules: https://developers.facebook.com/docs/meta-pixel/advanced/advanced-matching
 *
 * @param WC_Order|null $order Order to read billing data from (thank-you page).
 * @return array
 */
function sterimar_get_pixel_user_data( $order = null ) {
    $raw = array();

    if ( $order && is_a( $order, 'WC_Order' ) ) {
        $raw = array(
            'em'      => $order->get_billing_email(),
            'ph'      => $order->get_billing_phone(),
            'fn'      => $order->get_billing_first_name(),
            'ln'      => $order->get_billing_last_name(),
            'ct'      => $order->get_billing_city(),
            'zp'      => $order->get_billing_postcode(),
            'country' => $order->get_billing_country() ?: 'tn',
        );
        if ( $order->get_user_id() ) {
            $raw['external_id'] = (string) $order->get_user_id();
        }
    } elseif ( is_user_logged_in() ) {
        $user = wp_get_current_user();
        $raw  = array(
            'em'          => $user->user_email,
            'fn'          => get_user_meta( $user->ID, 'billing_first_name', true ) ?: $user->first_name,
            'ln'          => get_user_meta( $user->ID, 'billing_last_name', true ) ?: $user->last_name,
            'ph'          => get_user_meta( $user->ID, 'billing_phone', true ),
            'ct'          => get_user_meta( $user->ID, 'billing_city', true ),
            'zp'          => get_user_meta( $user->ID, 'billing_postcode', true ),
            'country'     => get_user_meta( $user->ID, 'billing_country', true ) ?: 'tn',
            'external_id' => (string) $user->ID,
        );
    } elseif ( function_exists( 'WC' ) && WC()->customer ) {
        $customer = WC()->customer;
        $raw = array(
            'em'      => $customer->get_billing_email(),
            'ph'      => $customer->get_billing_phone(),
            'fn'      => $customer->get_billing_first_name(),
            'ln'      => $customer->get_billing_last_name(),
            'ct'      => $customer->get_billing_city(),
            'zp'      => $customer->get_billing_postcode(),
            'country' => $customer->get_billing_country() ?: 'tn',
        );
        if ( $customer->get_id() ) {
            $raw['external_id'] = (string) $customer->get_id();
        }
    }

    $data = array();
    foreach ( $raw as $key => $value ) {
        $value = trim( (string) $value );
        if ( '' === $value ) {
            continue;
        }
        switch ( $key ) {
            case 'em':
                $value = strtolower( $value );
                break;
            case 'ph':
                $value = preg_replace( '/\D+/', '', $value ); // digits only
                if ( strlen( $value ) === 8 ) {
                    $value = '216' . $value;
                } elseif ( strlen( $value ) === 9 && str_starts_with( $value, '0' ) ) {
                    $value = '216' . substr( $value, 1 );
                } elseif ( str_starts_with( $value, '00216' ) ) {
                    $value = substr( $value, 2 );
                }
                break;
            case 'ct':
                $value = preg_replace( '/[^\p{L}]+/u', '', mb_strtolower( $value, 'UTF-8' ) );
                break;
            case 'zp':
                $value = strtolower( preg_replace( '/\s+/', '', $value ) );
                break;
            case 'country':
                $value = strtolower( $value ); // ISO 3166-1 alpha-2
                if ( empty( $value ) ) {
                    $value = 'tn';
                }
                break;
            case 'external_id':
                break;
            default: // fn, ln
                $value = mb_strtolower( $value, 'UTF-8' );
        }
        if ( '' !== $value ) {
            $data[ $key ] = $value;
        }
    }
    if ( empty( $data['country'] ) ) {
        $data['country'] = 'tn';
    }
    return $data;
}

/**
 * Meta Pixel Tracking Code (Base + PageView) - High Performance Defer with Manual Advanced Matching
 */
function sterimar_add_meta_pixel() {
    $sterimar_pixel_user = sterimar_get_pixel_user_data();
    ?>
<!-- Meta Pixel Code -->
<script>
!function(f,b,e,v,n,t,s)
{if(f.fbq)return;n=f.fbq=function(){n.callMethod?
n.callMethod.apply(n,arguments):n.queue.push(arguments)};
if(!f._fbq)f._fbq=n;n.push=n;n.loaded=!0;n.version='2.0';
n.queue=[];
function _loadFb(){
    if(window._fbLoaded)return;
    window._fbLoaded=true;
    t=b.createElement(e);t.async=!0;t.src=v;
    s=b.getElementsByTagName(e)[0];
    if(s&&s.parentNode){s.parentNode.insertBefore(t,s);}else{b.head.appendChild(t);}
}
['scroll','touchstart','mousemove','click','keydown'].forEach(function(e){
    window.addEventListener(e,_loadFb,{once:true,passive:true});
});
if('requestIdleCallback' in window){
    requestIdleCallback(function(){setTimeout(_loadFb,2500);},{timeout:4000});
}else{
    setTimeout(_loadFb,3000);
}
}(window, document,'script',
'https://connect.facebook.net/en_US/fbevents.js');

var _stUser = <?php echo wp_json_encode( (object) $sterimar_pixel_user ); ?>;
try {
    var _stCached = localStorage.getItem('sterimar_user_data');
    if (_stCached) {
        var _c = JSON.parse(_stCached);
        if (_c && typeof _c === 'object') {
            for (var _k in _c) {
                if (_c[_k] && !_stUser[_k]) {
                    _stUser[_k] = _c[_k];
                }
            }
        }
    }
} catch(e) {}

fbq('init', '1060943890086095', {
    country: _stUser.country || 'tn',
    ...(_stUser.em ? { em: _stUser.em } : {}),
    ...(_stUser.ph ? { ph: _stUser.ph } : {}),
    ...(_stUser.fn ? { fn: _stUser.fn } : {}),
    ...(_stUser.ln ? { ln: _stUser.ln } : {}),
    ...(_stUser.ct ? { ct: _stUser.ct } : {}),
    ...(_stUser.zp ? { zp: _stUser.zp } : {})
});
fbq('track', 'PageView');
</script>
<noscript><img height="1" width="1" style="display:none"
src="https://www.facebook.com/tr?id=1060943890086095&ev=PageView&noscript=1"
/></noscript>
<!-- End Meta Pixel Code -->
    <?php
}
add_action( 'wp_head', 'sterimar_add_meta_pixel', 1 );

// Disable WordPress Speculation Rules on mobile/production to prevent network & CPU choking
add_filter( 'wp_speculation_rules_configuration', '__return_empty_array' );
add_action( 'init', function() {
    remove_action( 'wp_enqueue_scripts', 'wp_enqueue_speculation_rules' );
    remove_action( 'wp_footer', 'wp_print_speculation_rules' );
} );

// Prevent WordPress and LiteSpeed Cache from flagging static HTML template routes as 404
add_filter( 'pre_handle_404', function( $preempt, $wp_query ) {
    $req = isset( $_SERVER['REQUEST_URI'] ) ? trim( (string) parse_url( $_SERVER['REQUEST_URI'], PHP_URL_PATH ), '/' ) : '';
    if ( function_exists( 'sterimar_resolve_static_template' ) && sterimar_resolve_static_template( $req ) !== '' ) {
        $wp_query->is_404 = false;
        status_header( 200 );
        return true;
    }
    return $preempt;
}, 10, 2 );

/**
 * Automatic Meta Pixel Purchase Event & Local Cart Clearance on Order Received
 */
function sterimar_track_wc_purchase( $order_id ) {
    if ( ! $order_id ) {
        return;
    }
    $order = wc_get_order( $order_id );
    if ( ! $order ) {
        return;
    }

    $content_ids = array();
    $contents    = array();
    $num_items   = 0;

    foreach ( $order->get_items() as $item ) {
        $product_id = $item->get_product_id();
        $qty        = $item->get_quantity();
        $subtotal   = floatval( $item->get_total() );
        $price      = $qty > 0 ? round( $subtotal / $qty, 2 ) : 0;

        if ( $product_id > 0 ) {
            $id_str = (string) $product_id;
            if ( ! in_array( $id_str, $content_ids, true ) ) {
                $content_ids[] = $id_str;
                $content_ids[] = 'wc_post_id_' . $id_str;
            }
            $contents[] = array(
                'id'         => $id_str,
                'quantity'   => $qty,
                'item_price' => $price,
            );
            $num_items += $qty;
        }
    }

    if ( empty( $content_ids ) ) {
        $content_ids = array( '18', 'wc_post_id_18' );
        $contents    = array(
            array(
                'id'         => '18',
                'quantity'   => 1,
                'item_price' => floatval( $order->get_total() ),
            ),
        );
        $num_items   = 1;
    }
    ?>
<!-- Clear Local Cart & Track Meta Pixel Purchase -->
<script>
try {
    localStorage.removeItem('sterimar_cart');
    if (typeof window.cart !== 'undefined') {
        window.cart = [];
    }
    var cartBadges = document.querySelectorAll('#cart-count, #mobile-cart-count, .cart-count');
    cartBadges.forEach(function(badge) {
        badge.textContent = '0';
    });
} catch(e) {}

<?php $sterimar_order_user = sterimar_get_pixel_user_data( $order ); ?>
var _stOrderUser = <?php echo wp_json_encode( (object) $sterimar_order_user ); ?>;
try {
    if (_stOrderUser && Object.keys(_stOrderUser).length > 0) {
        localStorage.setItem('sterimar_user_data', JSON.stringify(_stOrderUser));
    }
} catch(e) {}

if (typeof fbq === 'function') {
    fbq('init', '1060943890086095', {
        country: _stOrderUser.country || 'tn',
        ...(_stOrderUser.em ? { em: _stOrderUser.em } : {}),
        ...(_stOrderUser.ph ? { ph: _stOrderUser.ph } : {}),
        ...(_stOrderUser.fn ? { fn: _stOrderUser.fn } : {}),
        ...(_stOrderUser.ln ? { ln: _stOrderUser.ln } : {}),
        ...(_stOrderUser.ct ? { ct: _stOrderUser.ct } : {}),
        ...(_stOrderUser.zp ? { zp: _stOrderUser.zp } : {})
    });
    fbq('track', 'Purchase', {
        content_type: 'product',
        content_ids: <?php echo wp_json_encode( array_values( array_unique( $content_ids ) ) ); ?>,
        contents: <?php echo wp_json_encode( $contents ); ?>,
        value: <?php echo esc_js( floatval( $order->get_total() ) ); ?>,
        currency: '<?php echo esc_js( $order->get_currency() ?: 'TND' ); ?>',
        num_items: <?php echo intval( $num_items ); ?>
    }, {
        eventID: 'order_<?php echo esc_js( $order->get_id() ); ?>'
    });
}
</script>
    <?php
}
add_action( 'woocommerce_thankyou', 'sterimar_track_wc_purchase', 20 );

/**
 * Meta Product Catalog XML Feed (Facebook / Google Shopping RSS 2.0)
 * Accessible via https://www.sterimar.shop/?feed=meta-catalog
 */
function sterimar_render_meta_catalog_feed() {
    if ( ! isset( $_GET['feed'] ) || $_GET['feed'] !== 'meta-catalog' ) {
        return;
    }

    header( 'Content-Type: application/xml; charset=UTF-8' );
    echo '<?xml version="1.0" encoding="UTF-8"?>' . "\n";
    ?>
<rss version="2.0" xmlns:g="http://base.google.com/ns/1.0">
  <channel>
    <title>Stérimar Tunisie - Catalogue Officiel</title>
    <link>https://www.sterimar.shop/</link>
    <description>Catalogue officiel des produits Stérimar synchronisé avec Meta Commerce Manager</description>
    <?php
    $feed_products = array(
        array(
            'id'          => '18',
            'title'       => 'Stérimar Hygiène du Nez (100ml)',
            'description' => 'Spray nasal isotonique pour nettoyer, humidifier et protéger la muqueuse nasale au quotidien. Enrichi en oligo-éléments marins.',
            'link'        => 'https://www.sterimar.shop/produit-hygiene-du-nez/',
            'image'       => 'https://www.sterimar.shop/hygiene-adulte.webp',
            'price'       => '16.00 TND',
            'category'    => 'Santé et beauté > Soins de santé > Soins des voies respiratoires > Sprays nasaux',
        ),
        array(
            'id'          => '25',
            'title'       => 'Stérimar Nez sujet aux Rhumes (100ml)',
            'description' => 'Spray nasal préventif enrichi en soufre pour renforcer la résistance de la muqueuse nasale face aux agressions hivernales.',
            'link'        => 'https://www.sterimar.shop/produit-nez-sujet-aux-rhumes/',
            'image'       => 'https://www.sterimar.shop/cold-adulte.webp',
            'price'       => '16.00 TND',
            'category'    => 'Santé et beauté > Soins de santé > Soins des voies respiratoires > Sprays nasaux',
        ),
        array(
            'id'          => '36',
            'title'       => 'Stérimar Nez Bouché (100ml)',
            'description' => 'Spray hypertonique enrichi en cuivre pour décongestionner rapidement le nez bouché chez l\'adulte et l\'enfant dès 3 ans.',
            'link'        => 'https://www.sterimar.shop/produit-nez-bouche/',
            'image'       => 'https://www.sterimar.shop/nez-bouché-adulte.webp',
            'price'       => '16.00 TND',
            'category'    => 'Santé et beauté > Soins de santé > Soins des voies respiratoires > Sprays nasaux',
        ),
        array(
            'id'          => '35',
            'title'       => 'Stérimar Nez Allergique (100ml)',
            'description' => 'Spray enrichi en manganèse pour soulager les symptômes d\'allergie nasale : éternuements, nez qui coule, congestion. Élu Meilleur Produit Pharma.',
            'link'        => 'https://www.sterimar.shop/produit-nez-allergique/',
            'image'       => 'https://www.sterimar.shop/allergie.webp',
            'price'       => '16.00 TND',
            'category'    => 'Santé et beauté > Soins de santé > Soins des voies respiratoires > Sprays nasaux',
        ),
        array(
            'id'          => '32',
            'title'       => 'Stérimar Hygiène du Nez Bébé (100ml)',
            'description' => 'Spray nasal pour les petits de 0 à 3 ans destiné à nettoyer et hydrater le nez et éliminer les impuretés avec embout sécurité bébé.',
            'link'        => 'https://www.sterimar.shop/produit-hygiene-du-nez-bebe/',
            'image'       => 'https://www.sterimar.shop/hygiene-bébé.webp',
            'price'       => '16.00 TND',
            'category'    => 'Santé et beauté > Soins de santé > Soins des voies respiratoires > Sprays nasaux',
        ),
        array(
            'id'          => '34',
            'title'       => 'Stérimar Nez Bouché Bébé (100ml)',
            'description' => 'Spray hypertonique enrichi en cuivre pour décongestionner rapidement le nez de bébé dès 3 mois avec embout sécurité ergonomique.',
            'link'        => 'https://www.sterimar.shop/produit-nez-bouche-bebe/',
            'image'       => 'https://www.sterimar.shop/nez-bouché-bébé.webp',
            'price'       => '16.00 TND',
            'category'    => 'Santé et beauté > Soins de santé > Soins des voies respiratoires > Sprays nasaux',
        ),
    );

    foreach ( $feed_products as $p ) :
    ?>
    <item>
      <g:id><?php echo esc_html( $p['id'] ); ?></g:id>
      <g:title><?php echo esc_html( $p['title'] ); ?></g:title>
      <g:description><?php echo esc_html( $p['description'] ); ?></g:description>
      <g:link><?php echo esc_url( $p['link'] ); ?></g:link>
      <g:image_link><?php echo esc_url( $p['image'] ); ?></g:image_link>
      <g:brand>Stérimar</g:brand>
      <g:condition>new</g:condition>
      <g:availability>in stock</g:availability>
      <g:price><?php echo esc_html( $p['price'] ); ?></g:price>
      <g:google_product_category><?php echo esc_html( $p['category'] ); ?></g:google_product_category>
    </item>
    <?php endforeach; ?>
  </channel>
</rss>
    <?php
    exit;
}
add_action( 'init', 'sterimar_render_meta_catalog_feed' );

/**
 * Disable conflicting external chatbot plugins (e.g. Rapls AI Chatbot)
 * to ensure only the official Stérimar AI Assistant is active.
 */
function sterimar_disable_external_chatbots() {
    wp_dequeue_script( 'raplsaich-chatbot-js' );
    wp_deregister_script( 'raplsaich-chatbot-js' );
    wp_dequeue_style( 'raplsaich-chatbot-css' );
    wp_deregister_style( 'raplsaich-chatbot-css' );
}
add_action( 'wp_enqueue_scripts', 'sterimar_disable_external_chatbots', 999 );
add_action( 'wp_print_scripts', 'sterimar_disable_external_chatbots', 999 );
add_action( 'wp_print_styles', 'sterimar_disable_external_chatbots', 999 );

/**
 * Disable WordPress Emojis for Performance
 */
function sterimar_disable_emojis() {
    remove_action( 'wp_head', 'print_emoji_detection_script', 7 );
    remove_action( 'admin_print_scripts', 'print_emoji_detection_script' );
    remove_action( 'wp_print_styles', 'print_emoji_styles' );
    remove_action( 'admin_print_styles', 'print_emoji_styles' );
    remove_filter( 'the_content_feed', 'wp_staticize_emoji' );
    remove_filter( 'comment_text_rss', 'wp_staticize_emoji' );
    remove_filter( 'wp_mail', 'wp_staticize_emoji_for_email' );
    add_filter( 'tiny_mce_plugins', 'sterimar_disable_emojis_tinymce' );
    add_filter( 'wp_resource_hints', 'sterimar_disable_emojis_remove_dns', 10, 2 );
}
add_action( 'init', 'sterimar_disable_emojis' );

/**
 * Remove useless <head> tags (smaller HTML, fewer hints/requests).
 */
function sterimar_clean_wp_head() {
    remove_action( 'wp_head', 'rsd_link' );
    remove_action( 'wp_head', 'wlwmanifest_link' );
    remove_action( 'wp_head', 'wp_generator' );
    remove_action( 'wp_head', 'wp_shortlink_wp_head', 10 );
    remove_action( 'wp_head', 'rest_output_link_wp_head', 10 );
    remove_action( 'wp_head', 'wp_oembed_add_discovery_links', 10 );
    remove_action( 'wp_head', 'wp_oembed_add_host_js' );
    remove_action( 'template_redirect', 'rest_output_link_header', 11 );
}
add_action( 'init', 'sterimar_clean_wp_head' );

function sterimar_disable_emojis_tinymce( $plugins ) {
    return is_array( $plugins ) ? array_diff( $plugins, array( 'wpemoji' ) ) : array();
}

function sterimar_disable_emojis_remove_dns( $urls, $relation_type ) {
    if ( 'dns-prefetch' === $relation_type ) {
        $emoji_svg_url = apply_filters( 'emoji_svg_url', 'https://s.w.org/images/core/emoji/' );
        $urls = array_diff( $urls, array( $emoji_svg_url ) );
    }
    return $urls;
}

/**
 * --------------------------------------------------------------------------
 * VALIDATION DE COMMANDE & LIVRAISON AUTOMATIQUE STÉRIMAR™
 * 
 * 1. FORMULAIRE ULTRA-SIMPLIFIÉ (STRICTEMENT 3 CHAMPS) :
 *    - Nom et Prénom (Obligatoire)
 *    - Adresse de livraison (Obligatoire - champ unique)
 *    - Numéro de téléphone (Obligatoire)
 *    -> Tous les autres champs sont supprimés (Société, adresse 2, ville, région, code postal, pays, e-mail, notes)
 * 
 * 2. LIVRAISON AUTOMATIQUE :
 *    - Ajout automatique de 7 DT
 *    - Gratuit si le montant de la commande (panier) est >= 100 DT
 * --------------------------------------------------------------------------
 */

// 1. Forcer l'option de téléphone requis en base WooCommerce
add_action( 'init', function() {
    if ( get_option( 'woocommerce_checkout_phone_field' ) !== 'required' ) {
        update_option( 'woocommerce_checkout_phone_field', 'required' );
    }
} );

// 2. Désactiver l'option d'expédition vers une adresse différente
add_filter( 'woocommerce_cart_needs_shipping_address', '__return_false', 9999 );
add_filter( 'woocommerce_ship_to_different_address_checked', '__return_false', 9999 );

// 3. Supprimer le champ Notes de commande (order_comments)
add_filter( 'woocommerce_enable_order_notes_field', '__return_false', 9999 );

// 4. Forcer le pays par défaut à la Tunisie (TN)
add_filter( 'default_checkout_billing_country', function() { return 'TN'; }, 9999 );
add_filter( 'default_checkout_shipping_country', function() { return 'TN'; }, 9999 );

// 5. Configuration des champs d'adresse par défaut (WooCommerce Core & Blocks Registry)
add_filter( 'woocommerce_default_address_fields', 'sterimar_configure_default_address_fields', 9999 );
function sterimar_configure_default_address_fields( $fields ) {
    // 1. Nom & Prénom (Obligatoire)
    if ( isset( $fields['first_name'] ) ) {
        $fields['first_name']['label']         = __( 'Nom et Prénom', 'woocommerce' );
        $fields['first_name']['placeholder']   = '';
        $fields['first_name']['required']      = true;
        $fields['first_name']['class']         = array( 'form-row-wide' );
        $fields['first_name']['priority']      = 10;
    }

    // 2. Adresse unique (Obligatoire)
    if ( isset( $fields['address_1'] ) ) {
        $fields['address_1']['label']          = __( 'Adresse de livraison', 'woocommerce' );
        $fields['address_1']['placeholder']    = '';
        $fields['address_1']['required']       = true;
        $fields['address_1']['class']          = array( 'form-row-wide' );
        $fields['address_1']['priority']      = 20;
    }

    // 3. Téléphone (Obligatoire)
    if ( isset( $fields['phone'] ) ) {
        $fields['phone']['label']              = __( 'Numéro de téléphone', 'woocommerce' );
        $fields['phone']['placeholder']        = '';
        $fields['phone']['required']           = true;
        $fields['phone']['class']              = array( 'form-row-wide', 'validate-required', 'validate-phone' );
        $fields['phone']['priority']           = 30;
    }

    // Rendre tous les autres champs secondaires non obligatoires
    $unneeded_fields = array( 'email', 'last_name', 'company', 'address_2', 'city', 'state', 'postcode', 'country' );
    foreach ( $unneeded_fields as $key ) {
        if ( isset( $fields[ $key ] ) ) {
            $fields[ $key ]['required'] = false;
        }
    }

    return $fields;
}

// 6. Filtrer les champs de facturation (Classic Checkout + Store API) : Strictement les 3 champs
add_filter( 'woocommerce_billing_fields', 'sterimar_configure_billing_fields', 9999 );
function sterimar_configure_billing_fields( $fields ) {
    $clean_fields = array();

    // 1. Nom & Prénom (Obligatoire)
    $clean_fields['billing_first_name'] = array(
        'label'        => __( 'Nom et Prénom', 'woocommerce' ),
        'placeholder'  => '',
        'required'     => true,
        'class'        => array( 'form-row-wide', 'validate-required' ),
        'autocomplete' => 'name',
        'priority'     => 10,
        'type'         => 'text',
    );

    // 2. Adresse complète (Obligatoire - champ unique)
    $clean_fields['billing_address_1'] = array(
        'label'        => __( 'Adresse de livraison', 'woocommerce' ),
        'placeholder'  => '',
        'required'     => true,
        'class'        => array( 'form-row-wide', 'validate-required' ),
        'autocomplete' => 'street-address',
        'priority'     => 20,
        'type'         => 'text',
    );

    // 3. Numéro de téléphone (Obligatoire)
    $clean_fields['billing_phone'] = array(
        'label'        => __( 'Numéro de téléphone', 'woocommerce' ),
        'placeholder'  => '',
        'required'     => true,
        'class'        => array( 'form-row-wide', 'validate-required', 'validate-phone' ),
        'autocomplete' => 'tel',
        'priority'     => 30,
        'type'         => 'tel',
    );

    return $clean_fields;
}

// 7. Filtrage global des champs au checkout
add_filter( 'woocommerce_checkout_fields', 'sterimar_configure_checkout_fields', 9999 );
function sterimar_configure_checkout_fields( $fields ) {
    // Appliquer nos 3 champs stricts pour la facturation
    $fields['billing'] = sterimar_configure_billing_fields( isset( $fields['billing'] ) ? $fields['billing'] : array() );

    // Supprimer tous les champs d'expédition séparée
    $fields['shipping'] = array();

    // Supprimer le champ notes de commande
    if ( isset( $fields['order']['order_comments'] ) ) {
        unset( $fields['order']['order_comments'] );
    }

    // Supprimer explicitement le champ email s'il subsiste
    if ( isset( $fields['billing']['billing_email'] ) ) {
        unset( $fields['billing']['billing_email'] );
    }

    return $fields;
}

// 8. Remplissage des données techniques requises par WooCommerce (pays, ville, séparation nom/prénom)
add_filter( 'woocommerce_checkout_posted_data', 'sterimar_prepare_checkout_posted_data', 9999 );
function sterimar_prepare_checkout_posted_data( $data ) {
    // 1. Nom et prénom
    if ( ! empty( $data['billing_first_name'] ) ) {
        $name_parts = explode( ' ', trim( $data['billing_first_name'] ), 2 );
        $first = $name_parts[0];
        $last  = isset( $name_parts[1] ) && ! empty( $name_parts[1] ) ? $name_parts[1] : $name_parts[0];
        $data['billing_first_name']  = $first;
        $data['billing_last_name']   = $last;
        $data['shipping_first_name'] = $first;
        $data['shipping_last_name']  = $last;
    } else {
        $data['billing_last_name']   = '.';
        $data['shipping_last_name']  = '.';
    }

    // 2. Adresse
    if ( ! empty( $data['billing_address_1'] ) ) {
        $data['shipping_address_1'] = $data['billing_address_1'];
    }

    // 3. Téléphone
    if ( ! empty( $data['billing_phone'] ) ) {
        $data['shipping_phone'] = $data['billing_phone'];
    }

    // 4. Email (Automatique - pas de saisie demandée au client)
    if ( empty( $data['billing_email'] ) ) {
        $data['billing_email'] = 'client@sterimar.shop';
    }
    $data['shipping_email'] = $data['billing_email'];

    // 5. Pays Tunisie (TN)
    $data['billing_country']  = 'TN';
    $data['shipping_country'] = 'TN';

    // 6. Ville déduite de l'adresse ou Tunisie
    if ( empty( $data['billing_city'] ) ) {
        $data['billing_city'] = 'Tunisie';
    }
    $data['shipping_city'] = $data['billing_city'];

    // 7. Code postal
    if ( empty( $data['billing_postcode'] ) ) {
        $data['billing_postcode'] = '1000';
    }
    $data['shipping_postcode'] = $data['billing_postcode'];

    return $data;
}

// 9. Synchronisation à la création de l'objet commande WC_Order
add_action( 'woocommerce_checkout_create_order', 'sterimar_finalize_order_customer_data', 10, 2 );
function sterimar_finalize_order_customer_data( $order, $data ) {
    $order->set_billing_country( 'TN' );
    $order->set_shipping_country( 'TN' );
    if ( ! $order->get_billing_city() ) {
        $order->set_billing_city( 'Tunisie' );
    }
    $order->set_shipping_city( $order->get_billing_city() );
    $order->set_shipping_first_name( $order->get_billing_first_name() );
    $order->set_shipping_last_name( $order->get_billing_last_name() );
    $order->set_shipping_address_1( $order->get_billing_address_1() );
    $order->set_shipping_phone( $order->get_billing_phone() );
    
    $email = $order->get_billing_email();
    if ( empty( $email ) ) {
        $email = 'client@sterimar.shop';
        $order->set_billing_email( $email );
    }
    $order->set_shipping_email( $email );
}

// 10. Validation serveur Classic Checkout (Nom, Adresse, Téléphone obligatoires ; Pas de saisie e-mail)
add_action( 'woocommerce_checkout_process', 'sterimar_validate_custom_checkout_fields' );
function sterimar_validate_custom_checkout_fields() {
    // 1. Nom & Prénom
    $first_name = isset( $_POST['billing_first_name'] ) ? sanitize_text_field( wp_unslash( $_POST['billing_first_name'] ) ) : '';
    if ( empty( trim( $first_name ) ) ) {
        wc_add_notice( __( 'Le <strong>Nom et Prénom</strong> est obligatoire pour valider la commande.', 'woocommerce' ), 'error' );
    }

    // 2. Adresse de livraison
    $address = isset( $_POST['billing_address_1'] ) ? sanitize_text_field( wp_unslash( $_POST['billing_address_1'] ) ) : '';
    if ( empty( trim( $address ) ) ) {
        wc_add_notice( __( 'L\'<strong>adresse de livraison</strong> est obligatoire.', 'woocommerce' ), 'error' );
    }

    // 3. Téléphone
    $phone = isset( $_POST['billing_phone'] ) ? sanitize_text_field( wp_unslash( $_POST['billing_phone'] ) ) : '';
    if ( empty( trim( $phone ) ) ) {
        wc_add_notice( __( 'Le <strong>numéro de téléphone</strong> est obligatoire pour valider la commande et assurer la livraison.', 'woocommerce' ), 'error' );
    } else {
        $digits = preg_replace( '/\D/', '', $phone );
        if ( strlen( $digits ) < 8 ) {
            wc_add_notice( __( 'Veuillez saisir un <strong>numéro de téléphone valide</strong> (minimum 8 chiffres).', 'woocommerce' ), 'error' );
        }
    }
}

// 10b. Bypass toute erreur de validation WooCommerce core liée à l'email
add_action( 'woocommerce_after_checkout_validation', function( $data, $errors ) {
    if ( is_wp_error( $errors ) ) {
        $errors->remove( 'billing_email_required' );
        $errors->remove( 'billing_email' );
    }
}, 999, 2 );

// 11. Validation Store API (WooCommerce Blocks Checkout)
add_action( 'woocommerce_store_api_checkout_update_order_from_request', 'sterimar_validate_blocks_custom_checkout', 10, 2 );
function sterimar_validate_blocks_custom_checkout( $order, $request ) {
    $billing_address = $request->get_param( 'billing_address' );

    $phone   = '';
    $name    = '';
    $address = '';

    if ( is_array( $billing_address ) ) {
        $phone   = ! empty( $billing_address['phone'] ) ? $billing_address['phone'] : '';
        $name    = ! empty( $billing_address['first_name'] ) ? $billing_address['first_name'] : '';
        $address = ! empty( $billing_address['address_1'] ) ? $billing_address['address_1'] : '';
    }

    if ( empty( $phone ) && method_exists( $order, 'get_billing_phone' ) ) {
        $phone = $order->get_billing_phone();
    }
    if ( empty( $name ) && method_exists( $order, 'get_billing_first_name' ) ) {
        $name = $order->get_billing_first_name();
    }
    if ( empty( $address ) && method_exists( $order, 'get_billing_address_1' ) ) {
        $address = $order->get_billing_address_1();
    }

    if ( method_exists( $order, 'get_billing_email' ) && ! $order->get_billing_email() ) {
        $order->set_billing_email( 'client@sterimar.shop' );
    }

    $errors = array();
    if ( empty( trim( (string) $name ) ) ) {
        $errors[] = __( 'Le Nom et Prénom est obligatoire.', 'woocommerce' );
    }
    if ( empty( trim( (string) $address ) ) ) {
        $errors[] = __( 'L\'adresse de livraison est obligatoire.', 'woocommerce' );
    }
    if ( empty( trim( (string) $phone ) ) ) {
        $errors[] = __( 'Le numéro de téléphone est obligatoire pour assurer la livraison.', 'woocommerce' );
    }

    if ( ! empty( $errors ) ) {
        $msg = implode( ' ', $errors );
        if ( class_exists( '\Automattic\WooCommerce\StoreApi\Exceptions\RouteException' ) ) {
            throw new \Automattic\WooCommerce\StoreApi\Exceptions\RouteException(
                'woocommerce_rest_checkout_missing_fields',
                $msg,
                400
            );
        } elseif ( function_exists( 'wc_add_notice' ) ) {
            wc_add_notice( $msg, 'error' );
        }
    }
}

// 12. Paramètres transmis à React dans WooCommerce Blocks (woocommerce_shared_settings)
add_filter( 'woocommerce_shared_settings', 'sterimar_force_blocks_checkout_fields', 9999 );
add_filter( 'woocommerce_blocks_asset_api_script_data', 'sterimar_force_blocks_checkout_fields', 9999 );
function sterimar_force_blocks_checkout_fields( $data ) {
    if ( ! is_array( $data ) ) {
        return $data;
    }

    // 1. Définir strictement les 3 champs obligatoires et masquer les autres
    if ( isset( $data['defaultFields'] ) && is_array( $data['defaultFields'] ) ) {
        if ( isset( $data['defaultFields']['first_name'] ) ) {
            $data['defaultFields']['first_name']['label']       = __( 'Nom et Prénom', 'woocommerce' );
            $data['defaultFields']['first_name']['placeholder'] = '';
            $data['defaultFields']['first_name']['required']    = true;
            $data['defaultFields']['first_name']['hidden']      = false;
        }
        if ( isset( $data['defaultFields']['address_1'] ) ) {
            $data['defaultFields']['address_1']['label']       = __( 'Adresse de livraison', 'woocommerce' );
            $data['defaultFields']['address_1']['placeholder'] = '';
            $data['defaultFields']['address_1']['required']    = true;
            $data['defaultFields']['address_1']['hidden']      = false;
        }
        if ( isset( $data['defaultFields']['phone'] ) ) {
            $data['defaultFields']['phone']['label']       = __( 'Numéro de téléphone', 'woocommerce' );
            $data['defaultFields']['phone']['placeholder'] = '';
            $data['defaultFields']['phone']['required']    = true;
            $data['defaultFields']['phone']['hidden']      = false;
        }
        foreach ( array( 'email', 'last_name', 'company', 'address_2', 'city', 'state', 'postcode', 'country' ) as $kf ) {
            if ( isset( $data['defaultFields'][ $kf ] ) ) {
                $data['defaultFields'][ $kf ]['required'] = false;
                $data['defaultFields'][ $kf ]['hidden']   = true;
            }
        }
    }

    // 2. Retirer l'email de la section Contact de WooCommerce Blocks
    if ( isset( $data['addressFieldsLocations'] ) && is_array( $data['addressFieldsLocations'] ) ) {
        $data['addressFieldsLocations']['contact'] = array();
    }

    // 3. Pré-remplir les données client dans le state initial de React pour un paiement instantané
    if ( isset( $data['checkoutData'] ) && is_array( $data['checkoutData'] ) ) {
        if ( isset( $data['checkoutData']['billing_address'] ) && is_array( $data['checkoutData']['billing_address'] ) ) {
            $data['checkoutData']['billing_address']['email']     = 'client@sterimar.shop';
            $data['checkoutData']['billing_address']['last_name'] = '.';
            $data['checkoutData']['billing_address']['city']      = 'Tunisie';
            $data['checkoutData']['billing_address']['postcode']  = '1000';
            $data['checkoutData']['billing_address']['country']   = 'TN';
        }
        if ( isset( $data['checkoutData']['shipping_address'] ) && is_array( $data['checkoutData']['shipping_address'] ) ) {
            $data['checkoutData']['shipping_address']['last_name'] = '.';
            $data['checkoutData']['shipping_address']['city']      = 'Tunisie';
            $data['checkoutData']['shipping_address']['postcode']  = '1000';
            $data['checkoutData']['shipping_address']['country']   = 'TN';
        }
        if ( isset( $data['checkoutData']['__experimentalCart']['billing_address'] ) && is_array( $data['checkoutData']['__experimentalCart']['billing_address'] ) ) {
            $data['checkoutData']['__experimentalCart']['billing_address']['email']     = 'client@sterimar.shop';
            $data['checkoutData']['__experimentalCart']['billing_address']['last_name'] = '.';
            $data['checkoutData']['__experimentalCart']['billing_address']['city']      = 'Tunisie';
            $data['checkoutData']['__experimentalCart']['billing_address']['postcode']  = '1000';
            $data['checkoutData']['__experimentalCart']['billing_address']['country']   = 'TN';
        }
    }

    return $data;
}

// 12b. Bypass WooCommerce Store API email validation (email is hidden)
add_filter( 'woocommerce_store_api_checkout_order_processed', function( $order ) {
    if ( method_exists( $order, 'get_billing_email' ) && ! $order->get_billing_email() ) {
        $order->set_billing_email( 'client@sterimar.shop' );
    }
}, 10, 1 );

// 12c. Intercepter toutes les requêtes Store API pour injecter automatiquement email, last_name, city, etc.
add_filter( 'rest_pre_dispatch', function( $result, $server, $request ) {
    $path = $request->get_route();
    if ( stripos( $path, 'wc/store' ) !== false ) {
        $billing = $request->get_param( 'billing_address' );
        if ( is_array( $billing ) ) {
            if ( empty( $billing['email'] ) ) {
                $billing['email'] = 'client@sterimar.shop';
            }
            if ( empty( $billing['last_name'] ) ) {
                $fn = ! empty( $billing['first_name'] ) ? trim( $billing['first_name'] ) : '';
                $parts = explode( ' ', $fn, 2 );
                $billing['last_name'] = ! empty( $parts[1] ) ? $parts[1] : ( ! empty( $parts[0] ) ? $parts[0] : '.' );
            }
            if ( empty( $billing['city'] ) ) {
                $billing['city'] = 'Tunisie';
            }
            if ( empty( $billing['postcode'] ) ) {
                $billing['postcode'] = '1000';
            }
            if ( empty( $billing['country'] ) ) {
                $billing['country'] = 'TN';
            }
            $request->set_param( 'billing_address', $billing );
        }

        $shipping = $request->get_param( 'shipping_address' );
        if ( is_array( $shipping ) ) {
            if ( empty( $shipping['last_name'] ) ) {
                $shipping['last_name'] = ! empty( $billing['last_name'] ) ? $billing['last_name'] : '.';
            }
            if ( empty( $shipping['city'] ) ) {
                $shipping['city'] = 'Tunisie';
            }
            if ( empty( $shipping['postcode'] ) ) {
                $shipping['postcode'] = '1000';
            }
            if ( empty( $shipping['country'] ) ) {
                $shipping['country'] = 'TN';
            }
            $request->set_param( 'shipping_address', $shipping );
        }
    }
    return $result;
}, 10, 3 );

// 12d. If email is empty, set a placeholder so WooCommerce doesn't reject the order
add_filter( 'woocommerce_checkout_posted_data', function( $data ) {
    if ( empty( $data['billing_email'] ) ) {
        $data['billing_email'] = 'client@sterimar.shop';
    }
    return $data;
}, 99999 );

// 12e. Also intercept Store API billing address to inject placeholder email
add_action( 'woocommerce_store_api_checkout_update_order_from_request', function( $order, $request ) {
    $billing = $request->get_param( 'billing_address' );
    if ( ( is_array( $billing ) && empty( $billing['email'] ) ) || ( method_exists( $order, 'get_billing_email' ) && ! $order->get_billing_email() ) ) {
        $order->set_billing_email( 'client@sterimar.shop' );
    }
}, 5, 2 );

// 12f. Annuler instantanément l'envoi d'email au client fictif pour un temps de réponse immédiat (0 sec au lieu de 30s)
add_filter( 'pre_wp_mail', function( $null, $atts ) {
    $to = isset( $atts['to'] ) ? $atts['to'] : '';
    if ( is_array( $to ) ) {
        $to = implode( ',', $to );
    }
    if ( stripos( $to, 'client@sterimar' ) !== false && stripos( $to, 'commercial@' ) === false ) {
        return true; // Succès immédiat sans tentative de connexion SMTP/DNS
    }
    return null;
}, 10, 2 );

add_filter( 'woocommerce_email_recipient_customer_processing_order', 'sterimar_filter_dummy_email_recipient', 99, 2 );
add_filter( 'woocommerce_email_recipient_customer_completed_order', 'sterimar_filter_dummy_email_recipient', 99, 2 );
add_filter( 'woocommerce_email_recipient_customer_on_hold_order', 'sterimar_filter_dummy_email_recipient', 99, 2 );
function sterimar_filter_dummy_email_recipient( $recipient, $order ) {
    if ( is_string( $recipient ) && stripos( $recipient, 'client@sterimar' ) !== false ) {
        return '';
    }
    return $recipient;
}

/**
 * --------------------------------------------------------------------------
 * LIVRAISON AUTOMATIQUE : 7 DT (GRATUIT DÈS 100 DT)
 * --------------------------------------------------------------------------
 */

// A. Activer le calcul de livraison
add_filter( 'woocommerce_cart_needs_shipping', '__return_true', 9999 );

// B. Calcul automatique des tarifs de livraison
add_filter( 'woocommerce_package_rates', 'sterimar_auto_shipping_rates', 9999, 2 );
function sterimar_auto_shipping_rates( $rates, $package ) {
    $subtotal = 0;
    if ( ! empty( $package['contents'] ) ) {
        foreach ( $package['contents'] as $item ) {
            $subtotal += floatval( $item['line_total'] );
        }
    }
    if ( $subtotal <= 0 && WC()->cart ) {
        $subtotal = floatval( WC()->cart->get_subtotal() );
    }

    $is_free = ( $subtotal >= 100.0 );
    $cost    = $is_free ? 0.0 : 7.0;
    $label   = $is_free ? __( 'Livraison Gratuite (Dès 100 DT)', 'woocommerce' ) : __( 'Frais de livraison (7 DT)', 'woocommerce' );

    $filtered_rates = array();

    if ( ! empty( $rates ) ) {
        // Mettre à jour la première méthode existante et ne garder que celle-ci (automatique)
        foreach ( $rates as $rate_id => $rate ) {
            $rate->cost  = $cost;
            $rate->label = $label;
            if ( isset( $rate->taxes ) && is_array( $rate->taxes ) ) {
                foreach ( $rate->taxes as $tk => $tv ) {
                    $rate->taxes[ $tk ] = 0;
                }
            }
            $filtered_rates[ $rate_id ] = $rate;
            break;
        }
    } else {
        // Si aucune méthode n'est configurée dans les zones, injecter le tarif dynamique
        $method_id   = $is_free ? 'sterimar_free_shipping' : 'sterimar_flat_shipping';
        $custom_rate = new WC_Shipping_Rate(
            $method_id,
            $label,
            $cost,
            array(),
            'flat_rate'
        );
        $filtered_rates[ $method_id ] = $custom_rate;
    }

    return $filtered_rates;
}

// C. Sélectionner automatiquement la méthode calculée
// Hide payment methods section from checkout UI
remove_action( 'woocommerce_checkout_order_review', 'woocommerce_checkout_payment', 20 );
// Add inline CSS to hide shipping, payment method blocks and email fields (still calculated in backend)
add_action( 'wp_enqueue_scripts', function() {
    if ( function_exists( 'is_checkout' ) && is_checkout() ) {
        $custom_css = "\n            #billing_email_field,\n            .woocommerce form .form-row#billing_email_field,\n            .wc-block-checkout__contact-fields,\n            .wc-block-components-address-form__email,\n            .wc-block-components-text-input:has(input[type='email']),\n            .wc-block-components-text-input:has(input#email),\n            .woocommerce-checkout .woocommerce-shipping-methods,\n            .woocommerce-checkout .woocommerce-payment-methods,\n            .wc-block-checkout__shipping-option,\n            .wc-block-checkout__payment-method,\n            .wp-block-woocommerce-checkout-shipping-methods-block,\n            .wp-block-woocommerce-checkout-payment-block,\n            .wc-block-components-shipping-rates-control,\n            .wc-block-components-payment-method-label,\n            .wc-block-components-payment-method-icons,\n            .wc-block-components-radio-control--highlight-checked,\n            .wc-block-components-product-metadata__description,\n            .wc-block-components-order-summary-item__description .wc-block-components-product-metadata__description,\n            .wc-block-components-product-metadata .wc-block-components-product-metadata__description,\n            .woocommerce-checkout .wc-block-components-product-metadata__description,\n            .woocommerce-checkout .product-description,\n            .woocommerce-checkout .product-short-description {\n                display: none !important;\n                visibility: hidden !important;\n                height: 0 !important;\n                margin: 0 !important;\n                padding: 0 !important;\n                border: none !important;\n            }\n            .wc-block-components-text-input input::placeholder,\n            .woocommerce-checkout input::placeholder {\n                opacity: 0 !important;\n                color: transparent !important;\n            }\n        ";
        wp_add_inline_style( 'sterimar-style', $custom_css );
    }
}, 101 );
add_filter( 'woocommerce_shipping_chosen_method', function( $default, $rates ) {
    if ( ! empty( $rates ) ) {
        $keys = array_keys( $rates );
        return reset( $keys );
    }
    return $default;
}, 9999, 2 );

// D. Filet de sécurité via les frais de panier (si le module shipping WooCommerce est inactif)
add_action( 'woocommerce_cart_calculate_fees', 'sterimar_fallback_shipping_fee', 9999, 1 );
function sterimar_fallback_shipping_fee( $cart ) {
    if ( is_admin() && ! defined( 'DOING_AJAX' ) ) {
        return;
    }

    $subtotal = floatval( $cart->get_subtotal() );
    if ( $subtotal <= 0 || $subtotal >= 100.0 ) {
        return;
    }

    if ( floatval( $cart->get_shipping_total() ) > 0 ) {
        return;
    }

    $has_rate = false;
    if ( WC()->shipping ) {
        $packages = WC()->shipping->get_packages();
        if ( ! empty( $packages ) ) {
            foreach ( $packages as $p ) {
                if ( ! empty( $p['rates'] ) ) {
                    $has_rate = true;
                    break;
                }
            }
        }
    }

    if ( ! $has_rate ) {
        $cart->add_fee( __( 'Frais de livraison', 'woocommerce' ), 7.00, false );
    }
}




// 12g. Patch instantané de wcSettings dans le <head> avant le chargement des blocs React
add_action( 'wp_head', 'sterimar_patch_wc_settings_script', 5 );
function sterimar_patch_wc_settings_script() {
    if ( ( function_exists( 'is_checkout' ) && is_checkout() ) || ( function_exists( 'is_cart' ) && is_cart() ) ) {
        ?>
        <script>
        (function() {
            function patchWcSettings() {
                if (window.wcSettings) {
                    if (window.wcSettings.defaultFields) {
                        var df = window.wcSettings.defaultFields;
                        if (df.first_name) { df.first_name.required = true; df.first_name.label = "Nom et Prénom"; }
                        if (df.address_1)  { df.address_1.required = true; df.address_1.label = "Adresse de livraison"; }
                        if (df.phone)      { df.phone.required = true; df.phone.label = "Numéro de téléphone"; }
                        ['email', 'last_name', 'company', 'address_2', 'city', 'state', 'postcode', 'country'].forEach(function(k) {
                            if (df[k]) { df[k].required = false; df[k].hidden = true; }
                        });
                    }
                    if (window.wcSettings.addressFieldsLocations) {
                        window.wcSettings.addressFieldsLocations.contact = [];
                    }
                    if (window.wcSettings.checkoutData && window.wcSettings.checkoutData.billing_address) {
                        window.wcSettings.checkoutData.billing_address.email = 'client@sterimar.shop';
                        window.wcSettings.checkoutData.billing_address.last_name = '.';
                        window.wcSettings.checkoutData.billing_address.city = 'Tunisie';
                        window.wcSettings.checkoutData.billing_address.postcode = '1000';
                        window.wcSettings.checkoutData.billing_address.country = 'TN';
                    }
                }
            }
            patchWcSettings();
            document.addEventListener('DOMContentLoaded', patchWcSettings);
        })();
        </script>
        <?php
    }
}

// 13. Script client ultra-rapide (Instantané, 0 blocage, 0 MutationObserver)
function sterimar_checkout_client_script() {
    if ( ( function_exists( 'is_checkout' ) && is_checkout() ) || ( function_exists( 'is_cart' ) && is_cart() ) ) {
        ?>
        <script>
        (function() {
            /* ── Enforce UI (Placeholders, labels, masquage immédiat) ── */
            function enforceUI() {
                // Nom & Prénom
                var nameInputs = document.querySelectorAll('input#billing_first_name, input[name="billing_first_name"], input#billing-first_name, input#shipping-first_name, input[autocomplete="name"], input[autocomplete="given-name"]');
                nameInputs.forEach(function(n) {
                    n.required = true; n.setAttribute('required','required');
                    n.placeholder = '';
                    n.removeAttribute('placeholder');
                    var p = n.closest('.form-row') || n.closest('.wc-block-components-text-input') || n.parentElement;
                    if (p) {
                        var l = p.querySelector('label');
                        if (l && !l.querySelector('.sterimar-req-star')) {
                            l.innerHTML = 'Nom et Prénom <span class="sterimar-req-star" style="color:#dc2626;font-weight:bold">*</span>';
                        }
                    }
                });

                // Adresse de livraison
                var addrInputs = document.querySelectorAll('input#billing_address_1, input[name="billing_address_1"], input#billing-address_1, input#shipping-address_1, input[autocomplete="address-line1"], input[autocomplete="street-address"]');
                addrInputs.forEach(function(a) {
                    a.required = true; a.setAttribute('required','required');
                    a.placeholder = '';
                    a.removeAttribute('placeholder');
                    var p = a.closest('.form-row') || a.closest('.wc-block-components-text-input') || a.parentElement;
                    if (p) {
                        var l = p.querySelector('label');
                        if (l && !l.querySelector('.sterimar-req-star')) {
                            l.innerHTML = 'Adresse de livraison <span class="sterimar-req-star" style="color:#dc2626;font-weight:bold">*</span>';
                        }
                    }
                });

                // Numéro de Téléphone
                var phoneInputs = document.querySelectorAll('input[type="tel"], input[autocomplete="tel"], input#phone, input#billing_phone, input#shipping-phone');
                phoneInputs.forEach(function(t) {
                    t.required = true; t.setAttribute('required','required'); t.setAttribute('aria-required','true');
                    t.placeholder = '';
                    t.removeAttribute('placeholder');
                    var p = t.closest('.wc-block-components-text-input') || t.closest('.form-row') || t.parentElement;
                    if (p) {
                        p.querySelectorAll('.optional, .wc-block-components-address-form__optional, .wc-block-components-form-field-optional').forEach(function(el) { el.style.display = 'none'; });
                        var l = p.querySelector('label');
                        if (l && !l.querySelector('.sterimar-phone-star')) {
                            l.innerHTML = 'Numéro de téléphone <span class="sterimar-phone-star" style="color:#dc2626;font-weight:bold">*</span>';
                        }
                    }
                });

                // Assurer que le champ email a une valeur par défaut s'il existe dans le DOM
                var em = document.querySelector('input#billing_email, input[name="billing_email"], input[type="email"], input#email, input#billing-email');
                if (em && (!em.value || em.value.indexOf('@') === -1)) {
                    em.value = 'client@sterimar.shop';
                }

                // Masquage strict des champs inutiles
                var hiddenSelectors = [
                    '#billing_email_field', '.woocommerce form .form-row#billing_email_field',
                    '.wc-block-checkout__contact-fields', '.wc-block-components-address-form__email',
                    '#billing_last_name_field', '#billing_company_field', '#billing_country_field',
                    '#billing_address_2_field', '#billing_city_field', '#billing_state_field',
                    '#billing_postcode_field', '.woocommerce-shipping-fields', '.woocommerce-additional-fields',
                    '#order_comments_field', '.wc-block-components-address-form__company',
                    '.wc-block-components-address-form__address_2', '.wc-block-components-address-form__city',
                    '.wc-block-components-address-form__state', '.wc-block-components-address-form__postcode',
                    '.wc-block-components-country-input', '.wc-block-checkout__shipping-address',
                    '.wc-block-checkout__use-address-for-billing', '.wc-block-checkout__add-note',
                    '.wc-block-components-order-notes',
                    '.wc-block-components-product-metadata__description',
                    '.wc-block-components-order-summary-item__description .wc-block-components-product-metadata__description',
                    '.woocommerce-checkout .product-short-description',
                    '.woocommerce-checkout .product-description',
                    '.shipping_method', '#shipping_method', '.woocommerce-shipping-totals',
                    '.payment_method', '#payment', '.wc-payment-method', '.payment_methods',
                    '.wc-block-checkout__shipping-option', '.wc-block-checkout__payment-method',
                    '.wp-block-woocommerce-checkout-shipping-methods-block',
                    '.wp-block-woocommerce-checkout-payment-block',
                    '.wc-block-components-shipping-rates-control',
                    '.wc-block-components-payment-method-label',
                    '.wc-block-components-payment-method-icons'
                ];
                hiddenSelectors.forEach(function(sel) {
                    document.querySelectorAll(sel).forEach(function(el) {
                        el.style.setProperty('display', 'none', 'important');
                        el.style.setProperty('visibility', 'hidden', 'important');
                        el.style.setProperty('height', '0', 'important');
                    });
                });
            }

            // Exécution propre sans boucle
            if (document.readyState === 'loading') {
                document.addEventListener('DOMContentLoaded', function() {
                    enforceUI();
                    setTimeout(enforceUI, 600);
                    setTimeout(enforceUI, 1500);
                });
            } else {
                enforceUI();
                setTimeout(enforceUI, 600);
                setTimeout(enforceUI, 1500);
            }

            document.body.addEventListener('updated_checkout', enforceUI);

            /* ── Clic sur le bouton de commande : Validation instantanée & envoi direct ── */
            document.addEventListener('click', function(e) {
                var submitBtn = e.target.closest('.wc-block-components-checkout-place-order-button, #place_order, button[type="submit"]');
                if (!submitBtn) return;

                // 1. Vérifier Nom & Prénom
                var nameInput = document.querySelector('input#billing_first_name, input[name="billing_first_name"], input#billing-first_name, input#shipping-first_name, input[autocomplete="name"], input[autocomplete="given-name"]');
                if (nameInput && !nameInput.value.trim()) {
                    e.preventDefault(); e.stopImmediatePropagation();
                    nameInput.focus();
                    nameInput.style.borderColor = '#dc2626';
                    nameInput.style.boxShadow = '0 0 0 3px rgba(220,38,38,0.2)';
                    nameInput.scrollIntoView({ behavior: 'smooth', block: 'center' });
                    return;
                }

                // 2. Vérifier Adresse
                var addrInput = document.querySelector('input#billing_address_1, input[name="billing_address_1"], input#billing-address_1, input#shipping-address_1, input[autocomplete="address-line1"], input[autocomplete="street-address"]');
                if (addrInput && !addrInput.value.trim()) {
                    e.preventDefault(); e.stopImmediatePropagation();
                    addrInput.focus();
                    addrInput.style.borderColor = '#dc2626';
                    addrInput.style.boxShadow = '0 0 0 3px rgba(220,38,38,0.2)';
                    addrInput.scrollIntoView({ behavior: 'smooth', block: 'center' });
                    return;
                }

                // 3. Vérifier Téléphone (au moins 8 chiffres)
                var emptyPhone = null;
                var phoneInputs = document.querySelectorAll('input[type="tel"], input[autocomplete="tel"], input#phone, input#billing_phone, input#billing-phone, input#shipping-phone');
                phoneInputs.forEach(function(t) {
                    if (!emptyPhone && t.offsetParent !== null) {
                        var digits = (t.value || '').replace(/\D/g, '');
                        if (digits.length < 8) {
                            emptyPhone = t;
                        }
                    }
                });
                if (emptyPhone) {
                    e.preventDefault(); e.stopImmediatePropagation();
                    emptyPhone.focus();
                    emptyPhone.style.borderColor = '#dc2626';
                    emptyPhone.style.boxShadow = '0 0 0 3px rgba(220,38,38,0.2)';
                    emptyPhone.scrollIntoView({ behavior: 'smooth', block: 'center' });
                    return;
                }

                // Assurer la présence de l'email silencieusement
                var em = document.querySelector('input#billing_email, input[name="billing_email"], input[type="email"], input#email, input#billing-email');
                if (em) { em.value = 'client@sterimar.shop'; }

                // Remplir nom de famille silencieusement
                var lastNameInput = document.querySelector('input#billing_last_name, input[name="billing_last_name"], input#billing-last_name');
                if (lastNameInput && !lastNameInput.value) {
                    if (nameInput && nameInput.value.trim()) {
                        var parts = nameInput.value.trim().split(' ');
                        lastNameInput.value = parts.length > 1 ? parts.slice(1).join(' ') : parts[0];
                    } else {
                        lastNameInput.value = '.';
                    }
                }

                // ✅ Tous les champs requis sont remplis !
                // Donner un feedback visuel immédiat (aucun temps mort, le client voit que la commande s'envoie)
                var btnText = submitBtn.querySelector('.wc-block-components-button__text') || submitBtn;
                if (btnText && btnText.textContent.indexOf('Validation') === -1) {
                    btnText.textContent = 'Validation en cours...';
                }
                submitBtn.style.opacity = '0.85';

                // On laisse passer l'événement nativement à WooCommerce sans bloquer !
            });
        })();
        </script>
        <?php
    }
}
add_action( 'wp_footer', 'sterimar_checkout_client_script', 99 );

/**
 * Prevent WordPress from sending 404 status for theme static HTML templates.
 * Forces HTTP 200 OK so browsers, SEO crawlers and LiteSpeed Cache recognize and cache all subpages.
 */
add_action( 'template_redirect', function() {
    $request_uri = isset( $_SERVER['REQUEST_URI'] ) ? trim( (string) parse_url( $_SERVER['REQUEST_URI'], PHP_URL_PATH ), '/' ) : '';
    if ( function_exists( 'sterimar_resolve_static_template' ) && sterimar_resolve_static_template( $request_uri ) !== '' ) {
        status_header( 200 );
        global $wp_query;
        if ( isset( $wp_query ) ) {
            $wp_query->is_404 = false;
        }
    }
}, 1 );

/**
 * Ensure static HTML routes, aliases (/about/, /legal/, /privacy/, /terms/, /pricing/) and /boutique/ use index.php.
 */
add_filter( 'template_include', function( $template ) {
    $request_uri = isset( $_SERVER['REQUEST_URI'] ) ? trim( (string) parse_url( $_SERVER['REQUEST_URI'], PHP_URL_PATH ), '/' ) : '';
    if ( ( function_exists( 'sterimar_resolve_static_template' ) && $request_uri !== '' && sterimar_resolve_static_template( $request_uri ) !== '' ) ||
         ( function_exists( 'is_shop' ) && is_shop() ) ) {
        return get_template_directory() . '/index.php';
    }
    return $template;
}, 999 );

/**
 * --------------------------------------------------------------------------
 * Support des Prix Panier & Packs Stérimar™
 * --------------------------------------------------------------------------
 * Applique strictement et fidèlement les prix unitaires calculés par le panier.
 * La page validation des commandes affiche uniquement ces prix sans recalcul
 * ni réductions supplémentaires.
 */
add_action( 'woocommerce_before_calculate_totals', 'sterimar_apply_exact_cart_prices', 9999, 1 );
function sterimar_apply_exact_cart_prices( $cart ) {
    if ( is_admin() && ! defined( 'DOING_AJAX' ) ) {
        return;
    }
    foreach ( $cart->get_cart() as $cart_item_key => $cart_item ) {
        if ( isset( $cart_item['exact_price'] ) && floatval( $cart_item['exact_price'] ) > 0 ) {
            $price = floatval( $cart_item['exact_price'] );
            $cart_item['data']->set_price( $price );
            $cart_item['data']->set_regular_price( $price );
            $cart_item['data']->set_sale_price( '' );
        }
    }
}

add_filter( 'woocommerce_get_item_data', 'sterimar_display_pack_cart_item_meta', 10, 2 );
function sterimar_display_pack_cart_item_meta( $item_data, $cart_item ) {
    if ( ! empty( $cart_item['pack_name'] ) ) {
        $item_data[] = array(
            'key'   => __( 'Offre Pack', 'woocommerce' ),
            'value' => esc_html( $cart_item['pack_name'] ),
        );
    }
    return $item_data;
}

add_action( 'woocommerce_checkout_create_order_line_item', 'sterimar_save_pack_order_item_meta', 10, 4 );
function sterimar_save_pack_order_item_meta( $item, $cart_item_key, $values, $order ) {
    if ( ! empty( $values['pack_name'] ) ) {
        $item->add_meta_data( __( 'Offre Pack', 'woocommerce' ), $values['pack_name'] );
    }
}

/**
 * Supprimer l'extrait / description en gris des produits dans le récapitulatif Store API / WooCommerce Blocks
 */
add_filter( 'woocommerce_store_api_cart_item_response', function( $response, $item ) {
    if ( is_array( $response ) ) {
        $response['description'] = '';
        $response['short_description'] = '';
    }
    return $response;
}, 9999, 2 );

add_filter( 'woocommerce_product_get_description', function( $desc ) {
    if ( ( function_exists( 'is_checkout' ) && is_checkout() ) || ( defined( 'REST_REQUEST' ) && REST_REQUEST ) ) {
        return '';
    }
    return $desc;
}, 9999 );

add_filter( 'woocommerce_product_get_short_description', function( $desc ) {
    if ( ( function_exists( 'is_checkout' ) && is_checkout() ) || ( defined( 'REST_REQUEST' ) && REST_REQUEST ) ) {
        return '';
    }
    return $desc;
}, 9999 );

/**
 * ==========================================================================
 * AI AGENT READINESS & DISCOVERY SUITE (100/100 Compliance)
 * - SEP-1649 MCP Server Card (/.well-known/mcp/server-card.json) & /mcp JSON-RPC
 * - llms.txt & llms-full.txt (plain text, well-formed)
 * - Content-Signal directive in robots.txt & HTTP headers
 * - RFC 8288 HTTP Link headers on homepage & static templates
 * - HTTP Content Negotiation for Markdown (Accept: text/markdown & *.md)
 * - Clean route aliases (/about/, /legal/, /privacy/, /terms/, /pricing/)
 * - Disable incomplete AIOSEO Organization schema duplicate
 * ==========================================================================
 */

// Disable AIOSEO's incomplete default JSON-LD schema so our complete Organization/OnlineStore/Offer @graph is authoritative
add_filter( 'aioseo_schema_disable', '__return_true', 9999 );

// Disable LiteSpeed Cache "Guest Mode" forced JS window.location.reload(true) (guest.vary.php) which aborts headless browser & WebMCP agent renders, while keeping standard LiteSpeed page caching active
add_filter( 'litespeed_conf_guest', '__return_false', 9999 );
add_action( 'init', function() {
    if ( function_exists( 'do_action' ) ) {
        do_action( 'litespeed_conf_force', 'guest', false );
    }
    if ( get_option( 'litespeed.conf.guest' ) ) {
        update_option( 'litespeed.conf.guest', 0 );
    }
}, 1 );
add_filter( 'litespeed_buffer_after', function( $content ) {
    if ( is_string( $content ) && strpos( $content, 'guest.vary.php' ) !== false ) {
        $content = preg_replace( '/<script[^>]*>[^<]*guest\.vary\.php.*?<\/script>/is', '', $content );
    }
    return $content;
}, 9999 );

// Prevent WordPress from guessing/301-redirecting 404 URLs or redirecting static template aliases
add_filter( 'do_redirect_guess_404_permalink', '__return_false', 9999 );
add_filter( 'redirect_canonical', function( $redirect_url, $requested_url ) {
    $req = isset( $_SERVER['REQUEST_URI'] ) ? trim( (string) parse_url( $_SERVER['REQUEST_URI'], PHP_URL_PATH ), '/' ) : '';
    if ( $req !== '' && function_exists( 'sterimar_resolve_static_template' ) && sterimar_resolve_static_template( $req ) !== '' ) {
        return false;
    }
    return $redirect_url;
}, 9999, 2 );

/**
 * Resolve a clean request path (trimmed of leading/trailing slashes) to a theme static HTML template filename.
 * Returns '' if the path does not correspond to a valid static HTML page.
 *
 * @param string $clean_path Trimmed URL path without leading/trailing slash.
 * @return string HTML filename in theme directory, or '' if not matched.
 */
function sterimar_resolve_static_template( $clean_path ) {
    $clean_path = trim( (string) $clean_path, '/' );
    if ( $clean_path === '' || strtolower( $clean_path ) === 'index' || strtolower( $clean_path ) === 'index.html' ) {
        return 'index.html';
    }

    // Only single-segment paths map to static templates (prevents /foo/bar/contact soft-404s)
    if ( strpos( $clean_path, '/' ) !== false ) {
        return '';
    }

    $slug = strtolower( preg_replace( '/\.(html|md)$/i', '', $clean_path ) );

    $alias_map = array(
        'boutique'                  => 'boutique.html',
        'pricing'                   => 'boutique.html',
        'tarifs'                    => 'boutique.html',
        'about'                     => 'qui-sommes-nous.html',
        'a-propos'                  => 'qui-sommes-nous.html',
        'qui-sommes-nous'           => 'qui-sommes-nous.html',
        'contact'                   => 'contact.html',
        'legal'                     => 'mentions-legales.html',
        'mentions-legales'          => 'mentions-legales.html',
        'privacy'                   => 'politique-confidentialite.html',
        'privacy-policy'            => 'politique-confidentialite.html',
        'politique-confidentialite' => 'politique-confidentialite.html',
        'terms'                     => 'conditions-generales.html',
        'cgv'                       => 'conditions-generales.html',
        'conditions-generales'      => 'conditions-generales.html',
    );

    if ( isset( $alias_map[ $slug ] ) ) {
        return $alias_map[ $slug ];
    }

    $theme_dir = get_template_directory();
    $candidate = $slug . '.html';
    if ( preg_match( '/^[a-z0-9_\-]+\.html$/', $candidate ) && file_exists( $theme_dir . '/' . $candidate ) ) {
        return $candidate;
    }

    return '';
}

/**
 * Ensure LiteSpeed Web Server bypasses HTML page cache when an AI agent explicitly sends Accept: text/markdown.
 */
function sterimar_sync_agent_htaccess_rules() {
    if ( ! defined( 'ABSPATH' ) ) {
        return;
    }

    // Also keep root /public_html/llms.txt in sync with our rich Stérimar Tunisie llms.txt
    $theme_llms = get_template_directory() . '/llms.txt';
    $root_llms  = ABSPATH . 'llms.txt';
    if ( file_exists( $theme_llms ) && ( ! file_exists( $root_llms ) || is_writable( $root_llms ) ) && is_writable( ABSPATH ) ) {
        $desired_llms = @file_get_contents( $theme_llms );
        $current_llms = file_exists( $root_llms ) ? @file_get_contents( $root_llms ) : '';
        if ( is_string( $desired_llms ) && $desired_llms !== '' && $desired_llms !== $current_llms ) {
            @file_put_contents( $root_llms, $desired_llms, LOCK_EX );
        }
    }

    $htaccess_file = ABSPATH . '.htaccess';
    if ( ! file_exists( $htaccess_file ) || ! is_writable( $htaccess_file ) ) {
        return;
    }
    $current = @file_get_contents( $htaccess_file );
    if ( $current === false ) {
        return;
    }
    $marker_begin = '# BEGIN SterimarAgentReady';
    $marker_end   = '# END SterimarAgentReady';
    $rule_block   = $marker_begin . "\n"
        . "<IfModule mod_rewrite.c>\n"
        . "RewriteEngine On\n"
        . "RewriteCond %{HTTP_HOST} ^sterimar\\.shop$ [NC]\n"
        . "RewriteRule ^(.*)$ https://www.sterimar.shop/$1 [R=301,L]\n"
        . "RewriteCond %{HTTP_ACCEPT} text/x?-?markdown [NC]\n"
        . "RewriteRule .* - [E=Cache-Control:no-cache]\n"
        . "</IfModule>\n"
        . $marker_end . "\n\n";

    if ( strpos( $current, $marker_begin ) !== false ) {
        if ( get_option( 'sterimar_agent_htaccess_ver' ) === '3' ) {
            return;
        }
        $updated = preg_replace(
            '/' . preg_quote( $marker_begin, '/' ) . '.*?' . preg_quote( $marker_end, '/' ) . '\s*/s',
            $rule_block,
            $current,
            1
        );
    } else {
        $updated = $rule_block . $current;
    }

    if ( is_string( $updated ) && $updated !== $current ) {
        @file_put_contents( $htaccess_file, $updated, LOCK_EX );
    }
    update_option( 'sterimar_agent_htaccess_ver', '3', true );
}
add_action( 'init', 'sterimar_sync_agent_htaccess_rules', 1 );

/**
 * Emit RFC 8288 Link, Content-Signal, and Vary headers for HTML pages.
 *
 * @param string $page_file Resolved HTML template filename (e.g. 'index.html').
 */
function sterimar_emit_agent_discovery_headers( $page_file = 'index.html' ) {
    if ( headers_sent() ) {
        return;
    }
    $slug   = preg_replace( '/\.html$/i', '', basename( (string) $page_file ) );
    $md_url = ( $slug === '' || $slug === 'index' )
        ? 'https://www.sterimar.shop/index.md'
        : 'https://www.sterimar.shop/' . $slug . '.md';

    header( 'Content-Signal: search=yes, ai-input=yes, ai-train=no' );
    header( 'Vary: Accept, Accept-Encoding' );
    header(
        'Link: <https://www.sterimar.shop/llms.txt>; rel="llms-txt"; type="text/plain", '
        . '<https://www.sterimar.shop/llms.txt>; rel="service-doc"; type="text/markdown"; title="LLM Documentation", '
        . '<' . $md_url . '>; rel="alternate"; type="text/markdown"; title="Markdown Representation", '
        . '<https://www.sterimar.shop/.well-known/mcp/server-card.json>; rel="mcp-server-card"; type="application/json"',
        false
    );
}

/**
 * Check if the current HTTP request asks for a Markdown representation via Accept header, ?format=markdown, or .md extension.
 *
 * @param string $raw_path Raw URL path.
 * @return bool
 */
function sterimar_client_wants_markdown( $raw_path = '' ) {
    if ( preg_match( '/\.md$/i', (string) $raw_path ) ) {
        return true;
    }
    if ( isset( $_GET['format'] ) && in_array( strtolower( (string) $_GET['format'] ), array( 'markdown', 'md' ), true ) ) {
        return true;
    }
    $accept = isset( $_SERVER['HTTP_ACCEPT'] ) ? strtolower( (string) $_SERVER['HTTP_ACCEPT'] ) : '';
    if ( $accept === '' || ( strpos( $accept, 'text/markdown' ) === false && strpos( $accept, 'text/x-markdown' ) === false ) ) {
        return false;
    }

    $md_q   = 0.0;
    $html_q = 0.0;
    $parts  = explode( ',', $accept );
    foreach ( $parts as $part ) {
        $segments = explode( ';', trim( $part ) );
        $mime     = trim( $segments[0] );
        $q        = 1.0;
        for ( $i = 1, $len = count( $segments ); $i < $len; $i++ ) {
            if ( preg_match( '/^q\s*=\s*([0-9.]+)$/', trim( $segments[ $i ] ), $m ) ) {
                $q = floatval( $m[1] );
            }
        }
        if ( $mime === 'text/markdown' || $mime === 'text/x-markdown' ) {
            if ( $q > $md_q ) {
                $md_q = $q;
            }
        } elseif ( $mime === 'text/html' || $mime === 'application/xhtml+xml' ) {
            if ( $q > $html_q ) {
                $html_q = $q;
            }
        }
    }

    return ( $md_q > 0.0 && $md_q >= $html_q );
}

/**
 * Convert a theme static HTML template into a clean, token-efficient Markdown document for AI agents.
 *
 * @param string $page_file Template filename in theme directory.
 * @return string Markdown content.
 */
function sterimar_render_template_as_markdown( $page_file ) {
    $theme_dir = get_template_directory();

    // Rich curated Markdown for the homepage
    if ( $page_file === 'index.html' ) {
        return "# Stérimar Tunisie — Sprays Nasaux à l'Eau de Mer 100% Naturelle\n\n"
            . "> Boutique officielle Stérimar™ en Tunisie : solutions d'eau de mer 100% naturelle puisée en baie de Cancale (Bretagne) pour l'hygiène nasale quotidienne, le rhume, le nez bouché, la rhinite allergique et les soins bébé. Livraison rapide 24-48h partout en Tunisie avec paiement à la livraison (Cash on Delivery).\n\n"
            . "## Tarifs & Produits Populaires (Sans connexion requise)\n\n"
            . "- **[Stérimar Hygiène du Nez (100 ml)](https://www.sterimar.shop/produit-hygiene-du-nez/)** — **16.00 TND** *(au lieu de 21.50 TND)* : Spray isotonique enrichi en oligo-éléments marins, dès 3 ans et adulte. En stock.\n"
            . "- **[Stérimar Nez sujet aux Rhumes (100 ml)](https://www.sterimar.shop/produit-nez-sujet-aux-rhumes/)** — **16.00 TND** *(au lieu de 21.50 TND)* : Spray physiologique enrichi en soufre, prévention hivernale dès 3 ans et adulte. En stock.\n"
            . "- **[Stérimar Nez Bouché (100 ml)](https://www.sterimar.shop/produit-nez-bouche/)** — **16.00 TND** *(au lieu de 21.50 TND)* : Spray hypertonique enrichi en cuivre, décongestion rapide dès 3 ans et adulte. En stock.\n"
            . "- **[Stérimar Nez Allergique (100 ml)](https://www.sterimar.shop/produit-nez-allergique/)** — **16.00 TND** *(au lieu de 21.50 TND)* : Spray isotonique enrichi en manganèse, apaise les allergies dès 3 ans et adulte. En stock.\n"
            . "- **[Stérimar Hygiène du Nez Bébé (100 ml)](https://www.sterimar.shop/produit-hygiene-du-nez-bebe/)** — **16.00 TND** *(au lieu de 21.50 TND)* : Spray isotonique doux avec embout sécurité bébé (0 à 3 ans). En stock.\n"
            . "- **[Stérimar Nez Bouché Bébé (100 ml)](https://www.sterimar.shop/produit-nez-bouche-bebe/)** — **16.00 TND** *(au lieu de 21.50 TND)* : Spray hypertonique au cuivre avec embout sécurité bébé (dès 3 mois). En stock.\n\n"
            . "## Packs Promotionnels Famille\n\n"
            . "- **[Pack Famille Duo (Adulte + Bébé)](https://www.sterimar.shop/produit-pack-famille/)** — **28.80 TND** *(au lieu de 43.00 TND, remise -33%)* : 1x Hygiène du Nez Adulte 100 ml + 1x Hygiène Bébé 100 ml.\n"
            . "- **[Pack Hiver Serein Trio 3-en-1](https://www.sterimar.shop/produit-pack-hiver-serein/)** — **43.20 TND** *(au lieu de 64.50 TND, remise -33%)* : 1x Hygiène du Nez + 1x Nez sujet aux Rhumes + 1x Nez Bouché Bébé.\n"
            . "- **[Pack Ultime 7 Sprays — Offre Spéciale](https://www.sterimar.shop/offre-speciale/)** — **99.00 TND** *(livraison gratuite incluse)* : Gamme complète 7 sprays 100 ml.\n\n"
            . "## Livraison, Paiement & Service Client en Tunisie\n\n"
            . "- **Frais de livraison** : 7.00 TND partout en Tunisie — **Livraison gratuite dès 100.00 TND d'achat**.\n"
            . "- **Délai de livraison** : 24h à 48h ouvrées sur les 24 gouvernorats.\n"
            . "- **Paiement** : Paiement à la livraison en espèces (TND).\n"
            . "- **Distribution officielle** : Alfa Healthcare Tunisie — Zone Industrielle Mégrine, 2033 Mégrine, Ben Arous, Tunisie.\n"
            . "- **Téléphone** : +216 29 550 043 | **E-mail** : commercial@sterimar.shop\n\n"
            . "## Liens Essentiels\n\n"
            . "- [Boutique & Tarifs](https://www.sterimar.shop/boutique/)\n"
            . "- [À propos — Qui sommes-nous](https://www.sterimar.shop/about/)\n"
            . "- [Contact](https://www.sterimar.shop/contact/)\n"
            . "- [Mentions légales](https://www.sterimar.shop/legal/)\n"
            . "- [Politique de confidentialité](https://www.sterimar.shop/privacy/)\n"
            . "- [Conditions générales de vente](https://www.sterimar.shop/terms/)\n"
            . "- [Documentation LLM (llms.txt)](https://www.sterimar.shop/llms.txt)\n";
    }

    $full_path = $theme_dir . '/' . $page_file;
    if ( ! file_exists( $full_path ) ) {
        return "# Stérimar Tunisie\n";
    }

    $raw_html = (string) file_get_contents( $full_path );
    $title    = 'Stérimar Tunisie';
    $desc     = '';
    if ( preg_match( '/<title[^>]*>(.*?)<\/title>/is', $raw_html, $tm ) ) {
        $title = trim( html_entity_decode( wp_strip_all_tags( $tm[1] ), ENT_QUOTES | ENT_HTML5, 'UTF-8' ) );
    }
    if ( preg_match( '/<meta\s+name=["\']description["\']\s+content=["\'](.*?)["\']/is', $raw_html, $dm ) ) {
        $desc = trim( html_entity_decode( $dm[1], ENT_QUOTES | ENT_HTML5, 'UTF-8' ) );
    }

    // Extract <main> content if available
    if ( preg_match( '/<main[^>]*>(.*?)<\/main>/is', $raw_html, $mm ) ) {
        $body = $mm[1];
    } elseif ( preg_match( '/<body[^>]*>(.*?)<\/body>/is', $raw_html, $bm ) ) {
        $body = $bm[1];
    } else {
        $body = $raw_html;
    }

    // Remove scripts, styles, SVGs, nav, hidden modals
    $body = preg_replace( '/<(script|style|svg|noscript|nav|iframe)[^>]*>.*?<\/\1>/is', '', $body );

    // Convert links to absolute Markdown links
    $body = preg_replace_callback( '/<a\s+[^>]*href=["\']([^"\']+)["\'][^>]*>(.*?)<\/a>/is', function( $m ) {
        $href = trim( $m[1] );
        $text = trim( preg_replace( '/\s+/', ' ', html_entity_decode( wp_strip_all_tags( $m[2] ), ENT_QUOTES | ENT_HTML5, 'UTF-8' ) ) );
        if ( $text === '' || strpos( $href, 'javascript:' ) === 0 || $href === '#' ) {
            return $text;
        }
        if ( ! preg_match( '/^(https?:\/\/|mailto:|tel:)/i', $href ) ) {
            $clean = trim( preg_replace( '/\.html$/i', '', $href ), '/' );
            $href  = ( $clean === '' || $clean === 'index' )
                ? 'https://www.sterimar.shop/'
                : 'https://www.sterimar.shop/' . $clean . '/';
        }
        return '[' . $text . '](' . $href . ')';
    }, $body );

    // Convert headings, lists, paragraphs
    $body = preg_replace( '/<h1[^>]*>(.*?)<\/h1>/is', "\n\n# $1\n\n", $body );
    $body = preg_replace( '/<h2[^>]*>(.*?)<\/h2>/is', "\n\n## $1\n\n", $body );
    $body = preg_replace( '/<h3[^>]*>(.*?)<\/h3>/is', "\n\n### $1\n\n", $body );
    $body = preg_replace( '/<h4[^>]*>(.*?)<\/h4>/is', "\n\n#### $1\n\n", $body );
    $body = preg_replace( '/<li[^>]*>(.*?)<\/li>/is', "\n- $1", $body );
    $body = preg_replace( '/<\/(p|div|section|article|tr)>/i', "\n\n", $body );
    $body = preg_replace( '/<br\s*\/?>/i', "\n", $body );

    $text = html_entity_decode( wp_strip_all_tags( $body ), ENT_QUOTES | ENT_HTML5, 'UTF-8' );
    $lines = explode( "\n", $text );
    $clean_lines = array();
    foreach ( $lines as $line ) {
        $trimmed = trim( preg_replace( '/[ \t]+/', ' ', $line ) );
        $clean_lines[] = $trimmed;
    }
    $md_body = preg_replace( "/\n{3,}/", "\n\n", trim( implode( "\n", $clean_lines ) ) );

    $out = '# ' . $title . "\n\n";
    if ( $desc !== '' ) {
        $out .= '> ' . $desc . "\n\n";
    }
    if ( stripos( $md_body, '# ' . $title ) === 0 ) {
        $md_body = trim( substr( $md_body, strlen( '# ' . $title ) ) );
    }
    $out .= $md_body . "\n";
    return $out;
}

/**
 * Product catalog dataset shared by the MCP JSON-RPC endpoint.
 *
 * @return array
 */
function sterimar_get_mcp_catalog_data() {
    return array(
        array(
            'id'            => 'hygiene-du-nez',
            'wc_id'         => 18,
            'name'          => 'Stérimar Hygiène du Nez',
            'volume'        => '100ml',
            'category'      => 'hygiene',
            'formulation'   => 'Isotonique • Oligo-éléments marins',
            'audience'      => 'Adulte & Enfant dès 3 ans',
            'price'         => 16.00,
            'regular_price' => 21.50,
            'currency'      => 'TND',
            'availability'  => 'in_stock',
            'url'           => 'https://www.sterimar.shop/produit-hygiene-du-nez/',
        ),
        array(
            'id'            => 'nez-sujet-aux-rhumes',
            'wc_id'         => 25,
            'name'          => 'Stérimar Nez sujet aux Rhumes',
            'volume'        => '100ml',
            'category'      => 'rhume',
            'formulation'   => 'Isotonique • Soufre',
            'audience'      => 'Adulte & Enfant dès 3 ans',
            'price'         => 16.00,
            'regular_price' => 21.50,
            'currency'      => 'TND',
            'availability'  => 'in_stock',
            'url'           => 'https://www.sterimar.shop/produit-nez-sujet-aux-rhumes/',
        ),
        array(
            'id'            => 'nez-bouche',
            'wc_id'         => 36,
            'name'          => 'Stérimar Nez Bouché',
            'volume'        => '100ml',
            'category'      => 'rhume',
            'formulation'   => 'Hypertonique • Cuivre',
            'audience'      => 'Adulte & Enfant dès 3 ans',
            'price'         => 16.00,
            'regular_price' => 21.50,
            'currency'      => 'TND',
            'availability'  => 'in_stock',
            'url'           => 'https://www.sterimar.shop/produit-nez-bouche/',
        ),
        array(
            'id'            => 'nez-allergique',
            'wc_id'         => 35,
            'name'          => 'Stérimar Nez Allergique',
            'volume'        => '100ml',
            'category'      => 'allergie',
            'formulation'   => 'Isotonique • Manganèse',
            'audience'      => 'Adulte & Enfant dès 3 ans',
            'price'         => 16.00,
            'regular_price' => 21.50,
            'currency'      => 'TND',
            'availability'  => 'in_stock',
            'url'           => 'https://www.sterimar.shop/produit-nez-allergique/',
        ),
        array(
            'id'            => 'hygiene-du-nez-bebe',
            'wc_id'         => 32,
            'name'          => 'Stérimar Hygiène du Nez Bébé',
            'volume'        => '100ml',
            'category'      => 'bebe',
            'formulation'   => 'Isotonique • Embout sécurité bébé',
            'audience'      => 'Nourrisson & Bébé de 0 à 3 ans',
            'price'         => 16.00,
            'regular_price' => 21.50,
            'currency'      => 'TND',
            'availability'  => 'in_stock',
            'url'           => 'https://www.sterimar.shop/produit-hygiene-du-nez-bebe/',
        ),
        array(
            'id'            => 'nez-bouche-bebe',
            'wc_id'         => 34,
            'name'          => 'Stérimar Nez Bouché Bébé',
            'volume'        => '100ml',
            'category'      => 'bebe',
            'formulation'   => 'Hypertonique • Cuivre • Embout sécurité bébé',
            'audience'      => 'Bébé dès 3 mois à 3 ans',
            'price'         => 16.00,
            'regular_price' => 21.50,
            'currency'      => 'TND',
            'availability'  => 'in_stock',
            'url'           => 'https://www.sterimar.shop/produit-nez-bouche-bebe/',
        ),
        array(
            'id'            => 'pack-famille',
            'wc_id'         => 7,
            'name'          => 'Pack Famille (Adulte + Bébé)',
            'volume'        => '2 x 100ml',
            'category'      => 'packs',
            'formulation'   => '1x Hygiène du Nez Adulte + 1x Hygiène Bébé',
            'audience'      => 'Toute la famille',
            'price'         => 28.80,
            'regular_price' => 43.00,
            'currency'      => 'TND',
            'availability'  => 'in_stock',
            'url'           => 'https://www.sterimar.shop/produit-pack-famille/',
        ),
        array(
            'id'            => 'pack-hiver-serein',
            'wc_id'         => 8,
            'name'          => 'Pack Hiver Serein (Trio 3-en-1)',
            'volume'        => '3 x 100ml',
            'category'      => 'packs',
            'formulation'   => '1x Hygiène du Nez + 1x Nez sujet aux Rhumes + 1x Nez Bouché Bébé',
            'audience'      => 'Toute la famille',
            'price'         => 43.20,
            'regular_price' => 64.50,
            'currency'      => 'TND',
            'availability'  => 'in_stock',
            'url'           => 'https://www.sterimar.shop/produit-pack-hiver-serein/',
        ),
        array(
            'id'            => 'pack-ultime-7-sprays',
            'wc_id'         => 9,
            'name'          => 'Pack Ultime 7 Sprays (Livraison Gratuite)',
            'volume'        => '7 x 100ml',
            'category'      => 'packs',
            'formulation'   => 'Gamme complète 7 sprays Stérimar 100ml',
            'audience'      => 'Toute la famille',
            'price'         => 99.00,
            'regular_price' => 150.50,
            'currency'      => 'TND',
            'availability'  => 'in_stock',
            'url'           => 'https://www.sterimar.shop/offre-speciale/',
        ),
    );
}

/**
 * Handle Streamable-HTTP MCP requests on /mcp (JSON-RPC 2.0).
 */
function sterimar_handle_mcp_endpoint() {
    header( 'Access-Control-Allow-Origin: *' );
    header( 'Access-Control-Allow-Methods: GET, POST, OPTIONS' );
    header( 'Access-Control-Allow-Headers: Content-Type, Accept, Authorization, Mcp-Session-Id' );
    header( 'X-LiteSpeed-Cache-Control: no-cache' );
    header( 'Cache-Control: no-store, no-cache, must-revalidate' );

    $method = isset( $_SERVER['REQUEST_METHOD'] ) ? strtoupper( (string) $_SERVER['REQUEST_METHOD'] ) : 'GET';
    if ( $method === 'OPTIONS' ) {
        status_header( 204 );
        exit;
    }

    if ( $method === 'GET' ) {
        status_header( 200 );
        header( 'Content-Type: application/json; charset=UTF-8' );
        $card_file = get_template_directory() . '/mcp-server-card.json';
        if ( file_exists( $card_file ) ) {
            echo file_get_contents( $card_file );
        } else {
            echo wp_json_encode( array( 'name' => 'sterimar-tunisie-mcp', 'version' => '1.0.0' ) );
        }
        exit;
    }

    status_header( 200 );
    header( 'Content-Type: application/json; charset=UTF-8' );

    $raw_body = (string) file_get_contents( 'php://input' );
    $payload  = json_decode( $raw_body, true );
    if ( ! is_array( $payload ) || empty( $payload['method'] ) ) {
        echo wp_json_encode( array(
            'jsonrpc' => '2.0',
            'id'      => isset( $payload['id'] ) ? $payload['id'] : null,
            'error'   => array( 'code' => -32600, 'message' => 'Invalid JSON-RPC request' ),
        ) );
        exit;
    }

    $rpc_method = (string) $payload['method'];
    $rpc_id     = isset( $payload['id'] ) ? $payload['id'] : null;
    $params     = isset( $payload['params'] ) && is_array( $payload['params'] ) ? $payload['params'] : array();

    if ( strpos( $rpc_method, 'notifications/' ) === 0 ) {
        status_header( 202 );
        exit;
    }

    switch ( $rpc_method ) {
        case 'initialize':
            $result = array(
                'protocolVersion' => '2025-06-18',
                'capabilities'    => array(
                    'tools'     => array( 'listChanged' => false ),
                    'resources' => array( 'subscribe' => false, 'listChanged' => false ),
                    'prompts'   => array( 'listChanged' => false ),
                ),
                'serverInfo'      => array(
                    'name'    => 'sterimar-tunisie-mcp',
                    'title'   => 'Stérimar Tunisie Official Store MCP Server',
                    'version' => '1.0.0',
                ),
            );
            break;

        case 'ping':
            $result = new stdClass();
            break;

        case 'tools/list':
            $result = array(
                'tools' => array(
                    array(
                        'name'        => 'list_products',
                        'description' => 'Liste les sprays nasaux et packs Stérimar disponibles en Tunisie avec leurs prix en TND.',
                        'inputSchema' => array(
                            'type'       => 'object',
                            'properties' => array(
                                'category' => array(
                                    'type'        => 'string',
                                    'description' => 'Catégorie optionnelle : all, hygiene, rhume, allergie, bebe, packs',
                                ),
                            ),
                        ),
                    ),
                    array(
                        'name'        => 'get_product_details',
                        'description' => 'Retourne les détails, prix TND et lien de commande pour un produit Stérimar.',
                        'inputSchema' => array(
                            'type'       => 'object',
                            'properties' => array(
                                'id' => array( 'type' => 'string', 'description' => 'Identifiant produit (ex: hygiene-du-nez, pack-famille)' ),
                            ),
                            'required'   => array( 'id' ),
                        ),
                    ),
                    array(
                        'name'        => 'get_store_info',
                        'description' => 'Retourne les coordonnées officielles Stérimar Tunisie, frais et délais de livraison.',
                        'inputSchema' => array(
                            'type'       => 'object',
                            'properties' => new stdClass(),
                        ),
                    ),
                ),
            );
            break;

        case 'tools/call':
            $tool_name = isset( $params['name'] ) ? (string) $params['name'] : '';
            $args      = isset( $params['arguments'] ) && is_array( $params['arguments'] ) ? $params['arguments'] : array();
            $catalog   = sterimar_get_mcp_catalog_data();

            if ( $tool_name === 'list_products' ) {
                $cat = isset( $args['category'] ) ? strtolower( trim( (string) $args['category'] ) ) : 'all';
                if ( $cat !== '' && $cat !== 'all' ) {
                    $catalog = array_values( array_filter( $catalog, function( $p ) use ( $cat ) {
                        return $p['category'] === $cat;
                    } ) );
                }
                $result = array(
                    'content' => array(
                        array( 'type' => 'text', 'text' => wp_json_encode( $catalog, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT ) ),
                    ),
                );
            } elseif ( $tool_name === 'get_product_details' ) {
                $pid   = isset( $args['id'] ) ? strtolower( trim( (string) $args['id'] ) ) : '';
                $found = null;
                foreach ( $catalog as $p ) {
                    if ( $p['id'] === $pid || stripos( $p['name'], $pid ) !== false ) {
                        $found = $p;
                        break;
                    }
                }
                $result = array(
                    'content' => array(
                        array(
                            'type' => 'text',
                            'text' => $found
                                ? wp_json_encode( $found, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT )
                                : 'Produit introuvable. Utilisez list_products pour voir tous les identifiants.',
                        ),
                    ),
                );
            } else {
                $store_info = array(
                    'name'          => 'Stérimar Tunisie',
                    'legalName'     => 'Alfa Healthcare Tunisie',
                    'url'           => 'https://www.sterimar.shop/',
                    'telephone'     => '+216 29 550 043',
                    'email'         => 'commercial@sterimar.shop',
                    'address'       => 'Zone Industrielle Mégrine, 2033 Mégrine, Ben Arous, Tunisie',
                    'currency'      => 'TND',
                    'shippingFee'   => 7.00,
                    'freeShipping'  => 100.00,
                    'deliveryDelay' => '24-48h ouvrées partout en Tunisie',
                    'paymentMethod' => 'Paiement à la livraison (Cash on Delivery)',
                );
                $result = array(
                    'content' => array(
                        array( 'type' => 'text', 'text' => wp_json_encode( $store_info, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT ) ),
                    ),
                );
            }
            break;

        case 'resources/list':
            $result = array(
                'resources' => array(
                    array(
                        'uri'         => 'https://www.sterimar.shop/llms.txt',
                        'name'        => 'Stérimar Tunisie LLM Index',
                        'description' => 'Résumé structuré de la boutique, des produits et des liens essentiels.',
                        'mimeType'    => 'text/plain',
                    ),
                    array(
                        'uri'         => 'https://www.sterimar.shop/llms-full.txt',
                        'name'        => 'Stérimar Tunisie Full Catalog & Pricing',
                        'description' => 'Grille tarifaire complète en TND, compositions et informations de livraison.',
                        'mimeType'    => 'text/plain',
                    ),
                ),
            );
            break;

        case 'resources/read':
            $uri  = isset( $params['uri'] ) ? (string) $params['uri'] : 'https://www.sterimar.shop/llms.txt';
            $file = ( strpos( $uri, 'llms-full' ) !== false ) ? 'llms-full.txt' : 'llms.txt';
            $text = file_exists( get_template_directory() . '/' . $file )
                ? (string) file_get_contents( get_template_directory() . '/' . $file )
                : '';
            $result = array(
                'contents' => array(
                    array(
                        'uri'      => $uri,
                        'mimeType' => 'text/plain',
                        'text'     => $text,
                    ),
                ),
            );
            break;

        case 'prompts/list':
            $result = array( 'prompts' => array() );
            break;

        default:
            echo wp_json_encode( array(
                'jsonrpc' => '2.0',
                'id'      => $rpc_id,
                'error'   => array( 'code' => -32601, 'message' => 'Method not found: ' . $rpc_method ),
            ) );
            exit;
    }

    echo wp_json_encode( array(
        'jsonrpc' => '2.0',
        'id'      => $rpc_id,
        'result'  => $result,
    ), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES );
    exit;
}

/**
 * Filter WordPress dynamic robots.txt output to always include Content-Signal and AI discovery directives.
 */
add_filter( 'robots_txt', function( $output, $public ) {
    $robots_file = get_template_directory() . '/robots.txt';
    if ( file_exists( $robots_file ) ) {
        return (string) file_get_contents( $robots_file );
    }
    return "User-agent: *\nContent-Signal: search=yes, ai-input=yes, ai-train=no\nAllow: /\nSitemap: https://www.sterimar.shop/sitemap.xml\n";
}, 999999, 2 );

/**
 * Primary early router for AI Agent endpoints, robots.txt, llms.txt, SEP-1649 MCP Server Card, and Markdown content negotiation.
 */
function sterimar_agent_readiness_router() {
    if ( is_admin() || defined( 'DOING_AJAX' ) || defined( 'DOING_CRON' ) ) {
        return;
    }

    $raw_path   = isset( $_SERVER['REQUEST_URI'] ) ? (string) parse_url( $_SERVER['REQUEST_URI'], PHP_URL_PATH ) : '/';
    $clean_path = trim( $raw_path, '/' );
    $lower_path = strtolower( $clean_path );
    $theme_dir  = get_template_directory();

    // 1. robots.txt with Content-Signal
    if ( $lower_path === 'robots.txt' ) {
        status_header( 200 );
        header( 'Content-Type: text/plain; charset=UTF-8' );
        header( 'Content-Signal: search=yes, ai-input=yes, ai-train=no' );
        header( 'Cache-Control: public, max-age=300' );
        echo file_get_contents( $theme_dir . '/robots.txt' );
        exit;
    }

    // 2. llms.txt and llms-full.txt (plain text)
    if ( $lower_path === 'llms.txt' || $lower_path === '.well-known/llms.txt' ) {
        status_header( 200 );
        header( 'Content-Type: text/plain; charset=UTF-8' );
        header( 'Content-Signal: search=yes, ai-input=yes, ai-train=no' );
        header( 'Access-Control-Allow-Origin: *' );
        header( 'Cache-Control: public, max-age=300' );
        echo file_get_contents( $theme_dir . '/llms.txt' );
        exit;
    }

    if ( $lower_path === 'llms-full.txt' || $lower_path === '.well-known/llms-full.txt' ) {
        status_header( 200 );
        header( 'Content-Type: text/plain; charset=UTF-8' );
        header( 'Content-Signal: search=yes, ai-input=yes, ai-train=no' );
        header( 'Access-Control-Allow-Origin: *' );
        header( 'Cache-Control: public, max-age=300' );
        echo file_get_contents( $theme_dir . '/llms-full.txt' );
        exit;
    }

    // 3. SEP-1649 MCP Server Card (/.well-known/mcp/server-card.json & /.well-known/mcp.json)
    if ( $lower_path === '.well-known/mcp/server-card.json' || $lower_path === '.well-known/mcp.json' ) {
        if ( isset( $_SERVER['REQUEST_METHOD'] ) && strtoupper( $_SERVER['REQUEST_METHOD'] ) === 'OPTIONS' ) {
            header( 'Access-Control-Allow-Origin: *' );
            header( 'Access-Control-Allow-Methods: GET, HEAD, OPTIONS' );
            status_header( 204 );
            exit;
        }
        status_header( 200 );
        header( 'Content-Type: application/json; charset=UTF-8' );
        header( 'Content-Signal: search=yes, ai-input=yes, ai-train=no' );
        header( 'Access-Control-Allow-Origin: *' );
        header( 'Cache-Control: public, max-age=300' );
        echo file_get_contents( $theme_dir . '/mcp-server-card.json' );
        exit;
    }

    // 4. /.well-known/ai-catalog.json and /.well-known/ard.json
    if ( $lower_path === '.well-known/ai-catalog.json' || $lower_path === 'ai-catalog.json' ) {
        status_header( 200 );
        header( 'Content-Type: application/json; charset=UTF-8' );
        header( 'Access-Control-Allow-Origin: *' );
        header( 'Cache-Control: public, max-age=300' );
        echo file_get_contents( $theme_dir . '/ai-catalog.json' );
        exit;
    }

    if ( $lower_path === '.well-known/ard.json' || $lower_path === 'ard.json' ) {
        status_header( 200 );
        header( 'Content-Type: application/json; charset=UTF-8' );
        header( 'Access-Control-Allow-Origin: *' );
        header( 'Cache-Control: public, max-age=300' );
        echo file_get_contents( $theme_dir . '/ard.json' );
        exit;
    }

    // 5. Live MCP Streamable-HTTP Endpoint (/mcp)
    if ( $lower_path === 'mcp' ) {
        sterimar_handle_mcp_endpoint();
    }

    // 6. On-demand Markdown representation (Accept: text/markdown, ?format=markdown, or *.md)
    if ( sterimar_client_wants_markdown( $raw_path ) ) {
        // Do not hijack POST submissions (checkout/contact/orders)
        $req_method = isset( $_SERVER['REQUEST_METHOD'] ) ? strtoupper( (string) $_SERVER['REQUEST_METHOD'] ) : 'GET';
        if ( $req_method !== 'GET' && $req_method !== 'HEAD' ) {
            return;
        }

        $resolved_html = sterimar_resolve_static_template( $clean_path );
        if ( $resolved_html !== '' ) {
            $md = sterimar_render_template_as_markdown( $resolved_html );
            $approx_tokens = max( 1, (int) ceil( strlen( $md ) / 4 ) );
            status_header( 200 );
            header( 'Content-Type: text/markdown; charset=UTF-8' );
            header( 'Content-Signal: search=yes, ai-input=yes, ai-train=no' );
            header( 'Vary: Accept, Accept-Encoding' );
            header( 'x-markdown-tokens: ' . $approx_tokens );
            header( 'X-LiteSpeed-Cache-Control: no-cache' );
            header( 'Cache-Control: public, max-age=300' );
            sterimar_emit_agent_discovery_headers( $resolved_html );
            echo $md;
            exit;
        }

        // If client explicitly requested a non-existent *.md path, return a genuine 404 in Markdown
        if ( preg_match( '/\.md$/i', $raw_path ) ) {
            status_header( 404 );
            header( 'Content-Type: text/markdown; charset=UTF-8' );
            header( 'X-LiteSpeed-Cache-Control: no-cache' );
            header( 'Cache-Control: no-store, no-cache, must-revalidate' );
            echo "# 404 — Page introuvable\n\nLa ressource demandée n'existe pas sur [Stérimar Tunisie](https://www.sterimar.shop/).\n";
            exit;
        }
    }
}
add_action( 'init', 'sterimar_agent_readiness_router', 0 );



