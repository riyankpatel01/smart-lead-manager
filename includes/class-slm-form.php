<?php
/**
 * Front-end contact form: shortcode rendering and submission handling.
 *
 * Usage: [slm_contact_form title="Contact us" button="Send" show_phone="yes"]
 *
 * @package SmartLeadManager
 */

defined( 'ABSPATH' ) || exit;

class SLM_Form {

	const RATE_LIMIT = 5; // Maximum submissions per IP per hour.

	public static function init() {
		add_shortcode( 'slm_contact_form', array( __CLASS__, 'render' ) );
		add_action( 'wp_enqueue_scripts', array( __CLASS__, 'register_assets' ) );

		// admin-post.php handles the submission for logged-out and logged-in visitors.
		add_action( 'admin_post_nopriv_slm_submit', array( __CLASS__, 'handle' ) );
		add_action( 'admin_post_slm_submit', array( __CLASS__, 'handle' ) );
	}

	public static function register_assets() {
		wp_register_style( 'slm-form', SLM_URL . 'assets/css/slm-form.css', array(), SLM_VERSION );
	}

	/**
	 * Render the [slm_contact_form] shortcode.
	 */
	public static function render( $atts ) {
		$atts = shortcode_atts(
			array(
				'title'      => __( 'Get in touch', 'smart-lead-manager' ),
				'button'     => __( 'Send message', 'smart-lead-manager' ),
				'show_phone' => 'yes',
			),
			$atts,
			'slm_contact_form'
		);

		wp_enqueue_style( 'slm-form' );

		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- display only.
		$result   = isset( $_GET['slm'] ) ? sanitize_key( wp_unslash( $_GET['slm'] ) ) : '';
		$messages = array(
			'success' => array( 'success', __( 'Thank you! Your message has been sent. We will get back to you soon.', 'smart-lead-manager' ) ),
			'invalid' => array( 'error', __( 'Please fill in your name, a valid email and a message.', 'smart-lead-manager' ) ),
			'limit'   => array( 'error', __( 'Too many submissions. Please try again later.', 'smart-lead-manager' ) ),
			'error'   => array( 'error', __( 'Something went wrong. Please try again.', 'smart-lead-manager' ) ),
		);

		// Send the visitor back to the page the form is on.
		$current_url = is_singular() ? get_permalink() : home_url( '/' );

		ob_start();
		?>
		<div class="slm-form-wrap" id="slm-form">
			<?php if ( $atts['title'] ) : ?>
				<h3 class="slm-title"><?php echo esc_html( $atts['title'] ); ?></h3>
			<?php endif; ?>

			<?php if ( isset( $messages[ $result ] ) ) : ?>
				<div class="slm-notice slm-notice-<?php echo esc_attr( $messages[ $result ][0] ); ?>" role="alert">
					<?php echo esc_html( $messages[ $result ][1] ); ?>
				</div>
			<?php endif; ?>

			<form class="slm-form" method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
				<input type="hidden" name="action" value="slm_submit">
				<input type="hidden" name="slm_redirect" value="<?php echo esc_url( $current_url ); ?>">
				<input type="hidden" name="slm_ts" value="<?php echo esc_attr( time() ); ?>">
				<?php wp_nonce_field( 'slm_submit', 'slm_nonce' ); ?>

				<!-- Honeypot: hidden from people, often filled in by spam bots -->
				<div class="slm-hp" aria-hidden="true">
					<label>Website <input type="text" name="slm_website" tabindex="-1" autocomplete="off"></label>
				</div>

				<div class="slm-row">
					<label><?php esc_html_e( 'Name', 'smart-lead-manager' ); ?> *
						<input type="text" name="slm_name" maxlength="100" required>
					</label>
					<label><?php esc_html_e( 'Email', 'smart-lead-manager' ); ?> *
						<input type="email" name="slm_email" maxlength="190" required>
					</label>
				</div>

				<div class="slm-row">
					<?php if ( 'yes' === $atts['show_phone'] ) : ?>
						<label><?php esc_html_e( 'Phone', 'smart-lead-manager' ); ?>
							<input type="tel" name="slm_phone" maxlength="30">
						</label>
					<?php endif; ?>
					<label><?php esc_html_e( 'Subject', 'smart-lead-manager' ); ?>
						<input type="text" name="slm_subject" maxlength="200">
					</label>
				</div>

				<label><?php esc_html_e( 'Message', 'smart-lead-manager' ); ?> *
					<textarea name="slm_message" rows="5" maxlength="5000" required></textarea>
				</label>

				<button type="submit" class="slm-button"><?php echo esc_html( $atts['button'] ); ?></button>
			</form>
		</div>
		<?php
		return ob_get_clean();
	}

	/**
	 * Validate and save a form submission, then redirect back to the form.
	 */
	public static function handle() {
		$redirect = isset( $_POST['slm_redirect'] ) ? esc_url_raw( wp_unslash( $_POST['slm_redirect'] ) ) : home_url( '/' );
		$redirect = wp_validate_redirect( $redirect, home_url( '/' ) );

		if ( ! isset( $_POST['slm_nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['slm_nonce'] ) ), 'slm_submit' ) ) {
			self::back( $redirect, 'error' );
		}

		// Spam checks: honeypot filled in, or form submitted in under 3 seconds.
		// Bots get a fake "success" so they don't learn they were blocked.
		$ts = isset( $_POST['slm_ts'] ) ? absint( $_POST['slm_ts'] ) : 0;
		if ( ! empty( $_POST['slm_website'] ) || ( $ts && ( time() - $ts ) < 3 ) ) {
			self::back( $redirect, 'success' );
		}

		$ip       = self::client_ip();
		$rate_key = 'slm_rl_' . md5( $ip );
		$attempts = (int) get_transient( $rate_key );
		if ( $attempts >= self::RATE_LIMIT ) {
			self::back( $redirect, 'limit' );
		}

		$data = array(
			'name'       => sanitize_text_field( wp_unslash( $_POST['slm_name'] ?? '' ) ),
			'email'      => sanitize_email( wp_unslash( $_POST['slm_email'] ?? '' ) ),
			'phone'      => sanitize_text_field( wp_unslash( $_POST['slm_phone'] ?? '' ) ),
			'subject'    => sanitize_text_field( wp_unslash( $_POST['slm_subject'] ?? '' ) ),
			'message'    => sanitize_textarea_field( wp_unslash( $_POST['slm_message'] ?? '' ) ),
			'source_url' => $redirect,
			'ip_address' => $ip,
		);

		$data['name']    = mb_substr( $data['name'], 0, 100 );
		$data['phone']   = mb_substr( $data['phone'], 0, 30 );
		$data['subject'] = mb_substr( $data['subject'], 0, 200 );
		$data['message'] = mb_substr( $data['message'], 0, 5000 );

		if ( '' === $data['name'] || ! is_email( $data['email'] ) || '' === $data['message'] ) {
			self::back( $redirect, 'invalid' );
		}

		$lead_id = SLM_DB::insert( $data );
		if ( ! $lead_id ) {
			self::back( $redirect, 'error' );
		}

		set_transient( $rate_key, $attempts + 1, HOUR_IN_SECONDS );
		self::notify( $lead_id, $data );

		/**
		 * Fires after a new lead is saved. Useful for CRM or Slack integrations.
		 *
		 * @param int   $lead_id Lead ID.
		 * @param array $data    Sanitized lead data.
		 */
		do_action( 'slm_lead_created', $lead_id, $data );

		self::back( $redirect, 'success' );
	}

	/**
	 * Email the site admin about a new lead.
	 */
	private static function notify( $lead_id, array $data ) {
		$to = apply_filters( 'slm_notification_email', get_option( 'admin_email' ) );
		if ( ! is_email( $to ) ) {
			return;
		}

		/* translators: %s: lead name */
		$subject = sprintf( __( 'New lead: %s', 'smart-lead-manager' ), $data['name'] );
		$body    = sprintf(
			"Name: %s\nEmail: %s\nPhone: %s\nSubject: %s\n\nMessage:\n%s\n\nView lead: %s",
			$data['name'],
			$data['email'],
			$data['phone'] ? $data['phone'] : '-',
			$data['subject'] ? $data['subject'] : '-',
			$data['message'],
			admin_url( 'admin.php?page=slm-leads&view=lead&id=' . $lead_id )
		);
		$headers = array( 'Reply-To: ' . $data['name'] . ' <' . $data['email'] . '>' );

		wp_mail( $to, $subject, $body, $headers );
	}

	/**
	 * Use REMOTE_ADDR only. Forwarded headers can be spoofed by the client.
	 */
	private static function client_ip() {
		$ip = isset( $_SERVER['REMOTE_ADDR'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) ) : '';
		return filter_var( $ip, FILTER_VALIDATE_IP ) ? $ip : '0.0.0.0';
	}

	private static function back( $url, $code ) {
		wp_safe_redirect( add_query_arg( 'slm', $code, $url ) . '#slm-form' );
		exit;
	}
}
