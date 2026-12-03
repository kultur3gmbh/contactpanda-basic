<?php
/** Company permissions are granted to confirmed relationships and dedicated accounts. */

defined( 'ABSPATH' ) || exit;

final class ContactPanda_Company_Access {
	const REQUEST = 'contactpanda_pending_company_registration';
	const ACCOUNT = 'contactpanda_company_account';
	const REQUEST_COMPANY = 'contactpanda_pending_company_id';
	const ENDPOINT = 'contactpanda-companies';

	public static function boot() {
		add_filter( 'contactpanda_customer_portal_tabs', array( __CLASS__, 'tabs' ) );
		add_filter( 'woocommerce_account_menu_items', array( __CLASS__, 'menu' ), 1000 );
		add_filter( 'woocommerce_get_query_vars', static function ( $vars ) { $vars[ self::ENDPOINT ] = self::ENDPOINT; return $vars; } );
		add_action( 'woocommerce_account_' . self::ENDPOINT . '_endpoint', array( __CLASS__, 'render' ) );
		add_action( 'admin_post_contactpanda_company_access', array( __CLASS__, 'handle' ) );
		add_rewrite_endpoint( self::ENDPOINT, EP_ROOT | EP_PAGES );
	}

	public static function tabs( $tabs ) {
		if ( ContactPanda_Store::standalone() ) {
			$tabs['companies'] = array( 'label' => __( 'Companies', 'contactpanda' ), 'callback' => array( __CLASS__, 'render' ), 'priority' => 15 );
		}
		return $tabs;
	}

	public static function menu( $items ) {
		if ( ! ContactPanda_Store::standalone() ) return $items;
		$logout = $items['customer-logout'] ?? null;
		unset( $items['customer-logout'] );
		$items[ self::ENDPOINT ] = __( 'Companies', 'contactpanda' );
		if ( $logout ) $items['customer-logout'] = $logout;
		return $items;
	}

	public static function is_function_account( $user_id ) {
		return (bool) $user_id && is_array( get_user_meta( absint( $user_id ), self::ACCOUNT, true ) );
	}

	public static function requires_review( $contact_id ) {
		return (bool) array_filter( ContactPanda_Store::contact_company_relations( $contact_id ), static function ( $relation ) {
			return ! empty( $relation['confirmed_at'] ) || ! empty( $relation['is_primary'] );
		} );
	}

	public static function record_request( $user_id, $contact_id, $name, $position = '', $company_id = 0 ) {
		$name = sanitize_text_field( $name );
		$company_id = $company_id ?: ContactPanda_Store::company_by_name( $name, true );
		update_user_meta( $user_id, self::REQUEST, array(
			'contact_id' => $contact_id, 'company_id' => $company_id, 'name' => $name,
			'position' => sanitize_text_field( $position ), 'created_at' => current_time( 'mysql', true ),
		) );
		update_user_meta( $user_id, self::REQUEST_COMPANY, $company_id );
	}

	public static function account_company( $user_id ) {
		$assignment = get_user_meta( absint( $user_id ), self::ACCOUNT, true );
		return is_array( $assignment ) ? absint( $assignment['company_id'] ?? 0 ) : 0;
	}

	public static function memberships( $user_id ) {
		if ( ! $user_id || ! ContactPanda_Store::standalone() || self::is_function_account( $user_id ) ) return array();
		$contact = ContactPanda_Store::contact_by_user_id( $user_id );
		if ( ! $contact || (int) $contact['user_id'] !== (int) $user_id ) return array();
		return array_column( ContactPanda_Store::contact_company_relations( $contact['id'] ), null, 'company_id' );
	}

	private static function members( $company_id, $confirmed = true ) {
		global $wpdb;
		$tables = ContactPanda_Schema::table_names();
		$where = $confirmed ? 'AND r.confirmed_at IS NOT NULL' : '';
		return (array) $wpdb->get_results( $wpdb->prepare(
			"SELECT r.*, p.first_name, p.last_name, p.email, p.wp_user_id FROM %i r INNER JOIN %i p ON p.id=r.contact_id WHERE r.company_id=%d AND p.deleted_at IS NULL {$where} ORDER BY p.last_name,p.first_name,r.id",
			$tables['company_contacts'], $tables['contacts'], $company_id
		), ARRAY_A );
	}

	public static function license_level( $user_id, $company_id ) {
		if ( ! $company_id || ! ContactPanda_Store::standalone() ) return 0;
		$account = self::account_company( $user_id );
		if ( $account ) {
			if ( $account !== (int) $company_id || ! ContactPanda_Store::company( $company_id ) ) return 0;
			$assignment = get_user_meta( $user_id, self::ACCOUNT, true );
			return min( 2, absint( $assignment['license_access'] ?? 0 ) );
		}
		$relation = self::memberships( $user_id )[ $company_id ] ?? null;
		if ( empty( $relation['confirmed_at'] ) ) return 0;
		return count( self::members( $company_id ) ) === 1 ? 2 : min( 2, absint( $relation['license_access'] ) );
	}

	public static function license_companies( $user_id ) {
		$account = self::account_company( $user_id );
		$ids = $account ? array( $account ) : array_keys( self::memberships( $user_id ) );
		return array_values( array_map( 'intval', array_filter( $ids, static function ( $id ) use ( $user_id ) {
			return self::license_level( $user_id, $id ) > 0;
		} ) ) );
	}

	public static function can_manage( $company_id, $user_id ) {
		if ( ! $company_id || ! ContactPanda_Store::standalone() || ! ContactPanda_Store::company( $company_id ) ) return false;
		if ( user_can( $user_id, 'manage_options' ) ) return true;
		if ( self::account_company( $user_id ) === (int) $company_id ) {
			$assignment = get_user_meta( $user_id, self::ACCOUNT, true );
			return ! empty( $assignment['company_admin'] );
		}
		$relation = self::memberships( $user_id )[ $company_id ] ?? null;
		return ! empty( $relation['confirmed_at'] ) && ( ! empty( $relation['company_admin'] ) || count( self::members( $company_id ) ) === 1 );
	}

	private static function begin( $company_id ) {
		global $wpdb;
		$table = ContactPanda_Schema::table_names()['companies'];
		if ( false === $wpdb->query( 'START TRANSACTION' ) ) return false;
		if ( $wpdb->get_var( $wpdb->prepare( 'SELECT id FROM %i WHERE id=%d AND deleted_at IS NULL FOR UPDATE', $table, $company_id ) ) ) return true;
		$wpdb->query( 'ROLLBACK' );
		return false;
	}

	private static function end( $saved ) {
		global $wpdb;
		if ( $saved && false !== $wpdb->query( 'COMMIT' ) ) return true;
		$wpdb->query( 'ROLLBACK' );
		return false;
	}

	private static function update_member( $company_id, $contact_id, $fields ) {
		global $wpdb;
		$table = ContactPanda_Schema::table_names()['company_contacts'];
		return false !== $wpdb->update( $table, $fields, array( 'company_id' => $company_id, 'contact_id' => $contact_id ) );
	}

	private static function confirm_member( $company_id, $contact, $position, $primary, $manage, $level, $handover_contact = 0 ) {
		$before = self::members( $company_id );
		$linked = array_column( self::members( $company_id, false ), null, 'contact_id' );
		$contact_id = (int) $contact['id'];
		$members = array_column( $before, null, 'contact_id' );
		if ( isset( $members[ $contact_id ] ) ) return false;
		if ( ! $before && $primary !== $contact_id ) $primary = $contact_id;
		if ( $primary !== $contact_id && ! isset( $members[ $primary ] ) ) return false;
		if ( $handover_contact && ( ! isset( $members[ $handover_contact ] ) || ! $manage ) ) return false;
		if ( ! isset( $linked[ $contact_id ] ) && ! ContactPanda_Store::link_company_contact( $company_id, $contact_id, $position, false, false, true ) ) return false;
		if ( count( $before ) === 1 && ! self::update_member( $company_id, $before[0]['contact_id'], array( 'company_admin' => 1, 'license_access' => 2 ) ) ) return false;
		if ( ! self::update_member( $company_id, $contact_id, array( 'position' => $position, 'confirmed_at' => current_time( 'mysql', true ), 'company_admin' => $manage ? 1 : 0, 'license_access' => $level ) ) ) return false;
		foreach ( $linked as $id => $row ) {
			if ( (int) $id === $primary || empty( $row['company_primary'] ) ) continue;
			if ( ! self::update_member( $company_id, $id, array( 'company_primary' => 0 ) ) ) return false;
		}
		if ( ! self::update_member( $company_id, $primary, array( 'company_primary' => 1 ) ) ) return false;
		return ! $handover_contact || self::update_member( $company_id, $handover_contact, array( 'company_admin' => 0 ) );
	}

	private static function contact( $user_id ) {
		$contact = self::is_function_account( $user_id ) ? null : ContactPanda_Store::contact_by_user_id( $user_id );
		return $contact && (int) $contact['user_id'] === (int) $user_id ? $contact : null;
	}

	private static function customer_contact( $user ) {
		if ( self::is_function_account( $user->ID ) ) return null;
		$contact = self::contact( $user->ID );
		if ( $contact ) return $contact;
		$identity = ContactPanda_Identity::resolve_user( $user->ID, true );
		return is_wp_error( $identity ) ? null : self::contact( $user->ID );
	}

	private static function audit( $company_id, $contact_id, $title ) {
		ContactPanda_Store::add_activity( $contact_id, $company_id, 'company_access', $title, sprintf( __( 'Updated by WordPress user #%d.', 'contactpanda' ), get_current_user_id() ) );
	}

	private static function level_options( $selected ) {
		foreach ( array( 0 => __( 'No access', 'contactpanda' ), 1 => __( 'Overview', 'contactpanda' ), 2 => __( 'Manage', 'contactpanda' ) ) as $level => $label ) {
			echo '<option value="' . esc_attr( $level ) . '"' . selected( $selected, $level, false ) . '>' . esc_html( $label ) . '</option>';
		}
	}

	public static function level_label( $level ) {
		return array( __( 'No access', 'contactpanda' ), __( 'Overview', 'contactpanda' ), __( 'Manage', 'contactpanda' ) )[ $level ] ?? __( 'No access', 'contactpanda' );
	}

	private static function form( $operation, $company_id, $label ) {
		echo '<form class="contactpanda-portal-form contactpanda-company-access-form" method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '"><input type="hidden" name="action" value="contactpanda_company_access"><input type="hidden" name="operation" value="' . esc_attr( $operation ) . '"><input type="hidden" name="company_id" value="' . esc_attr( $company_id ) . '"><input type="hidden" name="return_to" value="' . esc_attr( $label ) . '">';
		wp_nonce_field( 'contactpanda_company_access_' . $operation . '_' . $company_id );
	}

	private static function button( $label, $icon = 'saved' ) {
		echo '<button class="button button-primary"><span class="dashicons dashicons-' . esc_attr( $icon ) . '" aria-hidden="true"></span>' . esc_html( $label ) . '</button></form>';
	}

	public static function render() {
		if ( ! is_user_logged_in() || ! ContactPanda_Store::standalone() ) return;
		$user_id = get_current_user_id();
		self::notice();
		$token = isset( $_GET['cp_company_invitation'] ) ? sanitize_text_field( wp_unslash( $_GET['cp_company_invitation'] ) ) : '';
		if ( $token ) {
			self::form( 'accept', 0, 'portal' );
			echo '<input type="hidden" name="token" value="' . esc_attr( $token ) . '">';
			self::button( __( 'Accept company invitation', 'contactpanda' ) );
		}
		if ( self::is_function_account( $user_id ) ) {
			$company = ContactPanda_Store::company( self::account_company( $user_id ) );
			if ( $company ) {
				echo '<h2>' . esc_html( $company['name'] ) . '</h2>';
				if ( self::can_manage( $company['id'], $user_id ) ) self::render_company( $company['id'], false );
			}
			return;
		}
		$memberships = array_filter( self::memberships( $user_id ), static function ( $relation ) { return ! empty( $relation['confirmed_at'] ); } );
		if ( $memberships ) {
			self::form( 'primary-company', 0, 'portal' );
			echo '<label>' . esc_html__( 'Primary company', 'contactpanda' ) . '<select name="primary_company"><option value="0">' . esc_html__( 'No primary company', 'contactpanda' ) . '</option>';
			foreach ( $memberships as $id => $relation ) {
				echo '<option value="' . esc_attr( $id ) . '"' . selected( ! empty( $relation['is_primary_company'] ), true, false ) . '>' . esc_html( $relation['name'] ) . '</option>';
			}
			echo '</select></label>';
			self::button( __( 'Save', 'contactpanda' ) );
		}
		foreach ( $memberships as $id => $relation ) {
			echo '<section><h2>' . esc_html( $relation['name'] ) . '</h2><p>' . esc_html( $relation['position'] ) . ' · ' . esc_html( self::level_label( self::license_level( $user_id, $id ) ) ) . '</p>';
			if ( self::can_manage( $id, $user_id ) ) self::render_company( $id, false );
			echo '</section>';
		}
		self::form( 'create', 0, 'portal' );
		echo '<label>' . esc_html__( 'Company name', 'contactpanda' ) . '<input name="name" required maxlength="190"></label><label>' . esc_html__( 'VAT ID', 'contactpanda' ) . '<input name="vat" maxlength="32"></label>';
		self::button( __( 'Add company or request access', 'contactpanda' ), 'plus-alt2' );
	}

	public static function render_company( $company_id, $admin = true ) {
		$user_id = get_current_user_id();
		if ( ! self::can_manage( $company_id, $user_id ) ) return;
		$company = ContactPanda_Store::company( $company_id );
		$members = self::members( $company_id, ! $admin );
		$return = $admin ? 'admin' : 'portal';
		if ( $admin ) self::notice();
		echo '<section class="contactpanda-company-permissions"><h3>' . esc_html__( 'Company access', 'contactpanda' ) . '</h3>';
		if ( ! $admin ) {
			self::form( 'profile', $company_id, $return );
			foreach ( array( 'name' => __( 'Company name', 'contactpanda' ), 'email' => __( 'Email address', 'contactpanda' ), 'website' => __( 'Website', 'contactpanda' ), 'phone_number' => __( 'Phone', 'contactpanda' ) ) as $field => $label ) {
				echo '<label>' . esc_html( $label ) . '<input name="' . esc_attr( $field ) . '" value="' . esc_attr( $company[ $field ] ?? '' ) . '"></label>';
			}
			self::button( __( 'Save company', 'contactpanda' ) );
		}
		foreach ( $members as $member ) {
			self::form( 'member', $company_id, $return );
			echo '<input type="hidden" name="contact_id" value="' . esc_attr( $member['contact_id'] ) . '"><strong>' . esc_html( trim( $member['first_name'] . ' ' . $member['last_name'] ) ?: $member['email'] ) . '</strong>';
			echo '<label><input type="checkbox" name="primary" value="1"' . checked( ! empty( $member['company_primary'] ), true, false ) . '> ' . esc_html__( 'Primary contact', 'contactpanda' ) . '</label>';
			echo '<label><input type="checkbox" name="manage" value="1"' . checked( ! empty( $member['company_admin'] ), true, false ) . '> ' . esc_html__( 'Company administration', 'contactpanda' ) . '</label>';
			echo '<label>' . esc_html__( 'License access', 'contactpanda' ) . '<select name="level">';
			self::level_options( $member['license_access'] );
			echo '</select></label>';
			if ( $member['confirmed_at'] ) {
				echo '<label><input type="checkbox" name="remove" value="1"> ' . esc_html__( 'Revoke company access', 'contactpanda' ) . '</label>';
			}
			self::button( $member['confirmed_at'] ? __( 'Save access', 'contactpanda' ) : __( 'Confirm relationship', 'contactpanda' ) );
		}
		foreach ( get_users( array( 'meta_key' => self::REQUEST_COMPANY, 'meta_value' => $company_id, 'number' => 50 ) ) as $requester ) {
			$request = get_user_meta( $requester->ID, self::REQUEST, true );
			if ( ! is_array( $request ) || self::request_company( $request ) !== $company_id ) continue;
			self::form( 'approve', $company_id, $return );
			echo '<input type="hidden" name="requester_id" value="' . esc_attr( $requester->ID ) . '"><strong>' . esc_html( $requester->display_name . ' · ' . $requester->user_email ) . '</strong>';
			echo '<label><input type="checkbox" name="primary" value="1"> ' . esc_html__( 'Primary contact', 'contactpanda' ) . '</label><label><input type="checkbox" name="manage" value="1"> ' . esc_html__( 'Company administration', 'contactpanda' ) . '</label>';
			echo '<label>' . esc_html__( 'License access', 'contactpanda' ) . '<select name="level">';
			self::level_options( 0 );
			echo '</select></label>';
			self::button( __( 'Approve company access request', 'contactpanda' ) );
		}
		self::form( 'invite', $company_id, $return );
		echo '<label>' . esc_html__( 'Email address', 'contactpanda' ) . '<input type="email" name="email" required></label>';
		echo '<label>' . esc_html__( 'Primary contact', 'contactpanda' ) . '<select name="primary" required><option value="">' . esc_html__( 'Please select', 'contactpanda' ) . '</option><option value="new">' . esc_html__( 'Invited person', 'contactpanda' ) . '</option>';
		foreach ( $members as $member ) {
			if ( empty( $member['confirmed_at'] ) ) continue;
			echo '<option value="' . esc_attr( $member['contact_id'] ) . '">' . esc_html( trim( $member['first_name'] . ' ' . $member['last_name'] ) ?: $member['email'] ) . '</option>';
		}
		echo '</select></label><label><input type="checkbox" name="manage" value="1"> ' . esc_html__( 'Company administration', 'contactpanda' ) . '</label>';
		echo '<label><input type="checkbox" name="handover" value="1"> ' . esc_html__( 'Hand over my company administration after acceptance', 'contactpanda' ) . '</label>';
		echo '<label>' . esc_html__( 'License access', 'contactpanda' ) . '<select name="level">';
		self::level_options( 0 );
		echo '</select></label>';
		self::button( __( 'Send invitation', 'contactpanda' ), 'email-alt' );

		if ( $admin && current_user_can( 'create_users' ) && current_user_can( 'edit_users' ) ) {
			ContactPanda_WordPress_Accounts::enqueue_fields();
			self::form( 'account', $company_id, $return );
			echo '<div data-cp-account-fields><label>' . esc_html__( 'Email address', 'contactpanda' ) . '<input type="email" name="email" data-cp-account-email required></label>';
			echo '<label>' . esc_html__( 'Username', 'contactpanda' ) . '<input name="username" data-cp-account-username maxlength="60"></label><label><input type="checkbox" name="existing" value="1" data-cp-account-existing> ' . esc_html__( 'Link existing account', 'contactpanda' ) . '</label>';
			echo '<label data-cp-account-new>' . esc_html__( 'Set password (optional)', 'contactpanda' ) . '<input type="password" name="password" data-cp-account-password autocomplete="new-password"></label>';
			echo '<label><input type="checkbox" name="invite" value="1" checked> ' . esc_html__( 'Send an invitation to set the password.', 'contactpanda' ) . '</label><div data-cp-account-availability role="status"></div></div>';
			echo '<label>' . esc_html__( 'License access', 'contactpanda' ) . '<select name="level">';
			self::level_options( 2 );
			echo '</select></label><label><input type="checkbox" name="manage" value="1"> ' . esc_html__( 'Company administration', 'contactpanda' ) . '</label>';
			self::button( __( 'Save company account', 'contactpanda' ) );
			self::form( 'disconnect', $company_id, $return );
			echo '<label>' . esc_html__( 'Email address', 'contactpanda' ) . '<input type="email" name="email" required></label>';
			self::button( __( 'Disconnect company account', 'contactpanda' ), 'editor-unlink' );
		}
		echo '</section>';
	}

	private static function portal_url() {
		if ( function_exists( 'wc_get_account_endpoint_url' ) && wc_get_page_id( 'myaccount' ) > 0 ) {
			return wc_get_account_endpoint_url( self::ENDPOINT );
		}
		return ContactPanda_Customer_Portal::tab_url( 'companies' );
	}

	private static function notice() {
		$key = 'cp_company_access_' . get_current_user_id();
		$text = get_transient( $key );
		if ( ! $text ) return;
		delete_transient( $key );
		echo '<p role="status">' . esc_html( $text ) . '</p>';
	}

	public static function handle() {
		$user = wp_get_current_user();
		$operation = sanitize_key( wp_unslash( $_POST['operation'] ?? '' ) );
		$company_id = absint( $_POST['company_id'] ?? 0 );
		$admin = 'admin' === sanitize_key( wp_unslash( $_POST['return_to'] ?? '' ) );
		check_admin_referer( 'contactpanda_company_access_' . $operation . '_' . $company_id );
		if ( ! $user->exists() || ! ContactPanda_Store::standalone() ) wp_die( esc_html__( 'Access denied.', 'contactpanda' ), '', array( 'response' => 403 ) );

		$result = false;
		if ( 'create' === $operation ) {
			$result = self::create_requested_company( $user );
		} elseif ( 'primary-company' === $operation ) {
			$result = self::save_primary_company( $user );
		} elseif ( 'accept' === $operation ) {
			$result = self::accept_invitation( $user );
		} elseif ( self::can_manage( $company_id, $user->ID ) ) {
			$result = self::manage( $operation, $company_id, $user );
		}
		$text = is_wp_error( $result ) ? $result->get_error_message() : ( is_string( $result ) ? $result : ( $result ? __( 'Company access updated.', 'contactpanda' ) : __( 'Company access could not be updated. Check the relationship and its permissions.', 'contactpanda' ) ) );
		set_transient( 'cp_company_access_' . $user->ID, $text, MINUTE_IN_SECONDS );
		wp_safe_redirect( $admin ? add_query_arg( array( 'page' => 'contactpanda-firmen', 'firma' => $company_id ), admin_url( 'admin.php' ) ) : self::portal_url() );
		exit;
	}

	private static function save_primary_company( $user ) {
		global $wpdb;
		$contact = self::contact( $user->ID );
		$id = absint( $_POST['primary_company'] ?? 0 );
		$relation = self::memberships( $user->ID )[ $id ] ?? null;
		if ( ! $contact || ( $id && empty( $relation['confirmed_at'] ) ) ) return false;
		return false !== $wpdb->query( $wpdb->prepare(
			'UPDATE %i SET is_primary_company=CASE WHEN company_id=%d THEN 1 ELSE 0 END WHERE contact_id=%d',
			ContactPanda_Schema::table_names()['company_contacts'], $id, $contact['id']
		) );
	}

	private static function create_requested_company( $user ) {
		global $wpdb;
		$contact = self::customer_contact( $user );
		$name = sanitize_text_field( wp_unslash( $_POST['name'] ?? '' ) );
		$vat = strtoupper( preg_replace( '/[^A-Za-z0-9]/', '', sanitize_text_field( wp_unslash( $_POST['vat'] ?? '' ) ) ) );
		if ( ! $contact || ! $name || strlen( $name ) > 190 || strlen( $vat ) > 32 ) return false;
		$locks = array( hash( 'sha256', $wpdb->prefix . 'cp-company-name:' . strtolower( remove_accents( $name ) ) ) );
		if ( $vat ) $locks[] = hash( 'sha256', $wpdb->prefix . 'cp-company-vat:' . $vat );
		sort( $locks );
		$held = array();
		try {
			foreach ( $locks as $lock ) {
				if ( 1 !== (int) $wpdb->get_var( $wpdb->prepare( 'SELECT GET_LOCK(%s, 5)', $lock ) ) ) return false;
				$held[] = $lock;
			}
			$existing = ContactPanda_Store::company_by_name( $name, true );
			if ( ! $existing && $vat ) {
				$existing = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT id FROM %i WHERE vat_id=%s LIMIT 1', ContactPanda_Schema::table_names()['companies'], $vat ) );
			}
			if ( $existing ) {
				self::record_request( $user->ID, $contact['id'], $name, '', $existing );
				return __( 'The company access request was recorded for review.', 'contactpanda' );
			}
			if ( false === $wpdb->query( 'START TRANSACTION' ) ) return false;
			$company_id = ContactPanda_Store::create_company( array( 'name' => $name, 'vat_id' => $vat ) );
			$saved = self::end( $company_id && self::confirm_member( $company_id, $contact, '', $contact['id'], true, 2 ) );
			if ( $saved ) self::audit( $company_id, $contact['id'], __( 'Company created in the customer account', 'contactpanda' ) );
			return $saved;
		} finally {
			foreach ( $held as $lock ) $wpdb->get_var( $wpdb->prepare( 'SELECT RELEASE_LOCK(%s)', $lock ) );
		}
	}

	private static function manage( $operation, $company_id, $user ) {
		if ( 'invite' === $operation ) return self::send_invitation( $company_id, $user );
		if ( in_array( $operation, array( 'account', 'disconnect' ), true ) ) return self::manage_account( $operation, $company_id );
		if ( ! self::begin( $company_id ) ) return false;
		if ( ! self::can_manage( $company_id, $user->ID ) ) return self::end( false );

		$contact_id = absint( $_POST['contact_id'] ?? 0 );
		$level = min( 2, absint( $_POST['level'] ?? 0 ) );
		$manage = ! empty( $_POST['manage'] );
		$saved = false;
		if ( 'profile' === $operation ) {
			$saved = self::save_profile( $company_id );
		} elseif ( 'member' === $operation ) {
			$member = array_column( self::members( $company_id, false ), null, 'contact_id' )[ $contact_id ] ?? null;
			if ( $member && ! empty( $member['confirmed_at'] ) ) {
				$saved = self::change_member( $company_id, $member, $manage, $level );
			} elseif ( $member && user_can( $user, 'manage_options' ) && ! empty( $member['wp_user_id'] ) ) {
				$primary = self::primary_id( $company_id, $member, ! empty( $_POST['primary'] ) );
				$saved = self::confirm_member( $company_id, array( 'id' => $contact_id ), $member['position'], $primary, $manage, $level );
			}
		} elseif ( 'approve' === $operation ) {
			$target = absint( $_POST['requester_id'] ?? 0 );
			$request = get_user_meta( $target, self::REQUEST, true );
			$contact = self::contact( $target );
			if ( $contact && ! empty( $request['contact_id'] ) && (int) $request['contact_id'] === (int) $contact['id'] && self::request_company( $request ) === $company_id ) {
				$contact_id = $contact['id'];
				$primary = self::primary_id( $company_id, array( 'contact_id' => $contact_id ), ! empty( $_POST['primary'] ) );
				$saved = self::confirm_member( $company_id, $contact, sanitize_text_field( $request['position'] ?? '' ), $primary, $manage, $level );
			}
		}
		if ( ! self::end( $saved ) ) return false;
		if ( 'approve' === $operation ) {
			delete_user_meta( $target, self::REQUEST );
			delete_user_meta( $target, self::REQUEST_COMPANY );
		}
		self::audit( $company_id, $contact_id, __( 'Company permissions updated', 'contactpanda' ) );
		return true;
	}

	private static function request_company( $request ) {
		return (int) ( $request['company_id'] ?? ContactPanda_Store::company_by_name( $request['name'] ?? '', true ) );
	}

	private static function primary_id( $company_id, $member, $new_primary ) {
		$existing = array_filter( self::members( $company_id ), static function ( $row ) { return ! empty( $row['company_primary'] ); } );
		$first = $existing ? reset( $existing ) : null;
		return (int) ( $new_primary || ! $first ? $member['contact_id'] : $first['contact_id'] );
	}

	private static function change_member( $company_id, $member, $manage, $level ) {
		$members = self::members( $company_id );
		$remove = ! empty( $_POST['remove'] );
		$other_managers = array_filter( $members, static function ( $row ) use ( $member ) {
			return $row['contact_id'] !== $member['contact_id'] && ! empty( $row['company_admin'] );
		} );
		if ( $remove && count( $members ) === 1 && ! current_user_can( 'manage_options' ) ) return false;
		if ( ( $remove || ! $manage ) && ! $other_managers && count( $members ) > ( $remove ? 2 : 1 ) ) return false;
		if ( $remove ) {
			if ( ! self::update_member( $company_id, $member['contact_id'], array( 'confirmed_at' => null, 'company_admin' => 0, 'license_access' => 0, 'company_primary' => 0 ) ) ) return false;
			if ( ! $member['company_primary'] ) return true;
			foreach ( $members as $row ) {
				if ( $row['contact_id'] === $member['contact_id'] ) continue;
				if ( count( $members ) === 2 ) return self::update_member( $company_id, $row['contact_id'], array( 'company_primary' => 1 ) );
			}
			return count( $members ) === 1;
		}
		if ( ! empty( $_POST['primary'] ) ) {
			foreach ( $members as $row ) {
				if ( $row['contact_id'] !== $member['contact_id'] && ! empty( $row['company_primary'] ) && ! self::update_member( $company_id, $row['contact_id'], array( 'company_primary' => 0 ) ) ) return false;
			}
		}
		return self::update_member( $company_id, $member['contact_id'], array( 'company_admin' => $manage ? 1 : 0, 'license_access' => $level, 'company_primary' => ! empty( $_POST['primary'] ) || $member['company_primary'] ? 1 : 0 ) );
	}

	private static function save_profile( $company_id ) {
		global $wpdb;
		$name = sanitize_text_field( wp_unslash( $_POST['name'] ?? '' ) );
		$email = sanitize_email( wp_unslash( $_POST['email'] ?? '' ) );
		$other = ContactPanda_Store::company_by_name( $name, true );
		if ( ! $name || strlen( $name ) > 190 || ( $other && $other !== $company_id ) ) return false;
		return false !== $wpdb->update( ContactPanda_Schema::table_names()['companies'], array(
			'name' => $name, 'email' => $email, 'website' => esc_url_raw( wp_unslash( $_POST['website'] ?? '' ) ),
			'phone_number' => sanitize_text_field( wp_unslash( $_POST['phone_number'] ?? '' ) ),
			'updated_at' => current_time( 'mysql' ),
		), array( 'id' => $company_id ) );
	}

	private static function send_invitation( $company_id, $user ) {
		$email = sanitize_email( wp_unslash( $_POST['email'] ?? '' ) );
		$primary = sanitize_text_field( wp_unslash( $_POST['primary'] ?? '' ) );
		$contact = self::contact( $user->ID );
		$handover = ! empty( $_POST['handover'] );
		$allowed = array_column( self::members( $company_id ), null, 'contact_id' );
		if ( ! is_email( $email ) || ( 'new' !== $primary && ! isset( $allowed[ absint( $primary ) ] ) ) || ( $handover && ! isset( $allowed[ $contact['id'] ?? 0 ] ) ) ) return false;
		$token = wp_generate_password( 48, false, false );
		$key = 'cp_company_inv_' . hash( 'sha256', $token );
		$manage = $handover || ! empty( $_POST['manage'] );
		$request = array( 'company_id' => $company_id, 'email' => $email, 'primary' => $primary, 'manage' => $manage,
			'level' => min( 2, absint( $_POST['level'] ?? 0 ) ), 'inviter' => $user->ID, 'handover' => $handover ? $contact['id'] : 0 );
		if ( ! set_transient( $key, $request, WEEK_IN_SECONDS ) ) return false;
		$company = ContactPanda_Store::company( $company_id );
		$url = add_query_arg( 'cp_company_invitation', $token, self::portal_url() );
		$sent = wp_mail( $email, __( 'Invitation to a company account', 'contactpanda' ), sprintf( __( "Invitation for %1$s. Sign in with the invited email address and confirm the invitation.\n\n%2$s", 'contactpanda' ), $company['name'], $url ) );
		if ( ! $sent ) delete_transient( $key );
		return $sent;
	}

	private static function accept_invitation( $user ) {
		$token = sanitize_text_field( wp_unslash( $_POST['token'] ?? '' ) );
		if ( ! preg_match( '/^[A-Za-z0-9]{48}$/D', $token ) ) return false;
		$key = 'cp_company_inv_' . hash( 'sha256', $token );
		$request = get_transient( $key );
		if ( ! $request || 0 !== strcasecmp( $request['email'], $user->user_email ) ) return false;
		$contact = self::customer_contact( $user );
		if ( ! $contact ) return false;
		$company_id = absint( $request['company_id'] );
		if ( ! self::begin( $company_id ) ) return false;
		$primary = 'new' === $request['primary'] ? $contact['id'] : absint( $request['primary'] );
		$saved = get_transient( $key ) && self::can_manage( $company_id, $request['inviter'] )
			&& self::confirm_member( $company_id, $contact, '', $primary, $request['manage'], $request['level'], $request['handover'] );
		if ( ! self::end( $saved ) ) return false;
		delete_transient( $key );
		self::audit( $company_id, $contact['id'], __( 'Company invitation accepted', 'contactpanda' ) );
		return true;
	}

	private static function manage_account( $operation, $company_id ) {
		if ( ! current_user_can( 'manage_options' ) || ! current_user_can( 'edit_users' ) || ! current_user_can( 'create_users' ) ) return false;
		$email = sanitize_email( wp_unslash( $_POST['email'] ?? '' ) );
		if ( ! is_email( $email ) ) return false;
		$account = get_user_by( 'email', $email );
		if ( 'disconnect' === $operation ) {
			if ( ! $account || $company_id !== self::account_company( $account->ID ) ) return false;
			$saved = update_user_meta( $account->ID, self::ACCOUNT, array( 'company_id' => 0, 'license_access' => 0 ) );
			if ( $saved ) self::audit( $company_id, 0, __( 'Company account disconnected', 'contactpanda' ) );
			return $saved;
		}

		if ( $account && ! current_user_can( 'edit_user', $account->ID ) ) return false;
		if ( $account && empty( $_POST['existing'] ) ) return new WP_Error( 'contactpanda_company_email', __( 'A user account already exists for this email address.', 'contactpanda' ) );
		if ( $account && ( ( self::account_company( $account->ID ) && $company_id !== self::account_company( $account->ID ) ) || self::contact( $account->ID ) || array_diff( $account->roles, array( 'customer', 'subscriber' ) ) ) ) return false;
		if ( ! $account ) {
			$company = ContactPanda_Store::company( $company_id );
			$username = trim( wp_unslash( $_POST['username'] ?? '' ) );
			$account_id = ContactPanda_WordPress_Accounts::create_user( $email, $username, wp_unslash( $_POST['password'] ?? '' ), array( 'display_name' => $company['name'] ), get_role( 'customer' ) ? 'customer' : 'subscriber' );
			if ( is_wp_error( $account_id ) ) return $account_id;
			wp_update_user( array( 'ID' => $account_id, 'display_name' => $company['name'], 'nickname' => $company['name'] ) );
		} else {
			$account_id = $account->ID;
		}
		$access = array( 'company_id' => $company_id, 'license_access' => min( 2, absint( $_POST['level'] ?? 0 ) ), 'company_admin' => ! empty( $_POST['manage'] ) );
		$saved = $access === get_user_meta( $account_id, self::ACCOUNT, true ) || update_user_meta( $account_id, self::ACCOUNT, $access );
		if ( ! $saved ) return false;
		self::audit( $company_id, 0, __( 'Company account assigned', 'contactpanda' ) );
		if ( ! empty( $_POST['invite'] ) ) {
			$invited = ContactPanda_WordPress_Accounts::send_setup( $account_id );
			if ( is_wp_error( $invited ) ) return $invited;
		}
		return true;
	}
}
