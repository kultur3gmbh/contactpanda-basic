(function () {
	'use strict';
	const config = window.ContactPandaAccountFields;
	if (!config) return;
	document.querySelectorAll('[data-cp-account-fields]').forEach(function (panel) {
		const email = panel.querySelector('[data-cp-account-email]');
		const username = panel.querySelector('[data-cp-account-username]');
		const existing = panel.querySelector('[data-cp-account-existing]');
		const output = panel.querySelector('[data-cp-account-availability]');
		if (!email || !username || !output) return;
		let timer, request = 0;

		function reset() {
			request++;
			clearTimeout(timer);
			output.textContent = '';
			panel.querySelectorAll('[data-cp-account-new]').forEach(function (field) {
				field.hidden = Boolean(existing && existing.checked);
			});
		}
		function schedule() {
			reset();
			const token = request;
			timer = setTimeout(async function () {
				const data = new URLSearchParams({
					action: 'contactpanda_account_availability',
					nonce: config.nonce,
					email: email.value.trim(),
					username: existing && existing.checked ? '' : username.value.trim()
				});
				try {
					const response = await fetch(config.url, {method: 'POST', credentials: 'same-origin', body: data});
					const result = await response.json();
					if (request === token && response.ok && result.success) {
						output.textContent = [result.data.email, result.data.username].filter(Boolean).join(' ');
					}
				} catch (error) {
					// The server validates both fields again when saving.
				}
			}, 300);
		}
		panel.addEventListener('contactpanda-account-fields-reset', reset);
		email.addEventListener('input', schedule);
		username.addEventListener('input', schedule);
		if (existing) existing.addEventListener('change', schedule);
	});
}());
