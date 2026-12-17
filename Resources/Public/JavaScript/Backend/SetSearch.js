/*
 * Qwissit for TYPO3: search above the choice of the set in the element form. Keeps the sets whose name or subject
 * contains the text and opens them as a list; a click (or Enter with one hit) chooses the set, which reloads the
 * form as before. Works as ES module (TYPO3 12+) and through RequireJS (TYPO3 11, no define needed).
 */
(function () {
	function norm(text) {
		return String(text).toLowerCase().normalize('NFD').replace(/[̀-ͯ]/g, '');
	}

	function setUp(input) {
		if (input.getAttribute('data-qw-ready')) {
			return;
		}
		var item = input.closest('.t3js-formengine-field-item, .formengine-field-item');
		var select = item ? item.querySelector('select') : null;
		if (!select) {
			return;
		}
		input.setAttribute('data-qw-ready', '1');
		// Rendered as field wizard below the choice: above it, where one looks first.
		var box = input.parentNode;
		var wrap = item.querySelector('.form-wizards-wrap');
		if (box && wrap && wrap.parentNode) {
			wrap.parentNode.insertBefore(box, wrap);
		}
		var original = Array.prototype.map.call(select.children, function (node) { return node.cloneNode(true); });

		function hits(query) {
			var nodes = [];
			var count = 0;
			var single = null;
			original.forEach(function (node) {
				if (node.tagName === 'OPTGROUP') {
					var group = node.cloneNode(false);
					var whole = norm(node.label).indexOf(query) >= 0;
					Array.prototype.forEach.call(node.children, function (option) {
						// The chosen set stays in the list (its value must not get lost) but counts only as a hit.
						var hit = !query || whole || norm(option.textContent).indexOf(query) >= 0;
						if (hit || option.value === select.value) {
							group.appendChild(option.cloneNode(true));
						}
						if (hit && option.value !== '') {
							count++;
							single = option.value;
						}
					});
					if (group.children.length) {
						nodes.push(group);
					}
				} else {
					var hit = node.value !== '' && (!query || norm(node.textContent).indexOf(query) >= 0);
					if (!query || hit || node.value === select.value) {
						nodes.push(node.cloneNode(true));
					}
					if (hit) {
						count++;
						single = node.value;
					}
				}
			});
			return { nodes: nodes, count: count, single: count === 1 ? single : null };
		}

		function show() {
			var query = norm(input.value.trim());
			var current = select.value;
			var found = hits(query);
			select.textContent = '';
			found.nodes.forEach(function (node) { select.appendChild(node); });
			select.value = current;
			// While searching the hits stay open as a list; empty search: the dropdown again.
			select.size = query ? Math.max(2, Math.min(12, select.options.length + select.querySelectorAll('optgroup').length)) : 0;
			if (!query) {
				select.removeAttribute('size');
			}
			return found;
		}

		function choose(value) {
			if (value === null || value === select.value) {
				return;
			}
			select.value = value;
			select.dispatchEvent(new Event('change', { bubbles: true }));
		}

		// Another set: the course of the old set does not fit any more. Empty it before TYPO3 saves and reloads the form.
		select.addEventListener('change', function () {
			var course = select.form ? select.form.querySelector('select[name$="[course][vDEF]"]') : null;
			if (!course) {
				return;
			}
			if (!course.querySelector('option[value=""]')) {
				course.insertBefore(new Option('', ''), course.firstChild);
			}
			course.value = '';
			course.dispatchEvent(new Event('change', { bubbles: true }));
		});

		input.addEventListener('input', show);
		input.addEventListener('keydown', function (event) {
			if (event.key === 'Enter') {
				// No submit of the whole form; one hit is chosen.
				event.preventDefault();
				choose(show().single);
			} else if (event.key === 'ArrowDown' && input.value.trim() !== '') {
				event.preventDefault();
				select.focus();
			} else if (event.key === 'Escape' && input.value !== '') {
				event.preventDefault();
				input.value = '';
				show();
			}
		});
	}

	function scan() {
		Array.prototype.forEach.call(document.querySelectorAll('[data-qw-set-search]'), setUp);
	}

	if (document.readyState === 'loading') {
		document.addEventListener('DOMContentLoaded', scan);
	} else {
		scan();
	}
	// Forms that appear later (inline records, reloads in place).
	new MutationObserver(scan).observe(document.documentElement, { childList: true, subtree: true });
})();
