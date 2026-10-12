(function (blocks, element, blockEditor, i18n) {
	var el = element.createElement;
	var useBlockProps = blockEditor.useBlockProps;
	var __ = i18n.__;

	blocks.registerBlockType("tllocs/loupe", {
		edit: function () {
			var props = useBlockProps({ className: "tllocs-search tllocs-search--editor" });
			return el(
				"div",
				props,
				el(
					"span",
					{
						className: "tllocs-search__btn",
						"aria-hidden": "true",
						style: {
							display: "inline-flex",
							alignItems: "center",
							justifyContent: "center",
							width: "44px",
							height: "44px",
							borderRadius: "999px",
							color: "inherit",
						},
					},
					el(
						"svg",
						{ width: 22, height: 22, viewBox: "0 0 24 24", fill: "none" },
						el("circle", { cx: 11, cy: 11, r: 6.25, stroke: "currentColor", strokeWidth: 1.6 }),
						el("path", { d: "M16.2 16.2 21 21", stroke: "currentColor", strokeWidth: 1.6, strokeLinecap: "round" })
					)
				),
				el(
					"span",
					{ style: { fontSize: "12px", opacity: 0.7, marginLeft: "6px" } },
					__("Catalog Search for WooCommerce. Layout: Settings → Catalog Search for WooCommerce (vertical / horizontal).", "tlloancy-catalog-search-for-woocommerce")
				)
			);
		},
		save: function () {
			return null;
		},
	});
})(window.wp.blocks, window.wp.element, window.wp.blockEditor, window.wp.i18n);
