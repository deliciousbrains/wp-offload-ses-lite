<?php
/**
 * Builds an email to be sent.
 *
 * @author  Delicious Brains
 * @package WP Offload SES
 */

namespace DeliciousBrains\WP_Offload_SES;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class Email
 *
 * @since 1.0.0
 */
class Email {

	/**
	 * The PHPMailer class included in WordPress core.
	 *
	 * @var \PHPMailer\PHPMailer\PHPMailer 6.1.6
	 */
	private $mail;

	/**
	 * The from address.
	 *
	 * @var string
	 */
	private $from;

	/**
	 * The from name.
	 *
	 * @var string
	 */
	private $from_name;

	/**
	 * The charset to use in the email.
	 *
	 * @var string
	 */
	private $charset;

	/**
	 * The content type of the email.
	 *
	 * @var string
	 */
	private $content_type;

	/**
	 * The ID of the email.
	 *
	 * @var int|null
	 */
	private $email_id;

	/**
	 * Why an inline embed could not be added, if one could not be.
	 *
	 * @var string
	 */
	private $embed_error = '';

	/**
	 * Init WP_Offload_SES_Email class
	 *
	 * @param string|array $to          The recipient of the email.
	 * @param string       $subject     The subject of the email.
	 * @param string       $message     The email message.
	 * @param string|array $headers     Headers to include in the email.
	 * @param string|array $attachments Attachments to include in the email.
	 * @param string|array $embeds      Files to embed inline, keyed by Content-ID.
	 * @param int|null     $email_id    The ID of the email.
	 */
	public function __construct( $to, $subject, $message, $headers, $attachments, $embeds = array(), $email_id = null ) {
		$this->mail     = $this->get_PHPMailer();
		$this->email_id = $email_id;

		$this->to( $to );
		$this->subject( $subject );
		$this->body( $message );
		$this->headers( $headers );
		$this->attachments( $attachments );
		$this->embeds( $embeds );
	}

	/**
	 * Gets the PHP Mailer instance.
	 *
	 * Backwards-compatibility for pre-5.5 versions of WordPress.
	 *
	 * @return PHPMailer
	 */
	public function get_PHPMailer() {
		if ( file_exists( ABSPATH . WPINC . '/PHPMailer/PHPMailer.php' ) ) {
			require_once ABSPATH . WPINC . '/PHPMailer/PHPMailer.php';
			require_once ABSPATH . WPINC . '/PHPMailer/Exception.php';

			$class     = $this->get_PHPMailer_class();
			$PHPMailer = new $class();

			// Validate addresses with is_email() as core's wp_mail() does, so that
			// WP Offload SES accepts exactly what WordPress accepts. Also prevents
			// PHPMailer's static validator auto-switching to 'eai' mid-request.
			$PHPMailer::$validator = static function ( $email ) {
				return (bool) is_email( $email );
			};
		} else {
			require_once ABSPATH . WPINC . '/class-phpmailer.php';
			$PHPMailer = new \PHPMailer( true );
		}

		return $PHPMailer;
	}

	/**
	 * Gets the PHPMailer class to build the email with.
	 *
	 * Hosts can put a PHPMailer subclass in the $phpmailer global, as core's
	 * wp_mail() uses it. A new instance of that class is built rather than
	 * reusing the global, so recipients and attachments never carry over
	 * between emails sent in the same request.
	 *
	 * @return string
	 */
	private function get_PHPMailer_class() {
		global $phpmailer;

		$default = \PHPMailer\PHPMailer\PHPMailer::class;

		if ( ! $phpmailer instanceof $default ) {
			return $default;
		}

		// A subclass that cannot be built without arguments is left alone.
		$constructor = ( new \ReflectionClass( $phpmailer ) )->getConstructor();

		if ( null !== $constructor && ( ! $constructor->isPublic() || $constructor->getNumberOfRequiredParameters() > 0 ) ) {
			return $default;
		}

		return get_class( $phpmailer );
	}

	/**
	 * Maybe convert to array
	 *
	 * @param string|array $value The value to process.
	 *
	 * @return array
	 */
	private function maybe_convert_to_array( $value ) {
		if ( ! is_array( $value ) ) {
			return explode( ',', $value );
		}

		return $value;
	}

	/**
	 * Maybe split recipient
	 *
	 * Static so that callers outside this class can split a recipient the same
	 * way, rather than repeating the pattern and drifting from it.
	 *
	 * @param string $recipient the recipient to process.
	 *
	 * @return array
	 */
	public static function maybe_split_recipient( $recipient ) {
		// Break $recipient into name and address parts if in the format "Foo <bar@baz.com>".
		$recipient_name = '';

		if ( preg_match( '/(.*)<(.+)>/', $recipient, $matches ) ) {
			if ( 3 === count( $matches ) ) {
				$recipient_name = $matches[1];
				$recipient      = $matches[2];
			}
		}

		return array(
			'name'  => $recipient_name,
			'email' => $recipient,
		);
	}

	/**
	 * Maybe log an unverified sender.
	 *
	 * @param string $email The email address to add if unverified.
	 */
	private function maybe_log_unverified_sender( string $email ) {
		/** @var WP_Offload_SES $wp_offload_ses */
		global $wp_offload_ses;

		if ( ! $wp_offload_ses->is_verified_email_address( $email ) ) {
			$unverified_senders = get_transient( 'wposes_unverified_senders' );

			if ( false === $unverified_senders ) {
				$unverified_senders = array();
			}

			if ( ! in_array( $email, $unverified_senders, true ) ) {
				$unverified_senders[] = $email;
				set_transient( 'wposes_unverified_senders', $unverified_senders );
			}
		}
	}

	/**
	 * Set to
	 *
	 * @param string|array $to The recipient of the email.
	 */
	private function to( $to ) {
		$to = $this->maybe_convert_to_array( $to );
		$to = stripslashes_deep( $to );

		foreach ( $to as $recipient ) {
			try {
				$recipient = self::maybe_split_recipient( $recipient );
				$this->mail->AddAddress( $recipient['email'], $recipient['name'] );
			} catch ( \Exception $e ) {
				continue;
			}
		}
	}

	/**
	 * Set from
	 *
	 * @return bool Whether PHPMailer accepted the from address.
	 */
	private function from() {
		/** @var WP_Offload_SES $wp_offload_ses */
		global $wp_offload_ses;

		$wp_default_email = Utils::get_wordpress_default_email( false );

		if ( is_null( $this->from ) || $wp_default_email === $this->from ) {

			if ( false !== $wp_offload_ses->settings->get_setting( 'default-email', false ) ) {
				$this->from = $wp_offload_ses->settings->get_setting( 'default-email' );
			} else {
				$this->from = $wp_default_email;
			}
		}

		if ( is_null( $this->from_name ) ) {
			$this->from_name = 'WordPress';

			if ( false !== $wp_offload_ses->settings->get_setting( 'default-email-name', false ) ) {
				$this->from_name = $wp_offload_ses->settings->get_setting( 'default-email-name' );
			}
		}

		// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WP core hook for wp_mail() compatibility.
		$from = apply_filters( 'wp_mail_from', $this->from );
		// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WP core hook for wp_mail() compatibility.
		$from_name = trim( apply_filters( 'wp_mail_from_name', $this->from_name ), '" ' );

		// Reject an invalid address here rather than deep inside preSend().
		// Matches core's wp_mail(), which also leaves the Sender untouched.
		if ( ! $this->mail->setFrom( $from, $from_name, false ) ) {
			return false;
		}

		// Log the email address if it isn't verified.
		$this->maybe_log_unverified_sender( $this->mail->From );

		return true;
	}

	/**
	 * Set subject
	 *
	 * @param string $subject The subject of the email.
	 */
	private function subject( $subject ) {
		$this->mail->Subject = stripslashes( $subject );
	}

	/**
	 * Set body
	 *
	 * @param string $body The body of the email.
	 */
	private function body( $body ) {
		$this->mail->Body = $body;
	}

	/**
	 * Set headers
	 *
	 * @param string|array $headers Headers to include in the email.
	 */
	private function headers( $headers ) {
		$headers = Utils::sanitize_email_headers( $headers );

		if ( empty( $headers ) ) {
			return;
		}

		foreach ( $headers as $header ) {
			list( $name, $content ) = explode( ':', trim( $header ), 2 );
			$name    = trim( $name );
			$content = trim( $content );
			$this->handle_headers( $name, $content );
		}
	}

	/**
	 * Handle headers
	 *
	 * @param string $name    The name of the header.
	 * @param string $content The header content.
	 */
	private function handle_headers( $name, $content ) {
		switch ( strtolower( $name ) ) {
			case 'from':
				$this->header_from( $content );
				break;
			case 'content-type':
				$this->header_content_type( $content );
				break;
			case 'cc':
				$this->header_cc( $content, 'cc' );
				break;
			case 'bcc':
				$this->header_cc( $content, 'bcc' );
				break;
			case 'reply-to':
				$this->header_reply_to( $content );
				break;
			default:
				if ( 'mime-version' === strtolower( $name ) ) {
					// PHPMailer adds mime-version, skip
					break;
				}

				$this->mail->addCustomHeader( $name, $content );
		}
	}

	/**
	 * Header from
	 *
	 * @param string $content The from header content.
	 */
	private function header_from( $content ) {
		$recipient       = self::maybe_split_recipient( $content );
		$this->from      = $recipient['email'];
		$this->from_name = $recipient['name'];
	}

	/**
	 * Header content type
	 *
	 * @param string $content Header content.
	 */
	private function header_content_type( $content ) {
		if ( false !== strpos( $content, ';' ) ) {
			list( $content_type, $charset ) = explode( ';', $content );
			$this->content_type = trim( $content_type );

			if ( false !== stripos( $charset, 'charset=' ) ) {
				$this->charset = trim( str_replace( array( 'charset=', '"' ), '', $charset ) );
			} elseif ( false !== stripos( $content_type, 'multipart' ) && false !== stripos( $charset, 'boundary=' ) ) {
				$boundary = trim( str_replace( array( 'BOUNDARY=', 'boundary=', '"' ), '', $charset ) );
				$this->mail->AddCustomHeader( sprintf( "Content-Type: %s;\n\t boundary=\"%s\"", $content_type, $boundary ) );
			}
		} elseif ( '' !== trim( $content ) ) {
			$this->content_type = trim( $content );
		}
	}

	/**
	 * Header Cc
	 *
	 * @param string $content Header content.
	 * @param string $type    Cc by default.
	 */
	private function header_cc( $content, $type = 'cc' ) {
		// They could be in CSV format.
		$ccs = explode( ',', $content );
		$ccs = stripslashes_deep( $ccs );

		if ( empty( $ccs ) ) {
			return;
		}

		foreach ( $ccs as $cc ) {
			$recipient = self::maybe_split_recipient( trim( $cc ) );

			try {
				switch ( $type ) {
					case 'cc':
						$this->mail->addCC( $recipient['email'], $recipient['name'] );
						break;
					case 'bcc':
						$this->mail->addBCC( $recipient['email'], $recipient['name'] );
						break;
				}
			} catch ( \Exception $e ) {
				return;
			}
		}
	}

	/**
	 * Header Reply-To
	 *
	 * @param string $content Header content.
	 */
	private function header_reply_to( $content ) {
		$reply_to = $this->maybe_convert_to_array( $content );
		$reply_to = stripslashes_deep( $reply_to );

		foreach ( $reply_to as $recipient ) {
			try {
				$recipient = self::maybe_split_recipient( $recipient );
				$this->mail->addReplyTo( $recipient['email'], $recipient['name'] );
			} catch ( \Exception $e ) {
				continue;
			}
		}
	}

	/**
	 * Set attachments
	 *
	 * @param string|array $attachments Attachments to add.
	 */
	private function attachments( $attachments ) {
		/** @var WP_Offload_SES $wp_offload_ses */
		global $wp_offload_ses;

		$stored_attachments = array();

		if ( null !== $this->email_id ) {
			$stored_attachments = $wp_offload_ses->get_attachments()->get_attachments_by_email( $this->email_id );
		}

		// Support the legacy method of adding attachments.
		if ( empty( $stored_attachments ) && ! empty( $attachments ) ) {
			// Handle newline-delimited string list of multiple file names
			if ( ! is_array( $attachments ) ) {
				$attachments = explode( "\n", str_replace( "\r\n", "\n", $attachments ) );
			}

			foreach ( $attachments as $attachment ) {
				$stored_attachments[] = array( 'path' => $attachment, 'filename' => wp_basename( $attachment ) );
			}
		}

		foreach ( $stored_attachments as $attachment ) {
			try {
				$this->mail->AddAttachment( $attachment['path'], $attachment['filename'] );
			} catch ( \Exception $e ) {
				continue;
			}
		}
	}

	/**
	 * Set inline embeds.
	 *
	 * Unlike core's wp_mail(), an embed that cannot be added is recorded rather
	 * than skipped -- a message that quietly loses its inline images looks like
	 * a successful send but reaches the recipient with broken images.
	 *
	 * @param string|array $embeds Files to embed inline, keyed by Content-ID.
	 */
	private function embeds( $embeds ) {
		/** @var WP_Offload_SES $wp_offload_ses */
		global $wp_offload_ses;

		$stored_embeds = array();

		if ( null !== $this->email_id ) {
			foreach ( $wp_offload_ses->get_embeds()->get_attachments_by_email( $this->email_id ) as $embed ) {
				$stored_embeds[ $embed['cid'] ] = $embed['path'];
			}
		}

		// Support embeds that were never stored against the email, such as
		// an Email built directly rather than pulled back off the queue.
		if ( empty( $stored_embeds ) && ! empty( $embeds ) ) {
			if ( ! is_array( $embeds ) ) {
				$embeds = array_filter( explode( "\n", str_replace( "\r\n", "\n", $embeds ) ) );
			}

			$stored_embeds = $embeds;
		}

		foreach ( $stored_embeds as $cid => $path ) {
			/**
			 * Filters the arguments for PHPMailer's addEmbeddedImage() method.
			 *
			 * @param array $args The path, cid, name, encoding, type and disposition of the embed.
			 *
			 * @return array
			 */
			$embed_args = apply_filters(
				'wp_mail_embed_args', // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WP core hook for wp_mail() compatibility.
				array(
					'path'        => $path,
					'cid'         => (string) $cid,
					'name'        => wp_basename( $path ),
					'encoding'    => 'base64',
					'type'        => '',
					'disposition' => 'inline',
				)
			);

			try {
				$added = $this->mail->addEmbeddedImage(
					$embed_args['path'],
					$embed_args['cid'],
					$embed_args['name'],
					$embed_args['encoding'],
					$embed_args['type'],
					$embed_args['disposition']
				);
			} catch ( \Exception $e ) {
				$added = false;
			}

			if ( ! $added ) {
				$this->embed_error = sprintf(
					/* translators: %s: the Content-ID of the inline image. */
					__( 'The inline image "%s" could not be embedded.', 'wp-ses' ),
					$embed_args['cid']
				);

				return;
			}
		}
	}

	/**
	 * Set content type
	 */
	private function content_type() {
		if ( is_null( $this->content_type ) ) {
			// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WP core hook for wp_mail() compatibility.
			$this->content_type = apply_filters( 'wp_mail_content_type', 'text/plain' );
		}

		$this->mail->ContentType = $this->content_type;

		if ( 'text/html' === $this->mail->ContentType ) {
			$this->mail->IsHTML( true );
		}
	}

	/**
	 * Set charset
	 */
	private function charset() {
		if ( is_null( $this->charset ) ) {
			$this->charset = get_bloginfo( 'charset' );
		}

		// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WP core hook for wp_mail() compatibility.
		$this->mail->CharSet = apply_filters( 'wp_mail_charset', $this->charset );
	}

	/**
	 * Sets the Sender/return path.
	 */
	private function return_path() {
		/** @var WP_Offload_SES $wp_offload_ses */
		global $wp_offload_ses;

		$return_path = $wp_offload_ses->settings->get_setting( 'return-path', false );

		if ( ! $return_path ) {
			$return_path = $this->mail->From;
		}

		$this->mail->addCustomHeader( 'Return-Path', $return_path );
	}

	/**
	 * Maybe override the Reply-To header.
	 */
	private function maybe_override_reply_to() {
		/** @var WP_Offload_SES $wp_offload_ses */
		global $wp_offload_ses;

		$reply_to = $wp_offload_ses->settings->get_setting( 'reply-to', '' );

		if ( '' !== $reply_to && 'headers' !== $reply_to ) {
			$this->mail->clearReplyTos();
			$this->mail->addReplyTo( $reply_to );
		}
	}

	/**
	 * Prepare the email for sending.
	 *
	 * Use PHPMailer to generate correct email format
	 *
	 * @return string|\Exception The raw MIME message, or the reason it could not be built.
	 * @throws \phpmailerException
	 */
	public function prepare() {
		/** @var WP_Offload_SES $wp_offload_ses */
		global $wp_offload_ses;

		if ( '' !== $this->embed_error ) {
			return $this->build_error( $this->embed_error );
		}

		if ( ! $this->from() ) {
			return $this->build_error();
		}

		$this->content_type();
		$this->charset();
		$this->return_path();
		$this->maybe_override_reply_to();

		if ( null !== $this->email_id && 'text/html' === $this->mail->ContentType ) {
			$this->mail->Body = make_clickable( $this->mail->Body );
			$this->mail->Body = $wp_offload_ses->get_email_events()->filter_email_content( $this->email_id, $this->mail->Body );
		}

		// May need to strip slashes in the body.
		if ( 'text/html' !== $this->mail->ContentType ) {
			$this->mail->Body = stripslashes( $this->mail->Body );
		}

		// Fires after PHPMailer is initialized.
		// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound
		do_action_ref_array( 'phpmailer_init', array( &$this->mail ) );

		try {
			// PHPMailer is constructed without exceptions enabled, so a failed
			// build returns false and sets ErrorInfo rather than throwing.
			if ( ! $this->mail->preSend() ) {
				return $this->build_error();
			}
		} catch ( \PHPMailer\PHPMailer\Exception $exception ) {
			return $exception;
		} catch ( \phpmailerException $exception ) {
			return $exception;
		} catch ( \Exception $exception ) {
			return $exception;
		}

		return $this->mail->getSentMIMEMessage();
	}

	/**
	 * Wrap PHPMailer's last error in an exception the queue can fail on.
	 *
	 * @param string $error An error to report in place of PHPMailer's last one.
	 *
	 * @return \Exception
	 */
	private function build_error( $error = '' ) {
		if ( '' === $error ) {
			$error = trim( (string) $this->mail->ErrorInfo );
		}

		if ( '' === $error ) {
			$error = __( 'The email could not be built.', 'wp-ses' );
		}

		return new \Exception( $error );
	}

	/**
	 * Hide password reset links from anyone but a super admin.
	 *
	 * Anyone can request a reset for any user from a login page, and on a
	 * network that email is logged against whichever site it was requested
	 * from. Without this, a subsite administrator could request a reset for a
	 * super admin and read the working link in their own Activity log.
	 *
	 * @param string $body The email body.
	 *
	 * @return string
	 */
	private function redact_password_reset_links( $body ) {
		if ( ! is_string( $body ) || is_super_admin() ) {
			return $body;
		}

		$placeholder = __( '[password reset link hidden]', 'wp-ses' );

		// In HTML email the whole link is replaced, text and all. Swapping out
		// only the URL would leave a link that goes nowhere.
		$unlinked = preg_replace_callback(
			'#<a\b[^>]*\bhref\s*=\s*(["\'])(.*?)\1[^>]*>.*?</a>#is',
			function ( $matches ) use ( $placeholder ) {
				return self::is_password_reset_url( $matches[2] ) ? $placeholder : $matches[0];
			},
			$body
		);

		if ( null !== $unlinked ) {
			$body = $unlinked;
		}

		// Plain text email carries the bare URL.
		$redacted = preg_replace_callback(
			'#https?://[^\s"\'<>]+#i',
			function ( $matches ) use ( $placeholder ) {
				return self::is_password_reset_url( $matches[0] ) ? $placeholder : $matches[0];
			},
			$body
		);

		return null === $redacted ? $body : $redacted;
	}

	/**
	 * Check whether a URL is a WordPress password reset link.
	 *
	 * Core has changed the order of the query arguments over the years, so they
	 * are parsed rather than matched as a string. HTML bodies encode the
	 * ampersands, so entities are decoded first.
	 *
	 * @param string $url The URL to check.
	 *
	 * @return bool
	 */
	public static function is_password_reset_url( $url ) {
		$url = html_entity_decode( $url );
		$query = wp_parse_url( $url, PHP_URL_QUERY );

		if ( empty( $query ) ) {
			return false;
		}

		parse_str( $query, $args );

		return isset( $args['action'], $args['key'] ) && 'rp' === $args['action'];
	}

	/**
	 * Filters the email body to make it safe for viewing in the email modal.
	 *
	 * @param string $unsafe The unsafe code for the email body.
	 *
	 * @return string The sanitized email, or an empty string on failure.
	 */
	public function sanitize_email_body( $unsafe ) {
		if ( ! is_string( $unsafe ) ) {
			return '';
		}

		/**
		 * We first parse things manually here since `wp_kses()` removes
		 * the offending tags, but leaves the content intact. While this wouldn't
		 * be a big deal for JS since that is quite rare to see in legitimate emails, style tags
		 * are becoming more common in HTML emails these days - and I don't wanna hear about
		 * code showing up in the email modal in support!
		 *
		 * We can't just allow style tags in `wp_kses()` via the `wp_kses_allowed_html` filter
		 * since there are technically some XSS attacks that use CSS as a vector, and `wp_kses()`
		 * will only check style attributes, not entire inline stylesheets in style tags.
		 */
		$document              = new \DOMDocument();
		$libxml_previous_state = libxml_use_internal_errors( true );
		$loaded                = $document->loadHTML( $unsafe );

		if ( false === $loaded ) {
			return '';
		}

		$tags_to_remove = array( 'script', 'style', 'head' );

		foreach ( $tags_to_remove as $tag ) {
			$nodes = $document->getElementsByTagName( $tag );

			while ( $node = $nodes->item( 0 ) ) {
				$node->parentNode->removeChild( $node );
			}
		}

		$still_unsafe = $document->saveHTML();

		libxml_clear_errors();
		libxml_use_internal_errors( $libxml_previous_state );

		if ( false === $still_unsafe ) {
			return '';
		}

		return wp_kses_post( $still_unsafe );
	}

	/**
	 * Points inline images at the stored copy of each embed.
	 *
	 * The body refers to an embed by its Content-ID, which only a mail client
	 * can resolve. A browser cannot, and wp_kses_post() strips the cid: protocol.
	 *
	 * @param string $body     The HTML email body.
	 * @param int    $email_id The ID of the email.
	 *
	 * @return string
	 */
	private function link_embeds_to_stored_files( $body, $email_id ) {
		/** @var WP_Offload_SES $wp_offload_ses */
		global $wp_offload_ses;

		if ( ! is_string( $body ) ) {
			return $body;
		}

		$urls = array();

		foreach ( $wp_offload_ses->get_embeds()->get_attachments_by_email( $email_id ) as $embed ) {
			$urls[ $embed['cid'] ] = $wp_offload_ses->get_embeds()->get_attachment_url( $embed['path'] );
		}

		if ( empty( $urls ) ) {
			return $body;
		}

		return preg_replace_callback(
			'/\bsrc\s*=\s*(["\'])cid:([^"\']+)\1/i',
			function ( $matches ) use ( $urls ) {
				if ( ! isset( $urls[ $matches[2] ] ) ) {
					return $matches[0];
				}

				return 'src=' . $matches[1] . esc_url( $urls[ $matches[2] ] ) . $matches[1];
			},
			$body
		);
	}

	/**
	 * View the email. Returns HTML used in modal.
	 *
	 * @param array $email_data Additional info about the email.
	 *
	 * @return void
	 */
	public function view( $email_data = array() ) {
		/** @var WP_Offload_SES $wp_offload_ses */
		global $wp_offload_ses;

		if ( ! $this->from() ) {
			// Show the address that was actually configured, not PHPMailer's default.
			$this->mail->From     = $this->from;
			$this->mail->FromName = $this->from_name;
		}

		$this->content_type();
		$this->charset();
		$this->return_path();

		$to          = implode( ', ', array_keys( $this->mail->getAllRecipientAddresses() ) );
		$opens       = '';
		$clicks      = '';
		$status      = '';
		$sent        = '';
		$attachments = '';
		$actions     = $wp_offload_ses->get_email_action_links( $email_data['id'], $email_data['status'] );
		unset( $actions['view'] );

		$body = $this->redact_password_reset_links( $this->mail->Body );

		if ( 'text/html' === $this->mail->ContentType && ! empty( $email_data['id'] ) ) {
			$body = $this->link_embeds_to_stored_files( $body, $email_data['id'] );
		}

		$body = $this->sanitize_email_body( $body );

		// Maybe strip slashes and add HTML line breaks.
		if ( 'text/html' !== $this->mail->ContentType ) {
			$body = nl2br( stripslashes( $body ) );
		}

		if ( isset( $email_data['status_i18n'] ) ) {
			/* translators: %s: the email status. */
			$status = sprintf( __( 'Status: %s', 'wp-ses' ), $email_data['status_i18n'] );
		}

		if ( isset( $email_data['sent'] ) && $email_data['sent'] ) {
			$formatted = Utils::get_date_and_time( $email_data['sent'] );
			/* translators: 1: date the email was sent, 2: time the email was sent. */
			$sent      = sprintf( __( 'Sent: %1$s at %2$s', 'wp-ses' ), $formatted['date'], $formatted['time'] );
		}

		if ( isset( $email_data['open_count'] ) && (int) $email_data['open_count'] ) {
			$formatted = Utils::get_date_and_time( $email_data['last_opened'] );

			if ( $formatted ) {
				$opens = sprintf(
					/* translators: 1: number of opens, 2: date of the last open, 3: time of the last open. */
					__( 'Opens: %1$d (Last Opened %2$s at %3$s)', 'wp-ses' ),
					$email_data['open_count'],
					$formatted['date'],
					$formatted['time']
				);
			}
		}

		if ( isset( $email_data['click_count'] ) && (int) $email_data['click_count'] ) {
			$formatted = Utils::get_date_and_time( $email_data['last_clicked'] );

			if ( $formatted ) {
				$clicks = sprintf(
					/* translators: 1: number of clicks, 2: date of the last click, 3: time of the last click. */
					__( 'Clicks: %1$d (Last Clicked %2$s at %3$s)', 'wp-ses' ),
					$email_data['click_count'],
					$formatted['date'],
					$formatted['time']
				);
			}
		}

		$attachment_links = $wp_offload_ses->get_attachments()->get_attachment_links( $email_data['id'] );
		if ( ! empty( $attachment_links ) ) {
			$attachments = '<hr />' . esc_html( _n( 'Attachment: ', 'Attachments: ', count( $attachment_links ), 'wp-ses' ) ) . implode( ', ', $attachment_links );
		}
		?>
		<div id="wposes-email-wrap">
			<h3 id="wposes-email-subject"><?php echo esc_html( $this->mail->Subject ); ?></h3>
			<?php /* translators: 1: sender name, 2: sender email address. */ ?>
			<span id="wposes-email-from"><?php echo esc_html( sprintf( __( 'From: %1$s <%2$s>', 'wp-ses' ), $this->mail->FromName, $this->mail->From ) ); ?></span>
			<?php /* translators: %s: the recipient email addresses. */ ?>
			<span id="wposes-email-to"><?php echo esc_html( sprintf( __( 'To: %s', 'wp-ses' ), $to ) ); ?></span>
			<span id="wposes-email-sent"><?php echo esc_html( $sent ); ?></span>

			<div id="wposes-email-content"><?php echo wp_kses_post( $body ); ?></div>

			<span id="wposes-email-attachments"><?php echo wp_kses_post( $attachments ); ?></span>

			<div class="actions select">
				<span id="wposes-email-info" style="float: left;">
					<span id="wposes-email-status"><?php echo esc_html( $status ); ?></span>
					<span id="wposes-email-opens"><?php echo esc_html( $opens ); ?></span>
					<span id="wposes-email-clicks"><?php echo esc_html( $clicks ); ?></span>
				</span>

				<span id="wposes-email-actions" style="float: right">
					<?php echo wp_kses_post( implode( ' | ', $actions ) ); ?>
				</span>
			</div>
		</div>
		<?php
	}

}
