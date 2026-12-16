<?php
/**
 * SEO & Schema Markup Module - Nexus Commerce
 *
 * Auto-detects external SEO plugins, generates JSON-LD structured data,
 * outputs Open Graph / Twitter Card fallbacks, and provides breadcrumb shortcodes.
 *
 * @package Nexus_Commerce
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit; // Exit if accessed directly.
}

/**
 * Detect whether external SEO plugins are active.
 *
 * @return array Keys: 'yoast', 'rank_math', 'external_seo_active'.
 */
function nxc_detect_external_seo() {
    $yoast = defined( 'WPSEO_VERSION' );
    // NB: la costante di Rank Math è RANK_MATH_VERSION (non "RANKMath_...").
    $rank_math = defined( 'RANK_MATH_VERSION' )
        || class_exists( 'RankMath' )
        || ( defined( 'WP_PLUGIN_DIR' ) && file_exists( WP_PLUGIN_DIR . '/seo-by-rank-math/rank-math.php' ) );

    return array(
        'yoast'          => $yoast,
        'rank_math'      => $rank_math,
        'external_seo'   => $yoast || $rank_math,
    );
}

/**
 * Disable WooCommerce native structured data output.
 * Called when the theme emits its own Product JSON-LD to avoid duplicates.
 */
function nxc_disable_woo_structured_data() {
    if ( ! function_exists( 'WC' ) || ! WC()->structured_data ) {
        return;
    }
    remove_action( 'wp_footer', array( WC()->structured_data, 'output_structured_data' ), 10 );
    add_filter( 'woocommerce_structured_data_product', '__return_empty_array', 99 );
}

/**
 * Enforce WordPress schema when no external SEO plugin overrides it,
 * or supplement when the plugin leaves sections empty.
 */
function nxc_enqueue_schema() {
    $seo = nxc_detect_external_seo();

    if ( ! $seo['external_seo'] ) {
        // No external SEO: disable WooCommerce native structured data and emit everything.
        nxc_disable_woo_structured_data();
        nxc_output_schema();
        nxc_output_seo_meta();
        return;
    }

    // External SEO active: only inject what the plugin does NOT handle.
    nxc_output_schema_fallback( $seo );
}
add_action( 'wp_head', 'nxc_enqueue_schema', 1 );

/**
 * Output JSON-LD structured data (Organization, WebSite, Product, BreadcrumbList).
 */
function nxc_output_schema() {
    $schema = nxc_build_schema();

    if ( empty( $schema ) ) {
        return;
    }

    foreach ( $schema as $item ) {
        printf(
            '<script type="application/ld+json">%s</script>' . "\n",
            wp_json_encode( $item, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_HEX_TAG )
        );
    }
}

/**
 * Build the complete schema array for the current page context.
 *
 * @return array[] Array of schema objects.
 */
function nxc_build_schema() {
    $schema = array();

    // --- Organization (always) ---
    $schema[] = nxc_schema_organization();

    // --- WebSite + SearchAction (homepage only) ---
    if ( is_front_page() && is_home() ) {
        $schema[] = nxc_schema_website();
    }

    // --- Product (single product page). ---
    // NB: nxc_build_schema() è chiamata solo da nxc_output_schema(), che
    // viene eseguito SOLO quando non c'è SEO esterno attivo: qui non esiste
    // (e non va usato) alcun $seo — la referenza originale era a variabile
    // indefinita (ramo morto + warning PHP).
    if ( nxc_is_product_page() ) {
        $product_schema = nxc_schema_product();
        if ( ! empty( $product_schema ) ) {
            $schema[] = $product_schema;
        }
    }

    // --- BreadcrumbList (every page) ---
    $breadcrumb = nxc_schema_breadcrumbs();
    if ( ! empty( $breadcrumb ) ) {
        $schema[] = $breadcrumb;
    }

    return $schema;
}

/**
 * Build Organization schema.
 *
 * @return array Organization schema object.
 */
function nxc_schema_organization() {
    // Campi admin "Brand & Informazioni Aziendali" (option nxc_general_settings):
    // ragione sociale → name, logo URL → logo, telefono/email → ContactPoint.
    $general = get_option( 'nxc_general_settings', array() );
    if ( ! is_array( $general ) ) {
        $general = array();
    }

    $name = isset( $general['social_business_name'] ) ? trim( (string) $general['social_business_name'] ) : '';
    if ( '' === $name ) {
        $name = wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES );
    }

    $logo = isset( $general['social_logo_url'] ) ? trim( (string) $general['social_logo_url'] ) : '';
    if ( '' === $logo ) {
        $logo_id = get_theme_mod( 'custom_logo' );
        $logo    = $logo_id ? wp_get_attachment_image_url( $logo_id, 'full' ) : '';
    }

    // Fallback: site icon or home URL.
    if ( ! $logo ) {
        $icon_id = get_theme_mod( 'site_icon' );
        $logo    = $icon_id ? wp_get_attachment_image_url( $icon_id, 'full' ) : esc_url( home_url( '/' ) );
    }

    $contact = array(
        '@type'          => 'ContactPoint',
        'contactType'    => 'customer service',
        'url'            => esc_url( home_url( '/contact/' ) ),
        'availableLanguage' => array(
            array(
                '@type'       => 'Language',
                'name'        => esc_html__( 'Italian', 'nexus-commerce' ),
                'alternateName' => 'it',
            ),
        ),
    );

    // Telefono/email assistenza (già sanitizzati in fase di salvataggio).
    $phone = isset( $general['social_phone'] ) ? trim( (string) $general['social_phone'] ) : '';
    $email = isset( $general['social_email'] ) ? trim( (string) $general['social_email'] ) : '';
    if ( '' !== $phone ) {
        $contact['telephone'] = $phone;
    }
    if ( '' !== $email ) {
        $contact['email'] = $email;
    }

    $org = array(
        '@context'    => 'https://schema.org',
        '@type'       => 'Organization',
        'name'        => $name,
        'url'         => esc_url( home_url( '/' ) ),
        'logo'        => esc_url( $logo ),
        'sameAs'      => nxc_get_social_profiles(),
        'contactPoint' => array( $contact ),
    );

    return $org;
}

/**
 * Retrieve configured social profile URLs for sameAs.
 *
 * @return string[]
 */
function nxc_get_social_profiles() {
    $profiles = array();

    // Fonte autoritativa: campi admin "Brand & Informazioni Aziendali"
    // (option nxc_general_settings, chiavi social_facebook, social_twitter, ...).
    $general = get_option( 'nxc_general_settings', array() );
    if ( ! is_array( $general ) ) {
        $general = array();
    }

    $fields = array( 'facebook', 'twitter', 'instagram', 'linkedin', 'youtube' );

    foreach ( $fields as $key ) {
        $url = isset( $general[ 'social_' . $key ] ) ? trim( (string) $general[ 'social_' . $key ] ) : '';
        // Fallback retrocompatibilità: theme mod omonimo (mai popolato dall'admin,
        // ma impostabile via codice da installazioni esistenti).
        if ( '' === $url ) {
            $url = (string) get_theme_mod( 'nxc_social_' . $key, '' );
        }
        if ( $url ) {
            $profiles[] = esc_url( $url );
        }
    }

    return $profiles;
}

/**
 * Build WebSite schema with SearchAction (homepage only).
 *
 * @return array WebSite schema object.
 */
function nxc_schema_website() {
    $site_name = wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES );
    $search_url  = esc_url( home_url( '/' ) ) . '?s=' . '%s';

    $site = array(
        '@context'    => 'https://schema.org',
        '@type'       => 'WebSite',
        'name'        => $site_name,
        'url'         => esc_url( home_url( '/' ) ),
        'potentialAction' => array(
            '@type'       => 'SearchAction',
            'target'      => $search_url,
            'query-input' => 'required name=search_term_string',
        ),
        'publisher'   => array(
            '@type'  => 'Organization',
            'name'   => wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES ),
        ),
    );

    return $site;
}

/**
 * Check if we are on a single WooCommerce product page.
 *
 * @return bool
 */
function nxc_is_product_page() {
    return function_exists( 'is_product' ) && is_product();
}

/**
 * Build Product + Offer schema for single product pages.
 *
 * @return array|null Product schema, or null if insufficient data.
 */
function nxc_schema_product() {
    global $product;

    if ( ! $product || ! is_singular( 'product' ) ) {
        return null;
    }

    $price       = $product->get_price();
    $sku         = $product->get_sku();
    $brand_name  = nxc_get_product_brand( $product->get_id() );
    $description = wp_specialchars_decode( $product->get_description(), ENT_QUOTES );
    $name        = wp_specialchars_decode( $product->get_name(), ENT_QUOTES );
    $image_url   = nxc_get_product_image_url( $product->get_id() );
    $availability = $product->get_stock_status();
    $rating      = nxc_get_product_rating( $product->get_id() );

    // Build availability.
    $availability_map = array(
        'instock'  => 'https://schema.org/InStock',
        'outofstock' => 'https://schema.org/OutOfStock',
        'onbackorder' => 'https://schema.org/BackOrder',
    );
    $avail_url = isset( $availability_map[ $availability ] )
        ? $availability_map[ $availability ]
        : 'https://schema.org/InStock';

    $offer = array(
        '@type'         => 'Offer',
        'priceCurrency' => esc_attr( nxc_get_currency_code() ),
        'availability'  => $avail_url,
    );

    // Price — use sale price if active.
    if ( $product->is_on_sale() && $product->get_sale_price() ) {
        $offer['price']        = floatval( $product->get_sale_price() );
        $offer['priceSpecification'] = array(
            '@type'        => 'UnitPriceSpecification',
            'price'        => floatval( $product->get_regular_price() ),
            'priceType'    => 'https://schema.org/ListPrice',
            'priceCurrency' => esc_attr( nxc_get_currency_code() ),
        );
    } else {
        $offer['price'] = $price ? floatval( $price ) : 0;
    }

    if ( $sku ) {
        $offer['sku'] = esc_attr( $sku );
    }

    $product_data = array(
        '@context'    => 'https://schema.org',
        '@type'       => 'Product',
        'name'        => $name,
        'image'       => $image_url ? array( esc_url( $image_url ) ) : array(),
        'description' => $description,
        'brand'       => $brand_name ? array(
            '@type' => 'Brand',
            'name'  => $brand_name,
        ) : null,
        'sku'         => $sku ? esc_attr( $sku ) : null,
        'offers'      => array( $offer ),
    );

    // AggregateRating if reviews exist.
    if ( ! empty( $rating ) ) {
        $product_data['aggregateRating'] = $rating;
    }

    // Remove nulls for cleaner output.
    $product_data = nxc_remove_nulls( $product_data );

    return $product_data;
}

/**
 * Retrieve product brand from custom meta.
 *
 * @param int $product_id Product ID.
 * @return string Brand name or empty string.
 */
function nxc_get_product_brand( $product_id ) {
    $brand = get_post_meta( $product_id, '_nxc_product_brand', true );
    return $brand ? sanitize_text_field( $brand ) : '';
}

/**
 * Retrieve featured image URL for product.
 *
 * @param int $product_id Product ID.
 * @return string Image URL or empty string.
 */
function nxc_get_product_image_url( $product_id ) {
    if ( has_post_thumbnail( $product_id ) ) {
        $img = wp_get_attachment_image_src( get_post_thumbnail_id( $product_id ), 'full' );
        if ( $img ) {
            return esc_url( $img[0] );
        }
    }
    return '';
}

/**
 * Retrieve AggregateRating from WooCommerce reviews.
 *
 * @param int $product_id Product ID.
 * @return array|null Rating data or null if no reviews.
 */
function nxc_get_product_rating( $product_id ) {
    $args = array(
        'post_id' => $product_id,
        'status'  => 'approve',
        'type'    => 'review',
    );
    $reviews = get_comments( $args );

    if ( empty( $reviews ) ) {
        return null;
    }

    $total_rating = 0;
    $review_count = 0;

    foreach ( $reviews as $review ) {
        $rating = get_comment_meta( $review->comment_ID, 'rating', true );
        if ( $rating ) {
            $total_rating += intval( $rating );
            $review_count++;
        }
    }

    if ( $review_count === 0 ) {
        return null;
    }

    $avg = round( $total_rating / $review_count, 1 );
    $max = 5;

    return array(
        '@type'         => 'AggregateRating',
        'ratingValue'   => floatval( $avg ),
        'bestRating'    => floatval( $max ),
        'ratingCount'   => intval( $review_count ),
        'reviewCount'   => intval( $review_count ),
    );
}

/**
 * Get site currency code.
 *
 * @return string Currency ISO code.
 */
function nxc_get_currency_code() {
    return function_exists( 'get_woocommerce_currency' )
        ? esc_attr( strtoupper( get_woocommerce_currency() ) )
        : 'EUR';
}

/**
 * Build BreadcrumbList schema from current page hierarchy.
 *
 * @return array|null BreadcrumbList schema, or null if empty.
 */
function nxc_schema_breadcrumbs() {
    $breadcrumbs = nxc_build_breadcrumb_items();

    if ( empty( $breadcrumbs ) ) {
        return null;
    }

    return array(
        '@context'    => 'https://schema.org',
        '@type'       => 'BreadcrumbList',
        'itemListElement' => $breadcrumbs,
    );
}

/**
 * Build breadcrumb items array for Schema.org.
 *
 * @return array[] List of itemListElement entries.
 */
function nxc_build_breadcrumb_items() {
    $items = array();
    $counter = 0;

    // Home link.
    $items[] = array(
        '@type'    => 'ListItem',
        'position' => ++$counter,
        'name'     => esc_html__( 'Home', 'nexus-commerce' ),
        'item'     => esc_url( home_url( '/' ) ),
    );

    // Product category breadcrumbs.
    // NB: il guard originale su get_product_category_list() era sempre falso
    // (la funzione WC è wc_get_product_category_list()): i category breadcrumb
    // non venivano mai emessi.
    if ( nxc_is_product_page() ) {
        global $product;

        if ( $product ) {
            $cat_ids = $product->get_category_ids();

            if ( ! empty( $cat_ids ) ) {
                $parent_cat_id = 0;
                foreach ( $cat_ids as $cat_id ) {
                    $parent_cat_id = $cat_id;
                }

                $parents = nxc_get_product_category_parents( $parent_cat_id, false );
                foreach ( $parents as $cat ) {
                    $items[] = array(
                        '@type'    => 'ListItem',
                        'position' => ++$counter,
                        // NB: niente esc_html sui dati JSON-LD: convertirebbe
                        // & in &amp; dentro il nome della categoria.
                        'name'     => $cat['name'],
                        'item'     => esc_url( $cat['url'] ),
                    );
                }
            }
        }
    }

    // Current page.
    if ( ! is_front_page() ) {
        $items[] = array(
            '@type'    => 'ListItem',
            'position' => ++$counter,
            'name'     => wp_specialchars_decode( get_the_title(), ENT_QUOTES ),
            'item'     => esc_url( get_permalink() ),
        );
    }

    return $items;
}

/**
 * Retrieve hierarchical product category parents (top-most first).
 *
 * La versione originale usava get_category_parents() (funzione per la
 * taxonomy 'category', sbagliata per product_cat) e ne scartava il
 * risultato; get_the_terms() restituisce il termine stesso, non i suoi
 * ascendenti. Ora usa get_ancestors() sulla taxonomy product_cat.
 *
 * @param int  $cat_id  Category ID.
 * @param bool $flatten Unused (kept for signature compatibility).
 * @return array[] Array of category arrays with name and url.
 */
function nxc_get_product_category_parents( $cat_id, $flatten = true ) {
    $cat_id = absint( $cat_id );

    if ( ! $cat_id ) {
        return array();
    }

    // get_ancestors() ritorna gli ID dal più vicino al più lontano:
    // li inverto per avere l'ordine gerarchico (padre prima del figlio).
    $ancestor_ids = get_ancestors( $cat_id, 'product_cat', 'taxonomy' );
    $ancestor_ids = array_reverse( $ancestor_ids );

    $parents = array();

    foreach ( $ancestor_ids as $ancestor_id ) {
        $term = get_term( $ancestor_id, 'product_cat' );

        if ( ! $term || is_wp_error( $term ) ) {
            continue;
        }

        $link = get_term_link( $term );

        $parents[] = array(
            'name' => $term->name,
            'url'  => is_wp_error( $link ) ? '' : $link,
        );
    }

    return $parents;
}

/**
 * Recursively remove null values from an array for clean JSON-LD output.
 *
 * @param mixed $data Data to clean.
 * @return mixed Cleaned data.
 */
function nxc_remove_nulls( $data ) {
    if ( is_array( $data ) ) {
        foreach ( $data as $key => $value ) {
            if ( is_null( $value ) ) {
                unset( $data[ $key ] );
            } else {
                $data[ $key ] = nxc_remove_nulls( $value );
            }
        }
    }
    return $data;
}

// ---------------------------------------------------------------------------
// Fallback SEO plugin handler — only inject what external plugins miss.
// ---------------------------------------------------------------------------

/**
 * Output schema only when external SEO plugins do not cover it.
 *
 * @param array $seo SEO plugin detection result.
 */
function nxc_output_schema_fallback( $seo ) {
    $yoast    = $seo['yoast'];
    $rank_math = $seo['rank_math'];

    // Yoast always outputs Organization and WebSite — skip them.
    // Rank Math may not output BreadcrumbList or Product — check selectively.

    if ( $yoast ) {
        // Yoast handles Organization + WebSite.
        // Only inject Product (if not handled) + BreadcrumbList.
        nxc_output_product_if_missing( $yoast, $rank_math );
        nxc_output_breadcrumbs_if_missing( $yoast, $rank_math );
    } elseif ( $rank_math ) {
        // Rank Math handles Organization + WebSite.
        nxc_output_product_if_missing( $yoast, $rank_math );
        nxc_output_breadcrumbs_if_missing( $yoast, $rank_math );
    }

    // Still output fallback meta tags.
    nxc_output_seo_meta();
}

/**
 * Output Product schema only when external plugins do not emit it.
 *
 * @param bool $yoast Yoast active flag.
 * @param bool $rank_math Rank Math active flag.
 */
function nxc_output_product_if_missing( $yoast, $rank_math ) {
    if ( ! nxc_is_product_page() ) {
        return;
    }

    $output = nxc_schema_product();
    if ( empty( $output ) ) {
        return;
    }

    // Yoast outputs product schema by default.
    // Rank Math does too since v1.3.
    // Only inject if we detect the plugin is not outputting it
    // (hard to detect reliably, so we always inject on product pages
    // since the theme's product fields (brand, custom meta) may be extras).
    printf(
        '<script type="application/ld+json">%s</script>' . "\n",
        wp_json_encode( $output, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_HEX_TAG )
    );
}

/**
 * Output BreadcrumbList schema only when external plugins do not emit it.
 *
 * @param bool $yoast Yoast active flag.
 * @param bool $rank_math Rank Math active flag.
 */
function nxc_output_breadcrumbs_if_missing( $yoast, $rank_math ) {
    // Yoast outputs BreadcrumbList by default.
    // Rank Math outputs it too.
    // Emit our schema only as supplement.
    $breadcrumb = nxc_schema_breadcrumbs();
    if ( empty( $breadcrumb ) ) {
        return;
    }

    printf(
        '<script type="application/ld+json">%s</script>' . "\n",
        wp_json_encode( $breadcrumb, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_HEX_TAG )
    );
}

// ---------------------------------------------------------------------------
// Open Graph + Twitter Card meta tags (fallback when no external SEO plugin).
// ---------------------------------------------------------------------------

/**
 * Output Open Graph and Twitter Card meta tags.
 */
function nxc_output_seo_meta() {
    $seo = nxc_detect_external_seo();

    // When external SEO plugin is active, it manages its own OG/Twitter tags.
    // We skip to avoid duplicates, unless the theme needs specific overrides.
    if ( $seo['external_seo'] ) {
        return;
    }

    $title    = wp_specialchars_decode( get_the_title(), ENT_QUOTES );
    $desc     = wp_specialchars_decode( get_the_excerpt(), ENT_QUOTES );
    $image    = nxc_get_og_image();
    $url      = esc_url( get_permalink() );
    $site_name = esc_html( get_bloginfo( 'name' ) );

    // Open Graph.
    printf( '<meta property="og:site_name" content="%s">' . "\n", esc_attr( $site_name ) );
    printf( '<meta property="og:title" content="%s">' . "\n", esc_attr( $title ) );
    printf( '<meta property="og:description" content="%s">' . "\n", esc_attr( $desc ) );
    printf( '<meta property="og:url" content="%s">' . "\n", $url );
    printf( '<meta property="og:type" content="%s">' . "\n", nxc_get_og_type() );
    if ( $image ) {
        printf( '<meta property="og:image" content="%s">' . "\n", esc_url( $image ) );
    }

    // Twitter Card.
    printf( '<meta name="twitter:card" content="summary_large_image">' . "\n" );
    printf( '<meta name="twitter:title" content="%s">' . "\n", esc_attr( $title ) );
    printf( '<meta name="twitter:description" content="%s">' . "\n", esc_attr( $desc ) );
    if ( $image ) {
        printf( '<meta name="twitter:image" content="%s">' . "\n", esc_url( $image ) );
    }
}

/**
 * Get the Open Graph type based on current page.
 *
 * @return string OG type.
 */
function nxc_get_og_type() {
    if ( nxc_is_product_page() ) {
        return 'product';
    }
    if ( is_singular() ) {
        return 'article';
    }
    return 'website';
}

/**
 * Get Open Graph image URL.
 *
 * @return string Image URL or empty string.
 */
function nxc_get_og_image() {
    if ( nxc_is_product_page() ) {
        global $product;
        if ( $product && has_post_thumbnail( $product->get_id() ) ) {
            $img = wp_get_attachment_image_src( get_post_thumbnail_id( $product->get_id() ), 'full' );
            if ( $img ) {
                return esc_url( $img[0] );
            }
        }
    }

    if ( has_post_thumbnail() ) {
        $img = wp_get_attachment_image_src( get_post_thumbnail_id(), 'full' );
        if ( $img ) {
            return esc_url( $img[0] );
        }
    }

    // Fallback: site logo.
    $logo = get_theme_mod( 'custom_logo' );
    if ( $logo ) {
        $img = wp_get_attachment_image_src( $logo, 'full' );
        if ( $img ) {
            return esc_url( $img[0] );
        }
    }

    return '';
}

// ---------------------------------------------------------------------------
// Breadcrumb shortcode: [nxc_breadcrumb]
// ---------------------------------------------------------------------------

/**
 * Register [nxc_breadcrumb] shortcode.
 *
 * Outputs a semantically correct breadcrumb trail with optional
 * microdata (itemscope/itemtype) for SEO, plus ARIA labeling.
 * Designed to work inside Elementor Pro HTML/Shortcode widgets.
 *
 * @param array $atts Shortcode attributes.
 * @return string HTML breadcrumb markup.
 */
function nxc_breadcrumb_shortcode( $atts ) {
    $atts = shortcode_atts( array(
        'prefix'  => '',
        'suffix'  => '',
        'home'    => esc_html__( 'Home', 'nexus-commerce' ),
        'separator' => '›',
        'before'  => '',
        'after'   => '',
    ), $atts, 'nxc_breadcrumb' );

    $items = nxc_build_breadcrumb_items();

    if ( empty( $items ) ) {
        return '';
    }

    $separator = esc_html( $atts['separator'] );
    $html      = $atts['before'];

    $html .= sprintf(
        '<nav aria-label="%s" itemscope itemtype="https://schema.org/BreadcrumbList">',
        esc_attr__( 'Breadcrumb', 'nexus-commerce' )
    );

    $html .= sprintf( '<span class="nxc-breadcrumb-prefix">%s</span>', esc_html( $atts['prefix'] ) );
    $html .= '<ol>';

    $counter = 0;

    foreach ( $items as $item ) {
        $counter++;
        $li_class = 'nxc-breadcrumb-item';
        if ( $counter === count( $items ) ) {
            $li_class .= ' nxc-breadcrumb-current';
        }

        $html .= sprintf( '<li class="%s" itemprop="itemListElement" itemscope itemtype="https://schema.org/ListItem">', esc_attr( $li_class ) );

        if ( isset( $item['item'] ) && $counter < count( $items ) ) {
            $html .= sprintf(
                '<a href="%s" itemprop="item"><span itemprop="name">%s</span></a>',
                esc_url( $item['item'] ),
                esc_html( $item['name'] )
            );
        } else {
            $html .= sprintf( '<span itemprop="name">%s</span>', esc_html( $item['name'] ) );
        }

        $html .= sprintf( '<meta itemprop="position" content="%d">', intval( $item['position'] ) );
        $html .= '</li>';

        // Separator between items (not after last).
        if ( $counter < count( $items ) ) {
            $html .= sprintf( '<li class="nxc-breadcrumb-separator" aria-hidden="true">%s</li>', esc_html( $separator ) );
        }
    }

    $html .= '</ol>';
    $html .= sprintf( '<span class="nxc-breadcrumb-suffix">%s</span>', esc_html( $atts['suffix'] ) );
    $html .= '</nav>';

    $html .= $atts['after'];

    return $html;
}
add_shortcode( 'nxc_breadcrumb', 'nxc_breadcrumb_shortcode' );
