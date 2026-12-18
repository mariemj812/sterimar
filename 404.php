<?php
/**
 * 404 Template - Stérimar Theme
 * Returns a genuine HTTP 404 Not Found status code for missing pages (AI Agent & SEO compliant).
 *
 * @package Sterimar
 */

global $wp_query;
if ( isset( $wp_query ) && is_object( $wp_query ) ) {
    $wp_query->set_404();
}

status_header( 404 );
nocache_headers();
header( 'X-LiteSpeed-Cache-Control: no-cache' );
header( 'Content-Signal: search=yes, ai-input=yes, ai-train=no' );
header( 'Vary: Accept, Accept-Encoding' );

if ( function_exists( 'sterimar_client_wants_markdown' ) && sterimar_client_wants_markdown() ) {
    header( 'Content-Type: text/markdown; charset=UTF-8' );
    echo "# 404 — Page introuvable\n\nLa page demandée n'existe pas sur [Stérimar Tunisie](https://www.sterimar.shop/).\n\n- [Retour à l'accueil](https://www.sterimar.shop/)\n- [Consulter la boutique](https://www.sterimar.shop/boutique/)\n- [Documentation LLM (llms.txt)](https://www.sterimar.shop/llms.txt)\n";
    exit;
}

header( 'Content-Type: text/html; charset=UTF-8' );
$theme_uri = untrailingslashit( get_template_directory_uri() );
$theme_uri = str_replace( '://sterimar.shop/', '://www.sterimar.shop/', $theme_uri );
$home_url  = home_url( '/' );
?>
<!DOCTYPE html>
<html lang="fr-TN">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="robots" content="noindex, follow">
    <title>404 — Page introuvable | Stérimar™ Tunisie</title>
    <link rel="stylesheet" href="<?php echo esc_url( $theme_uri . '/style.min.css?v=39' ); ?>">
    <link rel="icon" href="<?php echo esc_url( $theme_uri . '/favicon-32x32.png' ); ?>" sizes="32x32">
</head>
<body>
    <nav class="navbar" id="navbar" role="navigation" aria-label="Menu principal">
        <div class="nav-container">
            <a href="<?php echo esc_url( $home_url ); ?>" class="nav-logo" aria-label="Stérimar Tunisie - Accueil">
                <img src="<?php echo esc_url( $theme_uri . '/logo.webp' ); ?>" alt="Stérimar Tunisie Logo" class="logo-img" width="168" height="100">
                <span class="logo-slogan">Mieux respirer, c'est mieux vivre</span>
            </a>
            <div class="nav-links" id="nav-links">
                <a href="<?php echo esc_url( $home_url ); ?>" class="nav-link">Accueil</a>
                <a href="<?php echo esc_url( trailingslashit( $home_url ) . 'boutique/' ); ?>" class="nav-link">Boutique</a>
                <a href="<?php echo esc_url( trailingslashit( $home_url ) . 'offre-speciale/' ); ?>" class="nav-link">Offre Spéciale</a>
                <a href="<?php echo esc_url( trailingslashit( $home_url ) . 'qui-sommes-nous/' ); ?>" class="nav-link">Qui sommes-nous</a>
                <a href="<?php echo esc_url( trailingslashit( $home_url ) . 'contact/' ); ?>" class="nav-link">Contact</a>
            </div>
        </div>
    </nav>

    <main id="main-content" style="min-height: 62vh; display: flex; align-items: center; justify-content: center; padding: 6rem 1.5rem 4rem; text-align: center; background: linear-gradient(180deg, #F8FAFC 0%, #EFF6FF 100%);">
        <div style="max-width: 560px; background: #ffffff; padding: 3rem 2rem; border-radius: 20px; box-shadow: 0 12px 32px rgba(0, 119, 182, 0.08); border: 1px solid #E2E8F0;">
            <span style="display: inline-block; padding: 0.4rem 1rem; border-radius: 999px; background: rgba(0, 119, 182, 0.1); color: #0077B6; font-weight: 700; font-size: 0.9rem; margin-bottom: 1rem;">Erreur 404</span>
            <h1 style="font-size: 2rem; color: #0F172A; margin-bottom: 0.75rem;">Page introuvable</h1>
            <p style="color: #475569; font-size: 1rem; line-height: 1.6; margin-bottom: 2rem;">La page que vous recherchez n'existe pas ou a été déplacée. Retrouvez toute la gamme officielle Stérimar™ Tunisie depuis notre accueil ou notre boutique.</p>
            <div style="display: flex; gap: 1rem; justify-content: center; flex-wrap: wrap;">
                <a href="<?php echo esc_url( $home_url ); ?>" class="btn btn-primary">Retour à l'accueil</a>
                <a href="<?php echo esc_url( trailingslashit( $home_url ) . 'boutique/' ); ?>" class="btn" style="border: 1.5px solid #0077B6; color: #0077B6;">Voir la boutique</a>
            </div>
        </div>
    </main>

    <footer class="footer" id="footer">
        <div class="container">
            <div class="footer-bottom">
                <p>© 2026 Stérimar™ Tunisie — Tous droits réservés. Dispositif médical.</p>
            </div>
        </div>
    </footer>
</body>
</html>
