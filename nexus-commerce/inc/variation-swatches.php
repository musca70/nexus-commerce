<?php
/**
 * Variation Swatches – WooCommerce product attribute visual selectors.
 *
 * Replaces the default <select> variation dropdown with accessible,
 * keyboard-navigable swatch buttons (color / image / label) and
 * saves extended term-meta (type, hex-color, second-color, image-id,
 * label, tooltip) via the WooCommerce term-management hooks.
 *
 * Implementation notes (verified against WooCommerce core sources):
 * - The original WooCommerce <select> is KEPT (only tagged with the
 *   .nxc-hidden-select class and moved inside the swatch container), so
 *   WC's variation form JS keeps working: it caches `.variations select`
 *   elements, reads `data-attribute_name`, and rebuilds option states
 *   (attached/enabled/disabled) on every check_variations() pass.
 * - Option values / button data-value are TERM SLUGS (WC semantics),
 *   not term IDs.
 * - Term meta is read/written only for global (taxonomy) attributes;
 *   custom attributes have no terms and are left untouched.
 *
 * @package Nexus_Commerce
 * @version 1.1.0
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit; // Exit if accessed directly.
}

/* ========================================================================= */
/*  1.  ADMIN – Dynamic hook registration for attribute term forms          */
/* ========================================================================= */

/**
 * Register swatch form fields for each registered product attribute.
 *
 * WordPress fires (per taxonomy):
 *   do_action( "{$taxonomy}_add_form_fields", $taxonomy );            // 1 arg: string
 *   do_action( "{$taxonomy}_edit_form_fields", $tag, $taxonomy );     // 2 args: WP_Term, string
 *
 * WooCommerce attribute taxonomies are named "pa_{attribute_name}",
 * so the real hook names are e.g. "pa_color_add_form_fields".
 */
function nxc_variation_swatch_register_admin_hooks() {
    if ( ! function_exists( 'wc_get_attribute_taxonomies' ) ) {
        return;
    }

    $nxc_taxonomies = wc_get_attribute_taxonomies();
    if ( empty( $nxc_taxonomies ) || ! is_array( $nxc_taxonomies ) ) {
        return;
    }

    foreach ( $nxc_taxonomies as $nxc_attr ) {
        if ( ! isset( $nxc_attr->attribute_name ) || '' === $nxc_attr->attribute_name ) {
            continue;
        }

        // attribute_name is stored without the pa_ prefix (e.g. "color").
        $nxc_taxonomy = 0 !== strpos( $nxc_attr->attribute_name, 'pa_' )
            ? 'pa_' . sanitize_title( $nxc_attr->attribute_name )
            : sanitize_title( $nxc_attr->attribute_name );

        if ( ! taxonomy_exists( $nxc_taxonomy ) ) {
            continue;
        }

        add_action( $nxc_taxonomy . '_add_form_fields', 'nxc_variation_swatch_add_form_callback', 10, 1 );
        add_action( $nxc_taxonomy . '_edit_form_fields', 'nxc_variation_swatch_edit_form_callback', 10, 2 );
    }
}
add_action( 'woocommerce_init', 'nxc_variation_swatch_register_admin_hooks' );

/* ========================================================================= */
/*  2.  FORM RENDERING – Add/Edit term fields                                */
/* ========================================================================= */

/**
 * Render the swatch fields (shared between add and edit forms).
 *
 * @param string $nxc_taxonomy Taxonomy slug (pa_*).
 * @param int    $nxc_term_id  Term ID (0 on the "add new" form).
 * @param string $nxc_context  'add' or 'edit'.
 */
function nxc_variation_swatch_render_fields( $nxc_taxonomy, $nxc_term_id, $nxc_context ) {
    $nxc_is_edit = ( 'edit' === $nxc_context && $nxc_term_id );

    $nxc_swatch_type    = '';
    $nxc_swatch_color   = '';
    $nxc_swatch_color2  = '';
    $nxc_swatch_image   = 0;
    $nxc_swatch_label   = '';
    $nxc_swatch_tooltip = '';
    $nxc_img_src        = '';

    if ( $nxc_is_edit ) {
        $nxc_swatch_type    = sanitize_text_field( (string) get_term_meta( $nxc_term_id, 'nxc_swatch_type', true ) );
        $nxc_swatch_color   = (string) get_term_meta( $nxc_term_id, 'nxc_swatch_color', true );
        $nxc_swatch_color2  = (string) get_term_meta( $nxc_term_id, 'nxc_swatch_color2', true );
        $nxc_swatch_image   = absint( get_term_meta( $nxc_term_id, 'nxc_swatch_image', true ) );
        $nxc_swatch_label   = sanitize_text_field( (string) get_term_meta( $nxc_term_id, 'nxc_swatch_label', true ) );
        $nxc_swatch_tooltip = sanitize_text_field( (string) get_term_meta( $nxc_term_id, 'nxc_swatch_tooltip', true ) );

        if ( $nxc_swatch_image ) {
            $nxc_img_src = wp_get_attachment_image_url( $nxc_swatch_image, 'thumbnail' );
        }
    }

    if ( ! in_array( $nxc_swatch_type, array( 'color', 'image', 'label' ), true ) ) {
        $nxc_swatch_type = 'color';
    }

    $nxc_swatch_color  = sanitize_hex_color( $nxc_swatch_color );
    $nxc_swatch_color2 = sanitize_hex_color( $nxc_swatch_color2 );

    wp_nonce_field( 'nxc_save_swatch_meta', 'nxc_swatch_nonce' );

    if ( ! $nxc_is_edit ) {
        // "Add new term" form: plain <div class="form-field"> rows.
        ?>
        <div class="form-field">
            <label for="nxc_swatch_type"><?php esc_html_e( 'Swatch Type', 'nexus-commerce' ); ?></label>
            <select name="nxc_swatch_type" id="nxc_swatch_type">
                <option value="color" <?php selected( $nxc_swatch_type, 'color' ); ?>><?php esc_html_e( 'Color', 'nexus-commerce' ); ?></option>
                <option value="image" <?php selected( $nxc_swatch_type, 'image' ); ?>><?php esc_html_e( 'Image', 'nexus-commerce' ); ?></option>
                <option value="label" <?php selected( $nxc_swatch_type, 'label' ); ?>><?php esc_html_e( 'Label', 'nexus-commerce' ); ?></option>
            </select>
        </div>
        <div class="form-field">
            <label for="nxc_swatch_color"><?php esc_html_e( 'Color Value (hex)', 'nexus-commerce' ); ?></label>
            <input type="text" name="nxc_swatch_color" id="nxc_swatch_color" value="<?php echo esc_attr( (string) $nxc_swatch_color ); ?>" class="nxc-color-picker" placeholder="#000000" data-default-color="" />
            <p class="description"><?php esc_html_e( 'Leave empty for non-color swatches.', 'nexus-commerce' ); ?></p>
        </div>
        <div class="form-field">
            <label for="nxc_swatch_color2"><?php esc_html_e( 'Second Color (bicolore)', 'nexus-commerce' ); ?></label>
            <input type="text" name="nxc_swatch_color2" id="nxc_swatch_color2" value="<?php echo esc_attr( (string) $nxc_swatch_color2 ); ?>" class="nxc-color-picker" placeholder="#000000" data-default-color="" />
            <p class="description"><?php esc_html_e( 'Optional second color for split/bi-color swatches (leave empty if monocolore).', 'nexus-commerce' ); ?></p>
        </div>
        <div class="form-field nxc-swatch-image-field">
            <label for="nxc_swatch_image"><?php esc_html_e( 'Swatch Image', 'nexus-commerce' ); ?></label>
            <input type="hidden" name="nxc_swatch_image" id="nxc_swatch_image" value="<?php echo esc_attr( (string) $nxc_swatch_image ); ?>" />
            <button type="button" class="button nxc-upload-image"><?php esc_html_e( 'Upload / Set Image', 'nexus-commerce' ); ?></button>
            <button type="button" class="button nxc-remove-image" <?php echo $nxc_img_src ? '' : 'style="display:none;"'; ?>><?php esc_html_e( 'Remove', 'nexus-commerce' ); ?></button>
            <?php if ( $nxc_img_src ) : ?>
                <img class="nxc-swatch-preview" src="<?php echo esc_url( $nxc_img_src ); ?>" alt="<?php esc_attr_e( 'Swatch preview', 'nexus-commerce' ); ?>" style="max-height:48px;max-width:48px;margin-top:8px;display:block;" />
            <?php else : ?>
                <img class="nxc-swatch-preview" src="" alt="" style="max-height:48px;max-width:48px;margin-top:8px;display:none;" />
            <?php endif; ?>
            <p class="description"><?php esc_html_e( 'Recommended size: 64x64 px.', 'nexus-commerce' ); ?></p>
        </div>
        <div class="form-field">
            <label for="nxc_swatch_label"><?php esc_html_e( 'Short Label', 'nexus-commerce' ); ?></label>
            <input type="text" name="nxc_swatch_label" id="nxc_swatch_label" value="<?php echo esc_attr( $nxc_swatch_label ); ?>" />
            <p class="description"><?php esc_html_e( 'Optional short text shown inside the swatch.', 'nexus-commerce' ); ?></p>
        </div>
        <div class="form-field">
            <label for="nxc_swatch_tooltip"><?php esc_html_e( 'Tooltip', 'nexus-commerce' ); ?></label>
            <input type="text" name="nxc_swatch_tooltip" id="nxc_swatch_tooltip" value="<?php echo esc_attr( $nxc_swatch_tooltip ); ?>" />
            <p class="description"><?php esc_html_e( 'Optional text shown on hover.', 'nexus-commerce' ); ?></p>
        </div>
        <?php
        return;
    }

    // "Edit term" form: table rows (th/td).
    ?>
    <tr class="form-field">
        <th scope="row"><label for="nxc_swatch_type"><?php esc_html_e( 'Swatch Type', 'nexus-commerce' ); ?></label></th>
        <td>
            <select name="nxc_swatch_type" id="nxc_swatch_type">
                <option value="color" <?php selected( $nxc_swatch_type, 'color' ); ?>><?php esc_html_e( 'Color', 'nexus-commerce' ); ?></option>
                <option value="image" <?php selected( $nxc_swatch_type, 'image' ); ?>><?php esc_html_e( 'Image', 'nexus-commerce' ); ?></option>
                <option value="label" <?php selected( $nxc_swatch_type, 'label' ); ?>><?php esc_html_e( 'Label', 'nexus-commerce' ); ?></option>
            </select>
        </td>
    </tr>
    <tr class="form-field">
        <th scope="row"><label for="nxc_swatch_color"><?php esc_html_e( 'Color Value (hex)', 'nexus-commerce' ); ?></label></th>
        <td>
            <input type="text" name="nxc_swatch_color" id="nxc_swatch_color" value="<?php echo esc_attr( (string) $nxc_swatch_color ); ?>" class="nxc-color-picker" placeholder="#000000" data-default-color="" />
            <p class="description"><?php esc_html_e( 'Leave empty for non-color swatches.', 'nexus-commerce' ); ?></p>
        </td>
    </tr>
    <tr class="form-field">
        <th scope="row"><label for="nxc_swatch_color2"><?php esc_html_e( 'Second Color (bicolore)', 'nexus-commerce' ); ?></label></th>
        <td>
            <input type="text" name="nxc_swatch_color2" id="nxc_swatch_color2" value="<?php echo esc_attr( (string) $nxc_swatch_color2 ); ?>" class="nxc-color-picker" placeholder="#000000" data-default-color="" />
            <p class="description"><?php esc_html_e( 'Optional second color for split/bi-color swatches (leave empty if monocolore).', 'nexus-commerce' ); ?></p>
        </td>
    </tr>
    <tr class="form-field nxc-swatch-image-field">
        <th scope="row"><label for="nxc_swatch_image"><?php esc_html_e( 'Swatch Image', 'nexus-commerce' ); ?></label></th>
        <td>
            <input type="hidden" name="nxc_swatch_image" id="nxc_swatch_image" value="<?php echo esc_attr( (string) $nxc_swatch_image ); ?>" />
            <button type="button" class="button nxc-upload-image"><?php esc_html_e( 'Upload / Set Image', 'nexus-commerce' ); ?></button>
            <button type="button" class="button nxc-remove-image" <?php echo $nxc_img_src ? '' : 'style="display:none;"'; ?>><?php esc_html_e( 'Remove', 'nexus-commerce' ); ?></button>
            <?php if ( $nxc_img_src ) : ?>
                <img class="nxc-swatch-preview" src="<?php echo esc_url( $nxc_img_src ); ?>" alt="<?php esc_attr_e( 'Swatch preview', 'nexus-commerce' ); ?>" style="max-height:48px;max-width:48px;margin-top:8px;display:block;" />
            <?php else : ?>
                <img class="nxc-swatch-preview" src="" alt="" style="max-height:48px;max-width:48px;margin-top:8px;display:none;" />
            <?php endif; ?>
            <p class="description"><?php esc_html_e( 'Recommended size: 64x64 px.', 'nexus-commerce' ); ?></p>
        </td>
    </tr>
    <tr class="form-field">
        <th scope="row"><label for="nxc_swatch_label"><?php esc_html_e( 'Short Label', 'nexus-commerce' ); ?></label></th>
        <td>
            <input type="text" name="nxc_swatch_label" id="nxc_swatch_label" value="<?php echo esc_attr( $nxc_swatch_label ); ?>" />
            <p class="description"><?php esc_html_e( 'Optional short text shown inside the swatch.', 'nexus-commerce' ); ?></p>
        </td>
    </tr>
    <tr class="form-field">
        <th scope="row"><label for="nxc_swatch_tooltip"><?php esc_html_e( 'Tooltip', 'nexus-commerce' ); ?></label></th>
        <td>
            <input type="text" name="nxc_swatch_tooltip" id="nxc_swatch_tooltip" value="<?php echo esc_attr( $nxc_swatch_tooltip ); ?>" />
            <p class="description"><?php esc_html_e( 'Optional text shown on hover.', 'nexus-commerce' ); ?></p>
        </td>
    </tr>
    <?php
}

/**
 * Render custom swatch fields on the "Add new attribute term" form.
 *
 * Hook: {taxonomy}_add_form_fields — receives the taxonomy slug (string).
 *
 * @param string $nxc_taxonomy Taxonomy slug (pa_*).
 */
function nxc_variation_swatch_add_form_callback( $nxc_taxonomy ) {
    if ( ! is_string( $nxc_taxonomy ) || 0 !== strpos( $nxc_taxonomy, 'pa_' ) ) {
        return;
    }

    nxc_variation_swatch_render_fields( $nxc_taxonomy, 0, 'add' );
}

/**
 * Render custom swatch fields on the "Edit attribute term" form.
 *
 * Hook: {taxonomy}_edit_form_fields — receives ( WP_Term $tag, string $taxonomy ).
 *
 * @param WP_Term $nxc_tag      The term object being edited.
 * @param string  $nxc_taxonomy Taxonomy slug (pa_*).
 */
function nxc_variation_swatch_edit_form_callback( $nxc_tag, $nxc_taxonomy ) {
    if ( ! ( $nxc_tag instanceof WP_Term ) || ! is_string( $nxc_taxonomy ) ) {
        return;
    }

    if ( 0 !== strpos( $nxc_taxonomy, 'pa_' ) ) {
        return;
    }

    nxc_variation_swatch_render_fields( $nxc_taxonomy, $nxc_tag->term_id, 'edit' );
}

/* ========================================================================= */
/*  3.  SAVE – Persist swatch term-meta on create / update                    */
/* ========================================================================= */

/**
 * Save swatch term-meta when a product attribute term is created or updated.
 *
 * Hooks created_term / edited_term pass ( $term_id, $tt_id, $taxonomy )
 * where $taxonomy is a STRING — not an array.
 *
 * @param int    $nxc_term_id The term ID.
 * @param int    $nxc_tt_id   The term taxonomy ID.
 * @param string $nxc_taxonomy Taxonomy slug.
 */
function nxc_variation_swatch_save_term( $nxc_term_id, $nxc_tt_id, $nxc_taxonomy ) {
    // Only process product attribute taxonomies.
    if ( ! is_string( $nxc_taxonomy ) || 0 !== strpos( $nxc_taxonomy, 'pa_' ) || ! taxonomy_exists( $nxc_taxonomy ) ) {
        return;
    }

    // Only process submissions that contain our fields (skip quick edit,
    // bulk edit, REST API, etc.).
    if ( ! isset( $_POST['nxc_swatch_type'] ) ) {
        return;
    }

    if ( ! current_user_can( 'manage_categories' ) ) {
        return;
    }

    if ( ! isset( $_POST['nxc_swatch_nonce'] )
        || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['nxc_swatch_nonce'] ) ), 'nxc_save_swatch_meta' )
    ) {
        return;
    }

    $nxc_swatch_type    = sanitize_text_field( wp_unslash( $_POST['nxc_swatch_type'] ) );
    $nxc_swatch_color   = sanitize_hex_color( wp_unslash( $_POST['nxc_swatch_color'] ?? '' ) );
    $nxc_swatch_color2  = sanitize_hex_color( wp_unslash( $_POST['nxc_swatch_color2'] ?? '' ) );
    $nxc_swatch_image   = absint( wp_unslash( $_POST['nxc_swatch_image'] ?? 0 ) );
    $nxc_swatch_label   = sanitize_text_field( wp_unslash( $_POST['nxc_swatch_label'] ?? '' ) );
    $nxc_swatch_tooltip = sanitize_text_field( wp_unslash( $_POST['nxc_swatch_tooltip'] ?? '' ) );

    if ( ! in_array( $nxc_swatch_type, array( 'color', 'image', 'label' ), true ) ) {
        $nxc_swatch_type = 'color';
    }

    update_term_meta( $nxc_term_id, 'nxc_swatch_type', $nxc_swatch_type );
    update_term_meta( $nxc_term_id, 'nxc_swatch_color', (string) $nxc_swatch_color );
    update_term_meta( $nxc_term_id, 'nxc_swatch_color2', (string) $nxc_swatch_color2 );
    update_term_meta( $nxc_term_id, 'nxc_swatch_image', $nxc_swatch_image );
    update_term_meta( $nxc_term_id, 'nxc_swatch_label', $nxc_swatch_label );
    update_term_meta( $nxc_term_id, 'nxc_swatch_tooltip', $nxc_swatch_tooltip );
}
add_action( 'created_term', 'nxc_variation_swatch_save_term', 10, 3 );
add_action( 'edited_term', 'nxc_variation_swatch_save_term', 10, 3 );

/* ========================================================================= */
/*  4.  ADMIN ASSETS – Color picker + media library integration              */
/* ========================================================================= */

/**
 * Enqueue admin assets on attribute term add/edit screens.
 *
 * @param string $nxc_hook The current admin page hook suffix.
 */
function nxc_variation_swatch_admin_enqueue( $nxc_hook = '' ) {
    $nxc_screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
    if ( ! $nxc_screen ) {
        return;
    }

    // Resolve the current taxonomy (term add/edit screens).
    $nxc_taxonomy = '';
    if ( isset( $nxc_screen->taxonomy ) && is_string( $nxc_screen->taxonomy ) ) {
        $nxc_taxonomy = $nxc_screen->taxonomy;
    } elseif ( isset( $_GET['taxonomy'] ) ) {
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only screen detection.
        $nxc_taxonomy = sanitize_key( wp_unslash( $_GET['taxonomy'] ) );
    }

    if ( ! $nxc_taxonomy || 0 !== strpos( $nxc_taxonomy, 'pa_' ) || ! taxonomy_exists( $nxc_taxonomy ) ) {
        return;
    }

    wp_enqueue_media();
    wp_enqueue_style( 'wp-color-picker' );
    wp_enqueue_script( 'wp-color-picker' );

    wp_enqueue_script(
        'nxc-variation-swatch-admin',
        get_template_directory_uri() . '/assets/js/variation-swatch-admin.js',
        array( 'jquery', 'wp-color-picker' ),
        nxc_asset_version(),
        true
    );

    wp_localize_script( 'nxc-variation-swatch-admin', 'nxcSwatchAdmin', array(
        'ajaxUrl'    => admin_url( 'admin-ajax.php' ),
        'nonce'      => wp_create_nonce( 'nxc_save_swatch_meta' ),
        'uploadBtn'  => esc_html__( 'Upload Image', 'nexus-commerce' ),
        'setBtn'     => esc_html__( 'Set Image', 'nexus-commerce' ),
        'removeBtn'  => esc_html__( 'Remove', 'nexus-commerce' ),
        'insertInto' => esc_html__( 'Insert into Swatch', 'nexus-commerce' ),
    ) );
}
add_action( 'admin_enqueue_scripts', 'nxc_variation_swatch_admin_enqueue' );

/* ========================================================================= */
/*  5.  FRONTEND – Conditional asset loading                                 */
/* ========================================================================= */

/**
 * Check whether swatch assets should be loaded on the current page.
 *
 * @return bool
 */
function nxc_should_enqueue_swatches() {
    if ( ! function_exists( 'wc_get_attribute_taxonomies' ) ) {
        return false;
    }

    $nxc_settings = get_option( 'nxc_general_settings', array() );
    $nxc_enabled  = is_array( $nxc_settings ) && isset( $nxc_settings['enable_variation_swatches'] )
        ? absint( $nxc_settings['enable_variation_swatches'] )
        : 1;

    if ( ! $nxc_enabled ) {
        return false;
    }

    return is_product() || is_shop() || is_product_category() || is_product_tag();
}

/**
 * Return the asset version for cache busting.
 *
 * @return string
 */
function nxc_asset_version() {
    return defined( 'SCRIPT_DEBUG' ) && SCRIPT_DEBUG
        ? (string) time()
        : wp_get_theme()->get( 'Version' );
}

/**
 * Conditionally enqueue frontend CSS and JS on product pages.
 */
function nxc_variation_swatch_frontend_enqueue() {
    if ( ! nxc_should_enqueue_swatches() ) {
        return;
    }

    wp_enqueue_style(
        'nxc-variation-swatches',
        get_template_directory_uri() . '/assets/css/variation-swatches.css',
        array(),
        nxc_asset_version()
    );

    wp_enqueue_script(
        'nxc-variation-swatches',
        get_template_directory_uri() . '/assets/js/variation-swatches.js',
        array(),
        nxc_asset_version(),
        true
    );
}
add_action( 'wp_enqueue_scripts', 'nxc_variation_swatch_frontend_enqueue', 20 );

/* ========================================================================= */
/*  6.  FRONTEND RENDER – Replace <select> with accessible swatch markup     */
/* ========================================================================= */

/**
 * Read the swatch term-meta bundle for a single term.
 *
 * @param WP_Term $nxc_term The term.
 * @return array{slug:string,type:string,color:string,color2:string,image_id:int,image_url:string,label:string,tooltip:string}
 */
function nxc_variation_swatch_get_term_data( $nxc_term ) {
    $nxc_term_id  = $nxc_term instanceof WP_Term ? $nxc_term->term_id : 0;
    $nxc_img_id   = absint( get_term_meta( $nxc_term_id, 'nxc_swatch_image', true ) );
    $nxc_img_url  = $nxc_img_id ? wp_get_attachment_image_url( $nxc_img_id, 'thumbnail' ) : '';
    $nxc_type     = sanitize_text_field( (string) get_term_meta( $nxc_term_id, 'nxc_swatch_type', true ) );

    if ( ! in_array( $nxc_type, array( 'color', 'image', 'label' ), true ) ) {
        $nxc_type = 'color';
    }

    return array(
        'slug'      => $nxc_term instanceof WP_Term ? $nxc_term->slug : '',
        'type'      => $nxc_type,
        'color'     => (string) sanitize_hex_color( (string) get_term_meta( $nxc_term_id, 'nxc_swatch_color', true ) ),
        'color2'    => (string) sanitize_hex_color( (string) get_term_meta( $nxc_term_id, 'nxc_swatch_color2', true ) ),
        'image_id'  => $nxc_img_id,
        'image_url' => is_string( $nxc_img_url ) ? $nxc_img_url : '',
        'label'     => sanitize_text_field( (string) get_term_meta( $nxc_term_id, 'nxc_swatch_label', true ) ),
        'tooltip'   => sanitize_text_field( (string) get_term_meta( $nxc_term_id, 'nxc_swatch_tooltip', true ) ),
    );
}

/**
 * Build the accessible swatch button markup for one term.
 *
 * @param WP_Term $nxc_term        The term.
 * @param bool    $nxc_is_selected Whether this option is currently selected.
 * @param string  $nxc_group_label Attribute label used as radiogroup context.
 * @return string Button HTML.
 */
function nxc_variation_swatch_build_button( $nxc_term, $nxc_is_selected, $nxc_group_label ) {
    $nxc_data = nxc_variation_swatch_get_term_data( $nxc_term );

    $nxc_render_type = $nxc_data['type'];
    $nxc_inner       = '';

    if ( 'image' === $nxc_render_type && $nxc_data['image_url'] ) {
        $nxc_inner = sprintf(
            '<img class="nxc-swatch-image" src="%1$s" alt="%2$s" loading="lazy" decoding="async" />',
            esc_url( $nxc_data['image_url'] ),
            esc_attr( $nxc_term->name )
        );
    }

    if ( '' === $nxc_inner && 'image' === $nxc_render_type ) {
        // Image swatch requested but no valid image set: fall back to label.
        $nxc_render_type = 'label';
    }

    if ( 'label' === $nxc_render_type ) {
        $nxc_inner = '<span class="nxc-swatch-label-text">' . esc_html( $nxc_data['label'] ? $nxc_data['label'] : $nxc_term->name ) . '</span>';
    } elseif ( '' === $nxc_inner ) {
        // Color swatch (monochrome or split/bicolore).
        $nxc_color = $nxc_data['color'] ? $nxc_data['color'] : '#cccccc';

        if ( $nxc_data['color2'] ) {
            // The CSS rule for [style*="linear-gradient"] reads the two custom
            // properties with !important, so expose them inline as well.
            $nxc_inner = sprintf(
                '<span class="nxc-swatch-color" style="--nxc-swatch-color:%1$s;--nxc-swatch-color2:%2$s;background:linear-gradient(135deg,%1$s 50%%,%2$s 50%%);"></span>',
                esc_attr( $nxc_color ),
                esc_attr( $nxc_data['color2'] )
            );
        } else {
            $nxc_inner = sprintf(
                '<span class="nxc-swatch-color" style="background-color:%1$s;"></span>',
                esc_attr( $nxc_color )
            );
        }

        if ( $nxc_data['label'] ) {
            $nxc_inner .= '<span class="nxc-swatch-label-text">' . esc_html( $nxc_data['label'] ) . '</span>';
        }
    }

    $nxc_classes = 'nxc-swatch-btn nxc-swatch-' . $nxc_render_type;
    if ( $nxc_is_selected ) {
        $nxc_classes .= ' nxc-swatch-btn-selected';
    }

    return sprintf(
        '<button type="button" class="%1$s" data-value="%2$s" role="radio" aria-checked="%3$s" aria-label="%4$s"%5$s>%6$s</button>',
        esc_attr( $nxc_classes ),
        esc_attr( $nxc_term->slug ),
        $nxc_is_selected ? 'true' : 'false',
        esc_attr( $nxc_term->name ),
        $nxc_data['tooltip'] ? ' title="' . esc_attr( $nxc_data['tooltip'] ) . '"' : '',
        $nxc_inner // Pre-escaped above.
    );
}

/**
 * Replace the WooCommerce dropdown <select> with accessible swatch buttons.
 *
 * The original WC <select> is preserved (tagged .nxc-hidden-select and moved
 * inside the swatch container) so the WooCommerce variation form JS keeps
 * working unchanged.
 *
 * @param string $html The original <select> HTML.
 * @param array  $args The dropdown arguments.
 * @return string Swatch container HTML (buttons + hidden original select).
 */
function nxc_variation_dropdown_options_html( $html, $args ) {
    if ( ! is_string( $html ) || '' === trim( $html ) ) {
        return $html;
    }

    if ( ! is_array( $args ) || empty( $args['attribute'] ) || ! is_string( $args['attribute'] ) ) {
        return $html;
    }

    $nxc_attribute = sanitize_text_field( $args['attribute'] );

    // Swatches only work for global (taxonomy) attributes: custom attributes
    // have no terms, hence no term meta. Same condition WooCommerce uses to
    // distinguish taxonomy attributes from custom ones.
    if ( ! taxonomy_exists( $nxc_attribute ) ) {
        return $html;
    }

    $nxc_taxonomy = $nxc_attribute; // e.g. "pa_color".

    $nxc_product = isset( $args['product'] ) && $args['product'] instanceof WC_Product ? $args['product'] : null;
    if ( ! $nxc_product ) {
        return $html;
    }

    // $args['options'] holds term SLUGS for taxonomy attributes (WC semantics).
    $nxc_options = array();
    if ( isset( $args['options'] ) && is_array( $args['options'] ) ) {
        $nxc_options = array_values( array_filter( array_map( 'strval', $args['options'] ), static function ( $v ) {
            return '' !== $v;
        } ) );
    }

    if ( empty( $nxc_options ) ) {
        // Mirror WooCommerce: derive options from the product when not passed.
        $nxc_variation_attributes = $nxc_product->get_variation_attributes();
        if ( isset( $nxc_variation_attributes[ $nxc_attribute ] ) && is_array( $nxc_variation_attributes[ $nxc_attribute ] ) ) {
            $nxc_options = array_values( array_filter( array_map( 'strval', $nxc_variation_attributes[ $nxc_attribute ] ), static function ( $v ) {
                return '' !== $v;
            } ) );
        }
    }

    if ( empty( $nxc_options ) ) {
        return $html;
    }

    // $args['selected'] holds the selected term slug (WC semantics). Terms
    // with special characters may store URL-encoded slugs, so compare the
    // raw, decoded and sanitized forms.
    $nxc_selected_raw = isset( $args['selected'] ) && is_string( $args['selected'] ) ? $args['selected'] : '';
    $nxc_selected_variants = array_unique( array_filter( array(
        $nxc_selected_raw,
        rawurldecode( $nxc_selected_raw ),
        sanitize_title( $nxc_selected_raw ),
    ), static function ( $v ) {
        return '' !== $v;
    } ) );

    // Terms in term order, filtered to the options WooCommerce is showing.
    $nxc_terms = wc_get_product_terms( $nxc_product->get_id(), $nxc_taxonomy, array( 'fields' => 'all' ) );
    if ( empty( $nxc_terms ) || is_wp_error( $nxc_terms ) ) {
        return $html;
    }

    $nxc_label   = wc_attribute_label( $nxc_attribute );
    $nxc_buttons = '';

    foreach ( $nxc_terms as $nxc_term ) {
        if ( ! ( $nxc_term instanceof WP_Term ) || ! in_array( $nxc_term->slug, $nxc_options, true ) ) {
            continue;
        }

        $nxc_buttons .= nxc_variation_swatch_build_button(
            $nxc_term,
            in_array( $nxc_term->slug, $nxc_selected_variants, true ),
            $nxc_label
        );
    }

    if ( '' === $nxc_buttons ) {
        return $html;
    }

    // Keep the original WC <select> (id, name, data-attribute_name,
    // data-show_option_none, option values = term slugs) intact: just tag it
    // with .nxc-hidden-select so the theme JS can find it and CSS can hide
    // it. WC's variation form JS keeps driving this select.
    $nxc_select = preg_replace( '/(<select\b[^>]*\bclass=")([^"]*)(")/i', '$1$2 nxc-hidden-select$3', $html, 1 );

    if ( null === $nxc_select || false === strpos( $nxc_select, 'nxc-hidden-select' ) ) {
        // Defensive fallback: the select always carries a class attribute in
        // WooCommerce, but handle the unexpected case anyway.
        $nxc_select = preg_replace( '/<select\b/i', '<select class="nxc-hidden-select"', $html, 1 );
    }

    return '<div class="nxc-swatches" role="radiogroup" aria-label="' . esc_attr( $nxc_label ) . '" data-attribute-name="' . esc_attr( $nxc_attribute ) . '" data-taxonomy="' . esc_attr( $nxc_taxonomy ) . '">'
        . $nxc_buttons
        . $nxc_select
        . '</div>';
}
add_filter( 'woocommerce_dropdown_variation_attribute_options_html', 'nxc_variation_dropdown_options_html', 10, 2 );

/* ========================================================================= */
/*  7.  PRODUCT VARIATIONS – Enrich variation data with swatch meta          */
/* ========================================================================= */

/**
 * Add swatch data to a single variation's data array (JSON consumed by the
 * frontend variation form and by add-to-cart AJAX flows).
 *
 * Filter: woocommerce_available_variation — receives
 * ( array $variation_data, WC_Product_Variable $product, WC_Product_Variation $variation ).
 *
 * @param array               $nxc_variation_data Existing variation data.
 * @param WC_Product_Variable $nxc_product        The variable product.
 * @param WC_Product_Variation $nxc_variation     The variation object.
 * @return array Enriched variation data.
 */
function nxc_variation_swatch_enrich_variations( $nxc_variation_data, $nxc_product, $nxc_variation ) {
    if ( ! is_array( $nxc_variation_data ) || ! ( $nxc_variation instanceof WC_Product_Variation ) ) {
        return $nxc_variation_data;
    }

    // Keys without the "attribute_" prefix: "pa_color" => term slug.
    $nxc_variation_attributes = $nxc_variation->get_variation_attributes( false );
    if ( empty( $nxc_variation_attributes ) || ! is_array( $nxc_variation_attributes ) ) {
        return $nxc_variation_data;
    }

    $nxc_swatch_data = array();

    foreach ( $nxc_variation_attributes as $nxc_key => $nxc_value ) {
        if ( ! is_string( $nxc_key ) || ! is_string( $nxc_value ) || '' === $nxc_value ) {
            continue;
        }

        // Accept both "pa_color" and "attribute_pa_color" key shapes.
        $nxc_taxonomy = 0 === strpos( $nxc_key, 'attribute_' ) ? substr( $nxc_key, 10 ) : $nxc_key;

        if ( ! taxonomy_exists( $nxc_taxonomy ) ) {
            continue;
        }

        // Taxonomy attribute values are term slugs, possibly URL-encoded.
        $nxc_term = get_term_by( 'slug', $nxc_value, $nxc_taxonomy );

        if ( ( ! $nxc_term || is_wp_error( $nxc_term ) ) && false !== strpos( $nxc_value, '%' ) ) {
            $nxc_term = get_term_by( 'slug', rawurldecode( $nxc_value ), $nxc_taxonomy );
        }

        if ( ! $nxc_term || is_wp_error( $nxc_term ) ) {
            continue;
        }

        $nxc_swatch_data[ $nxc_taxonomy ] = nxc_variation_swatch_get_term_data( $nxc_term );
    }

    if ( ! empty( $nxc_swatch_data ) ) {
        $nxc_variation_data['nxc_swatch_data'] = $nxc_swatch_data;
    }

    return $nxc_variation_data;
}
add_filter( 'woocommerce_available_variation', 'nxc_variation_swatch_enrich_variations', 10, 3 );

/* ========================================================================= */
/*  8.  AJAX – Swatch image save handler                                     */
/* ========================================================================= */

/**
 * AJAX handler for saving a swatch image ID to term meta.
 */
function nxc_variation_swatch_ajax_handler() {
    if ( ! isset( $_POST['nxc_nonce'] )
        || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['nxc_nonce'] ) ), 'nxc_save_swatch_meta' )
    ) {
        wp_send_json_error( array( 'message' => esc_html__( 'Security check failed.', 'nexus-commerce' ) ) );
    }

    if ( ! current_user_can( 'manage_categories' ) ) {
        wp_send_json_error( array( 'message' => esc_html__( 'Insufficient permissions.', 'nexus-commerce' ) ) );
    }

    $nxc_image_id = isset( $_POST['image_id'] ) ? absint( wp_unslash( $_POST['image_id'] ) ) : 0;
    $nxc_term_id  = isset( $_POST['term_id'] ) ? absint( wp_unslash( $_POST['term_id'] ) ) : 0;
    $nxc_taxonomy = isset( $_POST['taxonomy'] ) ? sanitize_text_field( wp_unslash( $_POST['taxonomy'] ) ) : '';

    if ( ! $nxc_image_id || ! $nxc_term_id ) {
        wp_send_json_error( array( 'message' => esc_html__( 'Missing parameters.', 'nexus-commerce' ) ) );
    }

    if ( 0 !== strpos( $nxc_taxonomy, 'pa_' ) || ! taxonomy_exists( $nxc_taxonomy ) ) {
        wp_send_json_error( array( 'message' => esc_html__( 'Invalid taxonomy.', 'nexus-commerce' ) ) );
    }

    update_term_meta( $nxc_term_id, 'nxc_swatch_image', $nxc_image_id );

    $nxc_img_url = wp_get_attachment_image_url( $nxc_image_id, 'thumbnail' );

    wp_send_json_success( array(
        'image_url' => is_string( $nxc_img_url ) ? esc_url_raw( $nxc_img_url ) : '',
        'image_id'  => $nxc_image_id,
    ) );
}
add_action( 'wp_ajax_nxc_save_swatch_image', 'nxc_variation_swatch_ajax_handler' );