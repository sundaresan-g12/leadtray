/* LeadTray: copy buttons, delete confirmation, lead selection and form editor. */
(function () {
	'use strict';

	document.addEventListener('click', function (event) {
		var button = event.target.closest('[data-leadtray-copy]');
		if (!button) { return; }
		var code = button.previousElementSibling;
		var target = button.querySelector('span') || button;
		var done = function () {
			if (button.dataset.leadtrayBusy) { return; }
			var label = target.textContent;
			button.dataset.leadtrayBusy = '1';
			target.textContent = button.dataset.leadtrayCopied || label + ' ✓';
			setTimeout(function () {
				target.textContent = label;
				delete button.dataset.leadtrayBusy;
			}, 1500);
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

	/* The delete links and button work on their own; the dialog asks first. */
	var dialog = document.getElementById('leadtray-delete');
	var confirmed = null;
	function ask(title, warning, href, action) {
		dialog.querySelector('h2').textContent = title;
		dialog.querySelector('p').textContent = warning;
		dialog.querySelector('a').href = href;
		confirmed = action;
		dialog.showModal();
	}
	if (dialog) {
		document.addEventListener('click', function (event) {
			var link = event.target.closest('[data-leadtray-delete]');
			if (!link) { return; }
			event.preventDefault();
			ask(link.dataset.leadtrayDelete, link.dataset.leadtrayWarning, link.href, null);
		});
		dialog.addEventListener('click', function (event) {
			if (event.target === dialog || event.target.closest('button')) { dialog.close(); }
			if (event.target.closest('a') && confirmed) {
				event.preventDefault();
				dialog.close();
				confirmed();
			}
		});
	}

	/* Selecting leads shows how many, with the button that deletes them. */
	var leads = document.getElementById('leadtray-leads');
	if (leads && dialog) {
		var bar = leads.querySelector('.leadtray-selection');
		var count = bar.querySelector('strong');
		var remove = bar.querySelector('[type="submit"]');
		var all = leads.querySelector('[data-leadtray-all]');
		var boxes = Array.from(leads.querySelectorAll('[name="leads[]"]'));
		var chosen = function () { return boxes.filter(function (box) { return box.checked; }).length; };
		var update = function () {
			var number = chosen();
			bar.hidden = number === 0;
			/* Also keeps the Enter key from sending an empty selection. */
			remove.disabled = number === 0;
			count.textContent = count.dataset.leadtrayCount.replace('%s', number);
			all.checked = number === boxes.length;
			all.indeterminate = number > 0 && number < boxes.length;
		};
		leads.addEventListener('change', function (event) {
			if (event.target === all) {
				boxes.forEach(function (box) { box.checked = all.checked; });
			}
			update();
		});
		leads.addEventListener('reset', function () { setTimeout(update); });
		window.addEventListener('pageshow', update);
		remove.addEventListener('click', function (event) {
			event.preventDefault();
			var number = chosen();
			var title = number === 1 ? remove.dataset.leadtrayOne : remove.dataset.leadtrayMany.replace('%s', number);
			ask(title, remove.dataset.leadtrayWarning, '#', function () { leads.requestSubmit(remove); });
		});
		update();
	}

	var form = document.getElementById('leadtray-editor');
	if (!form) { return; }

	var data = JSON.parse(document.getElementById('leadtray-editor-data').textContent);
	var text = data.text;
	var list = document.getElementById('leadtray-fields');
	var unsaved = document.getElementById('leadtray-unsaved');
	var changed = false;
	var counter = 0;
	var open = null;

	var icons = {
		open: 'M9 6l6 6-6 6',
		up: 'M12 19V5M6 11l6-6 6 6',
		down: 'M12 5v14M6 13l6 6 6-6',
		remove: 'M5 7h14M10 7V4h4v3M7 7l1 13h8l1-13',
		removeOption: 'M6 6l12 12M18 6L6 18',
		plus: 'M12 5v14M5 12h14'
	};

	function newField() {
		return { key: '', type: 'text', label: '', placeholder: '', 'default': '', required: false, width: 'half', html_id: '', choices: [], pages: false };
	}

	/* An option is edited as its label, or as "value|label" when the two differ. */
	var fields = data.fields.map(function (field) {
		var copy = Object.assign(newField(), field);
		copy.choices = (field.options || []).map(function (option) {
			return { name: option.value === option.label ? option.label : option.value + '|' + option.label, url: option.url || '' };
		});
		copy.pages = copy.choices.some(function (item) { return item.url !== ''; });
		return copy;
	});

	function readOptions(field) {
		return field.choices.map(function (choice) {
			var cut = choice.name.indexOf('|');
			var label = (cut < 0 ? choice.name : choice.name.slice(cut + 1)).trim();
			return { value: cut < 0 ? label : choice.name.slice(0, cut).trim(), label: label, url: field.pages ? choice.url.trim() : '' };
		}).filter(function (option) { return option.label !== ''; });
	}

	function touch() {
		changed = true;
		unsaved.textContent = text.unsaved;
	}

	function el(tag, props, children) {
		var node = Object.assign(document.createElement(tag), props);
		(children || []).forEach(function (child) { node.append(child); });
		return node;
	}

	function icon(name) {
		var svg = document.createElementNS('http://www.w3.org/2000/svg', 'svg');
		var path = document.createElementNS('http://www.w3.org/2000/svg', 'path');
		svg.setAttribute('class', 'leadtray-icon');
		svg.setAttribute('viewBox', '0 0 24 24');
		svg.setAttribute('aria-hidden', 'true');
		path.setAttribute('d', icons[name]);
		svg.append(path);
		return svg;
	}

	function labelled(label, control, help) {
		control.id = 'leadtray-field-' + (++counter);
		var parts = [el('label', { htmlFor: control.id, textContent: label }), control];
		if (help) {
			parts.push(el('p', { id: control.id + '-help', textContent: help }));
			control.setAttribute('aria-describedby', control.id + '-help');
		}
		return el('div', { className: 'leadtray-setting' }, parts);
	}

	function input(object, name, after) {
		var control = el('input', { type: 'text', value: object[name] });
		control.addEventListener('input', function () {
			object[name] = control.value;
			if (after) { after(); }
		});
		return control;
	}

	function choice(field, name, choices, after) {
		var control = el('select', {}, Object.keys(choices).map(function (value) {
			return el('option', { value: value, textContent: choices[value] });
		}));
		control.value = field[name];
		control.addEventListener('change', function () {
			field[name] = control.value;
			after();
		});
		return control;
	}

	/* A button for one field. Without a visible text its name is only read aloud. */
	function action(name, field, disabled, run, visible) {
		var button = el('button', { type: 'button', className: visible ? 'leadtray-btn' : 'leadtray-iconbtn leadtray-iconbtn--' + name, disabled: disabled }, [icon(name)]);
		if (visible) { button.append(text[name]); } else { button.title = text[name]; }
		button.setAttribute('aria-label', text[name] + ': ' + (field.label || text.newField));
		button.dataset.action = name;
		button.addEventListener('click', function () { touch(); run(); });
		return button;
	}

	function optionRows(field) {
		var box = el('div', { className: 'leadtray-options' });
		var show = function (focus) {
			if (!field.choices.length) { field.choices.push({ name: '', url: '' }); }
			box.replaceChildren.apply(box, field.choices.map(function (item, index) {
				var number = index + 1;
				var name = input(item, 'name');
				var url = input(item, 'url', function () { needed(); });
				/* An option with a page needs a name, and a dropdown needs an option. */
				var needed = function () { name.required = index === 0 || (field.pages && item.url.trim() !== ''); };
				needed();
				name.setAttribute('aria-label', text.option.replace('%s', number));
				url.setAttribute('aria-label', text.page.replace('%s', number));
				url.placeholder = text.pageExample;
				url.spellcheck = false;
				var remove = el('button', { type: 'button', className: 'leadtray-iconbtn', title: text.removeOption.replace('%s', number) }, [icon('removeOption')]);
				remove.setAttribute('aria-label', remove.title);
				remove.addEventListener('click', function () {
					touch();
					field.choices.splice(index, 1);
					show(Math.max(0, index - 1));
				});
				return el('div', { className: 'leadtray-options__row' }, [el('div', {}, field.pages ? [name, url] : [name]), remove]);
			}));
			if (focus !== undefined) { box.children[focus].querySelector('input').focus(); }
		};
		var add = el('button', { type: 'button', className: 'leadtray-btn' }, [icon('plus'), text.addOption]);
		add.addEventListener('click', function () {
			touch();
			field.choices.push({ name: '', url: '' });
			show(field.choices.length - 1);
		});
		/* Pages typed before unticking come back when it is ticked again. */
		var pages = el('input', { type: 'checkbox', checked: field.pages });
		pages.addEventListener('change', function () { field.pages = pages.checked; show(); });
		show();
		return el('fieldset', { className: 'leadtray-setting' }, [el('legend', { textContent: text.options }), box, add, el('label', { className: 'leadtray-check' }, [pages, text.pages])]);
	}

	function toggle(field) {
		open = field;
		Array.from(list.children).forEach(function (row, index) {
			var isOpen = fields[index] === open;
			row.classList.toggle('leadtray-field--open', isOpen);
			row.querySelector('.leadtray-field__toggle').setAttribute('aria-expanded', isOpen);
			row.querySelector('.leadtray-field__body').hidden = !isOpen;
		});
	}

	function card(field, index) {
		var isSelect = field.type === 'select';
		var name = el('strong');
		var info = el('span', { className: 'leadtray-field__info' });
		var describe = function () {
			name.textContent = field.label || text.newField;
			if (field.required) {
				var star = el('span', { className: 'leadtray-field__star', textContent: ' *' });
				star.setAttribute('aria-hidden', 'true');
				name.append(star);
			}
			info.textContent = [data.types[field.type], field.width === 'full' ? text.fullWidth : text.halfWidth].join(' · ');
			if (field.required) { info.append(el('span', { className: 'screen-reader-text', textContent: ' · ' + text.required })); }
		};
		describe();

		var label = input(field, 'label', describe);
		label.required = true;

		var required = el('input', { type: 'checkbox', checked: !!field.required });
		required.addEventListener('change', function () { field.required = required.checked; describe(); });

		var move = function (to, action) {
			fields.splice(to, 0, fields.splice(index, 1)[0]);
			draw();
			var buttons = Array.from(list.children[to].querySelectorAll('[data-action="' + action + '"]:not(:disabled)'));
			(buttons.find(function (button) { return button.offsetParent; }) || list.children[to].querySelector('.leadtray-field__toggle')).focus();
		};
		var up = function (visible) { return action('up', field, index === 0, function () { move(index - 1, 'up'); }, visible); };
		var down = function (visible) { return action('down', field, index === fields.length - 1, function () { move(index + 1, 'down'); }, visible); };

		var type = labelled(text.type, choice(field, 'type', data.types, function () {
			draw();
			list.children[index].querySelector('select').focus();
		}));
		var key = input(field, 'key');
		key.maxLength = data.keyMax;
		key.spellcheck = false;

		var more = [
			labelled(isSelect ? text.first : text.example, input(field, 'placeholder'), isSelect ? text.firstHelp : text.exampleHelp),
			labelled(isSelect ? text.defaultOption : text['default'], input(field, 'default')),
			labelled(text.key, key, text.keyHelp),
			labelled(text.htmlId, input(field, 'html_id'), text.htmlIdHelp)
		];
		if (isSelect) { more.push(el('p', { className: 'leadtray-setting--wide', textContent: text.optionsValue })); }

		var body = el('div', { className: 'leadtray-field__body', id: 'leadtray-field-' + (++counter) }, [
			el('div', { className: 'leadtray-field__main' }, [
				labelled(text.label, label),
				type,
				labelled(text.width, choice(field, 'width', { half: text.half, full: text.full }, describe))
			]),
			el('label', { className: 'leadtray-check' }, [required, text.required])
		].concat(isSelect ? [optionRows(field)] : [], [
			el('details', { className: 'leadtray-more' }, [el('summary', { textContent: text.more }), el('div', { className: 'leadtray-grid' }, more)]),
			el('div', { className: 'leadtray-field__move' }, [up(true), down(true)])
		]));

		var button = el('button', { type: 'button', className: 'leadtray-field__toggle' }, [icon('open'), el('span', {}, [name, info])]);
		button.setAttribute('aria-controls', body.id);
		button.addEventListener('click', function () { toggle(open === field ? null : field); });

		return el('div', { className: 'leadtray-field' }, [
			el('div', { className: 'leadtray-field__head' }, [
				button,
				up(),
				down(),
				action('remove', field, false, function () {
					fields.splice(index, 1);
					draw();
					document.getElementById('leadtray-add').focus();
				})
			]),
			body
		]);
	}

	function draw() {
		list.replaceChildren.apply(list, fields.map(card));
		toggle(open);
	}

	document.getElementById('leadtray-add').addEventListener('click', function () {
		touch();
		open = newField();
		fields.push(open);
		draw();
		list.lastElementChild.querySelector('.leadtray-field__body input').focus();
	});

	/* Something to correct inside a closed field: open it, so the browser can point at it. */
	var pointed = false;
	form.addEventListener('invalid', function (event) {
		var row = event.target.closest('.leadtray-field');
		if (row && !pointed) { toggle(fields[Array.from(list.children).indexOf(row)]); }
		pointed = true;
		setTimeout(function () { pointed = false; });
	}, true);

	form.addEventListener('input', touch);
	form.addEventListener('submit', function () {
		changed = false;
		form.elements.leadtray_definition.value = JSON.stringify({
			steps: [{
				title: '',
				fields: fields.map(function (field) {
					var copy = Object.assign({}, field, { options: field.type === 'select' ? readOptions(field) : [] });
					delete copy.choices;
					delete copy.pages;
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
