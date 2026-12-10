/* Copyright (C) 2026 DoliFisc - GPL v3 or later */

// Shows or hides the empty lines of a frame. Without JavaScript, the link displays all of them.
document.addEventListener("DOMContentLoaded", () => {
	for (const link of document.querySelectorAll(".dolifisc-more a")) {
		const show = link.textContent;
		link.addEventListener("click", (event) => {
			event.preventDefault();
			const all = link.closest("table").classList.toggle("dolifisc-all");
			link.textContent = all ? link.dataset.hide : show;
		});
	}
});
