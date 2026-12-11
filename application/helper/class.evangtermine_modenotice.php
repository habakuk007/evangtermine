<?php
/**
 * One-time admin notice about the new output mode after the update to 3.7.0 (issue #184).
 *
 * @package evangtermine
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Admin notice: shown to administrators as long as the mode was never chosen and the notice was not dismissed.
 * A new install gets the mode on activation, so only updated sites see it.
 */
class Evangtermine_ModeNotice {

	const ACTION = 'et_dismiss_mode_notice';

	/**
	 * Registers the hooks (administration only).
	 *
	 * @return void
	 */
	public static function register() {
		add_action( 'admin_notices', array( __CLASS__, 'show' ) );
		add_action( 'admin_post_' . self::ACTION, array( __CLASS__, 'dismiss' ) );
	}

	/**
	 * Is the notice due?
	 *
	 * @return bool
	 */
	public static function is_due() {
		return false === get_option( Evangtermine_Mode::OPTION ) && ! get_option( Evangtermine_Mode::NOTICE_OPTION );
	}

	/**
	 * Prints the notice.
	 *
	 * @return void
	 */
	public static function show() {
		if ( ! current_user_can( 'manage_options' ) || ! self::is_due() ) {
			return;
		}
		$settings_url = admin_url( 'options-general.php?page=options.php#et_option_mode' );
		$dismiss_url  = wp_nonce_url( admin_url( 'admin-post.php?action=' . self::ACTION ), self::ACTION );
		?>
<div class="notice notice-info" id="evangtermine_mode_notice">
	<p><strong>Evangelische Termine:</strong>
		<?php esc_html_e( 'There is a new output mode, the JSON mode. Your site keeps using the compatibility mode (the output of the earlier versions) until you decide. Choose the mode in the settings.', 'evangtermine' ); ?></p>
	<p>
		<a href="<?php echo esc_url( $settings_url ); ?>"><?php esc_html_e( 'Open the setting', 'evangtermine' ); ?></a>
		|
		<a href="<?php echo esc_url( $dismiss_url ); ?>"><?php esc_html_e( 'Dismiss this notice', 'evangtermine' ); ?></a>
	</p>
</div>
		<?php
	}

	/**
	 * Handles the "dismiss" link: capability and nonce are checked, the notice does not come back.
	 *
	 * @return void
	 */
	public static function dismiss() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You do not have sufficient permissions to access this page.', 'evangtermine' ), '', array( 'response' => 403 ) );
		}
		check_admin_referer( self::ACTION );
		update_option( Evangtermine_Mode::NOTICE_OPTION, '1' );
		wp_safe_redirect( wp_get_referer() ? wp_get_referer() : admin_url() );
		exit;
	}
}
