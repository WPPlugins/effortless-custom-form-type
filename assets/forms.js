(() => {
	"use strict";

	const instances = document.querySelectorAll("[data-elcft-form-instance]");

	instances.forEach((root) => {
		const popup = root.querySelector(".elcft-popup");
		const form = root.querySelector(".elcft-form");
		const message = root.querySelector(".elcft-form-message");
		const submit = root.querySelector(".elcft-submit");
		const submitText = root.querySelector(".elcft-submit-text");
		const closeAfter = Math.max(
			0,
			Math.min(60, parseInt(root.dataset.closeAfter || "4", 10) || 0)
		);

		let previousFocus = null;
		let successTimer = null;
		let lockedStates = [];

		const editableControls = form
			? Array.from(
				form.querySelectorAll(
					'input:not([type="hidden"]), textarea, select, button[type="submit"]'
				)
			)
			: [];

		const lockForm = () => {
			lockedStates = editableControls.map((control) => ({
				control,
				disabled: control.disabled
			}));

			editableControls.forEach((control) => {
				control.disabled = true;
				control.setAttribute("aria-disabled", "true");
			});

			form && form.classList.add("is-submitting");
		};

		const unlockForm = () => {
			lockedStates.forEach(({ control, disabled }) => {
				control.disabled = disabled;

				if (disabled) {
					control.setAttribute("aria-disabled", "true");
				} else {
					control.removeAttribute("aria-disabled");
				}
			});

			form && form.classList.remove("is-submitting");
		};

		const keepSuccessLocked = () => {
			editableControls.forEach((control) => {
				control.disabled = true;
				control.setAttribute("aria-disabled", "true");
			});

			form && form.classList.remove("is-submitting");
			form && form.classList.add("is-success");
			root.classList.add("is-success");
		};

		let closePopup = null;

		if (popup) {
			const openPopup = () => {
				previousFocus = document.activeElement;
				popup.classList.add("is-open");
				popup.setAttribute("aria-hidden", "false");
				document.body.style.overflow = "hidden";

				const input = popup.querySelector(
					'input:not([type="hidden"]):not([type="file"]):not(:disabled), textarea:not(:disabled), select:not(:disabled)'
				);
				window.setTimeout(() => input && input.focus(), 80);
			};

			closePopup = () => {
				if (successTimer) {
					window.clearTimeout(successTimer);
					successTimer = null;
				}

				popup.classList.remove("is-open");
				popup.setAttribute("aria-hidden", "true");
				document.body.style.overflow = "";

				if (previousFocus && typeof previousFocus.focus === "function") {
					previousFocus.focus();
				}
			};

			root.querySelectorAll("[data-elcft-open]").forEach((button) => {
				button.addEventListener("click", openPopup);
			});

			root.querySelectorAll("[data-elcft-close]").forEach((button) => {
				button.addEventListener("click", closePopup);
			});

			document.addEventListener("keydown", (event) => {
				if (event.key === "Escape" && popup.classList.contains("is-open")) {
					closePopup();
				}
			});
		}

		if (!form) {
			return;
		}

		form.addEventListener("submit", async (event) => {
			event.preventDefault();

			if (form.classList.contains("is-success") || form.classList.contains("is-submitting")) {
				return;
			}

			message.textContent = "";
			message.className = "elcft-form-message";
			form.querySelectorAll('[aria-invalid="true"]').forEach((control) => {
				control.removeAttribute("aria-invalid");
			});

			if (!form.checkValidity()) {
				form.reportValidity();
				return;
			}

			// Checkbox groups cannot use the native "required" attribute.
			const groups = form.querySelectorAll(".elcft-field-checkbox fieldset[data-elcft-required]");
			for (const group of groups) {
				if (!group.querySelector("input:checked")) {
					message.textContent = group.dataset.elcftRequired;
					message.classList.add("is-error");
					const first = group.querySelector("input");
					first && first.focus();
					return;
				}
			}

			/*
			 * IMPORTANT:
			 * Build FormData before disabling fields. Disabled form controls are
			 * omitted by the browser when FormData is created.
			 */
			const formData = new FormData(form);
			const originalText = submitText ? submitText.textContent : "";

			lockForm();

			if (submitText) {
				submitText.textContent = ELCFTForms.i18n.working;
			}

			try {
				const response = await fetch(ELCFTForms.ajaxUrl, {
					method: "POST",
					body: formData,
					credentials: "same-origin"
				});

				let data = {};

				try {
					data = await response.json();
				} catch (e) {
					throw new Error(ELCFTForms.i18n.genericError);
				}

				if (!response.ok || !data.success) {
					const failure = new Error(
						data && data.data && data.data.message
							? data.data.message
							: ELCFTForms.i18n.genericError
					);
					failure.fields = data && data.data && data.data.errors ? data.data.errors : {};
					throw failure;
				}

				message.textContent = data.data.message;
				message.classList.add("is-success");

				/*
				 * Success: intentionally DO NOT reset or unlock the form.
				 * The submitted email/CAPTCHA remain visible but immutable.
				 */
				keepSuccessLocked();

				if (submitText) {
					submitText.textContent = ELCFTForms.i18n.sent || "Sent ✓";
				}

				if (data.data.redirect) {
					window.setTimeout(() => {
						window.location.href = data.data.redirect;
					}, 1200);
					return;
				}

				if (popup && closePopup && closeAfter > 0) {
					successTimer = window.setTimeout(() => {
						closePopup();
					}, closeAfter * 1000);
				}
			} catch (error) {
				message.textContent = error.message || ELCFTForms.i18n.genericError;
				message.classList.add("is-error");

				/*
				 * Validation/server/network error: make all fields editable again.
				 */
				unlockForm();

				Object.keys(error.fields || {}).forEach((key) => {
					const wrapper = form.querySelector('[data-elcft-field="' + key + '"]');

					if (wrapper) {
						wrapper.querySelectorAll("input, textarea, select").forEach((control) => {
							control.setAttribute("aria-invalid", "true");
						});
					}
				});

				if (submitText) {
					submitText.textContent = originalText;
				}

				const firstEditable =
					form.querySelector('[aria-invalid="true"]') ||
					form.querySelector(
						'input:not([type="hidden"]):not(:disabled), textarea:not(:disabled), select:not(:disabled)'
					);

				if (firstEditable && typeof firstEditable.focus === "function") {
					firstEditable.focus();
				}
			}
		});
	});
})();
