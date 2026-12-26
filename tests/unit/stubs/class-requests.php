<?php
/**
 * Minimal stand-in for the Requests library (Requests 1.x name) so that the parallel transport of the data layer can
 * be tested without WordPress. The test sets the answer in Requests::$answer.
 *
 * @package evangtermine
 */

if ( ! class_exists( 'Requests' ) ) {
	// phpcs:ignore Generic.Files.OneObjectStructurePerFile
	class Requests {

		/**
		 * Answer of the next request_multiple(): array( name => object|string ) or an exception to throw.
		 *
		 * @var mixed
		 */
		public static $answer = array();

		/**
		 * Batches received.
		 *
		 * @var array
		 */
		public static $batches = array();

		public static function request_multiple( $requests, $options = array() ) {
			self::$batches[] = $requests;
			if ( self::$answer instanceof Throwable ) {
				throw self::$answer;
			}
			return self::$answer;
		}
	}
}

if ( ! class_exists( 'Requests_Hooks' ) ) {
	// phpcs:ignore Generic.Files.OneObjectStructurePerFile
	class Requests_Hooks {

		/**
		 * Registered callbacks by hook.
		 *
		 * @var array
		 */
		public $hooks = array();

		public function register( $hook, $callback, $priority = 0 ) {
			$this->hooks[ $hook ][] = $callback;
		}
	}
}
