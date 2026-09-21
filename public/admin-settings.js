(function () {
	"use strict";
	var input = document.getElementById("tllocs-color");
	var swatch = document.getElementById("tllocs-color-preview");
	if (!input || !swatch) {
		return;
	}
	input.addEventListener("input", function () {
		if (/^#[0-9a-fA-F]{8}$/.test(input.value)) {
			swatch.style.background = input.value;
		}
	});
})();
