<?php
/** Exercise authorization and registration against a disposable WordPress site. */
$root = getenv( 'CONTACTPANDA_TEST_WP_ROOT' );
if ( ! $root || ! is_file( $root . '/.panda-test-fixture' ) ) exit( 2 );
require $root . '/wp-load.php';

function cp_assert( $condition, $message ) {
	if ( ! $condition ) throw new RuntimeException( $message );
}

function cp_account( $prefix, $suffix ) {
	$result = wp_insert_user( array( 'user_login' => $prefix . $suffix, 'user_email' => $prefix . $suffix . '@example.invalid', 'user_pass' => wp_generate_password( 25, true ), 'role' => 'subscriber' ) );
	cp_assert( ! is_wp_error( $result ), 'The test account could not be created.' );
	return get_user_by( 'id', $result );
}

$settings = (array) get_option( 'contactpanda_general_settings', array() );
$settings['data_source'] = 'standalone';
update_option( 'contactpanda_general_settings', $settings );
cp_assert( ContactPanda_Schema::install(), 'The test schema could not be created.' );
cp_assert( ContactPanda_Store::standalone(), 'The standalone source is unavailable.' );
$admin = get_user_by( 'login', 'fixture_admin' );
cp_assert( $admin, 'The fixture administrator is unavailable.' );
wp_set_current_user( $admin->ID );
$suffix = strtolower( wp_generate_password( 8, false ) );
$company = ContactPanda_Store::create_company( array( 'name' => 'Synthetic firm ' . $suffix, 'website' => 'https://existing.example.invalid' ) );
$other = ContactPanda_Store::create_company( array( 'name' => 'Synthetic other ' . $suffix ) );
$registrant = cp_account( 'registrant', $suffix );
$manager = cp_account( 'manager', $suffix );
$viewer = cp_account( 'viewer', $suffix );
$office = cp_account( 'office', $suffix );
$profile = array(
	'email' => $registrant->user_email, 'first_name' => 'Synthetic', 'last_name' => 'Registrant',
	'position' => 'Test', 'phone' => '', 'company' => 'Synthetic firm ' . $suffix,
	'billing_address_1' => '', 'billing_address_2' => '', 'billing_postcode' => '', 'billing_city' => '', 'billing_country' => 'AT',
	'website' => 'https://unrelated.example.invalid', 'vat_id' => '', 'industry' => '',
);
$person_id = ContactPanda_Store::sync_registration( $registrant->ID, $profile );
cp_assert( is_int( $person_id ) && $person_id > 0, 'Registration should still create the personal record.' );
cp_assert( ContactPanda_Store::company( $company )['website'] === 'https://existing.example.invalid', 'Registration modified the existing company.' );
cp_assert( ! ContactPanda_Store::contact_company_relations( $person_id ), 'Registration created a company relationship.' );
cp_assert( (int) get_user_meta( $registrant->ID, ContactPanda_Company_Access::REQUEST_COMPANY, true ) === $company, 'The company request was not recorded.' );
cp_assert( ContactPanda_Company_Access::license_level( $registrant->ID, $company ) === 0, 'Registration granted a license permission.' );
ContactPanda_Store::link_company_contact( $other, $person_id, '', true );
cp_assert( ContactPanda_Company_Access::license_level( $registrant->ID, $other ) === 0, 'A historical primary flag granted access.' );
$manager_person = ContactPanda_Identity::resolve_user( $manager->ID, true );
$viewer_person = ContactPanda_Identity::resolve_user( $viewer->ID, true );
$confirm = new ReflectionMethod( ContactPanda_Company_Access::class, 'confirm_member' );
cp_assert( $confirm->invoke( null, $company, $manager_person, 'Manager', $manager_person['id'], false, 0 ), 'Initial membership could not be confirmed.' );
cp_assert( ContactPanda_Company_Access::license_level( $manager->ID, $company ) === 2, 'The only confirmed contact lacks full access.' );
cp_assert( $confirm->invoke( null, $company, $viewer_person, 'Overview', $manager_person['id'], false, 1 ), 'The second membership could not be confirmed.' );
cp_assert( ContactPanda_Company_Access::license_level( $manager->ID, $company ) === 2, 'The second membership removed the first contact access.' );
cp_assert( ContactPanda_Company_Access::license_level( $viewer->ID, $company ) === 1, 'The overview right was not stored.' );
cp_assert( ContactPanda_Company_Access::license_level( $viewer->ID, $other ) === 0, 'Rights crossed company boundaries.' );
update_user_meta( $office->ID, ContactPanda_Company_Access::ACCOUNT, array( 'company_id' => $company, 'license_access' => 2 ) );
cp_assert( ContactPanda_Company_Access::license_level( $office->ID, $company ) === 2, 'The dedicated company account could not manage its firm.' );
cp_assert( ContactPanda_Company_Access::license_level( $office->ID, $other ) === 0, 'The dedicated account had access to another firm.' );
if ( class_exists( 'CPLS_Customers' ) ) {
	$firm_license = array( 'owner_entity_type' => 'company', 'owner_entity_id' => $company );
	cp_assert( ! CPLS_Customers::owns( $firm_license, $viewer ), 'An overview account passed the license management check.' );
	cp_assert( CPLS_Customers::owns( $firm_license, $manager ), 'The authorized human failed the license management check.' );
	cp_assert( ! CPLS_Customers::owns( array( 'owner_entity_type' => 'person', 'owner_user_id' => $office->ID ), $office ), 'The dedicated account could manage a personal license.' );
}
echo "PASS Registration isolation, legacy flags, company scope, sole contact, overview, and dedicated company accounts.\n";
