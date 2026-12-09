<?php
// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound
if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly
}
?>
<div class="wposes-verify-sender-prompt" style="display:none;">

	<form id="wposes-verified-sender-form" class="wposes-add-sender">

		<h3 id="wposes-add-sender-title"><?php esc_html_e( 'Add Verified Sender', 'wp-ses' ); ?></h3>
		<h3 id="wposes-delete-sender-title"><?php esc_html_e( 'Delete Sender', 'wp-ses' ); ?></h3>

		<div id="wposes-enter-sender">
			<p>
				<input id="wposes-domain" type="radio" name="sender-type" value="domain" checked="checked"/>
				<label for="wposes-domain"><?php esc_html_e( 'Verify Domain (recommended)', 'wp-ses' ); ?></label>
				<input id="wposes-email" type="radio" name="sender-type" value="email"/>
				<label for="wposes-email"><?php esc_html_e( 'Verify Email Address', 'wp-ses' ); ?></label>
			</p>

			<p>
				<span class="wposes-show-domain"><?php esc_html_e( 'Domain:', 'wp-ses' ); ?></span>
				<span class="wposes-show-email" style="display: none;"><?php esc_html_e( 'Email Address:', 'wp-ses' ); ?></span>
				<?php $invalid_domain = __( 'Please enter a valid domain name (without http:// or https://).', 'wp-ses' ); ?>
				<input id="wposes-verify-domain" class="wposes-show-domain wposes-sender-name" type="text" name="new-sender" pattern="^(?!http:|https:|www.*$).*" title="<?php echo esc_attr( $invalid_domain ); ?>" value="" required/>
				<input id="wposes-verify-email" class="wposes-show-email wposes-sender-name" type="email" name="new-sender" style="display: none;" required/>
			</p>

			<p class="wposes-show-domain"><?php esc_html_e( 'Enter a domain above to generate the necessary CNAME records for the domain.', 'wp-ses' ); ?></p>
			<p class="wposes-show-email" style="display: none"><?php esc_html_e( 'Enter the email address that you want to verify with Amazon SES.', 'wp-ses' ); ?></p>

			<?php wp_nonce_field( 'wposes_verify_sender' ); ?>
		</div>

		<div id="wposes-confirm-email">
			<?php /* translators: %s: the sender email address. */ ?>
			<p><?php echo wp_kses( sprintf( __( 'A confirmation email has been sent to %s.', 'wp-ses' ), '<span class="wposes-sender"></span>' ), array( 'span' => array( 'class' => array() ) ) ); ?></p>
			<p><?php esc_html_e( 'Click the link in the email to add this email address as a verified sender.', 'wp-ses' ); ?></p>
		</div>

		<div id="wposes-update-dns">
			<?php /* translators: %s: the sender domain. */ ?>
			<p><?php echo wp_kses( sprintf( __( 'A verification request has been sent for %s.', 'wp-ses' ), '<span class="wposes-sender"></span>' ), array( 'span' => array( 'class' => array() ) ) ); ?></p>
			<p><?php esc_html_e( 'Please update your DNS to add the following CNAME records:', 'wp-ses' ); ?></p>

			<table>
				<thead>
				<tr>
					<th><?php esc_html_e( 'Name', 'wp-ses' ); ?></th>
					<th><?php esc_html_e( 'Value', 'wp-ses' ); ?></th>
				</tr>
				</thead>
				<tbody>
				</tbody>
			</table>

			<p>
				<?php
				echo wp_kses(
					sprintf(
						/* translators: %s: URL of the AWS documentation. */
						__( 'For more information on updating the DNS, please see <a href="%s" target="_blank">Amazon SES Domain Verification CNAME Records</a>.', 'wp-ses' ),
						esc_url( 'https://docs.aws.amazon.com/ses/latest/dg/creating-identities.html#just-verify-domain-proc' )
					),
					array( 'a' => array( 'href' => array(), 'target' => array() ) )
				);
				?>
			</p>
		</div>

		<div id="wposes-delete-sender">
			<?php /* translators: %s: the sender email address or domain. */ ?>
			<p><?php echo wp_kses( sprintf( __( 'Are you sure you want to remove %s from your verified senders? You will no longer be able to use this sender with SES.', 'wp-ses' ), '<span class="wposes-sender"></span>' ), array( 'span' => array( 'class' => array() ) ) ); ?></p>
		</div>

		<div class="wposes-verification-errors" style="display: none;"></div>

		<p class="actions select">
			<span>
				<a href="#" class="wposes-modal-cancel"><?php esc_html_e( 'Cancel', 'wp-ses' ); ?></a>
			</span>
			<button id="wposes-verify-sender-btn" type="submit" class="button button-primary"><?php esc_html_e( 'Verify Sender', 'wp-ses' ); ?></button>
			<button id="wposes-continue-btn" class="wposes-modal-cancel button button-primary"><?php esc_html_e( 'Continue', 'wp-ses' ); ?></button>
			<button id="wposes-delete-sender-btn" class="button button-primary"><?php esc_html_e( 'Delete Sender', 'wp-ses' ); ?></button>
		</p>

	</form>

</div>
