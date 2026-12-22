/**
 * Admin repeater behavior for the FAQ product data panel.
 *
 * Handles add/remove/reorder for the FAQ rows list and reindexes field
 * names so array order always matches DOM order before submit.
 *
 * @package Woo_Product_FAQ
 */

/* global jQuery */

( function ( $ ) {
	'use strict';

	/**
	 * Config for a single repeater: DOM selectors and field names to reindex.
	 */
	var REPEATERS = {
		faq: {
			list: '[data-wpfaq-rows="faq"]',
			row: '[data-wpfaq-row="faq"]',
			addButton: '[data-wpfaq-action="add-faq"]',
			template: '#wpfaq-faq-row-template',
			emptyState: '.wpfaq-empty-state',
			fieldPrefix: 'wpfaq_faqs',
		},
		customTab: {
			list: '[data-wpfaq-rows="custom-tab"]',
			row: '[data-wpfaq-row="custom-tab"]',
			addButton: '[data-wpfaq-action="add-custom-tab"]',
			template: '#wpfaq-custom-tab-row-template',
			emptyState: '.wpfaq-empty-state',
			fieldPrefix: 'wpfaq_custom_tabs',
		},
	};

	/**
	 * Reindexes a row's field names, ids and label targets to match its
	 * current position in the DOM.
	 *
	 * Every row added from the template starts with the same "__INDEX__"
	 * ids, so without this each new label would point at the first new
	 * field on the page instead of its own.
	 *
	 * @param {jQuery} $row   Row element.
	 * @param {string} prefix Field name prefix, e.g. "wpfaq_faqs".
	 * @param {number} index  Zero-based row position.
	 * @return {void}
	 */
	function reindexRow( $row, prefix, index ) {
		$row.find( '[name]' ).each( function () {
			var $field = $( this );
			var name = $field.attr( 'name' );
			var match = name.match( /\[[^\]]*\]\[([^\]]+)\]$/ );

			if ( ! match ) {
				return;
			}

			var key = match[ 1 ];
			var oldId = $field.attr( 'id' );
			var newId = prefix + '_' + index + '_' + key;

			$field.attr( 'name', prefix + '[' + index + '][' + key + ']' );

			if ( ! oldId || oldId === newId ) {
				return;
			}

			$row.find( 'label' ).filter( function () {
				return $( this ).attr( 'for' ) === oldId;
			} ).attr( 'for', newId );

			$field.attr( 'id', newId );
		} );
	}

	/**
	 * Reindexes every row in a repeater and toggles its empty-state hint.
	 *
	 * @param {Object} config Repeater config from REPEATERS.
	 * @return {void}
	 */
	function reindexRepeater( config ) {
		var $list = $( config.list );

		$list.children( config.row ).each( function ( index ) {
			reindexRow( $( this ), config.fieldPrefix, index );
		} );

		var $group = $list.closest( '.wpfaq-rows-group' );
		var $emptyState = $group.find( config.emptyState );
		var count = $list.children( config.row ).length;

		if ( $emptyState.length ) {
			$emptyState.prop( 'hidden', count > 0 );
		}

		// The server keeps at most data-wpfaq-max rows and drops the rest on
		// save, so stop adding at the limit instead of losing rows silently.
		var max = parseInt( $list.attr( 'data-wpfaq-max' ), 10 );
		var atLimit = max > 0 && count >= max;

		$group.find( config.addButton ).prop( 'disabled', atLimit );
		$group.find( '.wpfaq-limit-note' ).prop( 'hidden', ! atLimit );
	}

	/**
	 * Wires add/remove/sortable behavior for one repeater config.
	 *
	 * @param {Object} config Repeater config from REPEATERS.
	 * @return {void}
	 */
	function initRepeater( config ) {
		var $list = $( config.list );

		if ( ! $list.length ) {
			return;
		}

		reindexRepeater( config );

		$( document ).on( 'click', config.addButton, function ( event ) {
			event.preventDefault();

			var max = parseInt( $list.attr( 'data-wpfaq-max' ), 10 );

			if ( max > 0 && $list.children( config.row ).length >= max ) {
				return;
			}

			var templateHtml = $( config.template ).html();

			if ( ! templateHtml ) {
				return;
			}

			var $newRow = $( $.parseHTML( $.trim( templateHtml ) ) );

			$list.append( $newRow );
			reindexRepeater( config );
			$newRow.find( 'input, textarea' ).first().trigger( 'focus' );
		} );

		$list.on( 'click', '[data-wpfaq-action="remove"]', function ( event ) {
			event.preventDefault();
			$( this ).closest( config.row ).remove();
			reindexRepeater( config );
		} );

		if ( $.fn.sortable ) {
			$list.sortable( {
				handle: '.wpfaq-row__handle',
				items: config.row,
				axis: 'y',
				update: function () {
					reindexRepeater( config );
				},
			} );
		}
	}

	$( function () {
		Object.keys( REPEATERS ).forEach( function ( key ) {
			initRepeater( REPEATERS[ key ] );
		} );
	} );
}( jQuery ) );
