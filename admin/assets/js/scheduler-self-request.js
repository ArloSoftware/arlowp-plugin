/* global arloSelfRequest */
document.addEventListener('DOMContentLoaded', function () {
	'use strict';

	var button = document.getElementById('arlo-self-request-test');
	var result = document.getElementById('arlo-self-request-result');

	if (!button || !result) {
		return;
	}

	var running = false;

	function element(tag, className, text) {
		var node = document.createElement(tag);
		if (className) {
			node.className = className;
		}
		if (text !== undefined) {
			node.textContent = text;
		}
		return node;
	}

	// The server's strings are only ever shown as text, never as markup.
	function verdict(passed, headline) {
		var line = element('p', 'arlo-self-request-verdict');
		var icon = element('i', 'arlo-icons8 size-21 ' + (passed ? 'arlo-icons8-checkmark green' : 'arlo-icons8-cancel red'));
		var label = element('span', 'screen-reader-text', passed ? arloSelfRequest.passed : arloSelfRequest.failure);
		line.appendChild(icon);
		line.appendChild(label);
		line.appendChild(element('span', '', headline));
		return line;
	}

	function copyButton(text) {
		if (!navigator.clipboard || !navigator.clipboard.writeText) {
			return null;
		}
		var copy = element('button', 'button', arloSelfRequest.copy);
		copy.type = 'button';
		copy.addEventListener('click', function () {
			navigator.clipboard.writeText(text).then(function () {
				copy.textContent = arloSelfRequest.copied;
			});
		});
		return copy;
	}

	function showMessage(text) {
		result.textContent = '';
		result.appendChild(element('p', '', text));
	}

	function showResult(data) {
		var passed = data.status === 'pass';
		result.textContent = '';
		result.appendChild(verdict(passed, data.headline));
		// A pass needs no explanation, so only a failure carries the advice and the support details.
		if (passed) {
			return;
		}
		var box = element('div', 'arlo-self-request-details');
		if (data.advice) {
			box.appendChild(element('p', '', data.advice));
		}
		var text = data.details.join('\n');
		box.appendChild(element('pre', '', text));
		var copy = copyButton(text);
		if (copy) {
			box.appendChild(copy);
		}
		result.appendChild(box);
	}

	function request() {
		var payload = new FormData();
		payload.append('action', 'arlo_test_self_request');
		payload.append('nonce', arloSelfRequest.nonce);
		return fetch(arloSelfRequest.ajaxUrl, { method: 'POST', credentials: 'same-origin', body: payload })
			.then(function (response) {
				// A throttled test answers with a JSON error body, so read it before judging the status.
				return response.json().catch(function () {
					return null;
				});
			})
			.then(function (response) {
				if (response && response.success && response.data && typeof response.data.headline === 'string' &&
					['pass', 'fail'].indexOf(response.data.status) !== -1 && Array.isArray(response.data.details)) {
					return response.data;
				}
				var tooSoon = response && response.data && response.data.code === 'too_soon';
				throw new Error(tooSoon ? 'too_soon' : 'invalid');
			});
	}

	button.addEventListener('click', function () {
		if (running) {
			return;
		}
		running = true;
		button.disabled = true;
		showMessage(arloSelfRequest.testing);
		request()
			.then(showResult)
			.catch(function (error) {
				showMessage(error && error.message === 'too_soon' ? arloSelfRequest.tooSoon : arloSelfRequest.failed);
			})
			.then(function () {
				running = false;
				button.disabled = false;
			});
	});
});
