/**
 * Malvyn Sell AI Videos — storefront behaviour.
 *
 * Vanilla JS (no dependencies). Handles: service switching, live
 * price display from the owner's retail price map, checkout
 * creation (the browser is then sent to Stripe's hosted checkout),
 * and the tracking panel: confirming the payment server-side on
 * return and polling the purchase status until the clip is ready.
 */
( function () {
	'use strict';

	var TERMINAL = { imported: true, failed: true, import_failed: true, expired: true };

	function onReady( fn ) {
		if ( document.readyState === 'loading' ) {
			document.addEventListener( 'DOMContentLoaded', fn );
		} else {
			fn();
		}
	}

	function post( data ) {
		var body;
		if ( data instanceof FormData ) {
			body = data;
		} else {
			body = new URLSearchParams();
			Object.keys( data ).forEach( function ( key ) {
				body.append( key, data[ key ] );
			} );
			body = body.toString();
		}
		return fetch( window.msavStorefront.ajaxUrl, {
			method: 'POST',
			credentials: 'same-origin',
			headers: data instanceof FormData ? {} : { 'Content-Type': 'application/x-www-form-urlencoded; charset=UTF-8' },
			body: body
		} ).then( function ( response ) {
			return response.json();
		} );
	}

	function initStorefront( root ) {
		var serviceSelect = root.querySelector( '.msav-service-select' );
		var videoForm = root.querySelector( '.msav-form-video' );
		var lipsyncForm = root.querySelector( '.msav-form-lipsync' );
		var videoControls = root.querySelector( '.msav-video-controls' );
		var message = root.querySelector( '.msav-message' );
		var priceEl = root.querySelector( '.msav-price' );

		function currentService() {
			if ( serviceSelect ) {
				return serviceSelect.value;
			}
			if ( videoForm && ! lipsyncForm ) {
				return 'video';
			}
			if ( lipsyncForm && ! videoForm ) {
				return 'lipsync';
			}
			return videoForm ? 'video' : 'lipsync';
		}

		function currentTier() {
			var checked = root.querySelector( 'input[name="msav_tier"]:checked' );
			if ( checked ) {
				return checked.value;
			}
			var fixed = root.querySelector( '.msav-fixed-tier' );
			return fixed ? fixed.value : 'standard';
		}

		function currentDuration() {
			var select = root.querySelector( '.msav-duration-select' );
			return select ? parseInt( select.value, 10 ) : 10;
		}

		function updatePrice() {
			if ( ! priceEl ) {
				return;
			}
			var prices = window.msavStorefront.prices;
			var entry = null;
			if ( currentService() === 'lipsync' ) {
				entry = prices.lipsync;
			} else {
				entry = prices[ 'video_' + currentTier() + '_' + currentDuration() ];
				if ( ! entry ) {
					// A tier priced only at the reference duration.
					entry = prices[ 'video_' + currentTier() + '_10' ];
				}
			}
			priceEl.textContent = entry
				? window.msavStorefront.strings.priceLabel.replace( '%s', entry.display )
				: '';
		}

		function setMessage( text, kind ) {
			if ( ! message ) {
				return;
			}
			message.textContent = text || '';
			message.className = 'msav-message' + ( kind ? ' msav-message-' + kind : '' );
		}

		function applyServiceVisibility() {
			var service = currentService();
			if ( videoForm ) {
				videoForm.hidden = service !== 'video';
			}
			if ( lipsyncForm ) {
				lipsyncForm.hidden = service !== 'lipsync';
			}
			if ( videoControls ) {
				videoControls.hidden = service !== 'video';
			}
			updatePrice();
		}

		if ( serviceSelect ) {
			serviceSelect.addEventListener( 'change', applyServiceVisibility );
		}
		root.addEventListener( 'change', function ( event ) {
			if (
				event.target.name === 'msav_tier' ||
				event.target.classList.contains( 'msav-duration-select' )
			) {
				updatePrice();
			}
		} );
		applyServiceVisibility();

		function beginCheckout( form, buildBody, validate ) {
			if ( ! form ) {
				return;
			}
			form.addEventListener( 'submit', function ( event ) {
				event.preventDefault();
				var error = validate();
				if ( error ) {
					setMessage( error, 'error' );
					return;
				}
				var button = form.querySelector( '.msav-submit' );
				var originalLabel = button ? button.textContent : '';
				if ( button ) {
					button.disabled = true;
					button.textContent = window.msavStorefront.strings.working;
				}
				setMessage( '', '' );

				post( buildBody() )
					.then( function ( payload ) {
						if ( ! payload || ! payload.success ) {
							if ( button ) {
								button.disabled = false;
								button.textContent = originalLabel;
							}
							setMessage(
								( payload && payload.data && payload.data.message ) ||
									window.msavStorefront.strings.networkError,
								'error'
							);
							return;
						}
						setMessage( window.msavStorefront.strings.redirecting, 'success' );
						window.location.href = payload.data.checkout_url;
					} )
					.catch( function () {
						if ( button ) {
							button.disabled = false;
							button.textContent = originalLabel;
						}
						setMessage( window.msavStorefront.strings.networkError, 'error' );
					} );
			} );
		}

		beginCheckout(
			videoForm,
			function () {
				var aspect = root.querySelector( '.msav-aspect-select' );
				return {
					action: 'msav_create_checkout',
					nonce: window.msavStorefront.nonce,
					service: 'video',
					prompt: videoForm.querySelector( '.msav-prompt' ).value,
					tier: currentTier(),
					duration_s: currentDuration(),
					aspect_ratio: aspect ? aspect.value : '16:9',
					return_url: window.location.href.split( '?' )[ 0 ].split( '#' )[ 0 ]
				};
			},
			function () {
				var prompt = videoForm.querySelector( '.msav-prompt' ).value.trim();
				return prompt ? '' : window.msavStorefront.strings.needPrompt;
			}
		);

		beginCheckout(
			lipsyncForm,
			function () {
				var body = new FormData();
				body.append( 'action', 'msav_create_checkout' );
				body.append( 'nonce', window.msavStorefront.nonce );
				body.append( 'service', 'lipsync' );
				body.append( 'return_url', window.location.href.split( '?' )[ 0 ].split( '#' )[ 0 ] );
				body.append( 'source_file', lipsyncForm.querySelector( '.msav-source-file' ).files[ 0 ] );
				body.append( 'audio_file', lipsyncForm.querySelector( '.msav-audio-file' ).files[ 0 ] );
				return body;
			},
			function () {
				var source = lipsyncForm.querySelector( '.msav-source-file' ).files;
				var audio = lipsyncForm.querySelector( '.msav-audio-file' ).files;
				return source.length && audio.length ? '' : window.msavStorefront.strings.needFiles;
			}
		);
	}

	function initTracking( panel ) {
		var token = panel.getAttribute( 'data-msav-token' );
		if ( ! token ) {
			return;
		}
		var statusEl = panel.querySelector( '.msav-tracking-status' );
		var labelEl = panel.querySelector( '.msav-tracking-label' );
		var timer = null;

		function currentStatus() {
			return statusEl ? statusEl.getAttribute( 'data-msav-status' ) : '';
		}

		function applyUpdate( job ) {
			if ( ! statusEl || ! job ) {
				return;
			}
			statusEl.setAttribute( 'data-msav-status', job.status );
			if ( labelEl && job.label ) {
				labelEl.textContent = job.label;
			}
			if ( job.status === 'imported' && job.media_url && ! panel.querySelector( 'video' ) ) {
				var video = document.createElement( 'video' );
				video.className = 'msav-tracking-video';
				video.controls = true;
				video.preload = 'metadata';
				video.src = job.media_url;
				panel.appendChild( video );
				var p = document.createElement( 'p' );
				var a = document.createElement( 'a' );
				a.className = 'msav-download';
				a.href = job.media_url;
				a.setAttribute( 'download', '' );
				a.textContent = 'Download your video';
				p.appendChild( a );
				panel.appendChild( p );
			}
			schedule();
		}

		function schedule() {
			if ( timer ) {
				window.clearTimeout( timer );
				timer = null;
			}
			if ( ! TERMINAL[ currentStatus() ] ) {
				timer = window.setTimeout( poll, window.msavStorefront.pollInterval );
			}
		}

		function poll() {
			post( {
				action: 'msav_job_status',
				nonce: window.msavStorefront.nonce,
				token: token
			} )
				.then( function ( payload ) {
					if ( payload && payload.success ) {
						applyUpdate( payload.data );
					} else {
						schedule();
					}
				} )
				.catch( schedule );
		}

		if ( panel.hasAttribute( 'data-msav-confirm' ) ) {
			// Just back from Stripe: ask the server to verify the
			// payment (it reads the session back from Stripe itself)
			// and start the generation.
			post( {
				action: 'msav_confirm_payment',
				nonce: window.msavStorefront.nonce,
				token: token
			} )
				.then( function ( payload ) {
					if ( payload && payload.success && payload.data.label ) {
						applyUpdate( payload.data );
					}
					schedule();
				} )
				.catch( schedule );
		} else {
			schedule();
		}
	}

	onReady( function () {
		if ( ! window.msavStorefront ) {
			return;
		}
		document.querySelectorAll( '.msav-storefront' ).forEach( initStorefront );
		document.querySelectorAll( '.msav-tracking' ).forEach( initTracking );
	} );
} )();
