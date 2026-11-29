<?php
/** Account administration shared by ContactPanda and its integrations. */
defined( 'ABSPATH' ) || exit;

final class ContactPanda_WordPress_Accounts {
	const DETACHED = '_contactpanda_detached_wordpress_account';
	const PREVIOUS_ACCOUNTS = '_contactpanda_previous_wordpress_accounts';

	public static function can_manage() {
		return current_user_can( 'manage_options' ) && current_user_can( 'promote_users' );
	}

	public static function availability_ajax() {
		if ( ! self::can_manage() ) wp_send_json_error( array( 'message' => self::forbidden()->get_error_message() ), 403 );
		check_ajax_referer( 'contactpanda_account_availability', 'nonce' );
		$email = trim( wp_unslash( $_POST['email'] ?? '' ) );
		$username = trim( wp_unslash( $_POST['username'] ?? '' ) );
		$owner = self::email_owner( $email );
		$login = $username !== '' ? self::validate_username( $username ) : null;
		wp_send_json_success( array(
			'email' => $email === '' ? '' : ( ! is_email( $email ) ? __( 'Please enter a valid email address.', 'contactpanda' ) : ( $owner ? __( 'A user account already exists for this email address.', 'contactpanda' ) : __( 'Email address is available.', 'contactpanda' ) ) ),
			'username' => is_wp_error( $login ) ? $login->get_error_message() : ( $login ? __( 'Username is available.', 'contactpanda' ) : '' ),
		) );
	}

	public static function enqueue_fields() {
		wp_enqueue_script( 'contactpanda-account-fields', CONTACTPANDA_URL . 'assets/contactpanda-account-fields.js', array(), CONTACTPANDA_ASSET_VERSION, true );
		wp_localize_script( 'contactpanda-account-fields', 'ContactPandaAccountFields', array( 'url' => admin_url( 'admin-ajax.php' ), 'nonce' => wp_create_nonce( 'contactpanda_account_availability' ) ) );
	}

	public static function creation_fields( $username = '', $existing = false ) {
		if ( $existing ) {
			echo '<label><input type="checkbox" data-cp-account-existing> ' . esc_html__( 'Use the existing account if the email address already belongs to it', 'contactpanda' ) . '</label>';
		}
		echo '<label data-cp-account-new>' . esc_html__( 'Username', 'contactpanda' ) . '<input type="text" autocomplete="off" data-cp-account-username value="' . esc_attr( $username ) . '"></label>';
		echo '<label data-cp-account-new>' . esc_html__( 'Set password (optional)', 'contactpanda' ) . '<input type="password" autocomplete="new-password" data-cp-account-password></label>';
		echo '<label><input type="checkbox" data-cp-account-invite checked> ' . esc_html__( 'Send an invitation to set the password.', 'contactpanda' ) . '</label>';
		echo '<div data-cp-account-availability role="status"></div>';
	}

	public static function email_owner( $email ) {
		return is_email( $email ) ? get_user_by( 'email', $email ) : false;
	}

	public static function validate_email( $email, $current_user = 0 ) {
		if ( ! is_email( $email ) ) {
			return new WP_Error( 'contactpanda_account_email', __( 'Please enter a valid email address.', 'contactpanda' ) );
		}
		$owner = self::email_owner( $email );
		if ( $owner && (int) $owner->ID !== $current_user ) {
			return new WP_Error( 'contactpanda_account_email_exists', __( 'A user account already exists for this email address.', 'contactpanda' ) );
		}
		return true;
	}

	public static function validate_username( $username ) {
		if ( '' === $username || strlen( $username ) > 60 || ! validate_username( $username ) || in_array( strtolower( $username ), array_map( 'strtolower', (array) apply_filters( 'illegal_user_logins', array() ) ), true ) ) {
			return new WP_Error( 'contactpanda_account_username', __( 'Please enter a valid username.', 'contactpanda' ) );
		}
		if ( username_exists( $username ) ) {
			return new WP_Error( 'contactpanda_account_username_exists', __( 'This username is already in use.', 'contactpanda' ) );
		}
		return true;
	}

	public static function create_user( $email, $username, $password, array $name = array(), $role = '' ) {
		if ( ! self::can_manage() || ! current_user_can( 'create_users' ) ) return self::forbidden();
		foreach ( array( self::validate_email( $email ), self::validate_username( $username ) ) as $validation ) {
			if ( is_wp_error( $validation ) ) return $validation;
		}
		if ( '' !== $password && ( strlen( $password ) < 10 || strlen( $password ) > 4096 ) ) {
			return new WP_Error( 'contactpanda_account_password', __( 'The password must contain at least 10 characters.', 'contactpanda' ) );
		}
		return wp_insert_user( array(
			'user_email'   => $email,
			'user_login'   => $username,
			'user_pass'    => '' === $password ? wp_generate_password( 32, true, true ) : $password,
			'first_name'   => sanitize_text_field( $name['first_name'] ?? '' ),
			'last_name'    => sanitize_text_field( $name['last_name'] ?? '' ),
			'display_name' => sanitize_text_field( $name['display_name'] ?? trim( ( $name['first_name'] ?? '' ) . ' ' . ( $name['last_name'] ?? '' ) ) ) ?: $username,
			'role'         => $role ?: ( get_role( 'customer' ) ? 'customer' : 'subscriber' ),
		) );
	}

	public static function send_setup( $id ) {
		$user = get_user_by( 'id', $id );
		if ( ! $user ) return self::not_found();
		$key = get_password_reset_key( $user );
		if ( is_wp_error( $key ) ) return $key;
		$link = add_query_arg( array( 'action' => 'rp', 'key' => $key, 'login' => $user->user_login ), network_site_url( 'wp-login.php', 'login' ) );
		/* translators: %s: a single-use link for setting the account password. */
		$message = sprintf( __( "Set your WordPress account password using this link:\n%s", 'contactpanda' ), $link );
		return wp_mail( $user->user_email, __( 'Set your account password', 'contactpanda' ), $message )
			? true
			: new WP_Error( 'contactpanda_account_email_send', __( 'The account was saved. The password setup email could not be sent.', 'contactpanda' ) );
	}

	public static function detached( array $contact ) {
		return (array) ( $contact['meta'][ self::DETACHED ] ?? array() );
	}

	public static function previous_accounts( array $contact ) {
		return (array) ( $contact['meta'][ self::PREVIOUS_ACCOUNTS ] ?? array() );
	}

	public static function source( array $contact ) {
		$id = absint( $contact['user_id'] ?? 0 );
		if ( ! $id ) return self::detached( $contact );
		$user = get_user_by( 'id', $id );
		return array( 'id' => $id, 'email' => $user ? $user->user_email : ( $contact['email'] ?? '' ) );
	}

	public static function revision( array $contact ) {
		return wp_hash( wp_json_encode( array( $contact['id'], $contact['user_id'], $contact['email'], self::source( $contact ) ) ) );
	}

	/** Change only the confirmed relationship and its authorized access grants. */
	public static function change( $contact_id, $revision, $operation, $new_user_id = 0, $email = '', $transfer = false ) {
		global $wpdb;
		if ( ! self::can_manage() || ! ContactPanda_Store::standalone() ) return self::forbidden();

		$tables = ContactPanda_Schema::table_names();
		$user = $new_user_id ? get_user_by( 'id', $new_user_id ) : false;
		if ( $new_user_id && ( ! $user || ! current_user_can( 'edit_user', $new_user_id ) ) ) return self::forbidden();
		if ( ! in_array( $operation, array( 'detach', 'replace', 'email' ), true ) || ( 'detach' !== $operation && ! $user ) ) return self::not_found();

		$started = false !== $wpdb->query( 'START TRANSACTION' );
		if ( ! $started ) return self::save_failed();
		$finished = false;
		$email_filter = null;
		try {
			$locked = $wpdb->get_var( $wpdb->prepare( 'SELECT id FROM %i WHERE id=%d AND deleted_at IS NULL FOR UPDATE', $tables['contacts'], $contact_id ) );
			$contact = $locked ? ContactPanda_Store::contact( $contact_id ) : false;
			if ( ! $contact || ! hash_equals( self::revision( $contact ), $revision ) ) {
				return new WP_Error( 'contactpanda_account_stale', __( 'The account or contact has changed. Reload the person and try again.', 'contactpanda' ) );
			}
			$source = self::source( $contact );
			$old_user_id = absint( $contact['user_id'] );
			if ( $old_user_id && get_userdata( $old_user_id ) && ! current_user_can( 'edit_user', $old_user_id ) ) return self::forbidden();

			if ( 'detach' === $operation ) {
				if ( ! $old_user_id ) return self::not_found();
				if ( ! self::remove_identity( $tables, $contact_id, $old_user_id ) ||
					false === $wpdb->update( $tables['contacts'], array( 'wp_user_id' => null, 'updated_at' => current_time( 'mysql' ) ), array( 'id' => $contact_id ) ) ||
					! ContactPanda_Store::set_contact_meta( $contact_id, self::DETACHED, $source ) ) return self::save_failed();
			} else {
				$is_email_change = 'email' === $operation;
				$email = $is_email_change ? $email : $user->user_email;
				if ( $is_email_change && $old_user_id !== $new_user_id ) return self::forbidden();
				$validation = self::validate_email( $email, $new_user_id );
				if ( is_wp_error( $validation ) ) return $validation;
				$claimed = ContactPanda_Store::contact_by_user_id( $new_user_id, true );
				$email_contact = ContactPanda_Store::contact_by_email( $email, true );
				foreach ( array( $claimed, $email_contact ) as $other ) {
					if ( $other && (int) $other['id'] !== $contact_id ) {
						return new WP_Error( 'contactpanda_account_contact_conflict', __( 'This account or email address belongs to another ContactPanda person.', 'contactpanda' ) );
					}
				}
				if ( $is_email_change ) {
					// The administrator has verified the new address. Do not send account recovery mail to the old address.
					$email_filter = static function ( $send, $previous ) use ( $new_user_id ) {
						return absint( $previous['ID'] ?? 0 ) === $new_user_id ? false : $send;
					};
					add_filter( 'send_email_change_email', $email_filter, 10, 2 );
					$result = wp_update_user( array( 'ID' => $new_user_id, 'user_email' => $email ) );
					if ( is_wp_error( $result ) ) return $result;
				}
				if ( $old_user_id && $old_user_id !== $new_user_id && ! self::remove_identity( $tables, $contact_id, $old_user_id ) ) return self::save_failed();
				if ( ! ContactPanda_Store::update_contact( $contact_id, array( 'user_id' => $new_user_id, 'email' => $email ) ) ||
					ContactPanda_Identity_Store::contact_id_by_identity( 'wordpress', 'user', $new_user_id ) !== $contact_id ||
					! ContactPanda_Store::set_contact_meta( $contact_id, self::DETACHED, array() ) ) return self::save_failed();
				if ( ( $transfer || $is_email_change ) && ! empty( $source['id'] ) ) {
					$result = apply_filters( 'contactpanda_transfer_wordpress_account_access', true, $contact_id, $source, $new_user_id, $email );
					if ( is_wp_error( $result ) ) return $result;
					if ( true !== $result ) return self::save_failed();
				}
			}
			if ( ! empty( $source['id'] ) && ( 'detach' === $operation || absint( $source['id'] ) !== $new_user_id || $source['email'] !== $email ) ) {
				$history = self::previous_accounts( $contact );
				if ( ! in_array( $source, $history, true ) ) {
					$history[] = $source;
					if ( ! ContactPanda_Store::set_contact_meta( $contact_id, self::PREVIOUS_ACCOUNTS, $history ) ) return self::save_failed();
				}
			}
			$finished = false !== $wpdb->query( 'COMMIT' );
			return $finished ? true : self::save_failed();
		} finally {
			if ( $email_filter ) remove_filter( 'send_email_change_email', $email_filter, 10 );
			if ( ! $finished ) $wpdb->query( 'ROLLBACK' );
			if ( $user ) clean_user_cache( $user );
		}
	}

	private static function remove_identity( $tables, $contact_id, $user_id ) {
		global $wpdb;
		return false !== $wpdb->delete( $tables['external_identities'], array(
			'contact_id' => $contact_id, 'provider' => 'wordpress', 'identity_type' => 'user', 'external_id' => (string) $user_id,
		) );
	}

	public static function forbidden() {
		return new WP_Error( 'contactpanda_account_permission', __( 'You do not have permission.', 'contactpanda' ) );
	}

	private static function not_found() {
		return new WP_Error( 'contactpanda_account_missing', __( 'The WordPress account could not be found.', 'contactpanda' ) );
	}

	private static function save_failed() {
		return new WP_Error( 'contactpanda_account_save', __( 'The account assignment could not be saved.', 'contactpanda' ) );
	}
}
