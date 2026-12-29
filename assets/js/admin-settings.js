/* LeadTray: settings page. */
(function () {
	'use strict';

	var form = document.getElementById('leadtray-settings');
	if (!form) { return; }

	var fields = Array.from(form.querySelectorAll('input'));
	var unsaved = document.getElementById('leadtray-unsaved');
	var update = function () {
		var changed = fields.some(function (field) {
			return field.type === 'radio' ? field.checked !== field.defaultChecked : field.value !== field.defaultValue;
		});
		var text = changed ? unsaved.dataset.leadtrayText : '';
		if (unsaved.textContent !== text) { unsaved.textContent = text; }
	};
	form.addEventListener('input', update);
	/* Browsers may put earlier entries back after a reload. */
	window.addEventListener('pageshow', update);

	var email = document.getElementById('leadtray-notify');
	var test = document.getElementById('leadtray-test');
	var label = test.querySelector('span');
	var idle = label.textContent;
	var result = document.querySelector('#leadtray-test-result .leadtray-message');
	var latest = 0;

	function show(answer) {
		result.classList.toggle('leadtray-message--ok', answer.sent === true);
		result.querySelector('strong').textContent = answer.title;
		result.querySelector('span').textContent = answer.text;
		result.hidden = false;
	}

	/* A result is only true for the address it was sent to. */
	email.addEventListener('input', function () {
		latest++;
		result.hidden = true;
	});

	test.hidden = false;
	test.addEventListener('click', function () {
		if (test.getAttribute('aria-disabled')) { return; }
		var current = ++latest;
		test.setAttribute('aria-disabled', 'true');
		label.textContent = test.dataset.leadtrayBusy;
		result.hidden = true;
		fetch(test.dataset.leadtrayUrl, {
			method: 'POST',
			credentials: 'same-origin',
			body: new URLSearchParams({ action: test.dataset.leadtrayAction, _ajax_nonce: test.dataset.leadtrayNonce, email: email.value })
		}).then(function (response) {
			return response.json();
		}).then(function (answer) {
			if (!answer || !answer.title) { throw new Error(); }
			return answer;
		}).catch(function () {
			return { sent: false, title: test.dataset.leadtrayError, text: test.dataset.leadtrayHelp };
		}).then(function (answer) {
			test.removeAttribute('aria-disabled');
			label.textContent = idle;
			if (current === latest) { show(answer); }
		});
	});
})();
