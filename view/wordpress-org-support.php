<?php
// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound
if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly
}
?>
<div class="support support-section">
	<p><?php esc_html_e( 'As this is a free plugin, we do not provide support.', 'wp-ses'); ?></p>

	<?php /* translators: %s: URL of the WordPress.org support forum. */ ?>
	<p><?php echo wp_kses( sprintf( __( 'You may ask the WordPress community for help by posting to the <a href="%s">WordPress.org support forum</a>. Response time can range from a few days to a few weeks and will likely be from a non-developer.', 'wp-ses'), 'https://wordpress.org/plugins/wp-ses/' ), array( 'a' => array( 'href' => array() ) ) ); ?></p>

	<?php $url = $this->dbrains_url( '/wp-offload-ses/', array(
		'utm_campaign' => 'WP+Offload+SES',
		'utm_content'  => 'support+tab',
	) ); ?>
	<?php /* translators: %s: upgrade URL. */ ?>
	<p class="upgrade-to-pro"><?php echo wp_kses( sprintf( __( 'If you want a <strong>timely response via email from a developer</strong> who works on this plugin, <a href="%s">upgrade</a> and send us an email.', 'wp-ses' ), $url ), array( 'strong' => array(), 'a' => array( 'href' => array() ) ) ); ?></p>

	<?php /* translators: %s: URL of the GitHub issues page. */ ?>
	<p><?php echo wp_kses( sprintf( __( 'If you\'ve found a bug, please <a href="%s">submit an issue on GitHub</a>.', 'wp-ses' ), 'https://github.com/deliciousbrains/wp-offload-ses-lite/issues' ), array( 'a' => array( 'href' => array() ) ) ); ?></p>

</div>
