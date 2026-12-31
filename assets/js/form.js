/* LeadTray: sends forms without reloading the page. */
(function () {
	'use strict';

	document.querySelectorAll('form[data-leadtray]').forEach(function (form) {
		var config = JSON.parse(form.dataset.leadtray);
		var button = form.querySelector('.leadtray-button');
		var success = form.querySelector('[role="status"]');
		var failure = form.querySelector('[role="alert"]');
		var label = button.textContent;
		var state = 'ready';
		var leaving = 0;

		/* Some browsers remember a disabled button after a reload. */
		button.disabled = false;

		/* While sending, the button shows a loader and cannot be used. */
		function setBusy(busy) {
			button.disabled = busy;
			form.setAttribute('aria-busy', String(busy));
			button.textContent = busy ? config.sending : label;
			if (busy) {
				var loader = document.createElement('span');
				loader.className = 'leadtray-loader';
				loader.setAttribute('aria-hidden', 'true');
				button.prepend(loader);
			}
		}

		function wait(seconds) {
			return new Promise(function (resolve) { setTimeout(resolve, seconds * 1000); });
		}

		function post(data) {
			return fetch(config.url, { method: 'POST', body: data, credentials: 'same-origin' }).then(function (response) {
				return response.json();
			}).then(function (answer) {
				if (!answer || typeof answer.success !== 'boolean') { throw new Error('Unexpected answer'); }
				return answer;
			});
		}

		function send() {
			return post(new FormData(form));
		}

		/* A page from a cache can carry an old security token: get a new one. */
		function renew() {
			var data = new FormData();
			data.append('action', 'leadtray_token');
			data.append('leadtray_form', form.elements.leadtray_form.value);
			return post(data).then(function (answer) {
				if (!answer.success) { throw new Error('No token'); }
				Object.keys(answer.data.fields).forEach(function (name) {
					form.elements[name].value = answer.data.fields[name];
				});
				return wait(answer.data.wait);
			});
		}

		function clearError(control) {
			var note = document.getElementById(control.id + '-error');
			if (note) { note.remove(); }
			control.removeAttribute('aria-invalid');
			control.removeAttribute('aria-describedby');
		}

		function showErrors(errors) {
			var first = null;
			Object.keys(errors).forEach(function (key) {
				var control = form.elements['lt[' + key + ']'];
				if (!control) { return; }
				var note = document.createElement('span');
				note.className = 'leadtray-field-error';
				note.id = control.id + '-error';
				note.textContent = errors[key];
				control.insertAdjacentElement('afterend', note);
				control.setAttribute('aria-invalid', 'true');
				control.setAttribute('aria-describedby', note.id);
				first = first || control;
			});
			if (first) { first.focus(); }
		}

		function fail(message, errors) {
			state = 'ready';
			setBusy(false);
			button.focus();
			failure.textContent = message;
			failure.hidden = false;
			showErrors(errors || {});
		}

		/* The thank-you panel takes the place of the form, at the same height,
		   so the page below does not jump. */
		function showThanks(message, redirect) {
			var next = success.querySelector('.leadtray-thanks__next');
			form.style.minHeight = form.offsetHeight + 'px';
			form.classList.add('leadtray-form--sent');
			success.querySelector('.leadtray-thanks__text').textContent = message;
			next.hidden = !redirect;
			if (redirect) {
				next.querySelector('a').href = redirect;
				leaving = setTimeout(function () { window.location.assign(redirect); }, 3000);
			}
			success.hidden = false;
			form.reset();
			success.focus({ preventScroll: true });
			var box = success.getBoundingClientRect();
			if (box.top < 0 || box.bottom > window.innerHeight) { success.scrollIntoView({ block: 'center' }); }
		}

		function finish(message, redirect) {
			state = 'sent';
			setBusy(false);
			if (config.display === 'replace') {
				showThanks(message, redirect);
				return;
			}
			success.textContent = message;
			success.hidden = false;
			if (redirect) {
				/* Time to read the message before the next page opens. */
				setTimeout(function () { window.location.assign(redirect); }, 1500);
			}
			if (config.display === 'button' || redirect) {
				if (config.display === 'button') { button.textContent = message; }
				button.disabled = true;
			} else {
				form.reset();
				state = 'ready';
			}
		}

		/* Coming back with the browser's Back button: ready for a new message. */
		window.addEventListener('pageshow', function (event) {
			if (event.persisted && state === 'sent') {
				state = 'ready';
				clearTimeout(leaving);
				form.classList.remove('leadtray-form--sent');
				form.style.minHeight = '';
				success.hidden = true;
				setBusy(false);
			}
		});

		form.addEventListener('input', function (event) {
			if (event.target.getAttribute('aria-invalid')) { clearError(event.target); }
		});

		form.addEventListener('submit', function (event) {
			event.preventDefault();
			if (state !== 'ready') { return; }
			state = 'sending';
			success.hidden = true;
			failure.hidden = true;
			form.querySelectorAll('[aria-invalid]').forEach(clearError);
			/* The answers are read before the button is disabled. */
			var sending = send();
			setBusy(true);

			sending.then(function (answer) {
				return !answer.success && answer.data && answer.data.code === 'expired' ? renew().then(send) : answer;
			}).then(function (answer) {
				if (answer.success) {
					finish(answer.data.message, answer.data.redirect);
				} else {
					fail(answer.data && answer.data.message ? answer.data.message : config.offline, answer.data && answer.data.errors);
				}
			}).catch(function () {
				fail(config.offline);
			});
		});
	});
})();
