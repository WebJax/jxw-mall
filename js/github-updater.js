/**
 * Plugins screen and settings: ask GitHub whether Centershop has a newer release.
 */
( function () {
	'use strict';

	const config = window.centershopGitHubUpdater || {};

	/**
	 * @param {string} template
	 * @param {Record<string, string>} values
	 * @returns {string}
	 */
	function fill( template, values ) {
		return Object.entries( values ).reduce(
			( text, [ key, value ] ) => text.replaceAll( `%${ key }%`, value ),
			template
		);
	}

	document.addEventListener( 'click', async ( event ) => {
		const target = event.target;
		if ( ! ( target instanceof Element ) ) {
			return;
		}

		const trigger = target.closest( '.centershop-github-check' );
		if ( ! trigger || ! config.ajaxUrl ) {
			return;
		}

		event.preventDefault();

		if ( trigger.dataset.busy === '1' ) {
			return;
		}

		trigger.dataset.busy = '1';
		trigger.setAttribute( 'aria-busy', 'true' );
		const original = trigger.textContent;
		trigger.textContent = config.checking || 'Tjekker…';

		try {
			const body = new URLSearchParams();
			body.set( 'action', config.action || '' );
			body.set( '_wpnonce', config.nonce || '' );

			const response = await fetch( config.ajaxUrl, {
				method: 'POST',
				credentials: 'same-origin',
				headers: {
					'Content-Type': 'application/x-www-form-urlencoded; charset=UTF-8',
				},
				body,
			} );
			const payload = await response.json();

			if ( ! response.ok || ! payload ) {
				const message = payload && payload.message ? String( payload.message ) : ( config.error || '' );
				window.alert( message );
				return;
			}

			if ( payload.update ) {
				const message = fill( config.confirm || '', {
					new: String( payload.version ),
					old: String( payload.current ),
				} );
				if ( window.confirm( message ) && payload.upgrade_url ) {
					window.location.href = payload.upgrade_url;
				}
				return;
			}

			window.alert( fill( config.upToDate || '', {
				old: String( payload.current ),
			} ) );
		} catch {
			window.alert( config.error || '' );
		} finally {
			trigger.textContent = original;
			trigger.removeAttribute( 'aria-busy' );
			delete trigger.dataset.busy;
		}
	} );
}() );
