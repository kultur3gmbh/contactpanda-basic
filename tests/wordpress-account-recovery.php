<?php
/** Regression check for a disposable WordPress fixture with WooCommerce, Business and Panda License active. */
$root = getenv( 'CONTACTPANDA_TEST_WP_ROOT' );
if ( ! $root || ! is_file( $root . '/.panda-test-fixture' ) ) {
	fwrite( STDERR, "A disposable Panda WordPress fixture is required.\n" );
	exit( 1 );
}
if ( in_array( '--guest-hooks', $argv, true ) ) {
	require $root . '/wp-load.php';
	if ( is_admin() || is_user_logged_in() ||
		! has_action( 'wp_loaded', array( 'ContactPanda_Checkout_Account', 'register_block_field' ) ) ||
		! has_filter( 'woocommerce_checkout_fields', array( 'ContactPanda_Checkout_Account', 'classic_fields' ) ) ) {
		throw new RuntimeException( 'Guest checkout hooks were not registered.' );
	}
	echo "PASS Guest frontend registers both checkout flows\n";
	exit;
}
define( 'WP_ADMIN', true );
require $root . '/wp-load.php';
require_once ABSPATH . 'wp-admin/includes/user.php';
wp_set_current_user( 1 );

function account_check( $passed, $label ) {
	if ( ! $passed ) throw new RuntimeException( $label );
}

function account_id( $result, $label ) {
	account_check( ! is_wp_error( $result ), $label . ( is_wp_error( $result ) ? ' (' . $result->get_error_code() . ')' : '' ) );
	return $result;
}

$token = strtolower( wp_generate_password( 8, false, false ) );
$old_email = "account-$token@example.invalid";
$new_email = "account-$token-new@example.invalid";
$recovery_email = "account-$token-recovery@example.invalid";
$old = account_id( ContactPanda_WordPress_Accounts::create_user( $old_email, "old-$token", '', array( 'first_name' => 'Synthetic' ) ), 'Create WordPress customer' );
$new = account_id( ContactPanda_WordPress_Accounts::create_user( $new_email, "new-$token", '' ), 'Create replacement account' );
account_check( is_wp_error( ContactPanda_WordPress_Accounts::create_user( $old_email, "another-$token", '' ) ), 'Reject an occupied email' );
account_check( is_wp_error( ContactPanda_WordPress_Accounts::create_user( $recovery_email, "old-$token", '' ) ), 'Reject an occupied username' );
$sent = null;
add_filter( 'pre_wp_mail', static function ( $result, $message ) use ( &$sent ) { $sent = $message; return true; }, 10, 2 );
account_check( true === ContactPanda_WordPress_Accounts::send_setup( $new ), 'Send password setup invitation' );
account_check( $new_email === $sent['to'] && 1 === preg_match( '/[?&]key=([^&\s]+)/', $sent['message'], $key ), 'Send only to the confirmed address using the WordPress reset route' );
account_check( ! is_wp_error( check_password_reset_key( rawurldecode( $key[1] ), "new-$token" ) ), 'Verify the password setup token' );

$old_order = wc_create_order( array( 'customer_id' => $old ) );
$old_order->set_billing_email( $old_email );
$order_id = $old_order->save();

$contact_id = account_id( ContactPanda_Store::create_contact( array( 'first_name' => "Synthetic $token", 'email' => $old_email, 'user_id' => $old ) ), 'Create linked CRM person' );
$profile = ContactPanda_Store::contact( $contact_id );
$revision = ContactPanda_WordPress_Accounts::revision( $profile );
$company_id = ContactPanda_Store::create_company( array( 'name' => "Synthetic company $token" ) );
ContactPanda_Store::link_company_contact( $company_id, $contact_id, '', true );
$repo = new CPLS_Repository();
$base = array( 'label' => "Synthetic $token", 'product' => 'panda-seasons', 'entitlements' => array( 'seasons' ), 'site_limit' => 1 );
$personal = account_id( $repo->create_license( $base + array( 'owner_entity_type' => 'person', 'owner_entity_id' => $contact_id, 'owner_user_id' => $old, 'owner_email' => $old_email ) ), 'Create a personal license' )['license'];
$company = account_id( $repo->create_license( $base + array( 'owner_entity_type' => 'company', 'owner_entity_id' => $company_id, 'owner_user_id' => 0 ) ), 'Create a company license' )['license'];

global $wpdb;
$tables = ContactPanda_Business_Service_Schema::table_names();
$ticket_fields = array( 'contact_id' => $contact_id, 'requester_email' => $old_email, 'subject' => 'Synthetic request', 'created_at' => current_time( 'mysql' ), 'updated_at' => current_time( 'mysql' ) );
$ticket = array();
foreach ( array( 'personal' => $old, 'old_format' => 0, 'public' => 0 ) as $kind => $owner ) {
	account_check( false !== $wpdb->insert( $tables['support_tickets'], $ticket_fields + array( 'uuid' => wp_generate_uuid4(), 'requester_user_id' => $owner ) ), 'Create support data' );
	$ticket[ $kind ] = (int) $wpdb->insert_id;
}
account_check( false !== $wpdb->insert( $tables['support_messages'], array( 'ticket_id' => $ticket['public'], 'external_source' => 'public_support', 'created_at' => current_time( 'mysql' ), 'body' => 'Synthetic public request' ) ), 'Mark public ticket' );

account_check( true === account_id( ContactPanda_WordPress_Accounts::change( $contact_id, $revision, 'detach' ), 'Disconnect WordPress user' ), 'Disconnect committed' );
account_check( get_userdata( $old ) && ! ContactPanda_Store::contact_by_user_id( $old ) && ! ContactPanda_Store::link_user( $contact_id, $old ), 'Keep the old user and block silent relinking' );
$identity = ContactPanda_Identity::resolve_user( $old, false );
account_check( is_wp_error( $identity ) || empty( $identity['id'] ), 'Matching email cannot restore contact access' );
account_check( ! in_array( $company_id, CPLS_Contact_Owners::company_ids_for_user( $old ), true ), 'Former account loses company access' );
account_check( (int) $repo->get_license( $personal['id'] )['owner_user_id'] === $old, 'Disconnect does not transfer personal licenses' );
account_check( is_wp_error( ContactPanda_WordPress_Accounts::change( $contact_id, $revision, 'replace', $new, '', true ) ), 'Reject a stale dialog' );

$profile = ContactPanda_Store::contact( $contact_id );
$counts = apply_filters( 'contactpanda_wordpress_account_access_counts', array(), $contact_id, ContactPanda_WordPress_Accounts::source( $profile ) );
account_check( in_array( 1, $counts, true ) && in_array( 2, $counts, true ), 'Show affected personal licenses and non-public support requests' );
$blocked = account_id( ContactPanda_WordPress_Accounts::create_user( "conflict-$token@example.invalid", "conflict-$token", '' ), 'Create separate WordPress user' );
account_id( ContactPanda_Store::create_contact( array( 'first_name' => "Conflicting $token", 'email' => "conflict-$token@example.invalid", 'user_id' => $blocked ) ), 'Create separate person' );
account_check( is_wp_error( ContactPanda_WordPress_Accounts::change( $contact_id, ContactPanda_WordPress_Accounts::revision( $profile ), 'replace', $blocked, '', true ) ), 'Reject a replacement already linked to another person' );
account_id( ContactPanda_WordPress_Accounts::change( $contact_id, ContactPanda_WordPress_Accounts::revision( $profile ), 'replace', $new, '', true ), 'Replace account and transfer confirmed access' );
account_check( (int) ContactPanda_Store::contact_by_user_id( $new )['id'] === $contact_id && ! ContactPanda_Store::contact_by_user_id( $old ), 'Replacement points to original person' );
account_check( in_array( $company_id, CPLS_Contact_Owners::company_ids_for_user( $new ), true ), 'Company portal follows the primary contact' );
$moved = $repo->get_license( $personal['id'] );
account_check( (int) $moved['owner_user_id'] === $new && $personal['license_hash'] === $moved['license_hash'], 'Transfer personal license with original key' );
account_check( (int) $repo->get_license( $company['id'] )['owner_entity_id'] === $company_id, 'Company retains ownership' );
foreach ( $ticket as $kind => $id ) {
	$owner = $wpdb->get_var( $wpdb->prepare( 'SELECT requester_user_id FROM %i WHERE id=%d', $tables['support_tickets'], $id ) );
	account_check( (int) $owner === ( 'public' === $kind ? 0 : $new ), 'Transfer verified support tickets and retain public ticket ownership' );
}
$profile = ContactPanda_Store::contact( $contact_id );
account_id( ContactPanda_WordPress_Accounts::change( $contact_id, ContactPanda_WordPress_Accounts::revision( $profile ), 'email', $new, $recovery_email ), 'Change email on the existing account' );
account_check( $recovery_email === get_userdata( $new )->user_email && $recovery_email === ContactPanda_Store::contact( $contact_id )['email'], 'Keep the user ID when changing the contact and account address' );
account_check( $old === wc_get_order( $order_id )->get_customer_id() && $old_email === wc_get_order( $order_id )->get_billing_email(), 'Historical order retains its customer and billing email' );

$owner_method = new ReflectionMethod( CPLS_Contact_Owners::class, 'create_person_account' );
$manual_email = "manual-$token@example.invalid";
$manual = account_id( $owner_method->invoke( null, $manual_email, 'Synthetic manual customer', array( 'username' => "manual-$token" ) ), 'Create a customer from Panda License' );
$manual_user = get_user_by( 'email', $manual_email );
account_check( $manual_user && "manual-$token" === $manual_user->user_login && (int) ContactPanda_Store::contact_by_user_id( $manual_user->ID )['id'] === absint( substr( $manual['value'], 7 ) ), 'Combine the selected username and CRM person' );
account_check( is_wp_error( $owner_method->invoke( null, $manual_email, 'Synthetic manual customer', array() ) ), 'Require explicit consent to use an existing account' );
account_id( $owner_method->invoke( null, $manual_email, 'Synthetic manual customer', array( 'use_existing' => '1' ) ), 'Allow explicit reuse' );

update_option( 'woocommerce_enable_signup_and_login_from_checkout', 'yes' );
update_option( 'woocommerce_enable_guest_checkout', 'yes' );
wp_set_current_user( 0 );
wc_load_cart();
$classic = WC()->checkout()->get_checkout_fields( 'account' );
account_check( ! empty( $classic['account_username']['required'] ), 'Classic checkout offers username' );
$classic_method = new ReflectionMethod( WC_Checkout::class, 'process_customer' );
$classic_data = array( 'createaccount' => 1, 'billing_email' => "classic-$token@example.invalid", 'account_username' => "classic-$token" );
do_action( 'woocommerce_after_checkout_validation', $classic_data, new WP_Error() );
$classic_method->invoke( WC()->checkout(), $classic_data );
account_check( "classic-$token" === wp_get_current_user()->user_login, 'Classic checkout creates the chosen account' );

wp_set_current_user( 0 );
ContactPanda_Checkout_Account::register_block_field();
$fields = Automattic\WooCommerce\Blocks\Package::container()->get( Automattic\WooCommerce\Blocks\Domain\Services\CheckoutFields::class )->get_additional_fields();
account_check( isset( $fields[ ContactPanda_Checkout_Account::FIELD ]['hidden']['not'] ), 'Optional account block shows field conditionally' );
$guest_order = new WC_Order();
$guest_order->set_billing_email( "block-$token@example.invalid" );
$guest_id = $guest_order->save();
$request = new WP_REST_Request( 'POST', '/wc/store/v1/checkout' );
$request->set_param( 'create_account', true );
$request->set_param( 'billing_address', array( 'email' => "block-$token@example.invalid" ) );
$request->set_param( 'additional_fields', array( ContactPanda_Checkout_Account::FIELD => "block-$token" ) );
do_action( 'woocommerce_store_api_checkout_update_order_from_request', $guest_order, $request );
$block_user = account_id( wc_create_new_customer( "block-$token@example.invalid", '', '', array( 'source' => 'store-api' ) ), 'Create checkout block customer' );
account_check( "block-$token" === get_userdata( $block_user )->user_login, 'Block checkout keeps the chosen username' );
do_action( 'woocommerce_customer_email_verified', $block_user );
account_check( 0 === wc_get_order( $guest_id )->get_customer_id(), 'Verification retains the historical guest order' );
echo "PASS WordPress account creation, password setup, recovery, license and support access, and checkout\n";
