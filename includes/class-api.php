<?php
if ( ! defined( 'ABSPATH' ) ) exit;

class GCWP_API {

    private $site;
    private $token;
    private $base;

    public function __construct() {
        $this->site  = get_option( 'gcwp_site_code' );
        $this->token = get_option( 'gcwp_api_token' );
        $this->base  = "https://{$this->site}.goatcounter.com/api/v0";
    }

    public function is_configured() {
        return ! empty( $this->site ) && ! empty( $this->token );
    }

    private function get( $endpoint, $params = [] ) {
        if ( ! $this->is_configured() ) return null;
        $url = $this->base . $endpoint;
        if ( $params ) $url .= '?' . http_build_query( $params );
        $response = wp_remote_get( $url, [
            'headers' => [ 'Authorization' => 'Bearer ' . $this->token ],
            'timeout' => 15,
        ] );
        if ( is_wp_error( $response ) ) return null;
        if ( wp_remote_retrieve_response_code( $response ) !== 200 ) return null;
        return json_decode( wp_remote_retrieve_body( $response ), true );
    }

    /**
     * Envia una petició POST a l'API (p. ex. /count per importar visites).
     * Retorna [ 'ok' => bool, 'status' => int, 'body' => array ].
     */
    public function post( $endpoint, $body ) {
        if ( ! $this->is_configured() ) {
            return [ 'ok' => false, 'status' => 0, 'body' => [ 'error' => 'GoatCounter no està configurat.' ] ];
        }
        $response = wp_remote_post( $this->base . $endpoint, [
            'headers' => [
                'Authorization' => 'Bearer ' . $this->token,
                'Content-Type'  => 'application/json',
            ],
            'body'    => wp_json_encode( $body ),
            'timeout' => 30,
        ] );
        if ( is_wp_error( $response ) ) {
            return [ 'ok' => false, 'status' => 0, 'body' => [ 'error' => $response->get_error_message() ] ];
        }
        $status = (int) wp_remote_retrieve_response_code( $response );
        $body   = json_decode( wp_remote_retrieve_body( $response ), true );
        return [
            'ok'     => $status >= 200 && $status < 300,
            'status' => $status,
            'body'   => is_array( $body ) ? $body : [],
        ];
    }

    private function date_range( $period ) {
        // Un any concret (2025): de l'1 de gener al 31 de desembre.
        if ( preg_match( '/^\d{4}$/', (string) $period ) ) {
            return [
                'start' => $period . '-01-01',
                'end'   => ( (int) $period + 1 ) . '-01-01',
            ];
        }
        $end = gmdate( 'Y-m-d', strtotime( '+1 day' ) );
        switch ( $period ) {
            case 'day':     $start = gmdate( 'Y-m-d' ); break;
            case 'week':    $start = gmdate( 'Y-m-d', strtotime( '-6 days' ) ); break;
            case 'month':   $start = gmdate( 'Y-m-d', strtotime( '-30 days' ) ); break;
            case 'quarter': $start = gmdate( 'Y-m-d', strtotime( '-90 days' ) ); break;
            case 'year':    $start = gmdate( 'Y-m-d', strtotime( '-365 days' ) ); break;
            default:        $start = gmdate( 'Y-m-d', strtotime( '-7 days' ) );
        }
        return [ 'start' => $start, 'end' => $end ];
    }

    public function get_hits( $period = 'week', $limit = 15 ) {
        return $this->get( '/stats/hits', array_merge( $this->date_range( $period ), [ 'limit' => $limit ] ) );
    }

    public function get_totals( $period = 'week' ) {
        return $this->get( '/stats/total', $this->date_range( $period ) );
    }

    public function get_browsers( $period = 'week' ) {
        return $this->get( '/stats/browsers', array_merge( $this->date_range( $period ), [ 'limit' => 8 ] ) );
    }

    public function get_systems( $period = 'week' ) {
        return $this->get( '/stats/systems', array_merge( $this->date_range( $period ), [ 'limit' => 8 ] ) );
    }

    public function get_locations( $period = 'week' ) {
        return $this->get( '/stats/locations', array_merge( $this->date_range( $period ), [ 'limit' => 15 ] ) );
    }

    /**
     * Anys que tenen alguna visita, del més recent al més antic.
     *
     * Una memòria anual es fa sobre un any natural, no sobre els últims 365
     * dies. L'API torna una entrada per cada data del rang encara que no tingui
     * visites, així que només compten les que en tenen.
     */
    public function get_years() {
        $cache = get_transient( 'gcwp_years' );
        if ( is_array( $cache ) && ! empty( $cache ) ) {
            return $cache;
        }

        $data = $this->get( '/stats/total', [
            'start' => '2000-01-01',
            'end'   => gmdate( 'Y-m-d', strtotime( '+1 day' ) ),
        ] );

        $anys = [];
        foreach ( (array) ( $data['stats'] ?? [] ) as $dia ) {
            if ( ! empty( $dia['day'] ) && ( (int) ( $dia['daily'] ?? 0 ) ) > 0 ) {
                $anys[ (int) substr( $dia['day'], 0, 4 ) ] = true;
            }
        }
        $anys = array_keys( $anys );
        rsort( $anys );

        // Si la consulta falla no es desa res: el valor de recanvi (l'any en
        // curs) no s'ha de quedar en caché mitja hora, perquè llavors la
        // pantalla ensenyaria un sol any tot i tenir-ne més.
        if ( empty( $anys ) ) {
            return [ (int) gmdate( 'Y' ) ];
        }

        set_transient( 'gcwp_years', $anys, 30 * MINUTE_IN_SECONDS );
        return $anys;
    }
}
