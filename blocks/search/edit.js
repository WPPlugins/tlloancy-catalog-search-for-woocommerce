(function (blocks, element, blockEditor, i18n) {
	var el = element.createElement;
	var useBlockProps = blockEditor.useBlockProps;
	var __ = i18n.__;

	blocks.registerBlockType("tllocs/loupe", {
		edit: function () {
			var props = useBlockProps({ className: "tllocs-search" });
			return el(
				"div",
				props,
				el(
					"p",
					{ style: { margin: 0, fontSize: "13px" } },
					__("Catalog Search for WooCommerce. Layout: Settings → Catalog Search for WooCommerce (vertical / horizontal).", "tlloancy-catalog-search-for-woocommerce")
				)
			);
		},
		save: function () {
			return null;
		},
	});
})(window.wp.blocks, window.wp.element, window.wp.blockEditor, window.wp.i18n);
