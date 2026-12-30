/* global jxwOhListAdmin */
(function () {
	'use strict';

	const cfg = window.jxwOhListAdmin;
	if ( ! cfg ) {
		return;
	}

	/**
	 * @returns {HTMLInputElement[]}
	 */
	function rowBoxes() {
		return Array.from( document.querySelectorAll( '.jxw-oh-list-follow-special' ) );
	}

	function syncHeader() {
		const header = document.querySelector( '.jxw-oh-list-follow-special-all' );
		if ( ! ( header instanceof HTMLInputElement ) ) {
			return;
		}

		const boxes = rowBoxes();
		const checkedCount = boxes.filter( function ( box ) {
			return box.checked;
		} ).length;

		header.checked = boxes.length > 0 && checkedCount === boxes.length;
		header.indeterminate = checkedCount > 0 && checkedCount < boxes.length;
	}

	/**
	 * @param {number[]} postIds
	 * @param {boolean} follow
	 * @param {boolean} [allShops]
	 * @returns {Promise<object>}
	 */
	async function saveFollowSpecial( postIds, follow, allShops ) {
		const body = new URLSearchParams();
		body.set( 'action', 'jxw_set_follow_center_special' );
		body.set( 'nonce', cfg.nonce );
		body.set( 'follow', follow ? '1' : '0' );

		if ( allShops ) {
			body.set( 'all_shops', '1' );
		} else {
			postIds.forEach( function ( postId ) {
				body.append( 'post_ids[]', String( postId ) );
			} );
		}

		const response = await fetch( cfg.ajaxUrl, {
			method: 'POST',
			credentials: 'same-origin',
			body: body,
		} );
		const json = await response.json();
		if ( ! json || ! json.success ) {
			throw new Error( ( json && json.data && json.data.message ) || cfg.strings.error );
		}
		return json;
	}

	/**
	 * @param {HTMLInputElement[]} boxes
	 * @param {boolean} disabled
	 */
	function setBoxesDisabled( boxes, disabled ) {
		boxes.forEach( function ( box ) {
			box.disabled = disabled;
		} );
	}

	document.addEventListener( 'change', async function ( event ) {
		const target = event.target;
		if ( ! ( target instanceof HTMLInputElement ) ) {
			return;
		}

		if ( target.classList.contains( 'jxw-oh-list-follow-special' ) ) {
			const postId = Number( target.dataset.postId );
			const follow = target.checked;
			target.disabled = true;
			try {
				await saveFollowSpecial( [ postId ], follow, false );
			} catch ( error ) {
				target.checked = ! follow;
				window.alert( cfg.strings.error );
			} finally {
				target.disabled = false;
				syncHeader();
			}
			return;
		}

		if ( target.classList.contains( 'jxw-oh-list-follow-special-all' ) ) {
			const boxes = rowBoxes();
			const follow = target.checked;
			const ids = boxes.map( function ( box ) {
				return Number( box.dataset.postId );
			} );
			boxes.forEach( function ( box ) {
				box.checked = follow;
			} );
			setBoxesDisabled( boxes, true );
			target.disabled = true;
			try {
				await saveFollowSpecial( ids, follow, false );
			} catch ( error ) {
				window.alert( cfg.strings.error );
				window.location.reload();
				return;
			} finally {
				setBoxesDisabled( boxes, false );
				target.disabled = false;
				syncHeader();
			}
		}
	} );

	document.addEventListener( 'click', async function ( event ) {
		const button = event.target instanceof Element
			? event.target.closest( '[data-jxw-follow-special-all]' )
			: null;
		if ( ! ( button instanceof HTMLButtonElement ) ) {
			return;
		}

		event.preventDefault();
		const follow = button.getAttribute( 'data-jxw-follow-special-all' ) === '1';
		const confirmed = window.confirm( follow ? cfg.strings.confirmOn : cfg.strings.confirmOff );
		if ( ! confirmed ) {
			return;
		}

		button.disabled = true;
		try {
			await saveFollowSpecial( [], follow, true );
			window.location.reload();
		} catch ( error ) {
			window.alert( cfg.strings.error );
			button.disabled = false;
		}
	} );

	syncHeader();
} )();
