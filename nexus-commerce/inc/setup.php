<?php
/**
 * Theme setup and customizations
 *
 * @package Nexus_Commerce
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit; // Exit if accessed directly.
}

/**
 * Set up theme defaults and register support for various WordPress features.
 */
function nxc_setup() {
    // Add support for a custom header image.
    add_theme_support( 'custom-header', apply_filters( 'nxc_custom_header_args', array(
        'default-image'          => get_template_directory_uri() . '/assets/images/header.jpg',
        'default-text-color'     => '000000',
        'width'                  => 1000,
        'height'                 => 250,
        'flex-height'            => true,
        'wp-head-callback'       => 'nxc_header_style',
        'admin-head-callback'    => 'nxc_admin_header_style',
        'admin-preview-callback' => 'nxc_admin_header_image',
    ) ) );

    // Add support for a custom background image.
    add_theme_support( 'custom-background', apply_filters( 'nxc_custom_background_args', array(
        'default-color' => 'ffffff',
        'default-image' => '',
    ) ) );

    // Add support for custom navigation menus.
    register_nav_menus( array(
        'primary' => esc_html__( 'Primary Menu', 'nexus-commerce' ),
        'social'  => esc_html__( 'Social Links Menu', 'nexus-commerce' ),
    ) );

    // Add support for post thumbnails.
    add_theme_support( 'post-thumbnails', array( 'post' ) );

    // Add support for title tag.
    add_theme_support( 'title-tag' );

    // Add support for HTML5 semantic content.
    add_theme_support( 'html5', array(
        'search-form',
        'comment-form',
        'comment-list',
        'gallery',
        'caption',
    ) );

    // Add support for custom logo.
    add_theme_support( 'custom-logo', array(
        'height'      => 100,
        'width'       => 150,
        'flex-width'  => true,
        'flex-height' => true,
    ) );

    // Add support for post formats.
    add_theme_support( 'post-formats', array(
        'aside',
        'image',
        'video',
        'quote',
        'link',
    ) );

    // Add support for WooCommerce.
    add_theme_support( 'woocommerce' );

    // Add support for Elementor Pro.
    add_theme_support( 'elementor-pro' );
}

add_action( 'after_setup_theme', 'nxc_setup' );

/**
 * Register widget areas.
 */
function nxc_widgets_init() {
    register_sidebar( array(
        'name'          => esc_html__( 'Sidebar', 'nexus-commerce' ),
        'id'            => 'sidebar-1',
        'description'   => esc_html__( 'Add widgets here.', 'nexus-commerce' ),
        'before_widget' => '<section id="%1$s" class="widget %2$s">',
        'after_widget'  => '</section>',
        'before_title'  => '<h2 class="widget-title">',
        'after_title'   => '</h2>',
    ) );
}

add_action( 'widgets_init', 'nxc_widgets_init' );

/**
 * Set the content width in pixels, based on the theme's design and stylesheet.
 */
function nxc_content_width() {
    $GLOBALS['content_width'] = apply_filters( 'nxc_content_width', 640 );
}

add_action( 'after_setup_theme', 'nxc_content_width', 0 );

/**
 * Enqueue scripts and styles.
 */
function nxc_scripts_styles() {
    // Enqueue the main stylesheet.
    wp_enqueue_style( 'nxc-style', get_stylesheet_uri() );

    // Enqueue skip-link-focus-fix.js.
    wp_enqueue_script( 'nxc-skip-link-focus-fix', get_template_directory_uri() . '/assets/js/skip-link-focus-fix.js', array(), '20160811', true );

    // Enqueue navigation.js.
    wp_enqueue_script( 'nxc-navigation', get_template_directory_uri() . '/assets/js/navigation.js', array(), '20151215', true );
    wp_script_add_data( 'nxc-navigation', 'conditional', 'lt IE 9' );

    // Enqueue comment-reply.js.
    if ( is_singular() && comments_open() && get_option( 'thread_comments' ) ) {
        wp_enqueue_script( 'comment-reply' );
    }
}

add_action( 'wp_enqueue_scripts', 'nxc_scripts_styles' );


