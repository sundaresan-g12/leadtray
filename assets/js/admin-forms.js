/* LeadTray: form editor and shortcode copy buttons. */
(function () {
	'use strict';

	document.addEventListener('click', function (event) {
		var button = event.target.closest('[data-leadtray-copy]');
		if (!button) { return; }
		var code = button.previousElementSibling;
		var label = button.textContent;
		var done = function () {
			button.textContent = label + ' ✓';
			setTimeout(function () { button.textContent = label; }, 1500);
		};
		/* Without HTTPS browsers offer no clipboard: select the text instead. */
		var select = function () {
			window.getSelection().selectAllChildren(code);
			if (document.execCommand('copy')) { done(); }
		};
		if (navigator.clipboard && window.isSecureContext) {
			navigator.clipboard.writeText(button.dataset.leadtrayCopy).then(done, select);
		} else {
			select();
		}
	});

	var form = document.getElementById('leadtray-editor');
	if (!form) { return; }

	var data = JSON.parse(document.getElementById('leadtray-editor-data').textContent);
	var text = data.text;
	var list = document.getElementById('leadtray-fields');
	var changed = false;
	var counter = 0;

	/* Options are edited as text, one per line. */
	var fields = data.fields.map(function (field) {
		var copy = Object.assign({ key: '', type: 'text', label: '', placeholder: '', 'default': '', required: false, width: 'half', html_id: '' }, field);
		copy.optionsText = (field.options || []).map(function (option) {
			return option.value === option.label ? option.label : option.value + '|' + option.label;
		}).join('\n');
		/* A draft that was refused still has its list; a saved form has it in the options. */
		copy.redirectsText = (field.redirects || (field.options || []).filter(function (option) { return option.url; }).map(function (option) {
			return { option: option.label, url: option.url };
		})).map(function (line) { return line.option + ' => ' + line.url; }).join('\n');
		return copy;
	});

	function readOptions(value) {
		return value.split('\n').map(function (line) {
			var cut = line.indexOf('|');
			var label = (cut < 0 ? line : line.slice(cut + 1)).trim();
			return { value: cut < 0 ? label : line.slice(0, cut).trim(), label: label };
		}).filter(function (option) { return option.label !== ''; });
	}

	function readRedirects(value) {
		return value.split('\n').filter(function (line) { return line.trim() !== ''; }).map(function (line) {
			var cut = line.lastIndexOf('=>');
			return { option: (cut < 0 ? line : line.slice(0, cut)).trim(), url: cut < 0 ? '' : line.slice(cut + 2).trim() };
		});
	}

	function el(tag, props, children) {
		var node = Object.assign(document.createElement(tag), props);
		(children || []).forEach(function (child) { node.append(child); });
		return node;
	}

	function labelled(label, control, help) {
		control.id = 'leadtray-field-' + (++counter);
		var parts = [el('label', { htmlFor: control.id, textContent: label }), control];
		if (help) { parts.push(el('span', { className: 'description', textContent: help })); }
		return el('div', { className: 'leadtray-setting' }, parts);
	}

	function input(field, name, tag) {
		var control = tag ? el(tag, { value: field[name] }) : el('input', { type: 'text', value: field[name] });
		control.addEventListener('input', function () { field[name] = control.value; });
		return control;
	}

	function choice(field, name, choices, after) {
		var control = el('select', {}, Object.keys(choices).map(function (value) {
			return el('option', { value: value, textContent: choices[value] });
		}));
		control.value = field[name];
		control.addEventListener('change', function () {
			field[name] = control.value;
			if (after) { after(); }
		});
		return control;
	}

	function action(label, field, name, disabled, run) {
		var button = el('button', { type: 'button', className: 'button button-small', textContent: label, disabled: disabled });
		button.setAttribute('aria-label', label + ': ' + field.label);
		button.dataset.action = name;
		button.addEventListener('click', function () { changed = true; run(); });
		return button;
	}

	function card(field, index) {
		var isSelect = field.type === 'select';
		var heading = el('strong', { textContent: field.label || text.newField });
		var label = input(field, 'label');
		label.required = true;
		label.addEventListener('input', function () { heading.textContent = field.label || text.newField; });

		var required = el('input', { type: 'checkbox', checked: !!field.required });
		required.addEventListener('change', function () { field.required = required.checked; });

		var move = function (to, name) {
			fields.splice(to, 0, fields.splice(index, 1)[0]);
			draw();
			var card = list.children[to];
			(card.querySelector('[data-action="' + name + '"]:not(:disabled)') || card.querySelector('input')).focus();
		};

		var settings = [
			labelled(text.label, label),
			labelled(text.type, choice(field, 'type', data.types, function () {
				draw();
				list.children[index].querySelectorAll('select')[0].focus();
			})),
			labelled(text.width, choice(field, 'width', { half: text.half, full: text.full }))
		];
		if (isSelect) {
			var options = input(field, 'optionsText', 'textarea');
			options.rows = 5;
			options.required = true;
			var wrap = labelled(text.options, options, text.optionsHelp);
			wrap.classList.add('leadtray-setting--wide');
			settings.push(wrap);

			var redirects = input(field, 'redirectsText', 'textarea');
			redirects.rows = 4;
			var redirectsWrap = labelled(text.redirects, redirects, text.redirectsHelp);
			redirectsWrap.classList.add('leadtray-setting--wide');
			settings.push(redirectsWrap);
		}
		var key = input(field, 'key');
		key.placeholder = text.keyAuto;
		key.maxLength = data.keyMax;
		key.spellcheck = false;

		settings.push(
			labelled(isSelect ? text.firstOption : text.placeholder, input(field, 'placeholder')),
			labelled(isSelect ? text.defaultOption : text['default'], input(field, 'default')),
			labelled(text.key, key),
			labelled(text.htmlId, input(field, 'html_id'))
		);

		return el('div', { className: 'leadtray-card' }, [
			el('div', { className: 'leadtray-card__head' }, [
				heading,
				el('label', {}, [required, ' ' + text.required]),
				action(text.up, field, 'up', index === 0, function () { move(index - 1, 'up'); }),
				action(text.down, field, 'down', index === fields.length - 1, function () { move(index + 1, 'down'); }),
				action(text.remove, field, 'remove', false, function () {
					fields.splice(index, 1);
					draw();
					document.getElementById('leadtray-add').focus();
				})
			]),
			el('div', { className: 'leadtray-card__body' }, settings)
		]);
	}

	function draw() {
		list.replaceChildren.apply(list, fields.map(card));
	}

	document.getElementById('leadtray-add').addEventListener('click', function () {
		changed = true;
		fields.push({ key: '', type: 'text', label: '', placeholder: '', 'default': '', required: false, width: 'half', html_id: '', optionsText: '', redirectsText: '' });
		draw();
		list.lastElementChild.querySelector('.leadtray-card__body input').focus();
	});

	form.addEventListener('input', function () { changed = true; });
	form.addEventListener('submit', function () {
		changed = false;
		form.elements.leadtray_definition.value = JSON.stringify({
			steps: [{
				title: '',
				fields: fields.map(function (field) {
					var copy = Object.assign({}, field, {
						options: field.type === 'select' ? readOptions(field.optionsText) : [],
						redirects: field.type === 'select' ? readRedirects(field.redirectsText) : []
					});
					delete copy.optionsText;
					delete copy.redirectsText;
					return copy;
				})
			}]
		});
	});
	window.addEventListener('beforeunload', function (event) {
		if (changed) { event.preventDefault(); }
	});

	draw();
})();
