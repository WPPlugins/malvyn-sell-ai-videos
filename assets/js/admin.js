/**
 * Malvyn Sell AI Videos — settings page behaviour: colour picker
 * init, the "Test connection" (Malvyn account) and "Test Stripe
 * connection" buttons, and the live margin calculator on the
 * pricing table (recomputes as prices or the cost per credit are
 * edited, flagging below-cost prices before they are saved).
 */
( function ( $ ) {
	'use strict';

	$( function () {
		if ( $.fn.wpColorPicker ) {
			$( '.msav-color-picker' ).wpColorPicker();
		}

		if ( ! window.msavAdmin ) {
			return;
		}

		function wireTest( buttonId, resultId, action, describe ) {
			var $button = $( buttonId );
			var $result = $( resultId );
			if ( ! $button.length ) {
				return;
			}
			$button.on( 'click', function () {
				$result
					.removeClass( 'msav-test-ok msav-test-error' )
					.text( window.msavAdmin.strings.testing );
				$button.prop( 'disabled', true );

				$.post( window.msavAdmin.ajaxUrl, {
					action: action,
					nonce: window.msavAdmin.nonce
				} )
					.done( function ( payload ) {
						if ( payload && payload.success ) {
							$result.addClass( 'msav-test-ok' ).text( describe( payload.data ) );
						} else {
							$result
								.addClass( 'msav-test-error' )
								.text(
									( payload && payload.data && payload.data.message ) ||
										window.msavAdmin.strings.failed
								);
						}
					} )
					.fail( function () {
						$result.addClass( 'msav-test-error' ).text( window.msavAdmin.strings.failed );
					} )
					.always( function () {
						$button.prop( 'disabled', false );
					} );
			} );
		}

		wireTest( '#msav-test-connection', '#msav-test-result', 'msav_test_connection', function ( data ) {
			return 'Connected: ' + data.account_name + ' — ' + data.balance_credits + ' credits';
		} );

		wireTest( '#msav-test-stripe', '#msav-stripe-test-result', 'msav_test_stripe', function ( data ) {
			var who = data.display_name || data.account_id || 'Stripe account';
			return 'Connected: ' + who + ' (' + data.mode + ' keys)';
		} );

		// -- Live margin calculator --------------------------------
		var $table = $( '.msav-margin-table' );
		if ( ! $table.length ) {
			return;
		}
		var $costPerCredit = $( '.msav-cost-per-credit' );

		function parseAmount( value ) {
			if ( value === null || value === undefined || String( value ).trim() === '' ) {
				return null;
			}
			var n = parseFloat( value );
			return isNaN( n ) ? null : n;
		}

		function recalc() {
			var costPerCredit = parseAmount( $costPerCredit.val() );
			if ( costPerCredit === null || costPerCredit < 0 ) {
				costPerCredit = 2;
			}
			$table.find( 'tr[data-msav-item]' ).each( function () {
				var $row = $( this );
				var item = $row.attr( 'data-msav-item' );
				var info = window.msavAdmin.items[ item ];
				if ( ! info ) {
					return;
				}
				var wholesale = info.credits * costPerCredit;
				var $input = $( '.msav-price-input[data-msav-item="' + item + '"]' );
				var retail = $input.length ? parseAmount( $input.val() ) : null;

				$row.find( '.msav-cell-cost' ).text( wholesale.toFixed( 2 ) );
				if ( retail === null ) {
					$row.removeClass( 'msav-below-cost' );
					$row.find( '.msav-cell-price' ).text( 'not offered' );
					$row.find( '.msav-cell-margin' ).text( '—' );
					return;
				}
				var margin = retail - wholesale;
				$row.find( '.msav-cell-price' ).text( retail.toFixed( 2 ) );
				var $margin = $row.find( '.msav-cell-margin' );
				$margin.text( margin.toFixed( 2 ) );
				if ( margin < 0 ) {
					$row.addClass( 'msav-below-cost' );
					$margin.append(
						$( '<strong class="msav-below-cost-note"></strong>' ).text(
							' ' + window.msavAdmin.strings.belowCost
						)
					);
				} else {
					$row.removeClass( 'msav-below-cost' );
				}
			} );
		}

		$( document ).on( 'input change', '.msav-price-input, .msav-cost-per-credit', recalc );
		recalc();
	} );
} )( jQuery );
