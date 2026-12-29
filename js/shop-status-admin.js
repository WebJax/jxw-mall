/**
 * Show the coming-soon opening date only when that status is selected.
 */
(function () {
	'use strict';

	function selectedAvailability() {
		var checked = document.querySelector('input[name="butik_availability"]:checked');
		return checked ? checked.value : 'occupied';
	}

	function syncComingSoonDateField() {
		var wrap = document.getElementById('centershop-coming-soon-date-wrap');
		if (!wrap) {
			return;
		}

		wrap.hidden = selectedAvailability() !== 'coming_soon';
	}

	function initShopStatusAdmin() {
		var radios = document.querySelectorAll('input[name="butik_availability"]');
		if (!radios.length) {
			return;
		}

		radios.forEach(function (radio) {
			radio.addEventListener('change', syncComingSoonDateField);
		});
		syncComingSoonDateField();
	}

	if (document.readyState === 'loading') {
		document.addEventListener('DOMContentLoaded', initShopStatusAdmin);
	} else {
		initShopStatusAdmin();
	}
})();
