/* Copyright (C) 2026 iLLixM
 * SPDX-License-Identifier: GPL-3.0-or-later
 */
(function () {
	'use strict';
	function initializeConfirmation() {
		var form = document.getElementById('msm-confirm-form');
		var button = document.getElementById('msm-final-submit');
		var status = document.getElementById('msm-submit-status');
		if (!form || !button || !status) { return; }
		var generated = null;

		form.addEventListener('submit', function (event) {
			if (generated) { event.preventDefault(); return; }
			if (event.submitter !== button) { return; }
			if (button.disabled) { event.preventDefault(); return; }
			generated = document.createElement('input');
			generated.type = 'hidden'; generated.name = 'action'; generated.value = 'book';
			generated.setAttribute('data-msm-action', '1');
			form.appendChild(generated);
			form.setAttribute('aria-busy', 'true');
			button.disabled = true;
			status.hidden = false;
			status.setAttribute('tabindex', '-1');
			status.focus();
		});
		window.addEventListener('pageshow', function () {
			if (!generated) { return; }
			generated.remove();
			generated = null;
			form.removeAttribute('aria-busy');
			button.disabled = false;
			status.hidden = true;
			status.removeAttribute('tabindex');
		});
	}
	function initializeResults() {
		var button = document.getElementById('msm-result-toggle');
		var table = document.getElementById('msm-booking-results');
		if (!button || !table) { return; }
		var details = table.querySelectorAll('[data-msm-result-detail]');
		var showLabel = button.getAttribute('data-show');
		var hideLabel = button.getAttribute('data-hide');
		if (!details.length || !showLabel || !hideLabel) { return; }

		function setExpanded(expanded) {
			for (var i = 0; i < details.length; i++) { details[i].hidden = !expanded; }
			button.textContent = expanded ? hideLabel : showLabel;
			button.setAttribute('aria-expanded', expanded ? 'true' : 'false');
		}
		button.addEventListener('click', function () {
			setExpanded(button.getAttribute('aria-expanded') !== 'true');
		});
		setExpanded(false);
		button.hidden = false;
	}
	function initialize() {
		initializeConfirmation();
		initializeResults();
	}
	if (document.readyState === 'loading') {
		document.addEventListener('DOMContentLoaded', initialize, {once: true});
	} else {
		initialize();
	}
}());
