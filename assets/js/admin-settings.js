/* LeadTray: settings page. */
(function () {
	'use strict';

	var form = document.getElementById('leadtray-settings');
	if (!form) { return; }

	var fields = Array.from(form.querySelectorAll('input, textarea'));
	var unsaved = document.getElementById('leadtray-unsaved');
	var update = function () {
		var changed = fields.some(function (field) {
			return field.type === 'file' ? false : field.type === 'radio' ? field.checked !== field.defaultChecked : field.value !== field.defaultValue;
		});
		var text = changed ? unsaved.dataset.leadtrayText : '';
		if (unsaved.textContent !== text) { unsaved.textContent = text; }
	};
	form.addEventListener('input', update);
	/* Browsers may put earlier entries back after a reload. */
	window.addEventListener('pageshow', update);

	/* Reads the key file in the browser into the text box. */
	var key = document.getElementById('leadtray-key');
	var file = document.getElementById('leadtray-key-file');
	file.hidden = false;
	file.addEventListener('change', function () {
		if (!file.files.length) { return; }
		var reader = new FileReader();
		reader.onload = function () {
			key.value = reader.result;
			update();
		};
		reader.readAsText(file.files[0]);
	});

	/* Buttons that test what is typed in a field, saved or not. */
	form.querySelectorAll('[data-leadtray-test]').forEach(function (test) {
		var field = document.getElementById(test.dataset.leadtrayTest);
		var result = document.querySelector('#' + field.id + '-result .leadtray-message');
		var label = test.querySelector('span');
		var idle = label.textContent;
		var latest = 0;

		function show(answer) {
			result.classList.toggle('leadtray-message--ok', answer.sent === true);
			result.querySelector('strong').textContent = answer.title;
			result.querySelector('span').textContent = answer.text;
			result.hidden = false;
		}

		/* A result is only true for the value that was tested. */
		field.addEventListener('input', function () {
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
				body: new URLSearchParams({ action: test.dataset.leadtrayAction, _ajax_nonce: test.dataset.leadtrayNonce, value: field.value })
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
	});
})();
