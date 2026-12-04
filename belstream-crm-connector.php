<?php
/**
 * Plugin Name:       BELSTREAM CRM Connector
 * Plugin URI:        https://belstreamiptv.com
 * Description:       Reusable WordPress CRM connector that saves subscription & trial requests as a Custom Post Type, sends admin emails, and forwards JSON payloads to your Central CRM Dashboard.
 * Version:           1.0.0
 * Author:            BELSTREAM IPTV
 * License:           Proprietary
 * Text Domain:       belstream-crm
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * 1. Register Custom Post Type: trial_request
 */
function bscrm_register_request_cpt() {
	register_post_type(
		'trial_request',
		array(
			'labels'       => array(
				'name'          => __( 'Requests', 'belstream-crm' ),
				'singular_name' => __( 'Request', 'belstream-crm' ),
				'menu_name'     => __( 'CRM Requests', 'belstream-crm' ),
			),
			'public'       => false,
			'show_ui'      => true,
			'show_in_menu' => true,
			'menu_icon'    => 'dashicons-email-alt',
			'supports'     => array( 'title', 'editor', 'custom-fields' ),
			'map_meta_cap' => true,
		)
	);
}
add_action( 'init', 'bscrm_register_request_cpt' );

/**
 * 2. Admin Settings Page (WP Admin -> Settings -> CRM Connector)
 */
function bscrm_register_settings_page() {
	add_options_page(
		__( 'CRM Connector', 'belstream-crm' ),
		__( 'CRM Connector', 'belstream-crm' ),
		'manage_options',
		'bscrm-settings',
		'bscrm_render_settings_page'
	);
}
add_action( 'admin_menu', 'bscrm_register_settings_page' );

function bscrm_register_settings() {
	register_setting(
		'bscrm_settings_group',
		'bscrm_settings',
		array(
			'sanitize_callback' => function ( $input ) {
				$clean = array();
				$clean['site_name']   = isset( $input['site_name'] ) ? sanitize_key( $input['site_name'] ) : sanitize_key( parse_url( home_url(), PHP_URL_HOST ) );
				$clean['webhook_url'] = isset( $input['webhook_url'] ) ? esc_url_raw( trim( (string) $input['webhook_url'] ) ) : '';
				$clean['api_key']     = isset( $input['api_key'] ) ? sanitize_text_field( $input['api_key'] ) : '';
				return $clean;
			},
		)
	);
}
add_action( 'admin_init', 'bscrm_register_settings' );

function bscrm_get_option( $key, $default = '' ) {
	$opts = get_option( 'bscrm_settings', array() );
	return ( is_array( $opts ) && ! empty( $opts[ $key ] ) ) ? $opts[ $key ] : $default;
}

function bscrm_render_settings_page() {
	if ( ! current_user_can( 'manage_options' ) ) {
		return;
	}
	$site_name   = bscrm_get_option( 'site_name', sanitize_key( parse_url( home_url(), PHP_URL_HOST ) ) );
	$webhook_url = bscrm_get_option( 'webhook_url', 'https://requests-and-sales-ffiz.vercel.app/api/webhook/trial' );
	$api_key     = bscrm_get_option( 'api_key', '' );
	?>
	<div class="wrap">
		<h1><?php esc_html_e( 'CRM Connector Settings', 'belstream-crm' ); ?></h1>
		<form method="post" action="options.php">
			<?php settings_fields( 'bscrm_settings_group' ); ?>
			<table class="form-table" role="presentation">
				<tr>
					<th scope="row"><label for="bscrm_site_name"><?php esc_html_e( 'Site Name', 'belstream-crm' ); ?></label></th>
					<td><input type="text" id="bscrm_site_name" name="bscrm_settings[site_name]" value="<?php echo esc_attr( $site_name ); ?>" class="regular-text" /></td>
				</tr>
				<tr>
					<th scope="row"><label for="bscrm_webhook_url"><?php esc_html_e( 'CRM Webhook URL', 'belstream-crm' ); ?></label></th>
					<td><input type="url" id="bscrm_webhook_url" name="bscrm_settings[webhook_url]" value="<?php echo esc_attr( $webhook_url ); ?>" placeholder="https://your-crm.vercel.app/api/webhook/trial" class="large-text" /></td>
				</tr>
				<tr>
					<th scope="row"><label for="bscrm_api_key"><?php esc_html_e( 'CRM API Key', 'belstream-crm' ); ?></label></th>
					<td><input type="password" id="bscrm_api_key" name="bscrm_settings[api_key]" value="<?php echo esc_attr( $api_key ); ?>" class="regular-text" autocomplete="new-password" /></td>
				</tr>
			</table>
			<?php submit_button(); ?>
		</form>
	</div>
	<?php
}

/**
 * 3. Reusable Helper Function: Save Request & Forward to CRM
 *
 * Usage in any theme:
 *   bscrm_send_request( array(
 *       'email'  => $email,
 *       'phone'  => $phone,
 *       'plan'   => $plan_label,
 *       'source' => 'Checkout Page',
 *   ) );
 */
function bscrm_send_request( $data ) {
	$email  = isset( $data['email'] ) ? sanitize_email( $data['email'] ) : '';
	$phone  = isset( $data['phone'] ) ? sanitize_text_field( $data['phone'] ) : '';
	$plan   = isset( $data['plan'] ) ? sanitize_text_field( $data['plan'] ) : '';
	$source = isset( $data['source'] ) ? sanitize_text_field( $data['source'] ) : 'Website';

	if ( empty( $email ) ) {
		return new WP_Error( 'missing_email', 'Email is required.' );
	}

	// Save as Custom Post Type.
	$post_id = wp_insert_post(
		array(
			'post_title'   => 'Request from ' . $email . ( $plan ? " ({$plan})" : '' ),
			'post_type'    => 'trial_request',
			'post_status'  => 'publish',
			'post_content' => "Email: {$email}\nPhone: {$phone}\nPlan: {$plan}\nSource: {$source}\nDate: " . current_time( 'mysql' ),
		)
	);

	if ( $post_id && ! is_wp_error( $post_id ) ) {
		update_post_meta( $post_id, '_trial_email', $email );
		update_post_meta( $post_id, '_trial_phone', $phone );
		update_post_meta( $post_id, '_trial_plan', $plan );
		update_post_meta( $post_id, '_trial_source', $source );
		update_post_meta( $post_id, '_trial_status', 'pending' );
	}

	// Send Admin Email.
	$subject = sprintf( '[%s] %s - %s', get_bloginfo( 'name' ), $plan ? $plan : 'Request', $phone );
	$body    = "Email: {$email}\nPhone: {$phone}\nPlan: {$plan}\nSource: {$source}\n";
	if ( $post_id && ! is_wp_error( $post_id ) ) {
		$body .= 'Dashboard: ' . admin_url( 'post.php?post=' . $post_id . '&action=edit' ) . "\n";
	}
	wp_mail( get_option( 'admin_email' ), $subject, $body );

	// Forward to External CRM Webhook.
	$webhook_url = bscrm_get_option( 'webhook_url', 'https://requests-and-sales-ffiz.vercel.app/api/webhook/trial' );
	if ( '' !== $webhook_url ) {
		wp_remote_post(
			$webhook_url,
			array(
				'method'      => 'POST',
				'timeout'     => 15,
				'redirection' => 5,
				'httpversion' => '1.0',
				'blocking'    => false,
				'headers'     => array( 'Content-Type' => 'application/json' ),
				'body'        => wp_json_encode(
					array(
						'site_name' => bscrm_get_option( 'site_name', sanitize_key( parse_url( home_url(), PHP_URL_HOST ) ) ),
						'email'     => $email,
						'phone'     => $phone,
						'plan'      => $plan,
						'source'    => $source,
						'api_key'   => bscrm_get_option( 'api_key', '' ),
					)
				),
			)
		);
	}

	return $post_id;
}
