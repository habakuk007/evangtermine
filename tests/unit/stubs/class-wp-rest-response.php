<?php
/**
 * Minimal stand-in for the WordPress class.
 *
 * @package evangtermine
 */

if ( ! class_exists( 'WP_REST_Response' ) ) {
	class WP_REST_Response {

		public $data;
		public $status;
		public $headers = array();

		public function __construct( $data = null, $status = 200 ) {
			$this->data   = $data;
			$this->status = $status;
		}

		public function header( $key, $value ) {
			$this->headers[ $key ] = $value;
		}

		public function get_data() {
			return $this->data;
		}

		public function get_status() {
			return $this->status;
		}
	}
}
