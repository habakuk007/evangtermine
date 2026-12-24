<?php
/**
 * Template of the visitor filter form of et_veranstalter (JSON mode, issue #117).
 *
 * A plain GET form: it works without JavaScript and the result is a shareable URL. The native `<details>` element
 * lets the form collapse on small screens: closed unless a filter is active (et_json.css keeps it open on wide screens, #122). Only fields that the shortcode enables are here.
 * Variables: $view (list context plus `fields`, `action`, `hidden`, `reset_url`, `active`).
 *
 * @package evangtermine
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- Template scope: the file is included inside a method, so the $et_ variables are not globals.
?>
<details class="et_filter_toggle"<?php echo $view['active'] ? ' open' : ''; ?>>
	<summary class="et_filter_summary"><?php esc_html_e( 'Filter', 'evangtermine' ); ?></summary>
	<form class="et_filter_form" method="get" action="<?php echo esc_url( $view['action'] ); ?>">
		<fieldset class="et_filter_fieldset">
			<legend class="screen-reader-text"><?php esc_html_e( 'Filter events', 'evangtermine' ); ?></legend>
			<?php foreach ( $view['hidden'] as $et_name => $et_value ) : ?>
				<input type="hidden" name="<?php echo esc_attr( $et_name ); ?>" value="<?php echo esc_attr( (string) $et_value ); ?>" />
			<?php endforeach; ?>
			<?php
			foreach ( $view['fields'] as $et_field ) :
				$et_id = 'et_f_' . $et_field['name'];
				?>
				<?php if ( 'checkboxes' === $et_field['type'] ) : ?>
					<fieldset class="et_filter_row et_filter_group">
						<legend><?php echo esc_html( $et_field['label'] ); ?></legend>
						<?php foreach ( $et_field['options'] as $et_code => $et_label ) : ?>
							<label class="et_filter_check">
								<input type="checkbox" name="<?php echo esc_attr( $et_field['name'] ); ?>[]" value="<?php echo esc_attr( $et_code ); ?>"<?php checked( in_array( $et_code, $et_field['value'], true ) ); ?> />
								<?php echo esc_html( $et_label ); ?>
							</label>
						<?php endforeach; ?>
					</fieldset>
				<?php elseif ( 'checkbox' === $et_field['type'] ) : ?>
					<div class="et_filter_row">
						<label class="et_filter_check" for="<?php echo esc_attr( $et_id ); ?>">
							<input type="checkbox" id="<?php echo esc_attr( $et_id ); ?>" name="<?php echo esc_attr( $et_field['name'] ); ?>" value="1"<?php checked( $et_field['checked'] ); ?> />
							<?php echo esc_html( $et_field['label'] ); ?>
						</label>
					</div>
				<?php else : ?>
					<div class="et_filter_row">
						<label for="<?php echo esc_attr( $et_id ); ?>"><?php echo esc_html( $et_field['label'] ); ?></label>
						<?php if ( 'select' === $et_field['type'] ) : ?>
							<select id="<?php echo esc_attr( $et_id ); ?>" name="<?php echo esc_attr( $et_field['name'] ); ?>">
								<?php foreach ( $et_field['options'] as $et_option => $et_label ) : ?>
									<option value="<?php echo esc_attr( (string) $et_option ); ?>"<?php selected( (string) $et_option, $et_field['value'] ); ?>><?php echo esc_html( $et_label ); ?></option>
								<?php endforeach; ?>
							</select>
						<?php elseif ( 'date' === $et_field['type'] ) : ?>
							<input type="date" id="<?php echo esc_attr( $et_id ); ?>" name="<?php echo esc_attr( $et_field['name'] ); ?>" value="<?php echo esc_attr( $et_field['value'] ); ?>" />
						<?php elseif ( 'zip' === $et_field['type'] ) : ?>
							<input type="text" id="<?php echo esc_attr( $et_id ); ?>" name="<?php echo esc_attr( $et_field['name'] ); ?>" value="<?php echo esc_attr( $et_field['value'] ); ?>" inputmode="numeric" pattern="[0-9]{4,5}(,[0-9]{4,5})*" maxlength="59" autocomplete="postal-code" />
						<?php else : ?>
							<input type="search" id="<?php echo esc_attr( $et_id ); ?>" name="<?php echo esc_attr( $et_field['name'] ); ?>" value="<?php echo esc_attr( $et_field['value'] ); ?>" maxlength="<?php echo esc_attr( (string) Evangtermine_Filters::MAX_SEARCH_LENGTH ); ?>" />
						<?php endif; ?>
					</div>
				<?php endif; ?>
			<?php endforeach; ?>
			<div class="et_filter_buttons">
				<button type="submit" class="et_filter_submit wp-element-button"><?php esc_html_e( 'Show events', 'evangtermine' ); ?></button>
				<?php if ( $view['active'] ) : ?>
					<a class="et_filter_reset" href="<?php echo esc_url( $view['reset_url'] ); ?>"><?php esc_html_e( 'Reset filters', 'evangtermine' ); ?></a>
				<?php endif; ?>
			</div>
		</fieldset>
	</form>
</details>
