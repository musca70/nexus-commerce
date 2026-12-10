/**
 * Variation Swatches – Admin (attribute term add/edit screens).
 *
 * Initializes the WordPress color picker on the swatch color inputs and
 * wires the media library uploader to the hidden swatch image field.
 *
 * Contract (markup rendered by inc/variation-swatches.php):
 *   .nxc-swatch-image-field
 *     input[name="nxc_swatch_image"]   (hidden, attachment ID)
 *     button.nxc-upload-image
 *     button.nxc-remove-image
 *     img.nxc-swatch-preview
 *
 * @package Nexus_Commerce
 * @version 1.1.0
 */

( function ( $ ) {
    'use strict';

    $( function () {
        /* ─── Color pickers ─────────────────────────────────────────── */

        if ( $.fn.wpColorPicker ) {
            $( '.nxc-color-picker' ).wpColorPicker();
        }

        /* ─── Media uploader ────────────────────────────────────────── */

        var frame = null;

        function setImage( $field, attachment ) {
            var $input   = $field.find( 'input[name="nxc_swatch_image"]' );
            var $preview = $field.find( 'img.nxc-swatch-preview' );
            var $remove  = $field.find( '.nxc-remove-image' );
            var url      = attachment.url || '';

            if ( attachment.sizes && attachment.sizes.thumbnail && attachment.sizes.thumbnail.url ) {
                url = attachment.sizes.thumbnail.url;
            }

            $input.val( attachment.id || '' );

            if ( $preview.length ) {
                $preview.attr( 'src', url ).show();
            }

            $remove.show();
        }

        $( document ).on( 'click', '.nxc-upload-image', function ( event ) {
            event.preventDefault();

            if ( 'undefined' === typeof window.wp || ! window.wp.media ) {
                return;
            }

            var $field = $( this ).closest( '.nxc-swatch-image-field' );

            if ( ! $field.length ) {
                return;
            }

            if ( frame ) {
                frame.off( 'select' );
            }

            frame = window.wp.media( {
                title: ( window.nxcSwatchAdmin && window.nxcSwatchAdmin.insertInto ) || 'Select swatch image',
                button: {
                    text: ( window.nxcSwatchAdmin && window.nxcSwatchAdmin.setBtn ) || 'Set image'
                },
                multiple: false,
                library: { type: 'image' }
            } );

            frame.on( 'select', function () {
                var attachment = frame.state().get( 'selection' ).first().toJSON();
                setImage( $field, attachment );
            } );

            frame.open();
        } );

        $( document ).on( 'click', '.nxc-remove-image', function ( event ) {
            event.preventDefault();

            var $field = $( this ).closest( '.nxc-swatch-image-field' );

            if ( ! $field.length ) {
                return;
            }

            $field.find( 'input[name="nxc_swatch_image"]' ).val( '' );
            $field.find( 'img.nxc-swatch-preview' ).attr( 'src', '' ).hide();
            $( this ).hide();
        } );
    } );
} )( jQuery );