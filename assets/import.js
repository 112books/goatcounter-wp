/* global gcwpImport, gcwpImportI18n */
/**
 * Importador de l'històric de Google Analytics (Analytics → Importa).
 *
 * Flux: analitza el CSV al servidor (admin-ajax) → mostra un resum → envia
 * les visites en lots a GoatCounter, respectant el límit de peticions de
 * l'API (4 per segon).
 */
(function () {
	'use strict';

	var cfg = window.gcwpImport;
	if (!cfg) {
		return;
	}

	var i18n = window.gcwpImportI18n || {};

	function t(key, fallback) {
		return (i18n && typeof i18n[key] === 'string' && i18n[key].length) ? i18n[key] : fallback;
	}

	function format(str, value) {
		return String(str).replace(/%d|%s/, value);
	}

	var form      = document.getElementById('gcwp-import-form');
	var fileInput = document.getElementById('gcwp-import-file');
	var untilInput = document.getElementById('gcwp-import-until');
	var factorInput = document.getElementById('gcwp-import-factor');
	var markInput = document.getElementById('gcwp-import-mark');
	var analyseBtn = document.getElementById('gcwp-import-analyse');
	var spinner   = document.getElementById('gcwp-import-spinner');
	var errorBox  = document.getElementById('gcwp-import-error');
	var preview   = document.getElementById('gcwp-import-preview');
	var summary   = document.getElementById('gcwp-import-summary');
	var existsBox = document.getElementById('gcwp-import-exists');
	var startBtn  = document.getElementById('gcwp-import-start');
	var reanalyseBtn = document.getElementById('gcwp-import-reanalyse');
	var progress  = document.getElementById('gcwp-import-progress');
	var bar       = document.getElementById('gcwp-import-bar');
	var countBox  = document.getElementById('gcwp-import-count');
	var statusBox = document.getElementById('gcwp-import-status');
	var stopBtn   = document.getElementById('gcwp-import-stop');
	var logBox    = document.getElementById('gcwp-import-log');

	if (!form) {
		return;
	}

	var state = { id: '', total: 0, running: false, stop: false };

	function number(n) {
		return new Intl.NumberFormat().format(n);
	}

	function showError(msg) {
		errorBox.textContent = msg;
		errorBox.hidden = false;
	}

	function clearError() {
		errorBox.hidden = true;
		errorBox.textContent = '';
	}

	function row(label, value, hint) {
		var el = document.createElement('div');
		var l = document.createElement('span');
		var v = document.createElement('strong');
		l.textContent = label;
		v.textContent = value;
		el.appendChild(l);
		el.appendChild(v);
		if (hint) {
			var h = document.createElement('small');
			h.textContent = hint;
			el.appendChild(h);
		}
		return el;
	}

	function post(data) {
		var body = new FormData();
		body.append('action', data.action);
		body.append('nonce', cfg.nonce);
		Object.keys(data).forEach(function (k) {
			if (k === 'action' || data[k] === undefined || data[k] === null) {
				return;
			}
			body.append(k, data[k]);
		});
		return fetch(cfg.ajaxUrl, {
			method: 'POST',
			body: body,
			credentials: 'same-origin'
		}).then(function (r) {
			return r.text().then(function (text) {
				try {
					return JSON.parse(text);
				} catch (e) {
					throw new Error(format(t('unexpectedResp', 'Unexpected server response (%d).'), r.status));
				}
			});
		});
	}

	function analyse() {
		clearError();

		var data = {
			action: 'gcwp_import_analyse',
			until: untilInput.value,
			factor: factorInput.value,
			mark: markInput.value
		};

		if (state.id) {
			data.import_id = state.id;
		} else {
			if (!fileInput.files || !fileInput.files[0]) {
				showError(t('chooseCsv', 'Please choose the CSV file exported from Google Analytics.'));
				return;
			}
			data.action = 'gcwp_import_analyse';
		}

		spinner.classList.add('is-active');
		analyseBtn.disabled = true;
		reanalyseBtn.disabled = true;

		var request;
		if (state.id) {
			request = post(data);
		} else {
			var body = new FormData();
			body.append('action', data.action);
			body.append('nonce', cfg.nonce);
			body.append('until', data.until);
			body.append('factor', data.factor);
			body.append('mark', data.mark);
			body.append('file', fileInput.files[0]);
			request = fetch(cfg.ajaxUrl, {
				method: 'POST',
				body: body,
				credentials: 'same-origin'
			}).then(function (r) {
				return r.text().then(function (text) {
					try {
						return JSON.parse(text);
					} catch (e) {
						throw new Error(format(t('unexpectedResp', 'Unexpected server response (%d).'), r.status));
					}
				});
			});
		}

		request
			.then(function (res) {
				if (!res || !res.success) {
					throw new Error((res && res.data && res.data.message) || t('couldNotAnalyse', 'Could not analyse the file.'));
				}
				render(res.data);
			})
			.catch(function (e) {
				showError(e.message);
			})
			.then(function () {
				spinner.classList.remove('is-active');
				analyseBtn.disabled = false;
				reanalyseBtn.disabled = false;
			});
	}

	function render(d) {
		state.id = d.import_id;
		state.total = d.visits;

		summary.textContent = '';
		summary.appendChild(row(t('labelVisits', 'Visits to import'), number(d.visits)));
		summary.appendChild(row(t('labelPages', 'Pages'), number(d.pages)));
		summary.appendChild(row(t('labelDays', 'Days'), number(d.days)));
		summary.appendChild(row(t('labelPeriod', 'Period'), d.first + ' → ' + d.last));
		summary.appendChild(row(t('labelLastDay', 'Last day included'), d.until));
		summary.appendChild(row(t('labelFactor', 'Applied factor'), String(d.factor)));
		if (d.skipped) {
			summary.appendChild(row(t('labelSkipped', 'Skipped rows'), number(d.skipped), t('skippedHint', 'total rows or rows without data')));
		}
		if (d.dropped) {
			summary.appendChild(row(t('labelOutOfPeriod', 'Rows outside the period'), number(d.dropped), t('outOfPeriodHint', 'days after the last included day')));
		}
		summary.appendChild(row(t('labelApiCalls', 'API requests'), number(d.batches)));

		existsBox.hidden = true;
		existsBox.textContent = '';
		if (d.existing && d.existing > 0) {
			existsBox.textContent = format(t('existingWarn', 'This site already has %d real visits in GoatCounter over the last 30 days. Imported ones will be added on top and cannot be separated.'), number(d.existing));
			existsBox.hidden = false;
		}

		preview.hidden = false;
		progress.hidden = true;
		startBtn.disabled = false;
		startBtn.textContent = format(t('importBtn', 'Import %d visits'), number(d.visits));
	}

	function updateProgress(sent, total) {
		var pct = total > 0 ? Math.floor((sent / total) * 100) : 0;
		bar.style.width = pct + '%';
		countBox.textContent = number(sent) + ' / ' + number(total);
		statusBox.textContent = format(t('sending', 'Sending visits to GoatCounter… %d%%'), pct);
	}

	function finish(message) {
		state.running = false;
		stopBtn.hidden = true;
		statusBox.textContent = message;
		if (state.total > 0) {
			bar.style.width = '100%';
		}
	}

	function start() {
		if (state.running) {
			return;
		}
		state.running = true;
		state.stop = false;

		preview.hidden = true;
		progress.hidden = false;
		logBox.hidden = false;
		logBox.textContent = '';
		bar.style.width = '0%';
		updateProgress(state.sent || 0, state.total);
		stopBtn.hidden = false;
		stopBtn.disabled = false;
		startBtn.disabled = true;

		function tick() {
			if (state.stop) {
				finish(t('stoppedKept', 'Stopped. Visits already sent remain in GoatCounter.'));
				return;
			}

			post({ action: 'gcwp_import_batch' })
				.then(function (res) {
					if (!res || !res.success) {
						var msg = (res && res.data && res.data.message) || t('errorGeneric', 'Error during import.');
						throw new Error(msg);
					}
					updateProgress(res.data.sent, res.data.total);
					if (res.data.done) {
						finish(format(t('doneImported', 'Done! Imported %d visits. GoatCounter may take up to 10 seconds to display them on the dashboard.'), number(res.data.sent)));
						return;
					}
					window.setTimeout(tick, cfg.delay);
				})
				.catch(function (e) {
					state.running = false;
					stopBtn.hidden = true;
					showError(e.message);
					statusBox.textContent = t('importStopped', 'Import stopped. Visits already sent remain.');
				});
		}

		tick();
	}

	form.addEventListener('submit', function (e) {
		e.preventDefault();
		analyse();
	});

	// Si es canvia el fitxer, la propera anàlisi és d'un fitxer nou.
	fileInput.addEventListener('change', function () {
		if (fileInput.files && fileInput.files[0]) {
			state.id = '';
			preview.hidden = true;
		}
	});

	reanalyseBtn.addEventListener('click', function () {
		analyse();
	});

	startBtn.addEventListener('click', function () {
		state.sent = 0;
		start();
	});

	var resumeBtn = document.getElementById('gcwp-import-resume');
	if (resumeBtn) {
		resumeBtn.addEventListener('click', function () {
			var pending = document.getElementById('gcwp-import-pending');
			state.sent = parseInt(resumeBtn.getAttribute('data-sent'), 10) || 0;
			state.total = parseInt(resumeBtn.getAttribute('data-total'), 10) || 0;
			if (pending) {
				pending.hidden = true;
			}
			start();
		});
	}

	stopBtn.addEventListener('click', function () {
		state.stop = true;
		stopBtn.disabled = true;
	});

	window.addEventListener('beforeunload', function (e) {
		if (state.running) {
			e.preventDefault();
			e.returnValue = '';
		}
	});
})();
