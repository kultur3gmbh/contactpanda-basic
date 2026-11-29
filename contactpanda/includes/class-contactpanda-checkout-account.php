<?php
/** Use the shopper's chosen username when WooCommerce creates a checkout account. */
defined( 'ABSPATH' ) || exit;

final class ContactPanda_Checkout_Account {
	const FIELD = 'contactpanda/checkout-username';
	const CHECKOUT_ACCOUNT = '_contactpanda_checkout_account';
	private static $classic_email = '';

	public static function boot() {
		add_filter( 'woocommerce_checkout_fields', array( __CLASS__, 'classic_fields' ) );
		add_action( 'woocommerce_after_checkout_validation', array( __CLASS__, 'validate_classic' ), 10, 2 );
		add_filter( 'woocommerce_registration_error_email_exists', array( __CLASS__, 'account_recovery_notice' ) );
		add_action( 'woocommerce_created_customer', array( __CLASS__, 'mark_checkout_customer' ), 1, 2 );
		add_action( 'woocommerce_init', array( __CLASS__, 'preserve_past_orders' ) );
		add_action( 'wp_loaded', array( __CLASS__, 'register_block_field' ), 30 );
		add_action( 'woocommerce_store_api_checkout_update_order_from_request', array( __CLASS__, 'prepare_block_account' ), 10, 2 );
	}

	public static function classic_fields( $fields ) {
		$fields['account']['account_username'] = array(
			'type'         => 'text',
			'label'        => __( 'Username', 'contactpanda' ),
			'required'     => true,
			'autocomplete' => 'username',
			'priority'     => 5,
		);
		return $fields;
	}

	public static function validate_classic( $data, $errors ) {
		if ( is_user_logged_in() || ! WC()->checkout()->is_registration_enabled() ||
			( ! WC()->checkout()->is_registration_required() && empty( $data['createaccount'] ) ) ) {
			return;
		}
		self::$classic_email = $data['billing_email'] ?? '';
		$username = $data['account_username'] ?? '';
		if ( '' !== $username ) {
			$validation = ContactPanda_WordPress_Accounts::validate_username( $username );
			if ( is_wp_error( $validation ) ) $errors->add( $validation->get_error_code(), $validation->get_error_message(), array( 'id' => 'account_username' ) );
		}
	}

	public static function account_recovery_notice( $message ) {
		return $message . ' <a href="' . esc_url( wc_lostpassword_url() ) . '">' . esc_html__( 'Reset password', 'contactpanda' ) . '</a>';
	}

	public static function mark_checkout_customer( $id, $data ) {
		if ( 'store-api' === ( $data['source'] ?? '' ) || ( self::$classic_email && 0 === strcasecmp( self::$classic_email, $data['user_email'] ?? '' ) ) ) {
			update_user_meta( $id, self::CHECKOUT_ACCOUNT, 1 );
			self::$classic_email = '';
		}
	}

	public static function preserve_past_orders() {
		if ( remove_action( 'woocommerce_customer_email_verified', 'wc_update_new_customer_past_orders' ) ) {
			add_action( 'woocommerce_customer_email_verified', static function ( $id ) {
				if ( ! get_user_meta( $id, self::CHECKOUT_ACCOUNT, true ) ) wc_update_new_customer_past_orders( $id );
			} );
		}
	}

	public static function register_block_field() {
		if ( ! function_exists( 'woocommerce_register_additional_checkout_field' ) || is_user_logged_in() ||
			! WC()->checkout()->is_registration_enabled() || version_compare( WC_VERSION, '9.9', '<' ) ) {
			return;
		}
		$account_requested = array( 'properties' => array( 'checkout' => array( 'properties' => array( 'create_account' => array( 'const' => true ) ) ) ) );
		// Mandatory registration omits the create-account checkbox from the checkout block.
		$required = WC()->checkout()->is_registration_required();
		woocommerce_register_additional_checkout_field( array(
			'id'                => self::FIELD,
			'label'             => __( 'Username', 'contactpanda' ),
			'location'          => 'order',
			'type'              => 'text',
			'show_in_order_confirmation' => false,
			'attributes'        => array( 'autocomplete' => 'username' ),
			'required'          => $required ? true : $account_requested,
			'hidden'            => $required ? false : array( 'not' => $account_requested ),
			'sanitize_callback' => 'trim',
		) );
	}

	public static function prepare_block_account( $order, $request ) {
		if ( 'POST' !== $request->get_method() || is_user_logged_in() ||
			! WC()->checkout()->is_registration_enabled() ||
			( ! WC()->checkout()->is_registration_required() && empty( $request['create_account'] ) ) ||
			! function_exists( 'woocommerce_register_additional_checkout_field' ) || version_compare( WC_VERSION, '9.9', '<' ) ) {
			return;
		}
		$username = trim( (string) ( $request['additional_fields'][ self::FIELD ] ?? '' ) );
		$validation = ContactPanda_WordPress_Accounts::validate_username( $username );
		if ( is_wp_error( $validation ) ) {
			throw new \Automattic\WooCommerce\StoreApi\Exceptions\RouteException( $validation->get_error_code(), $validation->get_error_message(), 400 );
		}

		$email = $request['billing_address']['email'] ?? '';
		$choose_username = static function ( $generated, $account_email, $data ) use ( $username, $email, &$choose_username ) {
			if ( 'store-api' !== ( $data['source'] ?? '' ) || 0 !== strcasecmp( $account_email, $email ) ) return $generated;
			remove_filter( 'woocommerce_new_customer_username', $choose_username, 100 );
			return $username;
		};
		add_filter( 'woocommerce_new_customer_username', $choose_username, 100, 3 );
		add_filter( 'rest_request_after_callbacks', static function ( $response ) use ( $choose_username ) {
			remove_filter( 'woocommerce_new_customer_username', $choose_username, 100 );
			return $response;
		} );
	}
}
