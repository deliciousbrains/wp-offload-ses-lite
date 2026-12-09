<?php
// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound
if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly
}

$args          = $this->settings->get_setting_args( 'enable-health-report' );
$args['value'] = $this->settings->get_setting( 'enable-health-report' );
$style         = $args['value'] ? '' : 'style="display:none;"';
?>
<tr class="<?php echo esc_attr( $args['tr_class'] ); ?>">
	<td>
		<?php $this->render_view( 'elements/checkbox', $args ); ?>
	</td>
	<td>
		<?php echo wp_kses_post( $args['setting_msg'] ); ?>
		<h4><?php esc_html_e( 'Email Sending Health Report', 'wp-ses' ); ?></h4>
		<p>
			<?php esc_html_e( 'An emailed report summarizing recent email successes, failures, and statistics.', 'wp-ses' ); ?>
		</p>

		<?php
		$args          = $this->settings->get_setting_args( 'health-report-failures-only' );
		$args['value'] = $this->settings->get_setting( 'health-report-failures-only' );
		?>
		<div class="<?php echo esc_attr( $args['tr_class'] ); ?>" <?php echo wp_kses_post( $style ); ?>>
			<?php echo wp_kses_post( $args['setting_msg'] ); ?>
			<h4><?php esc_html_e( 'Failures Only', 'wp-ses' ); ?></h4>
			<p>
				<label>
					<input type="hidden" name="<?php echo esc_attr( $args['key'] ); ?>" value="0"/>
					<input type="checkbox" name="<?php echo esc_attr( $args['key'] ); ?>" value="1" <?php checked( $args['value'], 1 ); ?> <?php disabled( $args['disabled'] ); ?> />
					<?php esc_html_e( 'Only send the report if there are failures.', 'wp-ses' ); ?>
				</label>
				<a class="general-helper" href="#"></a>
				<span class="helper-message bottom">
					<?php esc_html_e( 'We only send a report when there are failures. Don\'t treat a missing report as confirmation that emails are sending. Check your sending activity to be sure.', 'wp-ses' ); ?>
				</span>
			</p>
		</div>

		<table id="wposes-health-report-sub-settings" <?php echo wp_kses_post( $style ); ?>>
			<?php
			$args            = $this->settings->get_setting_args( 'health-report-frequency' );
			$args['options'] = $this->get_health_report()->get_available_frequencies();
			?>
			<tr class="<?php echo esc_attr( $args['tr_class'] ); ?>">
				<td><h4><?php esc_html_e( 'Frequency', 'wp-ses' ); ?></h4></td>
				<td>
					<?php $this->render_view( 'elements/select', $args ); ?>
					<a class="general-helper wposes-frequency-helper" href="#"></a>
					<span class="helper-message bottom">
						<?php esc_html_e( 'Daily reports will be sent the next day. Weekly reports will send out at the beginning of the week, and monthly reports will be sent on the first day of the month.', 'wp-ses' ); ?>
					</span>
				</td>
			</tr>

			<?php
			$args            = $this->settings->get_setting_args( 'health-report-recipients' );
			$recipients      = $this->settings->get_setting( 'health-report-recipients' );
			$args['value']   = $recipients;
			$args['options'] = $this->get_health_report()->get_available_recipients();
			?>

			<tr class="<?php echo esc_attr( $args['tr_class'] ); ?>">
				<td><h4><?php esc_html_e( 'Recipients', 'wp-ses' ); ?></h4></td>
				<td><?php $this->render_view( 'elements/select', $args ); ?></td>
			</tr>

			<?php 
			// Only display if the recipients drop down is set to "Custom".
			$style = $args['value'] === 'custom' ? '' : 'style="display:none;"';
			$args  = $this->settings->get_setting_args( 'health-report-custom-recipients' );
			?>
			<tr class="<?php echo esc_attr( $args['tr_class'] ); ?>" <?php echo wp_kses_post( $style ); ?>>
				<td></td>
				<td>
					<?php 
					if ( $this->is_pro() ) {
						$args['type']     = 'email';
						$args['multiple'] = true;

						if ( 'custom' === $recipients ) {
							$args['required'] = true;
						}

						$this->render_view( 'elements/text-field', $args );
						echo '<br>';
						esc_html_e( 'Comma separated list of email addresses.', 'wp-ses' );
					} else {
						echo wp_kses(
							sprintf(
								/* translators: %s: upgrade URL. */
								__( '<a href="%s">Upgrade</a> to define a custom list of report recipients.', 'wp-ses' ),
								esc_url( $this->dbrains_url( '/wp-offload-ses/' ) )
							),
							array( 'a' => array( 'href' => array() ) )
						);
					}
					?>
				</td>
			</tr>
		</table>

	</td>
</tr>
