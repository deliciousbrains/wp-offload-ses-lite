<?php
/**
 * Email Health Report for WP Offload SES.
 *
 * @author  Delicious Brains
 * @package WP Offload SES
 */

namespace DeliciousBrains\WP_Offload_SES;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

use DateTime;
use Exception;
use phpmailerException;
use WPDB;

/**
 * Class Pro_Health_Report.
 *
 * @since 1.4.0
 */
class Health_Report {
	/**
	 * Stores the ID used for cron events.
	 *
	 * @var string
	 */
	protected $cron_id;

	/**
	 * Stores the ID used for network cron events.
	 *
	 * @var string
	 */
	protected $network_cron_id;

	/**
	 * Stores the WordPress database class.
	 *
	 * @var WPDB
	 */
	protected $database;

	/**
	 * Stores the main plugin class.
	 *
	 * @var WP_Offload_SES
	 */
	protected $wposes;

	/**
	 * The most records we should show in a table.
	 *
	 * @var int
	 */
	protected $table_limit = 5;

	/**
	 * The table used to store email logs.
	 *
	 * @var string
	 */
	protected $emails_table;

	/**
	 * The table used to store click data.
	 *
	 * @var string
	 */
	protected $clicks_table;

	/**
	 * Whether this is a network-level report.
	 *
	 * @var bool
	 */
	protected $is_network_report = false;

	/**
	 * Constructs the Health_Report class.
	 *
	 * @param WP_Offload_SES $wp_offload_ses The main WP Offload SES class.
	 *
	 * @throws Exception
	 */
	public function __construct( WP_Offload_SES $wp_offload_ses ) {
		global $wpdb;

		$this->cron_id         = 'deliciousbrains_wp_offload_ses_health_report';
		$this->network_cron_id = 'deliciousbrains_wp_offload_ses_network_health_report';
		$this->database        = $wpdb;
		$this->wposes          = $wp_offload_ses;
		$this->emails_table    = $this->database->base_prefix . 'oses_emails';
		$this->clicks_table    = $this->database->base_prefix . 'oses_clicks';

		$this->init( $this->cron_id );

		if ( is_multisite() && is_main_site() ) {
			$this->set_network_report();
			$this->init( $this->network_cron_id );
		}
	}

	/**
	 * Initiates the cron for the health report.
	 *
	 * @param string $cron The cron to use.
	 *
	 * @return bool
	 * @throws Exception
	 */
	public function init( string $cron ): bool {
		if ( ! $this->is_enabled() ) {
			wp_clear_scheduled_hook( $cron, array( $this->is_network_report ) );

			return false;
		}

		$send_time      = $this->get_next_send_time();
		$next_scheduled = wp_next_scheduled( $cron, array( $this->is_network_report ) );

		// Invalid send time.
		if ( ! $send_time ) {
			wp_clear_scheduled_hook( $cron, array( $this->is_network_report ) );

			return false;
		}

		// Not scheduled yet.
		if ( ! $next_scheduled ) {
			wp_schedule_single_event( $send_time, $cron, array( $this->is_network_report ) );

			return true;
		}

		$current_date        = (int) gmdate( 'z', current_time( 'timestamp', 1 ) );
		$next_scheduled_date = (int) gmdate( 'z', $next_scheduled );
		$expected_time       = $send_time;

		if ( $next_scheduled_date === $current_date ) {
			$expected_time = $this->get_next_send_time( '-1 day' );
		}

		// Frequency has changed, schedule a new cron.
		if ( $next_scheduled !== $expected_time ) {
			wp_clear_scheduled_hook( $cron, array( $this->is_network_report ) );
			wp_schedule_single_event( $send_time, $cron, array( $this->is_network_report ) );
		}

		add_action( $cron, array( $this, 'send' ), 10, 1 );

		return true;
	}

	/**
	 * Returns a timestamp of the next time the report should send.
	 *
	 * @param string $offset Offsets the current time.
	 *
	 * @return int|bool
	 * @throws Exception
	 */
	public function get_next_send_time( string $offset = '' ) {
		$frequency = $this->get_frequency();
		$time      = current_time( 'mysql' );
		$format    = 'Y-m-d H:i:s';

		if ( '' !== $offset ) {
			$date = DateTime::createFromFormat( $format, $time );
			$date = $date->modify( $offset );
			$time = $date->format( $format );
		}

		switch ( $frequency ) {
			case 'monthly':
				$date        = DateTime::createFromFormat( $format, $time );
				$day_to_send = $date->modify( 'first day of next month' );
				break;
			case 'daily':
				$date        = DateTime::createFromFormat( $format, $time );
				$day_to_send = $date->modify( '+1 day' );
				break;
			case 'weekly':
			default:
				$week_start_end = get_weekstartend( $time );
				$week_end       = new DateTime( '@' . $week_start_end['end'] );
				$day_to_send    = $week_end->modify( '+1 day' );
				break;
		}

		$send_time = apply_filters( 'wposes_health_report_send_time', '8am' );
		$send_time = $day_to_send->modify( $send_time );

		if ( ! $send_time ) {
			return false;
		}

		/**
		 * WordPress cron always runs on GMT, so we need to convert
		 * our calculated local time into a GMT timestamp.
		 */
		$timestamp = get_gmt_from_date( $send_time->format( $format ), 'U' );

		return (int) $timestamp;
	}

	/**
	 * Checks if the health report has been enabled.
	 *
	 * @return bool
	 */
	public function is_enabled(): bool {
		$is_enabled = $this->wposes->settings->get_setting( 'enable-health-report', false );

		if ( ! is_multisite() ) {
			return $is_enabled;
		}

		$subsite_settings_enabled    = $this->wposes->settings->get_setting( 'enable-subsite-settings', false );
		$overriding_network_settings = $this->wposes->settings->get_setting( 'override-network-settings', false );
		$is_network_enabled          = $this->wposes->settings->get_network_setting( 'enable-health-report', false );

		// Just checking if it's been network enabled.
		if ( $this->is_network_report() ) {
			return $is_network_enabled;
		}

		// Subsite can't override.
		if ( ! $subsite_settings_enabled ) {
			return false;
		}

		// Subsite isn't overriding.
		if ( ! $overriding_network_settings ) {
			return $is_network_enabled;
		}

		// Subsite is overriding, OK to use subsite settings.
		return $is_enabled;
	}

	/**
	 * Sets the report to be a network report.
	 *
	 * @param bool $network If this is a network report.
	 */
	public function set_network_report( bool $network = true ) {
		$this->is_network_report = $network;
	}

	/**
	 * Checks if the report is a network report.
	 *
	 * @return bool
	 */
	public function is_network_report(): bool {
		return $this->is_network_report;
	}

	/**
	 * Checks if the report should be sent out at the subsite level.
	 *
	 * @return bool
	 */
	public function is_subsite_report(): bool {
		if ( ! is_multisite() ) {
			return false;
		}

		return ! $this->is_network_report();
	}

	/**
	 * Sends the report.
	 *
	 * @param bool $network If this is a network report.
	 *
	 * @return bool
	 * @throws phpmailerException
	 */
	public function send( bool $network = false ): bool {
		$this->set_network_report( $network );

		if ( ! $this->should_send() ) {
			return false;
		}

		ob_start();
		$this->wposes->render_view( 'health-report' );
		$content = ob_get_clean();

		$subject    = $this->get_report_subject();
		$recipients = $this->get_recipients();
		$headers    = array( 'Content-Type: text/html' );

		$email  = new Email( $recipients, $subject, $content, $headers, array() );
		$raw    = $email->prepare();
		$result = $this->wposes->get_ses_api()->send_email( $raw );

		if ( is_wp_error( $result ) ) {
			$this->add_failed_notice();

			return false;
		}

		$notice_id = $this->get_failed_notice_id();

		$this->wposes->get_notices()->remove_notice_by_id( $notice_id );

		return true;
	}

	/**
	 * Gets the ID of the notice shown when this report fails to send.
	 *
	 * Notices are stored network wide, so each site's report needs its own ID
	 * for one site's notice not to block or clear another's.
	 *
	 * @return string
	 */
	public function get_failed_notice_id(): string {
		if ( $this->is_network_report() ) {
			return 'wposes_network_health_report_failed';
		}

		return 'wposes_health_report_failed_' . get_current_blog_id();
	}

	/**
	 * Adds an admin notice that the report could not be sent.
	 *
	 * When sending is what has failed, the report cannot say so by email, so
	 * the dashboard is the only place left to show it. The error from SES is
	 * left out, as the SDK's exception text is too long and technical to read
	 * in a notice. With WP_DEBUG on, it is still written to the debug log.
	 *
	 * On multisite, the network report and the main site's own report both
	 * show their notices on the main site, so the message names the report.
	 */
	public function add_failed_notice() {
		$url_method   = $this->is_subsite_report() ? 'self' : 'network';
		$settings_url = $this->wposes->get_plugin_page_url( array( 'hash' => 'settings' ), $url_method );

		$doc_url = $this->wposes->get_debugging_doc_url();
		$doc_url = esc_url( $doc_url );

		$notice_id = $this->get_failed_notice_id();

		if ( $this->is_network_report() ) {
			/* translators: 1: URL of the network settings, 2: URL of the doc on debugging failed emails. */
			$text = __(
				'<strong>WP Offload SES &mdash; </strong> The Email Sending Health Report for the network could not be sent. <a href="%1$s">Check your network settings</a> or <a href="%2$s">check out our doc for debugging failed emails</a>.',
				'wp-ses'
			);
		} elseif ( $this->is_subsite_report() ) {
			/* translators: 1: URL of the site's settings, 2: URL of the doc on debugging failed emails. */
			$text = __(
				'<strong>WP Offload SES &mdash; </strong> The Email Sending Health Report for this site could not be sent. <a href="%1$s">Check your settings</a> or <a href="%2$s">check out our doc for debugging failed emails</a>.',
				'wp-ses'
			);
		} else {
			/* translators: 1: URL of the plugin settings, 2: URL of the doc on debugging failed emails. */
			$text = __(
				'<strong>WP Offload SES &mdash; </strong> The Email Sending Health Report could not be sent. <a href="%1$s">Check your settings</a> or <a href="%2$s">check out our doc for debugging failed emails</a>.',
				'wp-ses'
			);
		}

		$message = sprintf( $text, $settings_url, $doc_url );

		$this->wposes->add_sending_error_notice( $message, $notice_id );
	}

	/**
	 * Checks if we should send out the health report.
	 *
	 * @return bool
	 */
	public function should_send(): bool {
		if ( ! $this->wposes->settings->get_setting( 'send-via-ses' ) || ! $this->is_enabled() ) {
			return false;
		}

		if ( $this->only_send_with_failures() && 0 === $this->get_total_email_failures() ) {
			return false;
		}

		return true;
	}

	/**
	 * Gets the available report frequencies.
	 *
	 * @return array
	 */
	public function get_available_frequencies(): array {
		return array(
			'daily'   => __( 'Daily (upgrade required)', 'wp-ses' ),
			'weekly'  => __( 'Weekly', 'wp-ses' ),
			'monthly' => __( 'Monthly', 'wp-ses' ),
		);
	}

	/**
	 * Gets the available report recipients.
	 *
	 * @return array
	 */
	public function get_available_recipients(): array {
		return array(
			'site-admins' => __( 'Site Admins', 'wp-ses' ),
			'custom'      => __( 'Custom (upgrade required)', 'wp-ses' ),
		);
	}

	/**
	 * Gets the translated length of the reporting period.
	 *
	 * @return string
	 */
	public function get_reporting_period(): string {
		$frequency = $this->get_frequency();
		$text      = array(
			'daily'   => __( 'day', 'wp-ses' ),
			'weekly'  => __( 'week', 'wp-ses' ),
			'monthly' => __( 'month', 'wp-ses' ),
		);

		if ( isset( $text[ $frequency ] ) ) {
			return $text[ $frequency ];
		}

		return __( 'reporting period', 'wp-ses' );
	}

	/**
	 * Gets the frequency that the report should be sent out at.
	 *
	 * @return string
	 */
	public function get_frequency(): string {
		if ( $this->is_network_report() ) {
			return $this->wposes->settings->get_network_setting( 'health-report-frequency', 'weekly' );
		}

		return $this->wposes->settings->get_setting( 'health-report-frequency', 'weekly' );
	}

	/**
	 * Checks if the report should only be sent when there are failures.
	 *
	 * @return bool
	 */
	public function only_send_with_failures(): bool {
		if ( $this->is_network_report() ) {
			return (bool) $this->wposes->settings->get_network_setting( 'health-report-failures-only', false );
		}

		return (bool) $this->wposes->settings->get_setting( 'health-report-failures-only', false );
	}

	/**
	 * Gets the recipients of the report.
	 *
	 * @return array
	 */
	public function get_recipients(): array {
		$recipients = array();

		if ( $this->is_network_report() ) {
			$admins      = array();
			$site_admins = get_site_option( 'site_admins' );
			foreach ( $site_admins as $admin ) {
				$admins[] = get_user_by( 'slug', $admin );
			}
		} else {
			$admins = get_users( 'role=Administrator' );
		}

		foreach ( $admins as $admin ) {
			$recipients[] = $admin->user_email;
		}

		return $recipients;
	}

	/**
	 * Gets the report start date.
	 *
	 * @return string
	 * @throws Exception
	 */
	public function get_report_start_date(): string {
		$frequency  = $this->get_frequency();
		$end_date   = $this->get_report_end_date();
		$start_date = new Datetime( $end_date );

		switch ( $frequency ) {
			case 'daily':
				// Just use start date as is.
				break;
			case 'monthly':
				$start_date = $start_date->modify( 'first day of this month' );
				break;
			case 'weekly':
			default:
				$start_date = $start_date->modify( '-6 days' );
				break;
		}

		return $start_date->format( 'Y-m-d 00:00:00' );
	}

	/**
	 * Gets the report end date.
	 *
	 * @return string
	 */
	public function get_report_end_date(): string {
		$format = 'Y-m-d H:i:s';
		$date   = DateTime::createFromFormat( $format, current_time( 'mysql' ) );

		$date->modify( '-1 day' );

		return $date->format( 'Y-m-d 23:59:59' );
	}

	/**
	 * Gets the start of the week.
	 *
	 * @return int
	 */
	public function get_week_start(): int {
		return get_option( 'start_of_week', 1 );
	}

	/**
	 * Get plugin name.
	 *
	 * @return string
	 */
	public function get_plugin_name(): string {
		return __( 'WP Offload SES Lite', 'wp-ses' );
	}

	/**
	 * Get the plugin logo used in the email header/footer.
	 *
	 * @return string
	 */
	public function get_plugin_logo(): string {
		$src = $this->wposes->plugins_url( 'assets/img/SES-circle.png' );
		// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- Shared cross-plugin filter from WP Offload Media.
		$src = apply_filters( 'as3cf_get_asset', $src );

		return '<img width="50" alt="" style="width: 50px; display: block;" src="' . esc_url( $src ) . '" />';
	}

	/**
	 * Gets the "View Full Report" URL.
	 *
	 * @param string $which The type of report to get.
	 *
	 * @return string
	 */
	public function get_view_full_report_link( string $which ): string {
		$args = array(
			'hash'   => 'activity',
			'status' => 'sent' === $which ? 'sent' : 'failed',
		);

		$method = $this->is_subsite_report() ? 'self' : 'network';

		return sprintf(
			'<a href="%1$s" style="float: right;">%2$s</a>',
			esc_url( $this->wposes->get_plugin_page_url( $args, $method ) ),
			esc_html( __( 'View Full Report', 'wp-ses' ) )
		);
	}

	/**
	 * Gets the subject for the report.
	 *
	 * @return string
	 */
	public function get_report_subject(): string {
		$domain = Utils::current_base_domain();

		if ( is_multisite() && ! is_main_site() ) {
			$parts  = wp_parse_url( home_url() );
			$url    = $parts['host'] . ( $parts['path'] ?? '' );
			$domain = untrailingslashit( $url );
		}

		$number_of_failures = (int) $this->get_total_email_failures();

		if ( 0 === $number_of_failures ) {
			return sprintf(
				/* translators: 1: report date range, 2: site domain. */
				__( '[WP Offload SES] %1$s email sending health for %2$s', 'wp-ses' ),
				$this->get_report_date_range(),
				$domain
			);
		}

		return sprintf(
			/* translators: 1: report date range, 2: site domain, 3: number of failed emails. */
			__( '[WP Offload SES] %1$s email sending health for %2$s - Failures: %3$d', 'wp-ses' ),
			$this->get_report_date_range(),
			$domain,
			$number_of_failures
		);
	}

	/**
	 * Gets the date range used in the email header.
	 *
	 * @return string
	 * @throws Exception
	 */
	public function get_report_date_range(): string {
		$frequency = $this->get_frequency();
		$format    = get_option( 'date_format' );
		$start     = new DateTime( $this->get_report_start_date() );
		$end       = new DateTime( $this->get_report_end_date() );

		if ( 'daily' === $frequency ) {
			// Daily frequency doesn't require a range.
			return $start->format( $format );
		}

		return sprintf(
			/* translators: 1: start date, 2: end date. */
			__( '%1$s through %2$s', 'wp-ses' ),
			$start->format( $format ),
			$end->format( $format )
		);
	}

	/**
	 * Gets the total number of different subjects sent
	 * during the report period.
	 *
	 * @return int
	 * @throws Exception
	 */
	public function get_total_subjects_sent(): int {
		$subsite_sql = '';

		if ( $this->is_subsite_report() ) {
			$subsite_id  = get_current_blog_id();
			$subsite_sql = "AND emails.subsite_id = $subsite_id";
		}

		$query = $this->database->prepare(
			"SELECT COUNT(DISTINCT(emails.email_subject))
			FROM {$this->emails_table} emails
			WHERE emails.email_status = 'sent'
			{$subsite_sql}
			AND emails.email_created >= %s
			AND emails.email_created <= %s",
			$this->get_report_start_date(),
			$this->get_report_end_date()
		);

		return (int) $this->database->get_var( $query );
	}

	/**
	 * Gets an array of the emails sent, used to populate
	 * the table in the health report.
	 *
	 * @return array
	 * @throws Exception
	 */
	public function get_sent_emails(): array {
		$subsite_sql = '';

		if ( $this->is_subsite_report() ) {
			$subsite_id  = get_current_blog_id();
			$subsite_sql = "AND emails.subsite_id = $subsite_id";
		}

		$query = $this->database->prepare(
			"SELECT emails.email_subject AS subject,
			COUNT(DISTINCT emails.email_id) AS emails_sent
			FROM {$this->emails_table} emails
			WHERE emails.email_created >= %s
			AND emails.email_created <= %s
			{$subsite_sql}
			AND emails.email_status = 'sent'
			GROUP BY subject
			ORDER BY emails_sent DESC
			LIMIT {$this->table_limit}",
			$this->get_report_start_date(),
			$this->get_report_end_date()
		);

		$sent_emails = $this->database->get_results( $query, ARRAY_A );

		return array_map(
			function ( $value ) {
				$upgrade_url  = $this->wposes->dbrains_url(
					'/wp-offload-ses/',
					array(
						'utm_campaign' => 'WP+Offload+SES+Upgrade',
						'utm_content'  => 'health+report',
					)
				);
				$upgrade_link = sprintf(
					'<a href="%1$s">%2$s</a>',
					esc_url( $upgrade_url ),
					__( 'Upgrade', 'wp-ses' )
				);

				$value['open_count']  = $upgrade_link;
				$value['click_count'] = $upgrade_link;

				return $value;
			},
			$sent_emails
		);
	}

	/**
	 * Gets the total number of email failures sent
	 * during the report period.
	 *
	 * @return int
	 * @throws Exception
	 */
	public function get_total_email_failures(): int {
		$subsite_sql = '';

		if ( $this->is_subsite_report() ) {
			$subsite_id  = get_current_blog_id();
			$subsite_sql = "AND emails.subsite_id = $subsite_id";
		}

		$query = $this->database->prepare(
			"SELECT COUNT(*)
			FROM {$this->emails_table} emails
			WHERE emails.email_status = 'failed'
			{$subsite_sql}
			AND emails.email_created >= %s
			AND emails.email_created <= %s",
			$this->get_report_start_date(),
			$this->get_report_end_date()
		);

		return (int) $this->database->get_var( $query );
	}

	/**
	 * Gets an array of emails that failed,
	 * used to populate the table in the health report.
	 *
	 * @return array
	 * @throws Exception
	 */
	public function get_failed_emails(): array {
		$subsite_sql = '';

		if ( $this->is_subsite_report() ) {
			$subsite_id  = get_current_blog_id();
			$subsite_sql = "AND emails.subsite_id = $subsite_id";
		}

		$query = $this->database->prepare(
			"SELECT emails.email_id AS id,
				emails.email_subject AS subject,
				emails.email_created AS date,
				emails.email_to AS recipient
			FROM {$this->emails_table} emails
			WHERE emails.email_created >= %s
			AND emails.email_created <= %s
			AND emails.email_status = 'failed'
			{$subsite_sql}
			LIMIT {$this->table_limit}",
			$this->get_report_start_date(),
			$this->get_report_end_date()
		);

		return $this->database->get_results( $query, ARRAY_A );
	}

}
