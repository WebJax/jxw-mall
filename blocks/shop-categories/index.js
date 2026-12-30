(function (blocks, element, blockEditor, serverSideRender) {
	var el = element.createElement;
	var useBlockProps = blockEditor.useBlockProps;
	var ServerSideRender = serverSideRender;

	blocks.registerBlockType('centershop/shop-categories', {
		edit: function () {
			var blockProps = useBlockProps({
				className: 'centershop-shop-categories-editor'
			});

			return el(
				'div',
				blockProps,
				el(ServerSideRender, {
					block: 'centershop/shop-categories'
				})
			);
		},
		save: function () {
			return null;
		}
	});
})(window.wp.blocks, window.wp.element, window.wp.blockEditor, window.wp.serverSideRender);
