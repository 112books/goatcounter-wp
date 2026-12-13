<?php
if ( ! defined( 'ABSPATH' ) ) exit;

/**
 * Importació de l'històric de Google Analytics 4 cap a GoatCounter.
 *
 * Google Analytics només deixa exportar xifres agregades (data + pàgina +
 * sessions). GoatCounter desa visites individuals, així que cada sessió es
 * converteix en una visita sintètica repartida dins del seu dia (UTC):
 * es conserven les visites per pàgina i per dia, però no les hores, els
 * navegadors, els sistemes ni els països.
 *
 * L'API de GoatCounter (POST /api/v0/count) accepta el camp "created_at" en
 * el passat, de manera que la importació la fa el propi WordPress amb el
 * token que ja té guardat: no cal cap fitxer intermedi ni pujar res
 * manualment a goatcounter.com.
 */
class GCWP_Import {

	/** Visites per petició (l'API n'admet 500 com a màxim). */
	const BATCH = 250;

	/** Mida màxima del CSV pujat, en bytes. */
	const MAX_UPLOAD = 26214400; // 25 MB

	/** Màxim de parells (dia, pàgina) acceptats en un sol fitxer. */
	const MAX_ROWS = 200000;

	/** Carpeta temporal dins de uploads/. */
	const DIRNAME = 'gcwp-imports';

	/** Noms acceptats per a la columna de data (en minúscules). */
	const DATE_COLS = [ 'date', 'data', 'fecha', 'day', 'dia', 'día' ];

	/** Noms acceptats per a la columna de pàgina (en minúscules). */
	const PATH_COLS = [
		'page path and screen class', 'page path', 'landing page',
		'ruta de la pàgina i classe de pantalla', 'ruta de la pàgina',
		'camí de la pàgina i classe de pantalla', 'camí de la pàgina',
		'pàgina de destinació', 'ruta de la página y clase de pantalla',
		'ruta de la página', 'pagepath', 'pagepathplusquerystring',
	];

	/** Noms acceptats per a la columna de visites (en minúscules). */
	const COUNT_COLS = [
		'sessions', 'sesiones', 'views', 'vistes', 'visualitzacions',
		'vistas', 'screenpageviews', 'active users', 'usuaris actius',
		'usuarios activos',
	];

	/** Prefixos de mes en català, castellà i anglès. */
	const MONTHS = [
		'gen' => 1, 'ene' => 1, 'feb' => 2, 'mar' => 3, 'abr' => 4,
		'mai' => 5, 'may' => 5, 'jun' => 6, 'jul' => 7, 'ago' => 8,
		'ag'  => 8, 'set' => 9, 'sep' => 9, 'oct' => 10, 'nov' => 11,
		'des' => 12, 'dic' => 12,
	];

	public function __construct() {
		add_action( 'wp_ajax_gcwp_import_analyse', [ $this, 'ajax_analyse' ] );
		add_action( 'wp_ajax_gcwp_import_batch',   [ $this, 'ajax_batch' ] );
		add_action( 'wp_ajax_gcwp_import_abort',   [ $this, 'ajax_abort' ] );
		add_action( 'admin_enqueue_scripts',       [ $this, 'localize_i18n' ], 20 );
	}

	/**
	 * Localitza les cadenes del JS d'importació.
	 *
	 * El handle `gcwp-import` el registra `GCWP_Admin::enqueue_assets()` amb la
	 * prioritat per defecte (10), així que amb prioritat 20 ja està disponible.
	 */
	public function localize_i18n( $hook ) {
		if ( strpos( (string) $hook, 'goatcounter-wp-import' ) === false ) {
			return;
		}
		if ( ! wp_script_is( 'gcwp-import', 'registered' ) && ! wp_script_is( 'gcwp-import', 'enqueued' ) ) {
			return;
		}
		wp_localize_script( 'gcwp-import', 'gcwpImportI18n', array(
			'chooseCsv'        => __( 'Please choose the CSV file exported from Google Analytics.', 'linuxbcn-analytics-for-goatcounter' ),
			'couldNotAnalyse'  => __( 'Could not analyse the file.', 'linuxbcn-analytics-for-goatcounter' ),
			'labelVisits'      => __( 'Visits to import', 'linuxbcn-analytics-for-goatcounter' ),
			'labelPages'       => __( 'Pages', 'linuxbcn-analytics-for-goatcounter' ),
			'labelDays'        => __( 'Days', 'linuxbcn-analytics-for-goatcounter' ),
			'labelPeriod'      => __( 'Period', 'linuxbcn-analytics-for-goatcounter' ),
			'labelFactor'      => __( 'Applied factor', 'linuxbcn-analytics-for-goatcounter' ),
			'labelSkipped'     => __( 'Skipped rows', 'linuxbcn-analytics-for-goatcounter' ),
			'skippedHint'      => __( 'total rows or rows without data', 'linuxbcn-analytics-for-goatcounter' ),
			'labelOutOfPeriod' => __( 'Rows outside the period', 'linuxbcn-analytics-for-goatcounter' ),
			'outOfPeriodHint'  => __( 'days after the last included day', 'linuxbcn-analytics-for-goatcounter' ),
			'labelApiCalls'    => __( 'API requests', 'linuxbcn-analytics-for-goatcounter' ),
			'existingWarn'     => __( 'This site already has %d real visits in GoatCounter over the last 30 days. Imported ones will be added on top and cannot be separated.', 'linuxbcn-analytics-for-goatcounter' ),
			'importBtn'        => __( 'Import %d visits', 'linuxbcn-analytics-for-goatcounter' ),
			'sending'          => __( 'Sending visits to GoatCounter… %d%%', 'linuxbcn-analytics-for-goatcounter' ),
			'stoppedKept'      => __( 'Stopped. Visits already sent remain in GoatCounter.', 'linuxbcn-analytics-for-goatcounter' ),
			'errorGeneric'     => __( 'Error during import.', 'linuxbcn-analytics-for-goatcounter' ),
			'doneImported'     => __( 'Done! Imported %d visits. GoatCounter may take up to 10 seconds to display them on the dashboard.', 'linuxbcn-analytics-for-goatcounter' ),
			'importStopped'    => __( 'Import stopped. Visits already sent remain.', 'linuxbcn-analytics-for-goatcounter' ),
			'labelLastDay'     => __( 'Last day included', 'linuxbcn-analytics-for-goatcounter' ),
			'unexpectedResp'   => __( 'Unexpected server response (%d).', 'linuxbcn-analytics-for-goatcounter' ),
		) );
	}

	/* ── Pàgina d'administració ─────────────────────────── */

	public static function page() {
		$api          = new GCWP_API();
		$settings_url = admin_url( 'admin.php?page=goatcounter-wp-settings' );
		$docs_url     = 'https://github.com/112books/goatcounter-wp/blob/main/docs/migracio-google-analytics.md';
		$yesterday    = gmdate( 'Y-m-d', strtotime( '-1 day' ) );
		?>
		<div class="wrap gcwp-wrap">

			<div class="gcwp-topbar">
				<h1>
					<svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="#D51F17" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"/><polyline points="7 10 12 15 17 10"/><line x1="12" y1="15" x2="12" y2="3"/></svg>
					<?php esc_html_e( 'Import Google Analytics history', 'linuxbcn-analytics-for-goatcounter' ); ?>
				</h1>
				<a class="gcwp-gc-link" href="<?php echo esc_url( $docs_url ); ?>" target="_blank" rel="noopener"><?php esc_html_e( 'Full guide', 'linuxbcn-analytics-for-goatcounter' ); ?></a>
			</div>

			<?php if ( ! $api->is_configured() ) : ?>

				<div class="gcwp-notice">
					<?php
					echo wp_kses(
						sprintf(
							/* translators: %s: URL to the plugin settings page. */
							__( '⚙️ First configure your site code and API token in <a href="%s">Settings</a>.', 'linuxbcn-analytics-for-goatcounter' ),
							esc_url( $settings_url )
						),
						array( 'a' => array( 'href' => array() ) )
					);
					?>
				</div>

			<?php else : ?>

				<?php $pending = self::pending(); ?>
				<?php if ( $pending ) : ?>
				<div class="gcwp-import-warn" id="gcwp-import-pending">
					<strong><?php esc_html_e( 'There is an import in progress.', 'linuxbcn-analytics-for-goatcounter' ); ?></strong>
					<?php
					echo esc_html(
						sprintf(
							/* translators: 1: number of visits already sent, 2: total number of visits. */
							__( '%1$s of %2$s visits already sent. If you start over, the ones already sent will be counted twice.', 'linuxbcn-analytics-for-goatcounter' ),
							number_format_i18n( (int) $pending['sent'] ),
							number_format_i18n( (int) $pending['total'] )
						)
					);
					?>
					<button type="button" class="button" id="gcwp-import-resume"
						data-sent="<?php echo esc_attr( (int) $pending['sent'] ); ?>"
						data-total="<?php echo esc_attr( (int) $pending['total'] ); ?>"><?php esc_html_e( 'Resume import', 'linuxbcn-analytics-for-goatcounter' ); ?></button>
				</div>
				<?php endif; ?>

				<div class="gcwp-import-warn">
					<strong><?php esc_html_e( '⚠️ This action cannot be undone.', 'linuxbcn-analytics-for-goatcounter' ); ?></strong>
					<?php
					echo wp_kses(
						__( 'Imported visits are added on top of your real traffic. To remove them, you would need to delete <em>all</em> data for this site in GoatCounter. If in doubt, try it on a staging site first.', 'linuxbcn-analytics-for-goatcounter' ),
						array( 'em' => array() )
					);
					?>
				</div>

				<div class="gcwp-block">
					<div class="gcwp-block-header">
						<p class="gcwp-block-title"><?php esc_html_e( '1 · File exported from Google Analytics', 'linuxbcn-analytics-for-goatcounter' ); ?></p>
					</div>

					<form id="gcwp-import-form" class="gcwp-import-form" novalidate>
						<div class="gcwp-import-field">
							<label for="gcwp-import-file"><?php esc_html_e( 'CSV file', 'linuxbcn-analytics-for-goatcounter' ); ?></label>
							<input type="file" id="gcwp-import-file" name="file" accept=".csv,.txt,.gz,text/csv,application/gzip" />
							<p class="gcwp-field-help">
								<?php
								echo wp_kses(
									__( 'Export from Looker Studio with columns <em>Date</em>, <em>Page path and screen class</em> and <em>Sessions</em>. Also accepts GA4 CSV exports (Explore → download data) and .csv.gz files.', 'linuxbcn-analytics-for-goatcounter' ),
									array( 'em' => array() )
								);
								?>
							</p>
						</div>

						<div class="gcwp-import-grid">
							<div class="gcwp-import-field">
								<label for="gcwp-import-until"><?php esc_html_e( 'Last day to import', 'linuxbcn-analytics-for-goatcounter' ); ?></label>
								<input type="date" id="gcwp-import-until" value="<?php echo esc_attr( $yesterday ); ?>" max="<?php echo esc_attr( $yesterday ); ?>" />
								<p class="gcwp-field-help"><?php esc_html_e( 'The day before you started using GoatCounter. Rows after this date are dropped to avoid double-counting.', 'linuxbcn-analytics-for-goatcounter' ); ?></p>
							</div>
							<div class="gcwp-import-field">
								<label for="gcwp-import-factor"><?php esc_html_e( 'Calibration factor', 'linuxbcn-analytics-for-goatcounter' ); ?></label>
								<input type="number" id="gcwp-import-factor" value="1" min="0.1" max="10" step="0.01" />
								<p class="gcwp-field-help"><?php esc_html_e( 'Optional. Multiplies the old numbers (e.g. 1.38 if GoatCounter counts more than GA).', 'linuxbcn-analytics-for-goatcounter' ); ?></p>
							</div>
							<div class="gcwp-import-field">
								<label for="gcwp-import-mark"><?php esc_html_e( 'Source marker', 'linuxbcn-analytics-for-goatcounter' ); ?></label>
								<input type="text" id="gcwp-import-mark" value="<?php echo esc_attr__( 'Google Analytics (imported)', 'linuxbcn-analytics-for-goatcounter' ); ?>" maxlength="200" />
								<p class="gcwp-field-help"><?php esc_html_e( 'Text that will appear as the referrer for each imported visit.', 'linuxbcn-analytics-for-goatcounter' ); ?></p>
							</div>
						</div>

						<p class="gcwp-import-actions">
							<button type="submit" class="button button-primary" id="gcwp-import-analyse"><?php esc_html_e( 'Analyse file', 'linuxbcn-analytics-for-goatcounter' ); ?></button>
							<span class="spinner" id="gcwp-import-spinner"></span>
						</p>
					</form>
				</div>

				<div id="gcwp-import-error" class="gcwp-import-error" hidden></div>

				<div id="gcwp-import-preview" class="gcwp-block" hidden>
					<div class="gcwp-block-header">
						<p class="gcwp-block-title"><?php esc_html_e( '2 · Review', 'linuxbcn-analytics-for-goatcounter' ); ?></p>
					</div>
					<div class="gcwp-import-summary" id="gcwp-import-summary"></div>
					<div class="gcwp-import-warn" id="gcwp-import-exists" hidden></div>
					<p class="gcwp-import-actions">
						<button type="button" class="button button-primary" id="gcwp-import-start"><?php esc_html_e( 'Import visits', 'linuxbcn-analytics-for-goatcounter' ); ?></button>
						<button type="button" class="button" id="gcwp-import-reanalyse"><?php esc_html_e( 'Re-analyse', 'linuxbcn-analytics-for-goatcounter' ); ?></button>
					</p>
				</div>

				<div id="gcwp-import-progress" class="gcwp-block" hidden>
					<div class="gcwp-block-header">
						<p class="gcwp-block-title"><?php esc_html_e( '3 · Import', 'linuxbcn-analytics-for-goatcounter' ); ?></p>
						<span class="gcwp-block-badge" id="gcwp-import-count">0 / 0</span>
					</div>
					<div class="gcwp-progress"><div class="gcwp-progress-bar" id="gcwp-import-bar"></div></div>
					<p class="gcwp-import-status" id="gcwp-import-status"></p>
					<p class="gcwp-import-actions">
						<button type="button" class="button" id="gcwp-import-stop" hidden><?php esc_html_e( 'Stop', 'linuxbcn-analytics-for-goatcounter' ); ?></button>
					</p>
					<div class="gcwp-import-log" id="gcwp-import-log" hidden></div>
				</div>

			<?php endif; ?>

		</div>
		<?php
	}

	/* ── AJAX: analitzar el CSV ─────────────────────────── */

	public function ajax_analyse() {
		$this->guard();

		$api = new GCWP_API();
		if ( ! $api->is_configured() ) {
			wp_send_json_error( [ 'message' => __( 'The plugin is not configured: site code or API token missing.', 'linuxbcn-analytics-for-goatcounter' ) ], 400 );
		}

		$until  = $this->post_date( 'until', gmdate( 'Y-m-d', strtotime( '-1 day' ) ) );
		$until  = min( $until, gmdate( 'Y-m-d' ) );
		$factor = $this->post_float( 'factor', 1.0 );
		$mark   = isset( $_POST['mark'] )
			? sanitize_text_field( wp_unslash( $_POST['mark'] ) )
			: __( 'Google Analytics (imported)', 'linuxbcn-analytics-for-goatcounter' );
		$mark   = function_exists( 'mb_substr' ) ? mb_substr( $mark, 0, 200 ) : substr( $mark, 0, 200 );
		$import_id = isset( $_POST['import_id'] ) ? sanitize_key( wp_unslash( $_POST['import_id'] ) ) : '';
		$state     = $this->get_state();

		$dir = self::dir();
		$this->purge_old( $dir );

		try {
			if ( $import_id ) {
				if ( ! $state || ! hash_equals( $state['id'], $import_id ) || ! is_file( $state['raw'] ) ) {
					throw new Exception( __( 'Import session expired. Please upload the file again.', 'linuxbcn-analytics-for-goatcounter' ) );
				}
				$id  = $state['id'];
				$raw = $state['raw'];
			} else {
				list( $id, $raw ) = $this->store_upload( $dir );
			}

			$summary = $this->analyse_file( $raw, $until, $factor );
			$data    = $dir . '/' . $id . '.json';
			if ( false === file_put_contents( $data, wp_json_encode( $summary['rows'] ) ) ) {
				throw new Exception( __( 'Could not save the analysis on the server (uploads folder permissions).', 'linuxbcn-analytics-for-goatcounter' ) );
			}

			set_transient( $this->state_key(), [
				'id'    => $id,
				'raw'   => $raw,
				'data'  => $data,
				'mark'  => $mark,
				'total' => $summary['visits'],
				'row'   => 0,
				'k'     => 0,
				'sent'  => 0,
			], DAY_IN_SECONDS );

			$payload = [
				'import_id' => $id,
				'visits'    => $summary['visits'],
				'pages'     => $summary['pages'],
				'days'      => $summary['days'],
				'first'     => $summary['first'],
				'last'      => $summary['last'],
				'skipped'   => $summary['skipped'],
				'dropped'   => $summary['dropped'],
				'until'     => $until,
				'factor'    => $factor,
				'batches'   => (int) ceil( $summary['visits'] / self::BATCH ),
				'existing'  => $this->existing_visits( $api ),
			];
		} catch ( Exception $e ) {
			wp_send_json_error( [ 'message' => $e->getMessage() ], 400 );
			return;
		}

		wp_send_json_success( $payload );
	}

	/* ── AJAX: enviar un lot de visites ─────────────────── */

	public function ajax_batch() {
		$this->guard();

		$state = $this->get_state();
		if ( ! $state || ! is_file( $state['data'] ) ) {
			wp_send_json_error( [
				'message' => __( 'Import session expired. Please re-analyse the file.', 'linuxbcn-analytics-for-goatcounter' ),
				'fatal'   => true,
			], 400 );
		}

		$api = new GCWP_API();
		if ( ! $api->is_configured() ) {
			wp_send_json_error( [ 'message' => __( 'The plugin has lost its GoatCounter configuration.', 'linuxbcn-analytics-for-goatcounter' ), 'fatal' => true ], 400 );
		}

		$rows = json_decode( (string) file_get_contents( $state['data'] ), true );
		if ( ! is_array( $rows ) ) {
			wp_send_json_error( [ 'message' => __( 'Could not read the saved analysis. Please re-analyse the file.', 'linuxbcn-analytics-for-goatcounter' ), 'fatal' => true ], 400 );
		}

		$now   = time();
		$total = count( $rows );
		$i     = (int) $state['row'];
		$k     = (int) $state['k'];
		$sent  = (int) $state['sent'];
		$hits  = [];

		while ( count( $hits ) < self::BATCH && $i < $total ) {
			$day   = $rows[ $i ][0];
			$page  = $rows[ $i ][1];
			$count = (int) $rows[ $i ][2];

			if ( $count < 1 ) {
				$i++;
				$k = 0;
				continue;
			}

			$start = gmmktime( 0, 0, 0, (int) substr( $day, 5, 2 ), (int) substr( $day, 8, 2 ), (int) substr( $day, 0, 4 ) );
			$step  = 86400 / $count;

			while ( $k < $count && count( $hits ) < self::BATCH ) {
				$ts = $start + (int) floor( $step * $k + $step / 2 );
				if ( $ts > $now - 60 ) {
					$ts = $now - 60; // l'API no accepta dates futures
				}
				$sent++;
				$hits[] = [
					'path'       => $page,
					'created_at' => gmdate( 'Y-m-d\TH:i:s\Z', $ts ),
					'session'    => $state['id'] . sprintf( '%016x', $sent ),
					'ref'        => $state['mark'],
				];
				$k++;
			}

			if ( $k >= $count ) {
				$i++;
				$k = 0;
			}
		}

		if ( ! $hits ) {
			$this->cleanup( $state );
			wp_send_json_success( [ 'sent' => $sent, 'total' => (int) $state['total'], 'done' => true ] );
		}

		$response = $api->post( '/count', [ 'hits' => $hits ] );
		if ( ! $response['ok'] ) {
			wp_send_json_error( [
				'message' => sprintf(
					/* translators: 1: API error description, 2: number of visits already sent, 3: total number of visits. */
					__( 'GoatCounter rejected the batch (%1$s). Sent %2$d of %3$d visits.', 'linuxbcn-analytics-for-goatcounter' ),
					$this->api_error( $response ),
					$sent,
					(int) $state['total']
				),
				'sent'    => $sent,
				'total'   => (int) $state['total'],
			], 500 );
		}

		$state['row']  = $i;
		$state['k']    = $k;
		$state['sent'] = $sent;
		set_transient( $this->state_key(), $state, DAY_IN_SECONDS );

		$done = $sent >= (int) $state['total'];
		if ( $done ) {
			$this->cleanup( $state );
		}

		wp_send_json_success( [
			'sent'  => $sent,
			'total' => (int) $state['total'],
			'done'  => $done,
		] );
	}

	/* ── AJAX: cancel·lar ───────────────────────────────── */

	public function ajax_abort() {
		$this->guard();
		$state = $this->get_state();
		if ( $state ) {
			$this->cleanup( $state );
		}
		wp_send_json_success();
	}

	/* ── Helpers AJAX ───────────────────────────────────── */

	private function guard() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( [ 'message' => __( 'You do not have permission for this action.', 'linuxbcn-analytics-for-goatcounter' ) ], 403 );
		}
		if ( ! check_ajax_referer( 'gcwp_import', 'nonce', false ) ) {
			wp_send_json_error( [ 'message' => __( 'The page has expired. Reload it and try again.', 'linuxbcn-analytics-for-goatcounter' ) ], 403 );
		}
	}

	private function post_date( $key, $default ) {
		$v = isset( $_POST[ $key ] ) ? sanitize_text_field( wp_unslash( $_POST[ $key ] ) ) : '';
		return preg_match( '/^\d{4}-\d{2}-\d{2}$/', $v ) ? $v : $default;
	}

	private function post_float( $key, $default ) {
		$v = isset( $_POST[ $key ] ) ? (float) $_POST[ $key ] : $default;
		if ( $v <= 0 ) {
			return 1.0;
		}
		return min( 10.0, max( 0.1, $v ) );
	}

	private function state_key() {
		return 'gcwp_import_' . get_current_user_id();
	}

	private function get_state() {
		$s = get_transient( $this->state_key() );
		return is_array( $s ) ? $s : null;
	}

	/** Importació començada però no acabada (per poder reprendre-la). */
	public static function pending() {
		$s = get_transient( 'gcwp_import_' . get_current_user_id() );
		if ( ! is_array( $s ) || empty( $s['total'] ) || (int) $s['sent'] >= (int) $s['total'] ) {
			return null;
		}
		return $s;
	}

	private function cleanup( $state ) {
		if ( ! empty( $state['data'] ) && is_file( $state['data'] ) ) {
			@unlink( $state['data'] );
		}
		if ( ! empty( $state['raw'] ) && is_file( $state['raw'] ) ) {
			@unlink( $state['raw'] );
		}
		delete_transient( $this->state_key() );
	}

	/** Visites dels darrers 30 dies a GoatCounter (per avisar). */
	private function existing_visits( $api ) {
		$totals = $api->get_totals( 'month' );
		return ( is_array( $totals ) && isset( $totals['total'] ) ) ? (int) $totals['total'] : null;
	}

	private function api_error( $response ) {
		$body = isset( $response['body'] ) && is_array( $response['body'] ) ? $response['body'] : [];
		if ( ! empty( $body['error'] ) && is_string( $body['error'] ) ) {
			return $body['error'];
		}
		if ( ! empty( $body['errors'] ) && is_array( $body['errors'] ) ) {
			$parts = [];
			foreach ( $body['errors'] as $field => $msgs ) {
				$parts[] = $field . ': ' . implode( ' ', array_map( 'strval', (array) $msgs ) );
			}
			return implode( '; ', $parts );
		}
		return 'HTTP ' . (int) ( $response['status'] ?? 0 );
	}

	/* ── Fitxers temporals ──────────────────────────────── */

	private static function dir() {
		$uploads = wp_upload_dir();
		$dir     = trailingslashit( $uploads['basedir'] ) . self::DIRNAME;
		if ( ! is_dir( $dir ) ) {
			wp_mkdir_p( $dir );
			@file_put_contents( $dir . '/index.php', "<?php\n// Silence is golden.\n" );
			@file_put_contents( $dir . '/.htaccess', "Require all denied\n" );
		}
		return $dir;
	}

	private function purge_old( $dir ) {
		$files = glob( $dir . '/*.{csv,gz,json}', GLOB_BRACE );
		if ( ! is_array( $files ) ) {
			return;
		}
		foreach ( $files as $file ) {
			if ( is_file( $file ) && ( time() - (int) filemtime( $file ) ) > 2 * DAY_IN_SECONDS ) {
				@unlink( $file );
			}
		}
	}

	private function store_upload( $dir ) {
		if ( empty( $_FILES['file'] ) || ! isset( $_FILES['file']['error'] ) ) {
			throw new Exception( __( 'No file received.', 'linuxbcn-analytics-for-goatcounter' ) );
		}
		$file = $_FILES['file']; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput -- validat just a sota.

		switch ( (int) $file['error'] ) {
			case UPLOAD_ERR_OK:
				break;
			case UPLOAD_ERR_INI_SIZE:
			case UPLOAD_ERR_FORM_SIZE:
				throw new Exception( __( 'The file exceeds the server upload limit. Export one year per file.', 'linuxbcn-analytics-for-goatcounter' ) );
			case UPLOAD_ERR_NO_FILE:
				throw new Exception( __( 'No file selected.', 'linuxbcn-analytics-for-goatcounter' ) );
			default:
				throw new Exception( sprintf(
					/* translators: %d: PHP upload error code. */
					__( 'Could not receive file (code %d).', 'linuxbcn-analytics-for-goatcounter' ),
					(int) $file['error']
				) );
		}

		if ( (int) $file['size'] > self::MAX_UPLOAD ) {
			throw new Exception( __( 'The file exceeds 25 MB. Export one year per file.', 'linuxbcn-analytics-for-goatcounter' ) );
		}

		$ext = strtolower( pathinfo( (string) $file['name'], PATHINFO_EXTENSION ) );
		if ( ! in_array( $ext, [ 'csv', 'txt', 'gz' ], true ) ) {
			throw new Exception( __( 'A .csv, .txt or .csv.gz file is required.', 'linuxbcn-analytics-for-goatcounter' ) );
		}
		if ( ! is_uploaded_file( $file['tmp_name'] ) ) {
			throw new Exception( __( 'The file was not uploaded properly.', 'linuxbcn-analytics-for-goatcounter' ) );
		}

		$id  = bin2hex( random_bytes( 8 ) );
		$raw = $dir . '/' . $id . '.csv' . ( 'gz' === $ext ? '.gz' : '' );
		if ( ! move_uploaded_file( $file['tmp_name'], $raw ) ) {
			throw new Exception( __( 'Could not save the file on the server.', 'linuxbcn-analytics-for-goatcounter' ) );
		}
		@chmod( $raw, 0640 );

		return [ $id, $raw ];
	}

	/* ── Lectura i anàlisi del CSV ──────────────────────── */

	private function analyse_file( $path, $until, $factor ) {
		$fh = $this->open_stream( $path );
		if ( ! $fh ) {
			throw new Exception( __( 'Could not open the CSV file.', 'linuxbcn-analytics-for-goatcounter' ) );
		}

		$delim   = $this->detect_delimiter( $fh );
		$header  = null;
		$di = $pi = $ci = null;
		$agg     = [];
		$skipped = 0;
		$dropped = 0;
		$line_no = 0;

		while ( false !== ( $row = fgetcsv( $fh, 0, $delim, '"', '\\' ) ) ) {
			$line_no++;
			if ( ! is_array( $row ) || ! $row ) {
				continue;
			}
			$row[0] = preg_replace( '/^\xEF\xBB\xBF/', '', (string) $row[0] );

			if ( 1 === count( $row ) && '' === trim( (string) $row[0] ) ) {
				continue;
			}
			if ( null === $header && 0 === strpos( ltrim( (string) $row[0] ), '#' ) ) {
				continue;
			}

			if ( null === $header ) {
				$header = $row;
				$di     = $this->find_col( $header, self::DATE_COLS,  __( 'date', 'linuxbcn-analytics-for-goatcounter' ) );
				$pi     = $this->find_col( $header, self::PATH_COLS,  __( 'page', 'linuxbcn-analytics-for-goatcounter' ) );
				$ci     = $this->find_col( $header, self::COUNT_COLS, __( 'visits', 'linuxbcn-analytics-for-goatcounter' ) );
				continue;
			}

			if ( count( $row ) <= max( $di, $pi, $ci ) ) {
				$skipped++;
				continue;
			}

			$day = self::parse_date( (string) $row[ $di ] );
			if ( null === $day ) {
				$skipped++; // files de totals, capçaleres repetides, "Grand total"…
				continue;
			}

			$page = self::normalise_path( (string) $row[ $pi ] );
			if ( null === $page ) {
				$skipped++;
				continue;
			}

			if ( $day > $until ) {
				$dropped++;
				continue;
			}

			$count = (int) round( self::parse_count( (string) $row[ $ci ] ) * $factor );
			if ( $count <= 0 ) {
				$skipped++;
				continue;
			}

			if ( ! isset( $agg[ $day ] ) ) {
				$agg[ $day ] = [];
			}
			$agg[ $day ][ $page ] = ( $agg[ $day ][ $page ] ?? 0 ) + $count;
		}
		fclose( $fh );

		if ( null === $header ) {
			throw new Exception( __( 'The file is empty or has no header.', 'linuxbcn-analytics-for-goatcounter' ) );
		}
		if ( empty( $agg ) ) {
			if ( $dropped > 0 ) {
				throw new Exception(
					sprintf(
						/* translators: %d: number of rows dropped because they are after the last day to import. */
						__( 'All rows (%d) are after the last day to import. Check the GoatCounter start date: it must be the first day GoatCounter started counting.', 'linuxbcn-analytics-for-goatcounter' ),
						(int) $dropped
					)
				);
			}
			throw new Exception( __( 'No valid rows within the selected period. Check the CSV columns and the GoatCounter start date.', 'linuxbcn-analytics-for-goatcounter' ) );
		}

		ksort( $agg, SORT_STRING );
		$rows   = [];
		$visits = 0;
		$pages  = [];
		$days   = [];

		foreach ( $agg as $day => $pages_map ) {
			ksort( $pages_map, SORT_STRING );
			foreach ( $pages_map as $page => $count ) {
				$rows[]    = [ $day, $page, $count ];
				$visits   += $count;
				$pages[ $page ] = true;
				$days[ $day ]   = true;
			}
			if ( count( $rows ) > self::MAX_ROWS ) {
				throw new Exception( __( 'The export is too large. Split it into one file per year.', 'linuxbcn-analytics-for-goatcounter' ) );
			}
		}

		return [
			'rows'    => $rows,
			'visits'  => $visits,
			'pages'   => count( $pages ),
			'days'    => count( $days ),
			'first'   => min( array_keys( $days ) ),
			'last'    => max( array_keys( $days ) ),
			'skipped' => $skipped,
			'dropped' => $dropped,
		];
	}

	private function open_stream( $path ) {
		if ( '.gz' === substr( $path, -3 ) ) {
			if ( ! function_exists( 'gzopen' ) ) {
				throw new Exception( __( 'The server does not support .gz files: uncompress the CSV before uploading.', 'linuxbcn-analytics-for-goatcounter' ) );
			}
			return gzopen( $path, 'rb' );
		}
		return fopen( $path, 'rb' );
	}

	private function detect_delimiter( $fh ) {
		$pos = ftell( $fh );
		while ( false !== ( $line = fgets( $fh ) ) ) {
			$line = preg_replace( '/^\xEF\xBB\xBF/', '', $line );
			$t    = trim( $line );
			if ( '' === $t || '#' === $t[0] ) {
				continue;
			}
			$counts = [
				','  => substr_count( $line, ',' ),
				';'  => substr_count( $line, ';' ),
				"\t" => substr_count( $line, "\t" ),
			];
			arsort( $counts );
			$delim = (int) current( $counts ) > 0 ? (string) key( $counts ) : ',';
			break;
		}
		fseek( $fh, $pos );
		return isset( $delim ) ? $delim : ',';
	}

	private function find_col( $header, $wanted, $label ) {
		$names = [];
		foreach ( $header as $h ) {
			$names[] = strtolower( trim( (string) $h ) );
		}
		foreach ( $wanted as $w ) {
			$i = array_search( $w, $names, true );
			if ( false !== $i ) {
				return $i;
			}
		}
		$found = implode( ', ', array_filter( array_map( 'trim', array_map( 'strval', $header ) ) ) );
		throw new Exception(
			sprintf(
				/* translators: 1: expected column label (date/page/visits), 2: comma-separated list of detected columns. */
				__( 'Column for %1$s not found in CSV. Detected columns: %2$s. Export from Looker Studio with columns Date, Page path and screen class and Sessions.', 'linuxbcn-analytics-for-goatcounter' ),
				$label,
				$found
			)
		);
	}

	/* ── Parsers (estàtics per poder-los provar) ────────── */

	/** Accepta 20240305, 2024-03-05, 05/03/2024, "5 de març 2025", "Mar 5, 2024"… */
	public static function parse_date( $value ) {
		$v = trim( (string) $value );
		if ( '' === $v ) {
			return null;
		}

		if ( preg_match( '/^(\d{4})[-.\/](\d{1,2})[-.\/](\d{1,2})/', $v, $m ) ) {
			return self::make_date( (int) $m[1], (int) $m[2], (int) $m[3] );
		}
		if ( preg_match( '/^(\d{4})(\d{2})(\d{2})$/', $v, $m ) ) {
			return self::make_date( (int) $m[1], (int) $m[2], (int) $m[3] );
		}
		if ( preg_match( '/^(\d{1,2})[.\/-](\d{1,2})[.\/-](\d{4})$/', $v, $m ) ) {
			return self::make_date( (int) $m[3], (int) $m[2], (int) $m[1] );
		}
		// "Mar 5, 2024" / "Mar 5 2024"
		if ( preg_match( '/^([A-Za-z]{3,})\.?\s+(\d{1,2}),?\s+(\d{4})$/', $v, $m ) ) {
			$month = self::MONTHS[ strtolower( substr( $m[1], 0, 3 ) ) ] ?? 0;
			if ( $month ) {
				return self::make_date( (int) $m[3], $month, (int) $m[2] );
			}
		}
		// "5 de març 2025", "10 d'oct. 2025", "5 de marzo de 2025", "5 març 2025"
		if ( preg_match( "/^(\d{1,2})\s*(?:d[e'’´]?\s*)?([^\W\d_]+)\.?\s*(?:de\s+)?(\d{4})$/u", $v, $m ) ) {
			$month = self::MONTHS[ strtolower( substr( $m[2], 0, 3 ) ) ] ?? 0;
			if ( $month ) {
				return self::make_date( (int) $m[3], $month, (int) $m[1] );
			}
		}

		return null;
	}

	private static function make_date( $y, $m, $d ) {
		return checkdate( $m, $d, $y ) ? sprintf( '%04d-%02d-%02d', $y, $m, $d ) : null;
	}

	/** "1.234", "1,234", "1 234" → 1234; "1,5" → 1.5 */
	public static function parse_count( $value ) {
		$v = trim( (string) $value );
		$v = str_replace( [ ' ', "\xC2\xA0", "\xE2\x80\xAF" ], '', $v );
		if ( '' === $v || '-' === $v || '—' === $v ) {
			return 0.0;
		}
		$v = preg_replace( '/([.,])(?=\d{3}\b)/', '', $v );
		$v = str_replace( ',', '.', (string) $v );
		return (float) $v;
	}

	/** Normalitza la ruta de pàgina; retorna null si no és vàlida. */
	public static function normalise_path( $value ) {
		$p = trim( (string) $value );
		if ( '' === $p ) {
			return null;
		}
		$low = strtolower( $p );
		if ( in_array( $low, [ '(not set)', '(other)', '(not provided)' ], true ) ) {
			return null;
		}
		if ( 0 === stripos( $p, 'http://' ) || 0 === stripos( $p, 'https://' ) ) {
			$parts = wp_parse_url( $p );
			$p     = ( is_array( $parts ) && ! empty( $parts['path'] ) ) ? $parts['path'] : '/';
		}
		if ( '/' !== $p[0] ) {
			$p = '/' . $p;
		}
		return $p;
	}
}
