(function () {
	'use strict';

	/**
	 * Show or hide shop-list items for the selected category.
	 *
	 * @param {string} categoryId Empty string shows every shop.
	 */
	function filterShopLists(categoryId) {
		var lists = document.querySelectorAll('.centershop-block-list, .butiksliste');
		lists.forEach(function (list) {
			var items = list.querySelectorAll('.centershop-item, .butik-paa-liste');
			var visible = 0;

			items.forEach(function (item) {
				var ids = (item.getAttribute('data-categories') || item.getAttribute('data-shopcat') || '').split(/\s+/).filter(Boolean);
				var match = categoryId === '' || ids.indexOf(categoryId) !== -1;
				item.hidden = !match;
				if (match) {
					visible += 1;
				}
			});

			var empty = list.parentElement ? list.parentElement.querySelector('.centershop-shop-categories-empty') : null;
			if (!empty && list.classList.contains('centershop-block-list')) {
				empty = list.querySelector('.centershop-shop-categories-empty');
			}
			if (empty) {
				empty.hidden = visible !== 0 || items.length === 0;
			}
		});
	}

	/**
	 * Mark the chosen category box as active in every category block.
	 *
	 * @param {string} categoryId
	 */
	function setActiveCategory(categoryId) {
		document.querySelectorAll('.centershop-shop-categories__box').forEach(function (button) {
			var isActive = (button.getAttribute('data-category') || '') === categoryId;
			button.classList.toggle('is-active', isActive);
			button.setAttribute('aria-pressed', isActive ? 'true' : 'false');
		});
	}

	document.addEventListener('click', function (event) {
		var button = event.target.closest('.centershop-shop-categories__box');
		if (!button) {
			return;
		}

		var categoryId = button.getAttribute('data-category') || '';
		if (button.classList.contains('is-active') && categoryId !== '') {
			categoryId = '';
		}

		setActiveCategory(categoryId);
		filterShopLists(categoryId);
	});
})();
