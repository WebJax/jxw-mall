/* global inlineEditPost */
(function ($) {
	'use strict';

	if (typeof inlineEditPost === 'undefined') {
		return;
	}

	const wpInlineEdit = inlineEditPost.edit;

	/**
	 * Fill the Quick Edit entrance checkboxes from the shop row.
	 *
	 * @param {number} postId Shop ID.
	 */
	function fillEntranceCheckboxes(postId) {
		const postRow = document.getElementById('post-' + postId);
		const editRow = document.getElementById('edit-' + postId);
		if (!postRow || !editRow) {
			return;
		}

		const dataNode = postRow.querySelector('.centershop-shop-entrance-ids');
		const rawIds = dataNode ? (dataNode.getAttribute('data-entrance-ids') || '') : '';
		const selected = rawIds.split(',').map(function (id) {
			return id.trim();
		}).filter(Boolean);

		editRow.querySelectorAll('input[name="centershop_shop_entrances[]"]').forEach(function (input) {
			input.checked = selected.indexOf(input.value) !== -1;
		});
	}

	inlineEditPost.edit = function (id) {
		wpInlineEdit.apply(this, arguments);

		let postId = 0;
		if (typeof id === 'object') {
			postId = parseInt(this.getId(id), 10);
		}

		if (postId > 0) {
			fillEntranceCheckboxes(postId);
		}
	};
}(jQuery));
