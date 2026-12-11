/* global gcwpImport */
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
					throw new Error('Resposta inesperada del servidor (' + r.status + ').');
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
				showError('Tria el fitxer CSV exportat de Google Analytics.');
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
						throw new Error('Resposta inesperada del servidor (' + r.status + ').');
					}
				});
			});
		}

		request
			.then(function (res) {
				if (!res || !res.success) {
					throw new Error((res && res.data && res.data.message) || 'No s\'ha pogut analitzar el fitxer.');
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
		summary.appendChild(row('Visites a importar', number(d.visits)));
		summary.appendChild(row('Pàgines', number(d.pages)));
		summary.appendChild(row('Dies', number(d.days)));
		summary.appendChild(row('Període', d.first + ' → ' + d.last));
		summary.appendChild(row('Últim dia inclòs', d.until));
		summary.appendChild(row('Factor aplicat', String(d.factor)));
		if (d.skipped) {
			summary.appendChild(row('Files saltades', number(d.skipped), 'files de totals o sense dades'));
		}
		if (d.dropped) {
			summary.appendChild(row('Files fora del període', number(d.dropped), 'dies posteriors a l\'últim dia inclòs'));
		}
		summary.appendChild(row('Peticions a l\'API', number(d.batches)));

		existsBox.hidden = true;
		existsBox.textContent = '';
		if (d.existing && d.existing > 0) {
			existsBox.textContent = 'Aquest web ja té ' + number(d.existing) +
				' visites reals a GoatCounter els darrers 30 dies. Les importades s\'hi sumaran i no es podran separar.';
			existsBox.hidden = false;
		}

		preview.hidden = false;
		progress.hidden = true;
		startBtn.disabled = false;
		startBtn.textContent = 'Importa ' + number(d.visits) + ' visites';
	}

	function updateProgress(sent, total) {
		var pct = total > 0 ? Math.floor((sent / total) * 100) : 0;
		bar.style.width = pct + '%';
		countBox.textContent = number(sent) + ' / ' + number(total);
		statusBox.textContent = 'Enviant visites a GoatCounter… ' + pct + '%';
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
				finish('Aturada. Les visites ja enviades es mantenen a GoatCounter.');
				return;
			}

			post({ action: 'gcwp_import_batch' })
				.then(function (res) {
					if (!res || !res.success) {
						var msg = (res && res.data && res.data.message) || 'Error durant la importació.';
						throw new Error(msg);
					}
					updateProgress(res.data.sent, res.data.total);
					if (res.data.done) {
						finish('Fet! S\'han importat ' + number(res.data.sent) + ' visites. ' +
							'GoatCounter pot trigar fins a 10 segons a mostrar-les al tauler.');
						return;
					}
					window.setTimeout(tick, cfg.delay);
				})
				.catch(function (e) {
					state.running = false;
					stopBtn.hidden = true;
					showError(e.message);
					statusBox.textContent = 'Importació aturada. Les visites ja enviades es mantenen.';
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
