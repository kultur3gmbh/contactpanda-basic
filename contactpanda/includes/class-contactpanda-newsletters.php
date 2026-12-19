<?php

defined( 'ABSPATH' ) || exit;

final class ContactPanda_Basic_Newsletters {
	const NONCE_ACTION = 'contactpanda_newsletter_editor';
	const OPTION = 'contactpanda_newsletter_settings';

	public static function boot() {
		add_filter( 'contactpanda_settings_tabs', array( __CLASS__, 'settings_tab' ), 100 );
		add_action( 'contactpanda_render_settings_tab_newsletter', array( __CLASS__, 'render_settings' ) );
		add_action( 'admin_menu', array( __CLASS__, 'menu' ), 15 );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'assets' ) );
		add_action( 'admin_post_contactpanda_save_template', array( __CLASS__, 'save_template' ) );
		add_action( 'admin_post_contactpanda_template_action', array( __CLASS__, 'template_action' ) );
		add_action( 'wp_ajax_contactpanda_newsletter_preview', array( __CLASS__, 'preview_ajax' ) );
		add_action( 'wp_ajax_contactpanda_newsletter_test', array( __CLASS__, 'test_ajax' ) );
		add_action( 'wp_ajax_contactpanda_product_choices', array( __CLASS__, 'product_choices' ) );
		add_action( 'wp_ajax_contactpanda_newsletter_products', array( __CLASS__, 'products_ajax' ) );
		add_action( 'admin_init', array( __CLASS__, 'register_settings' ) );
		add_action( 'admin_post_contactpanda_import_woocommerce_email_style', array( __CLASS__, 'import_woocommerce_style' ) );
		add_filter( 'contactpanda_newsletter_confirmation_ttl', array( __CLASS__, 'confirmation_ttl' ), 10, 2 );
		add_action( 'contactpanda_newsletter_confirmation_sent', array( __CLASS__, 'schedule_confirmation_reminders' ), 10, 3 );
		add_action( 'contactpanda_newsletter_confirmation_reminder', array( __CLASS__, 'send_confirmation_reminder' ), 10, 6 );
		add_action( 'contactpanda_plus_newsletter_confirmation_reminder', array( __CLASS__, 'send_confirmation_reminder' ), 10, 6 );
	}

	public static function settings_tab( $tabs ) {
		$tabs['newsletter'] = __( 'Email settings', 'contactpanda' ); $ordered = array();
		foreach ( array( 'general', 'integrations', 'misc', 'forms', 'registration', 'newsletter', 'other' ) as $key ) if ( isset( $tabs[ $key ] ) ) $ordered[ $key ] = $tabs[ $key ];
		foreach ( $tabs as $key => $label ) if ( ! isset( $ordered[ $key ] ) ) $ordered[ $key ] = $label;
		return $ordered;
	}

	private static function capability() {
		return class_exists( 'ContactPanda_Capabilities' ) ? ContactPanda_Capabilities::for_area( 'marketing' ) : ( class_exists( 'WooCommerce' ) ? 'manage_woocommerce' : 'manage_options' );
	}

	public static function register_settings() {
		register_setting( 'contactpanda_newsletter', self::OPTION, array( __CLASS__, 'sanitize_settings' ) );
	}

	private static function defaults() {
		return array(
			'company_name'     => wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES ),
			'legal_name'       => '',
			'logo_id'          => 0,
			'logo_url'         => '',
			'street'           => '',
			'postcode'         => '',
			'city'             => '',
			'country'          => 'Österreich',
			'phone'            => '',
			'email'            => sanitize_email( get_option( 'admin_email' ) ),
			'website'          => home_url( '/' ),
			'vat_id'           => '',
			'company_register' => '',
			'privacy_url'      => get_privacy_policy_url(),
			'imprint_url'      => '',
			'footer_text'      => '',
			'from_name'        => wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES ),
			'from_email'       => sanitize_email( get_option( 'admin_email' ) ),
			'reply_to'         => sanitize_email( get_option( 'admin_email' ) ),
			'base_color'       => '#4253b5',
			'background_color' => '#f1f4f7',
			'body_color'       => '#ffffff',
			'text_color'       => '#39495a',
			'font_family'      => 'Arial, sans-serif',
			'container_width'  => 600,
			'email_layout'     => 'contactpanda',
			'reminder_count'   => 0,
			'reminder_delays'  => array( 2, 5, 10 ),
			'reminder_subject' => __( 'Reminder: confirm your newsletter subscription at {site_name}', 'contactpanda' ),
			'reminder_message' => __( "Hello {first_name},\n\nplease confirm your newsletter subscription by opening this link:\n{confirmation_link}", 'contactpanda' ),
			'reminder_translations' => array(),
		);
	}

	private static function settings() {
		$settings = wp_parse_args( (array) get_option( self::OPTION, array() ), self::defaults() );
		if ( class_exists( 'ContactPanda_Company_Profile' ) ) {
			$company = ContactPanda_Company_Profile::get();
			$map = array( 'company_name' => 'company_name', 'legal_name' => 'company_name', 'street' => 'street', 'postcode' => 'postcode', 'city' => 'city', 'country' => 'country', 'phone' => 'phone', 'email' => 'email', 'website' => 'website', 'vat_id' => 'tax_number', 'company_register' => 'company_register', 'logo_url' => 'logo_url' );
			foreach ( $map as $target => $source ) if ( ! empty( $company[ $source ] ) ) $settings[ $target ] = $company[ $source ];
		}
		return $settings;
	}

	public static function public_settings() {
		return self::settings();
	}

	public static function sanitize_settings( $input ) {
		$input = is_array( $input ) ? $input : array();
		$defaults = self::defaults();
		$current = self::settings();
		$output = array();
		$output['company_name'] = sanitize_text_field( $current['company_name'] ?: $current['legal_name'] ?: $defaults['company_name'] ); // Legacy compatibility for saved templates.
		foreach ( array( 'legal_name', 'street', 'postcode', 'city', 'country', 'phone', 'vat_id', 'company_register', 'from_name' ) as $key ) {
			$output[ $key ] = isset( $input[ $key ] ) ? sanitize_text_field( $input[ $key ] ) : $current[ $key ];
		}
		foreach ( array( 'email', 'from_email', 'reply_to' ) as $key ) {
			$output[ $key ] = isset( $input[ $key ] ) ? sanitize_email( $input[ $key ] ) : $current[ $key ];
		}
		foreach ( array( 'website', 'privacy_url', 'imprint_url', 'logo_url' ) as $key ) {
			$output[ $key ] = isset( $input[ $key ] ) ? esc_url_raw( $input[ $key ] ) : $current[ $key ];
		}
		$output['logo_id'] = isset( $input['logo_id'] ) ? absint( $input['logo_id'] ) : absint( $current['logo_id'] );
		$output['footer_text'] = isset( $input['footer_text'] ) ? wp_kses_post( $input['footer_text'] ) : '';
		foreach ( array( 'base_color', 'background_color', 'body_color', 'text_color' ) as $key ) {
			$output[ $key ] = self::sanitize_css_color( $input[ $key ] ?? '', $defaults[ $key ] );
		}
		$output['font_family'] = isset( $input['font_family'] ) ? sanitize_text_field( $input['font_family'] ) : $defaults['font_family'];
		$output['container_width'] = isset( $input['container_width'] ) ? min( 760, max( 480, absint( $input['container_width'] ) ) ) : $defaults['container_width'];
		$output['email_layout'] = isset( $input['email_layout'] ) && 'woocommerce' === sanitize_key( $input['email_layout'] ) && class_exists( 'WooCommerce' ) ? 'woocommerce' : 'contactpanda';
		$output['reminder_count'] = min( 3, max( 0, absint( $input['reminder_count'] ?? 0 ) ) );
		$output['reminder_delays'] = array(); foreach ( array_slice( (array) ( $input['reminder_delays'] ?? array() ), 0, 3 ) as $delay ) $output['reminder_delays'][] = min( 30, max( 1, absint( $delay ) ) ); $output['reminder_delays'] = array_pad( $output['reminder_delays'], 3, 7 );
		$output['reminder_subject'] = sanitize_text_field( $input['reminder_subject'] ?? $defaults['reminder_subject'] );
		$output['reminder_message'] = wp_kses_post( $input['reminder_message'] ?? $defaults['reminder_message'] );
		if ( false === strpos( $output['reminder_message'], '{confirmation_link}' ) ) {
			$output['reminder_message'] .= "\n\n{confirmation_link}";
		}
		$output['reminder_translations'] = array();
		foreach ( (array) ( $input['reminder_translations'] ?? array() ) as $locale => $translation ) {
			$locale = preg_replace( '/[^A-Za-z0-9_\-]/', '', (string) $locale );
			if ( ! $locale || ! is_array( $translation ) ) continue;
			$subject = sanitize_text_field( $translation['subject'] ?? '' );
			$message = wp_kses_post( $translation['message'] ?? '' );
			if ( '' === $subject && '' === trim( wp_strip_all_tags( $message ) ) ) continue;
			if ( false === strpos( $message, '{confirmation_link}' ) ) $message .= "\n\n{confirmation_link}";
			$output['reminder_translations'][ $locale ] = array( 'subject' => $subject ?: $output['reminder_subject'], 'message' => $message ?: $output['reminder_message'] );
		}
		$site_locale = determine_locale();
		if ( isset( $output['reminder_translations'][ $site_locale ] ) ) {
			$output['reminder_subject'] = $output['reminder_translations'][ $site_locale ]['subject'];
			$output['reminder_message'] = $output['reminder_translations'][ $site_locale ]['message'];
		}
		return $output;
	}

	public static function render_settings() {
		$settings = self::settings();
		$owner_url = admin_url( 'admin.php?page=contactpanda-settings&tab=general&general_section=company' );
		$notice = get_transient( 'contactpanda_newsletter_settings_notice_' . get_current_user_id() );
		if ( $notice ) {
			delete_transient( 'contactpanda_newsletter_settings_notice_' . get_current_user_id() );
			echo '<div class="notice notice-success is-dismissible"><p>' . esc_html( $notice ) . '</p></div>';
		}
		$bounce_active = 'bounce' === sanitize_key( wp_unslash( $_GET['email_panel'] ?? '' ) );
		$active_tab = $bounce_active ? 'bounce' : 'delivery';
		echo '<nav class="contactpanda-email-settings-tabs" data-contactpanda-settings-tabs role="tablist" aria-label="' . esc_attr__( 'Email settings', 'contactpanda' ) . '">';
		foreach ( array( 'delivery' => __( 'Delivery', 'contactpanda' ), 'bounce' => __( 'Bounce management', 'contactpanda' ), 'design' => __( 'Design', 'contactpanda' ), 'reminders' => __( 'Double opt-in extensions', 'contactpanda' ) ) as $key => $label ) echo '<button type="button" class="' . ( $active_tab === $key ? 'is-active' : '' ) . '" role="tab" aria-selected="' . ( $active_tab === $key ? 'true' : 'false' ) . '" data-contactpanda-settings-tab="' . esc_attr( $key ) . '">' . esc_html( $label ) . '</button>';
		echo '</nav><div data-contactpanda-settings-panel="delivery"' . ( $bounce_active ? ' hidden' : '' ) . '>';
		if ( has_action( 'contactpanda_render_email_delivery_settings' ) ) do_action( 'contactpanda_render_email_delivery_settings' );
		else echo '<section class="contactpanda-card contactpanda-settings-card"><h2>' . esc_html__( 'Delivery', 'contactpanda' ) . '</h2><p>' . esc_html__( 'WordPress standard settings', 'contactpanda' ) . '</p><p>' . esc_html__( 'No additional provider credentials are required.', 'contactpanda' ) . '</p></section>';
		echo '</div><div data-contactpanda-settings-panel="bounce"' . ( $bounce_active ? '' : ' hidden' ) . '>';
		if ( has_action( 'contactpanda_render_email_bounce_settings' ) ) do_action( 'contactpanda_render_email_bounce_settings' );
		else echo '<section class="contactpanda-card contactpanda-settings-card"><h2>' . esc_html__( 'Bounce management', 'contactpanda' ) . '</h2><p>ContactPanda Plus</p></section>';
		echo '</div>';
		echo '<form method="post" action="options.php" data-contactpanda-settings-panel="reminders" hidden><section class="contactpanda-card contactpanda-settings-card contactpanda-newsletter-global-settings">';
		settings_fields( 'contactpanda_newsletter' );
		// Preserve centrally owned values while saving reminder settings.
		foreach ( array( 'from_name', 'from_email', 'reply_to', 'footer_text', 'base_color', 'background_color', 'body_color', 'text_color', 'font_family', 'container_width', 'email_layout' ) as $key ) echo '<input type="hidden" name="' . esc_attr( self::OPTION ) . '[' . esc_attr( $key ) . ']" value="' . esc_attr( $settings[$key] ) . '">';
		echo '<div data-contactpanda-settings-panel="reminders" hidden><h3>' . esc_html__( 'Double opt-in reminders', 'contactpanda' ) . '</h3><p>' . esc_html__( 'Optionally remind unconfirmed newsletter subscribers. Reminders stop automatically after confirmation or expiry and contain no marketing content.', 'contactpanda' ) . '</p><div class="contactpanda-settings-grid">';
		echo '<label><span>' . esc_html__( 'Number of reminders', 'contactpanda' ) . '</span><select name="' . esc_attr( self::OPTION ) . '[reminder_count]">'; for ( $i = 0; $i <= 3; $i++ ) echo '<option value="' . esc_attr( $i ) . '"' . selected( absint( $settings['reminder_count'] ), $i, false ) . '>' . esc_html( $i ) . '</option>'; echo '</select></label>';
		/* translators: Placeholder values are replaced with the record-specific values shown in this message. */
		for ( $i = 0; $i < 3; $i++ ) echo '<label><span>' . esc_html( sprintf( __( 'Reminder %d after days', 'contactpanda' ), $i + 1 ) ) . '</span><input type="number" min="1" max="30" name="' . esc_attr( self::OPTION ) . '[reminder_delays][]" value="' . esc_attr( absint( $settings['reminder_delays'][ $i ] ?? ( $i + 1 ) * 3 ) ) . '"></label>';
		echo '</div>';
		self::render_reminder_translations( $settings );
		echo '</div>';
		submit_button( __( 'Save newsletter settings', 'contactpanda' ) );
		echo '</section></form>';
		if ( class_exists( 'ContactPanda_System_Emails' ) ) {
			echo '<div data-contactpanda-settings-panel="design" hidden>';
			ContactPanda_System_Emails::render_settings();
			echo '</div>';
		}
	}

	public static function schedule_confirmation_reminders( $verification_key, $token, $payload ) {
		$settings = self::settings(); $count = min( 3, absint( $settings['reminder_count'] ) );
		for ( $i = 0; $i < $count; $i++ ) {
			$days = min( 30, max( 1, absint( $settings['reminder_delays'][ $i ] ?? ( $i + 1 ) * 3 ) ) );
			$locale = preg_replace( '/[^A-Za-z0-9_\-]/', '', (string) ( $payload['locale'] ?? $payload['language'] ?? determine_locale() ) );
			wp_schedule_single_event( time() + $days * DAY_IN_SECONDS, 'contactpanda_newsletter_confirmation_reminder', array( sanitize_key( $verification_key ), sanitize_text_field( $token ), sanitize_email( $payload['email'] ?? '' ), sanitize_text_field( $payload['first_name'] ?? '' ), $i + 1, $locale ) );
		}
	}

	public static function confirmation_ttl( $ttl, $payload ) {
		$settings = self::settings();
		$count = min( 3, absint( $settings['reminder_count'] ) );
		if ( ! $count ) return $ttl;
		$delays = array_slice( (array) $settings['reminder_delays'], 0, $count );
		return max( absint( $ttl ), ( max( array_map( 'absint', $delays ) ) + 1 ) * DAY_IN_SECONDS );
	}

	public static function send_confirmation_reminder( $verification_key, $token, $email, $first_name, $number, $locale = '' ) {
		if ( ! get_transient( 'contactpanda_newsletter_verify_' . sanitize_key( $verification_key ) ) || ! is_email( $email ) ) return;
		$settings = self::settings();
		$locale = preg_replace( '/[^A-Za-z0-9_\-]/', '', (string) $locale );
		if ( $locale && isset( $settings['reminder_translations'][ $locale ] ) ) {
			$settings['reminder_subject'] = $settings['reminder_translations'][ $locale ]['subject'];
			$settings['reminder_message'] = $settings['reminder_translations'][ $locale ]['message'];
		}
		$link = add_query_arg( 'contactpanda_newsletter_verify', sanitize_text_field( $token ), home_url( '/' ) );
		$replace = array( '{first_name}' => esc_html( $first_name ), '{site_name}' => esc_html( wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES ) ), '{confirmation_link}' => '<a href="' . esc_url( $link ) . '">' . esc_html__( 'Confirm newsletter subscription', 'contactpanda' ) . '</a>', '{reminder_number}' => absint( $number ) );
		$subject = strtr( $settings['reminder_subject'], $replace ); $message = strtr( wpautop( $settings['reminder_message'] ), $replace );
		if ( false === strpos( $settings['reminder_message'], '{confirmation_link}' ) ) $message .= '<p>' . $replace['{confirmation_link}'] . '</p>';
		wp_mail( $email, $subject, $message, array( 'Content-Type: text/html; charset=UTF-8' ) );
	}

	public static function reminder_defaults_for_locale( $locale ) {
		if ( 0 === strpos( strtolower( $locale ), 'de' ) && false !== strpos( strtolower( $locale ), 'formal' ) ) return array( 'subject' => 'Erinnerung: Bitte bestätigen Sie Ihre Newsletter-Anmeldung bei {site_name}', 'message' => "Guten Tag {first_name},\n\nbitte bestätigen Sie Ihre Newsletter-Anmeldung über diesen Link:\n{confirmation_link}" );
		if ( 0 === strpos( strtolower( $locale ), 'de' ) ) return array( 'subject' => 'Erinnerung: Bitte bestätige deine Newsletter-Anmeldung bei {site_name}', 'message' => "Hallo {first_name},\n\nbitte bestätige deine Newsletter-Anmeldung über diesen Link:\n{confirmation_link}" );
		$switched = function_exists( 'switch_to_locale' ) && switch_to_locale( $locale );
		$texts = array( 'subject' => __( 'Reminder: confirm your newsletter subscription at {site_name}', 'contactpanda' ), 'message' => __( "Hello {first_name},\n\nplease confirm your newsletter subscription by opening this link:\n{confirmation_link}", 'contactpanda' ) );
		if ( $switched && function_exists( 'restore_previous_locale' ) ) restore_previous_locale();
		return $texts;
	}
	private static function stock_reminder_texts( $part ) {
		$english = array( 'subject' => 'Reminder: confirm your newsletter subscription at {site_name}', 'message' => "Hello {first_name},\n\nplease confirm your newsletter subscription by opening this link:\n{confirmation_link}" );
		return array( $english[$part], self::reminder_defaults_for_locale( 'de_DE' )[$part], self::reminder_defaults_for_locale( 'de_DE_formal' )[$part] );
	}

	private static function render_reminder_translations( $settings ) {
		$site_locale = determine_locale();
		$translations = (array) ( $settings['reminder_translations'] ?? array() );
		if ( ! isset( $translations[ $site_locale ] ) ) $translations[ $site_locale ] = array( 'subject' => $settings['reminder_subject'], 'message' => $settings['reminder_message'] );
		$locales = array_unique( array_merge( array( $site_locale ), get_available_languages(), array_keys( $translations ) ) );
		echo '<div class="contactpanda-reminder-translations" data-contactpanda-language-sections><label class="contactpanda-language-selector"><span>' . esc_html__( 'Content language', 'contactpanda' ) . '</span><select data-contactpanda-language-select>';
		foreach ( $locales as $locale ) echo '<option value="' . esc_attr( $locale ) . '"' . selected( $locale, $site_locale, false ) . '>' . esc_html( str_replace( '_', ' – ', $locale ) ) . '</option>';
		echo '</select></label>';
		foreach ( $locales as $locale ) {
			$translation = wp_parse_args( (array) ( $translations[ $locale ] ?? array() ), array( 'subject' => '', 'message' => '' ) );
			$defaults = self::reminder_defaults_for_locale( $locale );
			foreach ( array( 'subject', 'message' ) as $part ) if ( '' === $translation[$part] || in_array( $translation[$part], self::stock_reminder_texts( $part ), true ) ) $translation[$part] = $defaults[$part];
			echo '<section class="contactpanda-language-section" data-contactpanda-language="' . esc_attr( $locale ) . '"' . ( $locale === $site_locale ? '' : ' hidden' ) . '><div class="contactpanda-settings-grid">';
			echo '<label><span>' . esc_html__( 'Reminder subject', 'contactpanda' ) . '</span><input type="text" name="' . esc_attr( self::OPTION ) . '[reminder_translations][' . esc_attr( $locale ) . '][subject]" value="' . esc_attr( $translation['subject'] ) . '"></label>';
			echo '<label class="contactpanda-reminder-message"><span>' . esc_html__( 'Reminder email text', 'contactpanda' ) . '</span><textarea class="large-text" rows="9" name="' . esc_attr( self::OPTION ) . '[reminder_translations][' . esc_attr( $locale ) . '][message]">' . esc_textarea( $translation['message'] ) . '</textarea><small>' . esc_html__( 'Available placeholders: {first_name}, {site_name}, {confirmation_link}. The confirmation link is required and is restored automatically if it is missing.', 'contactpanda' ) . '</small></label></div></section>';
		}
		echo '<input type="hidden" name="' . esc_attr( self::OPTION ) . '[reminder_subject]" value="' . esc_attr( $settings['reminder_subject'] ) . '"><input type="hidden" name="' . esc_attr( self::OPTION ) . '[reminder_message]" value="' . esc_attr( $settings['reminder_message'] ) . '"></div>';
	}

	private static function settings_field( $key, $label, $settings, $type = 'text', $extra = '' ) {
		echo '<label><span>' . esc_html( $label ) . '</span><input type="' . esc_attr( $type ) . '" name="' . esc_attr( self::OPTION ) . '[' . esc_attr( $key ) . ']" value="' . esc_attr( $settings[ $key ] ) . '"' . $extra . '></label>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- fixed numeric attributes only.
	}

	private static function settings_color_field( $key, $label, $settings ) {
		$value = self::sanitize_css_color( $settings[ $key ] ?? '', '#ffffff' );
		$native_value = sanitize_hex_color( $value ) ?: '#ffffff';
		echo '<label class="contactpanda-settings-color-field"><span>' . esc_html( $label ) . '</span><input type="color" data-contactpanda-color-value="' . esc_attr( $value ) . '" name="' . esc_attr( self::OPTION ) . '[' . esc_attr( $key ) . ']" value="' . esc_attr( $native_value ) . '"></label>';
	}

	private static function settings_font_field( $settings ) {
		$current = sanitize_text_field( $settings['font_family'] ?? '' );
		$fonts = array(
			'Arial, sans-serif'                                      => 'Arial',
			'Helvetica, Arial, sans-serif'                           => 'Helvetica',
			'Verdana, Geneva, sans-serif'                            => 'Verdana',
			'Tahoma, Geneva, sans-serif'                             => 'Tahoma',
			'"Trebuchet MS", Arial, sans-serif'                      => 'Trebuchet MS',
			'Georgia, "Times New Roman", serif'                      => 'Georgia',
			'"Times New Roman", Times, serif'                        => 'Times New Roman',
			'-apple-system, BlinkMacSystemFont, "Segoe UI", sans-serif' => __( 'System font', 'contactpanda' ),
		);
		if ( $current && ! isset( $fonts[ $current ] ) ) {
			/* translators: Placeholder values are replaced with the record-specific values shown in this message. */
			$fonts[ $current ] = sprintf( __( 'Previously saved: %s', 'contactpanda' ), $current );
		}
		echo '<label><span>' . esc_html__( 'Font family', 'contactpanda' ) . '</span><select name="' . esc_attr( self::OPTION ) . '[font_family]">';
		foreach ( $fonts as $value => $label ) {
			echo '<option value="' . esc_attr( $value ) . '"' . selected( $current, $value, false ) . '>' . esc_html( $label ) . '</option>';
		}
		echo '</select></label>';
	}

	public static function import_woocommerce_style() {
		if ( ! current_user_can( self::capability() ) ) {
			wp_die( esc_html__( 'You do not have permission.', 'contactpanda' ) );
		}
		check_admin_referer( 'contactpanda_import_woocommerce_email_style' );
		$settings = self::settings();
		$map = array(
			'from_name'        => 'woocommerce_email_from_name',
			'from_email'       => 'woocommerce_email_from_address',
			'logo_url'         => 'woocommerce_email_header_image',
			'base_color'       => 'woocommerce_email_base_color',
			'background_color' => 'woocommerce_email_background_color',
			'body_color'       => 'woocommerce_email_body_background_color',
			'text_color'       => 'woocommerce_email_text_color',
			'footer_text'      => 'woocommerce_email_footer_text',
			'font_family'      => 'woocommerce_email_font_family',
		);
		foreach ( $map as $contactpanda_key => $woocommerce_key ) {
			$value = get_option( $woocommerce_key, '' );
			if ( '' !== $value ) {
				if ( 'logo_url' === $contactpanda_key && is_numeric( $value ) ) {
					$settings['logo_id'] = absint( $value );
					$value = wp_get_attachment_url( absint( $value ) ) ?: '';
				}
				$settings[ $contactpanda_key ] = $value;
			}
		}
		update_option( self::OPTION, self::sanitize_settings( $settings ), false );
		set_transient( 'contactpanda_newsletter_settings_notice_' . get_current_user_id(), __( 'The WooCommerce email style was copied to ContactPanda.', 'contactpanda' ), MINUTE_IN_SECONDS );
		wp_safe_redirect( admin_url( 'admin.php?page=contactpanda-settings&tab=newsletter' ) );
		exit;
	}

	public static function menu() {
		add_submenu_page(
			'contactpanda',
			__( 'Emails & Templates', 'contactpanda' ),
			__( 'Emails & Templates', 'contactpanda' ),
			self::capability(),
			'contactpanda-newsletters',
			array( __CLASS__, 'render_page' )
		);
	}

	public static function assets( $hook ) {
		$is_editor = 'contactpanda_page_contactpanda-newsletters' === $hook;
		$is_settings = 'contactpanda_page_contactpanda-settings' === $hook && isset( $_GET['tab'] ) && 'newsletter' === sanitize_key( wp_unslash( $_GET['tab'] ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- asset routing only.
		if ( ! $is_editor && ! $is_settings ) {
			return;
		}
		wp_enqueue_style( 'contactpanda', CONTACTPANDA_URL . 'assets/contactpanda-admin.css', array(), CONTACTPANDA_ASSET_VERSION );
		wp_enqueue_media();
		if ( $is_editor ) {
			wp_enqueue_editor();
		}
		wp_enqueue_script( 'panda-rich-text', CONTACTPANDA_URL . 'assets/panda-rich-text.js', array(), CONTACTPANDA_VERSION, true );
		wp_enqueue_script( 'contactpanda-newsletters', CONTACTPANDA_URL . 'assets/contactpanda-newsletters.js', array( 'panda-rich-text' ), CONTACTPANDA_ASSET_VERSION, true );
		wp_localize_script(
			'contactpanda-newsletters',
			'CONTACTPANDA_NEWSLETTER',
			array(
				'ajaxUrl' => admin_url( 'admin-ajax.php' ),
				'nonce'   => wp_create_nonce( self::NONCE_ACTION ),
				'woocommerce' => class_exists( 'WooCommerce' ),
				'events' => (bool) apply_filters( 'contactpanda_events_available', false ),
				'productFilters' => $is_editor ? self::product_filters() : array( 'categories' => array(), 'producers' => array(), 'products' => array() ),
				'eventFilters' => $is_editor ? self::event_filters() : array(),
				'postFilters' => $is_editor ? self::post_filters() : array( 'categories' => array(), 'posts' => array() ),
				'footerHtml' => self::render_footer( self::settings() ),
				'logoUrl' => self::settings()['logo_url'],
				'themeColors' => self::theme_colors(),
				'i18n'    => array(
					'heading'       => __( 'Heading', 'contactpanda' ),
					'text'          => __( 'Text', 'contactpanda' ),
					'hero'          => __( 'Hero', 'contactpanda' ),
					'social'        => __( 'Social media', 'contactpanda' ),
					'image'         => __( 'Image', 'contactpanda' ),
					'video'         => __( 'Video', 'contactpanda' ),
					'gallery'       => __( 'Image gallery', 'contactpanda' ),
					'columns'       => __( 'Columns', 'contactpanda' ),
					'button'        => __( 'Button', 'contactpanda' ),
					'phone_button'  => __( 'Phone button', 'contactpanda' ),
					'email_button'  => __( 'Email button', 'contactpanda' ),
					'whatsapp_button' => __( 'WhatsApp button', 'contactpanda' ),
					'divider'       => __( 'Divider', 'contactpanda' ),
					'spacer'        => __( 'Spacer', 'contactpanda' ),
					'heroHeading'   => __( 'Hero heading', 'contactpanda' ),
					'heroText'      => __( 'Hero text', 'contactpanda' ),
					'overlayColor'  => __( 'Overlay color', 'contactpanda' ),
					'overlayOpacity'=> __( 'Overlay opacity', 'contactpanda' ),
					'socialLabel'   => __( 'Introductory text', 'contactpanda' ),
					'iconColor'     => __( 'Icon color', 'contactpanda' ),
					'website'       => __( 'Website', 'contactpanda' ),
					'facebook'      => __( 'Facebook', 'contactpanda' ),
					'instagram'     => __( 'Instagram', 'contactpanda' ),
					'linkedin'      => __( 'LinkedIn', 'contactpanda' ),
					'x'             => __( 'X (formerly Twitter)', 'contactpanda' ),
					'whatsapp'      => __( 'WhatsApp', 'contactpanda' ),
					'email'         => __( 'Email', 'contactpanda' ),
					'youtube'       => __( 'YouTube', 'contactpanda' ),
					'tiktok'        => __( 'TikTok', 'contactpanda' ),
					'alternativeText'=> __( 'Alternative text', 'contactpanda' ),
					'videoUrl'      => __( 'YouTube, Vimeo, or video URL', 'contactpanda' ),
					'videoThumbnail'=> __( 'Preview image URL', 'contactpanda' ),
					'videoTitle'    => __( 'Video title', 'contactpanda' ),
					'videoButton'   => __( 'Button text', 'contactpanda' ),
					'choosePreview' => __( 'Choose preview image', 'contactpanda' ),
					'galleryImages' => __( 'Gallery images', 'contactpanda' ),
					'chooseGallery' => __( 'Choose up to six images', 'contactpanda' ),
					'galleryColumns'=> __( 'Columns', 'contactpanda' ),
					'desktopColumns'=> __( 'Desktop columns', 'contactpanda' ),
					'tabletColumns' => __( 'Tablet columns', 'contactpanda' ),
					'mobileColumns' => __( 'Mobile columns', 'contactpanda' ),
					'galleryLayout' => __( 'Gallery layout', 'contactpanda' ),
					'grid'          => __( 'Grid', 'contactpanda' ),
					'masonry'       => __( 'Masonry', 'contactpanda' ),
					'imageFormat'   => __( 'Image format', 'contactpanda' ),
					'fixedFormat'   => __( 'Fixed format', 'contactpanda' ),
					'originalFormat'=> __( 'Original proportions', 'contactpanda' ),
					'galleryEmpty'  => __( 'Choose images for this gallery.', 'contactpanda' ),
					'galleryLimit'  => __( 'You can select up to six images.', 'contactpanda' ),
					'addImage'      => __( 'Add image', 'contactpanda' ),
					'edit'          => __( 'Edit', 'contactpanda' ),
					'chooseImage'   => __( 'Choose image', 'contactpanda' ),
					'useImage'      => __( 'Use image', 'contactpanda' ),
					'captionSettings'=> __( 'Caption', 'contactpanda' ),
					'caption'       => __( 'Caption text', 'contactpanda' ),
					'captionPosition'=> __( 'Caption position', 'contactpanda' ),
					'captionBackground'=> __( 'Caption background', 'contactpanda' ),
					'belowImage'    => __( 'Below the image', 'contactpanda' ),
					'iconBackground'=> __( 'Icon background', 'contactpanda' ),
					'borderColor'   => __( 'Border color', 'contactpanda' ),
					'borderRadius'  => __( 'Corner radius', 'contactpanda' ),
					'showButton'    => __( 'Show button', 'contactpanda' ),
					'imageFit'      => __( 'Image fit', 'contactpanda' ),
					'cover'         => __( 'Fill area (crop)', 'contactpanda' ),
					'contain'       => __( 'Show complete image', 'contactpanda' ),
					'lineStyle'     => __( 'Line style', 'contactpanda' ),
					'solid'         => __( 'Solid', 'contactpanda' ),
					'double'        => __( 'Double', 'contactpanda' ),
					'dotted'        => __( 'Dotted', 'contactpanda' ),
					'lineWidth'     => __( 'Line width', 'contactpanda' ),
					'lineColor'     => __( 'Line color', 'contactpanda' ),
					'fontSize'      => __( 'Font size', 'contactpanda' ),
					'fontWeight'    => __( 'Font weight', 'contactpanda' ),
					'normal'        => __( 'Normal', 'contactpanda' ),
					'semibold'      => __( 'Semi-bold', 'contactpanda' ),
					'bold'          => __( 'Bold', 'contactpanda' ),
					'providerBadge' => __( 'Show provider logo', 'contactpanda' ),
					'badgePosition' => __( 'Provider logo position', 'contactpanda' ),
					'phoneNumber'   => __( 'Phone number', 'contactpanda' ),
					'emailAddress'  => __( 'Email address', 'contactpanda' ),
					'prefilledMessage'=> __( 'Prefilled WhatsApp message', 'contactpanda' ),
					'dropBlockHere' => __( 'Drag a block into this column.', 'contactpanda' ),
					'columnsHint'   => __( 'Drag any content block from the left into a column. Existing blocks can also be moved between columns.', 'contactpanda' ),
					'removeColumnContent'=> __( 'The removed column contains blocks. Remove this column and its content?', 'contactpanda' ),
					'buttonLabel'   => __( 'Label', 'contactpanda' ),
					'targetUrl'     => __( 'Target URL', 'contactpanda' ),
					'imageLink'     => __( 'Image link (optional)', 'contactpanda' ),
					'spacerHeight'  => __( 'Height in pixels', 'contactpanda' ),
					'dividerNote'   => __( 'A subtle divider line is inserted.', 'contactpanda' ),
					'moveUp'        => __( 'Move up', 'contactpanda' ),
					'moveDown'      => __( 'Move down', 'contactpanda' ),
					'remove'        => __( 'Remove', 'contactpanda' ),
					'previewFailed' => __( 'The preview could not be created.', 'contactpanda' ),
					'testFailed'    => __( 'The test email could not be sent.', 'contactpanda' ),
					'sending'       => __( 'Sending test email…', 'contactpanda' ),
					'confirmArchive'=> __( 'Archive this template?', 'contactpanda' ),
					'chooseImage'    => __( 'Choose image', 'contactpanda' ),
					'useImage'       => __( 'Use this image', 'contactpanda' ),
					'editBlock'      => __( 'Edit block', 'contactpanda' ),
					'duplicate'      => __( 'Duplicate', 'contactpanda' ),
					'dragHint'       => __( 'Drag blocks here or double-click a block on the left.', 'contactpanda' ),
					'blockSettings'  => __( 'Block settings', 'contactpanda' ),
					'selectBlock'    => __( 'Select a block in the email to edit it.', 'contactpanda' ),
					'content'        => __( 'Content', 'contactpanda' ),
					'alignment'      => __( 'Alignment', 'contactpanda' ),
					'left'           => __( 'Left', 'contactpanda' ),
					'center'         => __( 'Center', 'contactpanda' ),
					'right'          => __( 'Right', 'contactpanda' ),
					'width'          => __( 'Width in percent', 'contactpanda' ),
					'openMedia'      => __( 'Select from media library', 'contactpanda' ),
					'products'       => __( 'Products', 'contactpanda' ),
					'events'         => __( 'Events', 'contactpanda' ),
					'posts'          => __( 'Posts', 'contactpanda' ),
					'productSource'  => __( 'Product selection', 'contactpanda' ),
					'latestProducts' => __( 'Latest products', 'contactpanda' ),
					'category'       => __( 'Category', 'contactpanda' ),
					'producer'       => __( 'Producer / brand', 'contactpanda' ),
					'featured'       => __( 'Featured products', 'contactpanda' ),
					'onSale'         => __( 'Products on sale', 'contactpanda' ),
					'manual'         => __( 'Select products manually', 'contactpanda' ),
					'manualPostsChoice' => __( 'Select posts manually', 'contactpanda' ),
					'productCount'   => __( 'Number of products', 'contactpanda' ),
					'eventCount'     => __( 'Number of events', 'contactpanda' ),
					'postCount'      => __( 'Number of posts', 'contactpanda' ),
					'contentType'    => __( 'Content type', 'contactpanda' ),
					'productCategory'=> __( 'Product category', 'contactpanda' ),
					'producerType'   => __( 'Producer field', 'contactpanda' ),
					'producerValue'  => __( 'Producer', 'contactpanda' ),
					'manualProducts' => __( 'Products', 'contactpanda' ),
					'productsUnavailable' => __( 'WooCommerce is currently unavailable.', 'contactpanda' ),
					'noProducts'     => __( 'No matching products were found.', 'contactpanda' ),
					'loadingProducts'=> __( 'Loading products…', 'contactpanda' ),
					'widthUnit'      => __( 'Width unit', 'contactpanda' ),
					'percent'        => __( 'Percent', 'contactpanda' ),
					'pixels'         => __( 'Pixels', 'contactpanda' ),
					'insertLink'     => __( 'Insert link', 'contactpanda' ),
					'eventsBlock'    => __( 'Events', 'contactpanda' ),
					'footer'         => __( 'Footer', 'contactpanda' ),
					'backgroundColor'=> __( 'Background color', 'contactpanda' ),
					'textColor'      => __( 'Text color', 'contactpanda' ),
					'borderColor'    => __( 'Border color', 'contactpanda' ),
					'headingLevel'   => __( 'Heading level', 'contactpanda' ),
					'columns'        => __( 'Columns', 'contactpanda' ),
					'selectEvents'   => __( 'Select events', 'contactpanda' ),
					'eventSource'    => __( 'Event selection', 'contactpanda' ),
					'upcomingEvents' => __( 'Upcoming events', 'contactpanda' ),
					'currentEvents'  => __( 'Current events', 'contactpanda' ),
					'pastEvents'     => __( 'Past events', 'contactpanda' ),
					'allEvents'      => __( 'All events', 'contactpanda' ),
					'featuredEvents' => __( 'Featured events', 'contactpanda' ),
					'onlyFeatured'   => __( 'Only featured events', 'contactpanda' ),
					'eventCategory'  => __( 'Event category', 'contactpanda' ),
					'all'            => __( 'All', 'contactpanda' ),
					'eventOrder'     => __( 'Sorting', 'contactpanda' ),
					'eventNewest'    => __( 'Newest first', 'contactpanda' ),
					'eventOldest'    => __( 'Oldest first', 'contactpanda' ),
					'eventImageMode' => __( 'Image display', 'contactpanda' ),
					'cover'          => __( 'Cover', 'contactpanda' ),
					'contain'        => __( 'Contain', 'contactpanda' ),
					'showEventImage' => __( 'Show image', 'contactpanda' ),
					'showEventDate' => __( 'Show date', 'contactpanda' ),
					'showEventLocation' => __( 'Show location', 'contactpanda' ),
					'textAlignment' => __( 'Text alignment', 'contactpanda' ),
					'postsBlock'      => __( 'Posts', 'contactpanda' ),
					'postSource'      => __( 'Post selection', 'contactpanda' ),
					'latestPosts'     => __( 'Latest posts', 'contactpanda' ),
					'postCategory'    => __( 'Post category', 'contactpanda' ),
					'manualPosts'     => __( 'Select posts manually', 'contactpanda' ),
					'displayedContent'=> __( 'Displayed content', 'contactpanda' ),
					'showImage'       => __( 'Image', 'contactpanda' ),
					'showTitle'       => __( 'Title', 'contactpanda' ),
					'showExcerpt'     => __( 'Excerpt', 'contactpanda' ),
					'atLeastOneContent' => __( 'At least one content item must remain enabled.', 'contactpanda' ),
					'cropCustom' => __( 'Custom ratio', 'contactpanda' ),
					'cropRatio' => __( 'Width:height (e.g. 5:4)', 'contactpanda' ),
					'cropX' => __( 'Horizontal position', 'contactpanda' ),
					'cropY' => __( 'Vertical position', 'contactpanda' ),
					'cropZoom' => __( 'Image zoom', 'contactpanda' ),
					'imageRatio'      => __( 'Image format', 'contactpanda' ),
					'ratioSquare'     => __( 'Square (1:1)', 'contactpanda' ),
					'ratioPortrait'   => __( 'Portrait (4:5)', 'contactpanda' ),
					'ratioLandscape'  => __( 'Landscape (4:3)', 'contactpanda' ),
					'showPrice'       => __( 'Show price', 'contactpanda' ),
					'showCategories'  => __( 'Show categories', 'contactpanda' ),
					'extraProductField' => __( 'Additional product field', 'contactpanda' ),
					'searchProducts' => __( 'Search products', 'contactpanda' ),
					'noneSelectedField' => __( 'None', 'contactpanda' ),
					'showBrands'      => __( 'Show producer / brand', 'contactpanda' ),
					'fullWidth'       => __( 'Full width', 'contactpanda' ),
					'uppercase'       => __( 'Uppercase text', 'contactpanda' ),
					'yes'             => __( 'Yes', 'contactpanda' ),
					'no'              => __( 'No', 'contactpanda' ),
					'fixedFooter'     => __( 'The footer is fixed and can be changed under Settings.', 'contactpanda' ),
					'contentTab'      => __( 'Content', 'contactpanda' ),
					'designTab'       => __( 'Design', 'contactpanda' ),
					'padding'         => __( 'Padding', 'contactpanda' ),
					'margin'          => __( 'Margin', 'contactpanda' ),
					'cornerRadius'    => __( 'Corner rounding', 'contactpanda' ),
					'linkValues'      => __( 'Link all values', 'contactpanda' ),
					'top'             => __( 'Top', 'contactpanda' ),
					'rightSide'       => __( 'Right', 'contactpanda' ),
					'bottom'          => __( 'Bottom', 'contactpanda' ),
					'leftSide'        => __( 'Left', 'contactpanda' ),
					'topLeft'         => __( 'Top left', 'contactpanda' ),
					'topRight'        => __( 'Top right', 'contactpanda' ),
					'bottomRight'     => __( 'Bottom right', 'contactpanda' ),
					'bottomLeft'      => __( 'Bottom left', 'contactpanda' ),
					'unit'            => __( 'Unit', 'contactpanda' ),
				),
			)
		);
	}

	public static function detected_theme_colors() {
		$colors = array();
		$sources = array( get_theme_mods(), get_option( 'fusion_options', array() ) );
		$walk = static function ( $value ) use ( &$colors, &$walk ) {
			if ( is_array( $value ) ) { foreach ( $value as $item ) $walk( $item ); return; }
			if ( is_string( $value ) && preg_match_all( '/#[0-9a-fA-F]{6}\b/', $value, $matches ) ) foreach ( $matches[0] as $color ) $colors[] = strtolower( $color );
		};
		foreach ( $sources as $source ) $walk( $source );
		return array_slice( array_values( array_unique( array_filter( array_map( 'sanitize_hex_color', $colors ) ) ) ), 0, 16 );
	}

	public static function theme_colors() {
		$settings = self::settings();
		$colors = array( $settings['base_color'], $settings['background_color'], $settings['body_color'], $settings['text_color'] );
		$colors = array_merge( $colors, self::detected_theme_colors() );
		return array_slice( array_values( array_unique( array_filter( array_map( 'sanitize_hex_color', $colors ) ) ) ), 0, 16 );
	}

	private static function event_filters() {
		if ( ! apply_filters( 'contactpanda_events_available', false ) ) return array( 'events' => array(), 'categories' => array() );
		$posts = get_posts( array( 'post_type' => 'tribe_events', 'post_status' => 'publish', 'posts_per_page' => 200, 'meta_key' => '_EventStartDate', 'orderby' => 'meta_value', 'order' => 'DESC' ) ); // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- bounded editor lookup.
		$events = array_map( static function ( $post ) {
			$term_ids = wp_get_post_terms( $post->ID, 'tribe_events_cat', array( 'fields' => 'ids' ) );
			$start = (string) get_post_meta( $post->ID, '_EventStartDate', true );
			$end = (string) get_post_meta( $post->ID, '_EventEndDate', true );
			return array(
				'id' => (int) $post->ID, 'name' => html_entity_decode( get_the_title( $post ), ENT_QUOTES | ENT_HTML5, 'UTF-8' ),
				'image' => get_the_post_thumbnail_url( $post, 'large' ) ?: '',
				'start' => $start, 'end' => $end,
				'location' => function_exists( 'tribe_get_venue' ) ? (string) tribe_get_venue( $post->ID ) : '',
				'featured' => '1' === (string) get_post_meta( $post->ID, '_tribe_featured', true ),
				'term_ids' => is_wp_error( $term_ids ) ? array() : array_map( 'intval', $term_ids ),
			);
		}, $posts );
		$terms = get_terms( array( 'taxonomy' => 'tribe_events_cat', 'hide_empty' => true, 'number' => 200 ) );
		return array(
			'events' => $events,
			'categories' => is_wp_error( $terms ) ? array() : array_map( static function ( $term ) { return array( 'id' => (int) $term->term_id, 'name' => $term->name ); }, $terms ),
		);
	}

	private static function post_filters() {
		$types = get_post_types( array( 'public' => true, 'show_ui' => true ), 'objects' );
		foreach ( array( 'attachment', 'product', 'tribe_events' ) as $excluded_type ) {
			unset( $types[ $excluded_type ] );
		}
		$output = array();
		foreach ( $types as $type => $object ) {
			$taxonomy = '';
			$taxonomies = get_object_taxonomies( $type, 'objects' );
			if ( isset( $taxonomies['category'] ) && ! empty( $taxonomies['category']->public ) ) {
				$taxonomy = 'category';
			} else {
				foreach ( $taxonomies as $taxonomy_name => $taxonomy_object ) {
					if ( 'post_format' !== $taxonomy_name && ! empty( $taxonomy_object->public ) && ! empty( $taxonomy_object->show_ui ) ) {
						$taxonomy = $taxonomy_name;
						break;
					}
				}
			}
			$terms = $taxonomy ? get_terms( array( 'taxonomy' => $taxonomy, 'hide_empty' => true, 'number' => 200 ) ) : array();
			$posts = get_posts( array( 'post_type' => $type, 'post_status' => 'publish', 'posts_per_page' => 200, 'orderby' => 'date', 'order' => 'DESC' ) );
			$output[] = array(
				'id'         => $type,
				'name'       => $object->labels->name,
				'taxonomy'   => $taxonomy,
				'categories' => is_wp_error( $terms ) ? array() : array_map( static function ( $term ) { return array( 'id' => (int) $term->term_id, 'name' => $term->name ); }, $terms ),
				'posts'      => array_map( static function ( $post ) use ( $taxonomy ) { $term_ids = $taxonomy ? wp_get_post_terms( $post->ID, $taxonomy, array( 'fields' => 'ids' ) ) : array(); return array( 'id' => (int) $post->ID, 'name' => html_entity_decode( get_the_title( $post ), ENT_QUOTES | ENT_HTML5, 'UTF-8' ), 'image' => get_the_post_thumbnail_url( $post, 'medium' ) ?: '', 'excerpt' => wp_trim_words( wp_strip_all_tags( get_the_excerpt( $post ) ), 24 ), 'term_ids' => is_wp_error( $term_ids ) ? array() : array_map( 'intval', $term_ids ) ); }, $posts ),
			);
		}
		return array( 'types' => $output );
	}

	private static function preferred_post_taxonomy( $post_type ) {
		$taxonomies = get_object_taxonomies( $post_type, 'objects' );
		if ( isset( $taxonomies['category'] ) && ! empty( $taxonomies['category']->public ) ) {
			return 'category';
		}
		foreach ( $taxonomies as $taxonomy_name => $taxonomy_object ) {
			if ( 'post_format' !== $taxonomy_name && ! empty( $taxonomy_object->public ) && ! empty( $taxonomy_object->show_ui ) ) {
				return $taxonomy_name;
			}
		}
		return '';
	}

	private static function product_fields() {
		$fields = array();
		foreach ( wc_get_attribute_taxonomies() as $attribute ) {
			$fields[ wc_attribute_taxonomy_name( $attribute->attribute_name ) ] = $attribute->attribute_label ?: $attribute->attribute_name;
		}
		// AJAX and scheduled sends can run before the optional provider hooks are registered.
		$provider_fields = apply_filters( 'pandawoo_pro_dynamic_fields', array() );
		if ( ! isset( $provider_fields['product.provider.attribution'] ) && function_exists( 'pandawoo_suite_load_module' ) && pandawoo_suite_load_module( 'contributors' ) && is_callable( array( 'PandaWoo_Pro_Contributors', 'dynamic_fields' ) ) ) {
			$provider_fields = PandaWoo_Pro_Contributors::dynamic_fields( $provider_fields );
		}
		foreach ( array( 'product.provider.attribution', 'product.provider.company', 'product.provider.website' ) as $key ) {
			if ( isset( $provider_fields[ $key ] ) ) $fields[ $key ] = $provider_fields[ $key ];
		}
		foreach ( get_registered_meta_keys( 'post', 'product' ) as $key => $meta ) {
			if ( ! empty( $meta['show_in_rest'] ) && ! is_protected_meta( $key, 'post' ) && in_array( $meta['type'], array( 'string', 'integer', 'number' ), true ) ) $fields[ 'meta.' . $key ] = ! empty( $meta['label'] ) ? $meta['label'] : $key;
		}
		return $fields;
	}

	private static function product_field_text( $product, $key ) {
		$fields = self::product_fields();
		if ( ! $key || ! isset( $fields[ $key ] ) ) return '';
		if ( 0 === strpos( $key, 'meta.' ) ) {
			$meta_key = substr( $key, 5 );
			// PandaWoo exposes public virtual fields through the WordPress metadata API.
			$value = 0 === strpos( $meta_key, 'pandawoo_' ) ? get_post_meta( $product->get_id(), $meta_key, true ) : $product->get_meta( $meta_key, true );
			$text = is_scalar( $value ) ? trim( html_entity_decode( wp_strip_all_tags( (string) $value ), ENT_QUOTES | ENT_HTML5, 'UTF-8' ) ) : '';
			return '' !== $text ? $fields[ $key ] . ': ' . $text : '';
		}
		if ( 0 === strpos( $key, 'pa_' ) ) {
			$value = $product->get_attribute( $key );
			return '' === $value ? '' : wc_attribute_label( $key ) . ': ' . $value;
		}
		$context = array( 'product_id' => $product->get_id() );
		$value = apply_filters( 'pandawoo_pro_dynamic_value', '', $key, $context );
		if ( '' === $value && 0 === strpos( $key, 'product.provider.' ) && ! has_filter( 'pandawoo_pro_dynamic_value', array( 'PandaWoo_Pro_Contributors', 'dynamic_value' ) ) && is_callable( array( 'PandaWoo_Pro_Contributors', 'dynamic_value' ) ) ) {
			$value = PandaWoo_Pro_Contributors::dynamic_value( '', $key, $context );
		}
		return trim( html_entity_decode( wp_strip_all_tags( (string) $value ), ENT_QUOTES, 'UTF-8' ) );
	}

	public static function product_choices() {
		check_ajax_referer( self::ajax_nonce_action(), 'nonce' );
		$args = array( 'post_type' => 'product', 'post_status' => 'publish', 'posts_per_page' => 40, 'orderby' => 'title', 'order' => 'ASC', 'no_found_rows' => true, 'update_post_meta_cache' => false, 'update_post_term_cache' => false );
		$args['s'] = sanitize_text_field( wp_unslash( $_POST['search'] ?? '' ) );
		$selected = array_slice( wp_parse_id_list( wp_unslash( $_POST['selected'] ?? '' ) ), 0, 6 );
		$posts = get_posts( $args );
		if ( $selected ) {
			unset( $args['s'] );
			$args['post__in'] = $selected;
			$posts = array_merge( get_posts( $args ), $posts );
		}
		$result = array();
		foreach ( $posts as $post ) $result[ $post->ID ] = array( 'id' => $post->ID, 'name' => html_entity_decode( get_the_title( $post ), ENT_QUOTES | ENT_HTML5, 'UTF-8' ) );
		wp_send_json_success( array_values( $result ) );
	}

	private static function product_filters() {
		if ( ! class_exists( 'WooCommerce' ) ) {
			return array( 'categories' => array(), 'producers' => array(), 'products' => array() );
		}
		$categories = array();
		$category_terms = get_terms( array( 'taxonomy' => 'product_cat', 'hide_empty' => true, 'number' => 200 ) );
		if ( ! is_wp_error( $category_terms ) ) {
			foreach ( $category_terms as $term ) {
				$categories[] = array( 'id' => absint( $term->term_id ), 'name' => $term->name );
			}
		}
		$producers = array();
		$preferred = array( 'product_brand', 'pa_produzent', 'pa_hersteller', 'pwb-brand', 'yith_product_brand', 'berocket_brand' );
		foreach ( get_object_taxonomies( 'product', 'objects' ) as $taxonomy => $object ) {
			if ( in_array( $taxonomy, array( 'product_cat', 'product_tag', 'product_type', 'product_visibility', 'product_shipping_class' ), true ) ) {
				continue;
			}
			if ( ! in_array( $taxonomy, $preferred, true ) && 0 !== strpos( $taxonomy, 'pa_' ) ) {
				continue;
			}
			$terms = get_terms( array( 'taxonomy' => $taxonomy, 'hide_empty' => true, 'number' => 200 ) );
			if ( is_wp_error( $terms ) || ! $terms ) {
				continue;
			}
			$producers[] = array(
				'taxonomy' => $taxonomy,
				'label'    => $object->labels->singular_name ?: $object->label,
				'terms'    => array_map( static function ( $term ) { return array( 'id' => absint( $term->term_id ), 'name' => $term->name ); }, $terms ),
			);
		}
		return array( 'categories' => $categories, 'producers' => $producers, 'fields' => self::product_fields() );
	}

	public static function render_page() {
		if ( ! current_user_can( self::capability() ) ) {
			wp_die( esc_html__( 'You do not have permission to manage email templates.', 'contactpanda' ) );
		}
		$installed = ContactPanda_Newsletter_Schema::install();
		if ( is_wp_error( $installed ) ) {
			wp_die( esc_html( $installed->get_error_message() ) );
		}
		$action = isset( $_GET['action'] ) ? sanitize_key( wp_unslash( $_GET['action'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- display-only route.
		if ( in_array( $action, array( 'new', 'edit' ), true ) ) {
			self::render_editor();
			return;
		}
		if ( 'view' === $action ) {
			self::render_template_preview();
			return;
		}
		self::render_list();
	}

	private static function render_list() {
		global $wpdb;
		$table = ContactPanda_Newsletter_Schema::table_names()['templates'];
		$search = isset( $_GET['s'] ) ? sanitize_text_field( wp_unslash( $_GET['s'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only filter.
		$status_filter = isset( $_GET['template_status'] ) ? sanitize_key( wp_unslash( $_GET['template_status'] ) ) : 'all'; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only filter.
		$list_view = isset( $_GET['template_view'] ) && 'gallery' === sanitize_key( wp_unslash( $_GET['template_view'] ) ) ? 'gallery' : 'mine'; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only filter.
		$date_filter = isset( $_GET['template_date'] ) ? sanitize_key( wp_unslash( $_GET['template_date'] ) ) : 'all'; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only filter.
		$orderby = isset( $_GET['orderby'] ) ? sanitize_key( wp_unslash( $_GET['orderby'] ) ) : 'updated_at'; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only filter.
		$order = isset( $_GET['order'] ) && 'asc' === strtolower( sanitize_text_field( wp_unslash( $_GET['order'] ) ) ) ? 'ASC' : 'DESC'; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only filter.
		$page = max( 1, isset( $_GET['paged'] ) ? absint( $_GET['paged'] ) : 1 ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only pagination.
		$per_page = 20;
		$where = "WHERE status " . ( 'gallery' === $list_view ? "= 'template'" : "NOT IN ('deleted','template')" );
		$params = array( $table );
		if ( '' !== $search ) {
			$where .= ' AND (name LIKE %s OR subject LIKE %s)';
			$like = '%' . $wpdb->esc_like( $search ) . '%';
			$params = array_merge( $params, array( $like, $like ) );
		}
		if ( in_array( $status_filter, array( 'draft', 'published', 'archived' ), true ) ) { $where .= ' AND status=%s'; $params[] = $status_filter; }
		if ( 'sent' === $status_filter ) { $where .= " AND id IN (SELECT template_id FROM %i WHERE sent_count > 0 OR status IN ('sent','completed'))"; $params[] = ContactPanda_Newsletter_Schema::table_names()['campaigns']; }
		if ( 'planned' === $status_filter ) { $where .= " AND id IN (SELECT template_id FROM %i WHERE sent_count = 0 AND status IN ('scheduled','planned'))"; $params[] = ContactPanda_Newsletter_Schema::table_names()['campaigns']; }
		if ( 'this_month' === $date_filter ) { $where .= ' AND created_at >= %s'; $params[] = gmdate( 'Y-m-01 00:00:00', current_time( 'timestamp', true ) ); }
		elseif ( 'last_month' === $date_filter ) { $where .= ' AND created_at >= %s AND created_at < %s'; $params[] = gmdate( 'Y-m-01 00:00:00', strtotime( 'first day of last month', current_time( 'timestamp', true ) ) ); $params[] = gmdate( 'Y-m-01 00:00:00', current_time( 'timestamp', true ) ); }
		elseif ( 'this_year' === $date_filter ) { $where .= ' AND created_at >= %s'; $params[] = gmdate( 'Y-01-01 00:00:00', current_time( 'timestamp', true ) ); }
		$allowed_orderby = array( 'name', 'created_at', 'updated_at' ); if ( ! in_array( $orderby, $allowed_orderby, true ) ) $orderby = 'updated_at';
		$count_sql = "SELECT COUNT(*) FROM %i {$where}"; // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- internal table name.
		$total = (int) $wpdb->get_var( $wpdb->prepare( $count_sql, $params ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,PluginCheck.Security.DirectDB.UnescapedDBParameter,WordPress.DB.PreparedSQL.NotPrepared -- Owned ContactPanda tables have no WordPress object API; this repository method uses wpdb CRUD escaping or prepared identifiers/values, with authorization enforced at its entry points. Fresh CRM/recipient/import state is required for the next decision; no persistent result cache is used because consent, suppression, merges and external writers must be observed immediately.
		$page = min( $page, max( 1, (int) ceil( $total / $per_page ) ) );
		$list_url = self::list_url( array(
			'template_view' => $list_view, 's' => $search, 'template_status' => $status_filter,
			'template_date' => $date_filter, 'orderby' => $orderby, 'order' => strtolower( $order ),
		) );
		$query = "SELECT * FROM %i {$where} ORDER BY %i {$order} LIMIT %d OFFSET %d"; // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- allowlisted column/order and internal table name.
		$rows = (array) $wpdb->get_results( $wpdb->prepare( $query, array_merge( $params, array( $orderby, $per_page, ( $page - 1 ) * $per_page ) ) ), ARRAY_A ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,PluginCheck.Security.DirectDB.UnescapedDBParameter,WordPress.DB.PreparedSQL.NotPrepared -- Owned ContactPanda tables have no WordPress object API; this repository method uses wpdb CRUD escaping or prepared identifiers/values, with authorization enforced at its entry points. Fresh CRM/recipient/import state is required for the next decision; no persistent result cache is used because consent, suppression, merges and external writers must be observed immediately.
		$notice = get_transient( 'contactpanda_newsletter_notice_' . get_current_user_id() );
		if ( $notice ) {
			delete_transient( 'contactpanda_newsletter_notice_' . get_current_user_id() );
		}

		echo '<div class="wrap contactpanda-wrap contactpanda-newsletter-page"><header class="contactpanda-heading"><div><p class="contactpanda-eyebrow">ContactPanda</p><h1>' . esc_html__( 'Emails & Templates', 'contactpanda' ) . '</h1><p>' . esc_html__( 'Create reusable, responsive emails and save them as templates.', 'contactpanda' ) . '</p></div><a class="button button-primary contactpanda-heading-action" href="' . esc_url( admin_url( 'admin.php?page=contactpanda-newsletters&action=new' ) ) . '"><span class="dashicons dashicons-plus-alt2" aria-hidden="true"></span>' . esc_html__( 'Create email', 'contactpanda' ) . '</a></header>';
		if ( is_array( $notice ) ) {
			echo '<div class="notice notice-' . ( ! empty( $notice['success'] ) ? 'success' : 'error' ) . ' is-dismissible"><p>' . esc_html( $notice['message'] ) . '</p></div>';
		}
		echo '<nav class="nav-tab-wrapper contactpanda-template-tabs"><a class="nav-tab' . ( 'mine' === $list_view ? ' nav-tab-active' : '' ) . '" href="' . esc_url( admin_url( 'admin.php?page=contactpanda-newsletters' ) ) . '">' . esc_html__( 'My Emails', 'contactpanda' ) . '</a><a class="nav-tab' . ( 'gallery' === $list_view ? ' nav-tab-active' : '' ) . '" href="' . esc_url( admin_url( 'admin.php?page=contactpanda-newsletters&template_view=gallery' ) ) . '">' . esc_html__( 'Saved Templates', 'contactpanda' ) . '</a></nav>';
		$search_label = 'gallery' === $list_view ? __( 'Search saved templates', 'contactpanda' ) : __( 'Search emails', 'contactpanda' );
		echo '<section class="contactpanda-card"><form method="get" class="contactpanda-newsletter-search"><input type="hidden" name="page" value="contactpanda-newsletters"><input type="hidden" name="template_view" value="' . esc_attr( $list_view ) . '"><input type="hidden" name="order" value="' . esc_attr( strtolower( $order ) ) . '"><label class="screen-reader-text" for="contactpanda-template-search">' . esc_html( $search_label ) . '</label><input id="contactpanda-template-search" type="search" autocomplete="off" name="s" value="' . esc_attr( $search ) . '" placeholder="' . esc_attr( $search_label ) . '">';
		if ( 'mine' === $list_view ) echo '<select name="template_status"><option value="all">' . esc_html__( 'All statuses', 'contactpanda' ) . '</option>';
		if ( 'mine' === $list_view ) {
		foreach ( array( 'draft' => __( 'Draft', 'contactpanda' ), 'planned' => __( 'Planned', 'contactpanda' ), 'published' => __( 'Published', 'contactpanda' ), 'sent' => __( 'Sent', 'contactpanda' ), 'archived' => __( 'Archived', 'contactpanda' ) ) as $value => $label ) echo '<option value="' . esc_attr( $value ) . '"' . selected( $status_filter, $value, false ) . '>' . esc_html( $label ) . '</option>';
		echo '</select>'; }
		echo '<select name="template_date"><option value="all">' . esc_html__( 'All dates', 'contactpanda' ) . '</option>';
		foreach ( array( 'this_month' => __( 'Created this month', 'contactpanda' ), 'last_month' => __( 'Created last month', 'contactpanda' ), 'this_year' => __( 'Created this year', 'contactpanda' ) ) as $value => $label ) echo '<option value="' . esc_attr( $value ) . '"' . selected( $date_filter, $value, false ) . '>' . esc_html( $label ) . '</option>';
		echo '</select><select name="orderby"><option value="updated_at"' . selected( $orderby, 'updated_at', false ) . '>' . esc_html__( 'Last modified', 'contactpanda' ) . '</option><option value="created_at"' . selected( $orderby, 'created_at', false ) . '>' . esc_html__( 'Created', 'contactpanda' ) . '</option><option value="name"' . selected( $orderby, 'name', false ) . '>' . esc_html__( 'Name', 'contactpanda' ) . '</option></select><button class="button"><span class="dashicons dashicons-search" aria-hidden="true"></span> ' . esc_html__( 'Search', 'contactpanda' ) . '</button></form>';
		if ( ! $rows ) {
			echo '<div class="contactpanda-empty"><span class="dashicons dashicons-email-alt"></span><h3>' . esc_html( 'gallery' === $list_view ? __( 'No saved templates found', 'contactpanda' ) : __( 'No emails found', 'contactpanda' ) ) . '</h3><p>' . esc_html( 'gallery' === $list_view ? __( 'Save an email as a template from My Emails.', 'contactpanda' ) : __( 'Create an email or change the search.', 'contactpanda' ) ) . '</p></div></section></div>';
			return;
		}
		$saved = 'mine' === $list_view ? self::gallery_sources( array_column( $rows, 'id' ) ) : array();
		if ( 'gallery' === $list_view ) echo '<div class="contactpanda-template-gallery">';
		else echo '<table class="widefat striped contactpanda-table contactpanda-template-table"><thead><tr><th>' . esc_html__( 'Name', 'contactpanda' ) . '</th><th>' . esc_html__( 'Subject', 'contactpanda' ) . '</th><th>' . esc_html__( 'Broadcasts', 'contactpanda' ) . '</th><th>' . esc_html__( 'Autom.', 'contactpanda' ) . '</th><th>' . esc_html__( 'Status', 'contactpanda' ) . '</th><th>' . esc_html__( 'Last modified', 'contactpanda' ) . '</th><th>' . esc_html__( 'Actions', 'contactpanda' ) . '</th></tr></thead><tbody>';
		foreach ( $rows as $row ) {
			$edit_url = admin_url( 'admin.php?page=contactpanda-newsletters&action=edit&template_id=' . absint( $row['id'] ) );
			$view_url = admin_url( 'admin.php?page=contactpanda-newsletters&action=view&template_id=' . absint( $row['id'] ) );
			$imported = ! empty( $row['imported_readonly'] );
			$usage = self::template_usage( absint( $row['id'] ) );
			$deletable = ! $imported && ! $usage['campaigns'] && ! $usage['flows'];
			$status_labels = array( 'draft' => __( 'Draft', 'contactpanda' ), 'published' => __( 'Published', 'contactpanda' ), 'archived' => __( 'Archived', 'contactpanda' ) );
			$status = $imported ? __( 'Imported archive', 'contactpanda' ) : ( self::template_sent_as_newsletter( absint( $row['id'] ) ) ? __( 'Sent', 'contactpanda' ) : ( self::template_planned_as_newsletter( absint( $row['id'] ) ) ? __( 'Planned', 'contactpanda' ) : ( $status_labels[ $row['status'] ] ?? $row['status'] ) ) );
			if ( 'gallery' === $list_view ) {
				echo '<article class="contactpanda-template-gallery-card"><iframe sandbox="" tabindex="-1" title="' . esc_attr( $row['name'] ) . '" srcdoc="' . esc_attr( $row['content_html'] ) . '"></iframe><div><h3>' . esc_html( $row['name'] ) . '</h3><p>' . esc_html( $row['subject'] ?: '—' ) . '</p><a class="button" href="' . esc_url( $view_url ) . '">' . esc_html__( 'Preview', 'contactpanda' ) . '</a> ';
				self::row_action_form( $row['id'], 'use_template', __( 'Use template', 'contactpanda' ) );
				echo '</div></article>';
				continue;
			}
			echo '<tr><td><strong><a href="' . esc_url( $imported ? $view_url : $edit_url ) . '">' . esc_html( $row['name'] ) . '</a></strong></td><td>' . esc_html( $row['subject'] ?: '—' ) . '</td><td>' . esc_html( count( $usage['campaigns'] ) ) . '</td><td>' . esc_html( count( $usage['flows'] ) ) . '</td><td>' . esc_html( $status ) . '</td><td>' . esc_html( mysql2date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), $row['updated_at'] ) ) . '</td><td class="contactpanda-template-actions">';
			if ( ! $imported ) echo '<a class="contactpanda-list-action" href="' . esc_url( $edit_url ) . '" aria-label="' . esc_attr__( 'Edit email', 'contactpanda' ) . '" title="' . esc_attr__( 'Edit email', 'contactpanda' ) . '"><span class="dashicons dashicons-edit" aria-hidden="true"></span></a>';
			else echo '<span class="contactpanda-list-action is-disabled" aria-label="' . esc_attr__( 'Imported emails are read-only. Create an editable copy to change the content.', 'contactpanda' ) . '" title="' . esc_attr__( 'Imported emails are read-only. Create an editable copy to change the content.', 'contactpanda' ) . '"><span class="dashicons dashicons-edit" aria-hidden="true"></span></span>';
			echo '<a class="contactpanda-list-action" href="' . esc_url( $view_url ) . '" aria-label="' . esc_attr__( 'View email', 'contactpanda' ) . '" title="' . esc_attr__( 'View email', 'contactpanda' ) . '"><span class="dashicons dashicons-visibility" aria-hidden="true"></span></a>';
			self::row_action_form( $row['id'], 'duplicate', __( 'Duplicate email', 'contactpanda' ), 'contactpanda-list-action-form is-duplicate' );
			if ( isset( $saved[ $row['id'] ] ) ) {
				$saved_label = __( 'Saved as a template', 'contactpanda' );
				echo '<span class="contactpanda-list-action is-template-saved" role="img" aria-label="' . esc_attr( $saved_label ) . '" title="' . esc_attr( $saved_label ) . '"><span class="dashicons dashicons-star-filled" aria-hidden="true"></span></span>';
			} else {
				self::row_action_form( $row['id'], 'make_template', __( 'Save as a template', 'contactpanda' ), 'contactpanda-list-action-form is-template', add_query_arg( 'paged', $page, $list_url ) );
			}
			if ( $deletable ) self::row_action_form( $row['id'], 'archive', __( 'Archive email', 'contactpanda' ), 'contactpanda-archive-template contactpanda-list-action-form' );
			else echo '<span class="contactpanda-list-action is-disabled" aria-label="' . esc_attr__( 'Emails that are or were used cannot be archived.', 'contactpanda' ) . '" title="' . esc_attr__( 'Emails that are or were used cannot be archived.', 'contactpanda' ) . '"><span class="dashicons dashicons-trash" aria-hidden="true"></span></span>';
			echo '</td></tr>';
		}
		echo ( 'gallery' === $list_view ? '</div>' : '</tbody></table>' );
		if ( $total > $per_page ) {
			ContactPanda_Pagination::render( $page, $total, $per_page, $list_url, 'paged' );
		}
		echo '</section></div>';
	}

	private static function list_url( $filters = array() ) {
		$args = array( 'page' => 'contactpanda-newsletters' );
		foreach ( array( 'template_view', 's', 'template_status', 'template_date', 'orderby', 'order', 'paged' ) as $key ) {
			if ( isset( $filters[ $key ] ) && is_scalar( $filters[ $key ] ) ) {
				$args[ $key ] = rawurlencode( sanitize_text_field( (string) $filters[ $key ] ) );
			}
		}
		return add_query_arg( $args, admin_url( 'admin.php' ) );
	}

	private static function gallery_sources( $ids ) {
		global $wpdb;
		$table = ContactPanda_Newsletter_Schema::table_names()['templates'];
		$placeholders = implode( ',', array_fill( 0, count( $ids ), '%d' ) );
		$query = "SELECT gallery_source_id FROM %i WHERE status = 'template' AND gallery_source_id IN ({$placeholders})"; // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Only generated placeholders.
		$sources = $wpdb->get_col( $wpdb->prepare( $query, array_merge( array( $table ), $ids ) ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.NotPrepared -- Indexed lookup on the owned template table; observes copies added or archived in other requests.
		return array_fill_keys( $sources, true );
	}

	public static function template_usage( $template_id ) {
		global $wpdb; $t = ContactPanda_Newsletter_Schema::table_names(); $usage = array( 'campaigns' => array(), 'flows' => array() );
		$usage['campaigns'] = (array) $wpdb->get_col( $wpdb->prepare( "SELECT name FROM %i WHERE template_id=%d AND status NOT IN ('deleted','cancelled') ORDER BY updated_at DESC", $t['campaigns'], $template_id ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Owned ContactPanda tables have no WordPress object API; this repository method uses wpdb CRUD escaping or prepared identifiers/values, with authorization enforced at its entry points. Fresh CRM/recipient/import state is required for the next decision; no persistent result cache is used because consent, suppression, merges and external writers must be observed immediately.
		$flows = array();
		if ( class_exists( 'ContactPanda_Plus_Schema' ) ) {
			$plus_tables = ContactPanda_Plus_Schema::table_names();
			$flows_table = $plus_tables['flows'] ?? '';
			if ( $flows_table && $flows_table === $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $flows_table ) ) ) ) { // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Owned ContactPanda tables have no WordPress object API; this repository method uses wpdb CRUD escaping or prepared identifiers/values, with authorization enforced at its entry points. Fresh CRM/recipient/import state is required for the next decision; no persistent result cache is used because consent, suppression, merges and external writers must be observed immediately.
				$flows = (array) $wpdb->get_results( $wpdb->prepare( "SELECT name,draft_graph_json,published_graph_json FROM %i WHERE status <> 'deleted' AND (draft_graph_json LIKE %s OR published_graph_json LIKE %s)", $flows_table, '%"template_id":' . absint( $template_id ) . '%', '%"template_id":' . absint( $template_id ) . '%' ), ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- internally generated table.
			}
		}
		foreach ( $flows as $flow ) { foreach ( array( 'draft_graph_json', 'published_graph_json' ) as $key ) { $graph = json_decode( (string) $flow[ $key ], true ); foreach ( (array) ( $graph['nodes'] ?? array() ) as $node ) if ( 'email' === ( $node['type'] ?? '' ) && $template_id === absint( $node['config']['template_id'] ?? 0 ) ) { $usage['flows'][] = $flow['name']; break 2; } } }
		$usage['flows'] = array_values( array_unique( $usage['flows'] ) ); return $usage;
	}

	private static function template_sent_as_newsletter( $template_id ) {
		global $wpdb; $table = ContactPanda_Newsletter_Schema::table_names()['campaigns'];
		return (bool) $wpdb->get_var( $wpdb->prepare( "SELECT id FROM %i WHERE template_id=%d AND external_source='' AND (sent_count>0 OR status IN ('sent','completed')) LIMIT 1", $table, absint( $template_id ) ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Owned ContactPanda tables have no WordPress object API; this repository method uses wpdb CRUD escaping or prepared identifiers/values, with authorization enforced at its entry points. Fresh CRM/recipient/import state is required for the next decision; no persistent result cache is used because consent, suppression, merges and external writers must be observed immediately.
	}

	private static function template_planned_as_newsletter( $template_id ) {
		global $wpdb; $table = ContactPanda_Newsletter_Schema::table_names()['campaigns'];
		return (bool) $wpdb->get_var( $wpdb->prepare( "SELECT id FROM %i WHERE template_id=%d AND sent_count=0 AND status IN ('scheduled','planned') LIMIT 1", $table, absint( $template_id ) ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Owned ContactPanda tables have no WordPress object API; this repository method uses wpdb CRUD escaping or prepared identifiers/values, with authorization enforced at its entry points. Fresh CRM/recipient/import state is required for the next decision; no persistent result cache is used because consent, suppression, merges and external writers must be observed immediately.
	}

	private static function row_action_form( $id, $operation, $label, $class = '', $return_url = '' ) {
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" class="contactpanda-inline-row-action ' . esc_attr( $class ) . '"><input type="hidden" name="action" value="contactpanda_template_action"><input type="hidden" name="operation" value="' . esc_attr( $operation ) . '"><input type="hidden" name="template_id" value="' . esc_attr( $id ) . '">';
		wp_nonce_field( self::NONCE_ACTION );
		if ( $return_url ) {
			echo '<input type="hidden" name="return_url" value="' . esc_attr( $return_url ) . '">';
		}
		$is_icon = false !== strpos( $class, 'contactpanda-list-action-form' );
		$icons = array( 'archive' => 'trash', 'duplicate' => 'admin-page', 'make_template' => 'star-empty' );
		$icon = $icons[ $operation ] ?? 'admin-generic';
		$action_overrides = array( 'make_template' => 'saveTemplate', 'archive' => 'delete' );
		$action = isset( $action_overrides[ $operation ] ) ? ' data-contactpanda-action="' . esc_attr( $action_overrides[ $operation ] ) . '" data-contactpanda-action-mode="icon"' : '';
		echo '<button type="submit" class="' . ( $is_icon ? 'contactpanda-list-action' . ( 'archive' === $operation ? ' button-link-delete' : '' ) : 'button-link' ) . '"' . $action . ' aria-label="' . esc_attr( $label ) . '" title="' . esc_attr( $label ) . '">' . ( $is_icon ? '<span class="dashicons dashicons-' . esc_attr( $icon ) . '" aria-hidden="true"></span>' : esc_html( $label ) ) . '</button></form>';
	}

	private static function render_template_preview() {
		$id = isset( $_GET['template_id'] ) ? absint( $_GET['template_id'] ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only preview route.
		$template = $id ? self::get_template( $id ) : false;
		if ( ! $template ) wp_die( esc_html__( 'The email was not found.', 'contactpanda' ) );
		echo '<div class="wrap contactpanda-wrap contactpanda-newsletter-page"><header class="contactpanda-heading"><div><p class="contactpanda-eyebrow">ContactPanda</p><h1>' . esc_html( $template['name'] ) . '</h1><p>' . esc_html__( 'Email template preview', 'contactpanda' ) . '</p></div><a class="button contactpanda-heading-action" href="' . esc_url( admin_url( 'admin.php?page=contactpanda-newsletters' ) ) . '">' . esc_html__( 'Back to Emails & Templates', 'contactpanda' ) . '</a></header>';
		echo '<section class="contactpanda-card"><p><strong>' . esc_html__( 'Subject', 'contactpanda' ) . ':</strong> ' . esc_html( $template['subject'] ?: '—' ) . '</p><div class="contactpanda-newsletter-preview-stage"><iframe sandbox="allow-popups allow-popups-to-escape-sandbox" style="width:100%;min-height:680px;border:1px solid #dcdcde;background:#fff" title="' . esc_attr__( 'Email template preview', 'contactpanda' ) . '" srcdoc="' . esc_attr( $template['content_html'] ) . '"></iframe></div></section></div>';
	}

	private static function render_editor() {
		$id = isset( $_GET['template_id'] ) ? absint( $_GET['template_id'] ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only editor route.
		$template = $id ? self::get_template( $id ) : false;
		if ( $id && ! $template ) {
			wp_die( esc_html__( 'The email was not found.', 'contactpanda' ) );
		}
		if ( $template && ! empty( $template['imported_readonly'] ) ) {
			self::render_imported_template( $template );
			return;
		}
		if ( $template && self::template_sent_as_newsletter( absint( $template['id'] ) ) ) {
			self::render_locked_template( $template );
			return;
		}
		if ( ! $template ) {
			$newsletter_settings = self::settings();
			$template = array(
				'id' => 0, 'name' => '', 'subject' => '', 'preview_text' => '',
				'from_name' => $newsletter_settings['from_name'],
				'reply_to' => $newsletter_settings['reply_to'], 'status' => 'draft',
				'email_background' => $newsletter_settings['background_color'], 'content_width' => $newsletter_settings['container_width'],
				'accent_color' => $newsletter_settings['base_color'], 'content_background' => $newsletter_settings['body_color'], 'text_color' => $newsletter_settings['text_color'], 'font_family' => $newsletter_settings['font_family'],
				'content_json' => wp_json_encode( array( array( 'type' => 'heading', 'content' => __( 'Your newsletter heading', 'contactpanda' ) ), array( 'type' => 'text', 'content' => __( 'Write your newsletter text here.', 'contactpanda' ) ) ) ),
			);
		}
		$blocks = json_decode( (string) $template['content_json'], true );
		if ( ! is_array( $blocks ) ) {
			$blocks = array();
		}
		echo '<div class="wrap contactpanda-wrap contactpanda-newsletter-editor-page"><header class="contactpanda-heading"><div><p class="contactpanda-eyebrow">ContactPanda</p><h1>' . esc_html( $id ? __( 'Edit email', 'contactpanda' ) : __( 'Create email', 'contactpanda' ) ) . '</h1><p>' . esc_html__( 'Build a reusable email from responsive content blocks.', 'contactpanda' ) . '</p></div><a class="button contactpanda-heading-action" href="' . esc_url( admin_url( 'admin.php?page=contactpanda-newsletters' ) ) . '">' . esc_html__( 'Back to Emails & Templates', 'contactpanda' ) . '</a></header>';
		$notice = get_transient( 'contactpanda_newsletter_notice_' . get_current_user_id() );
		if ( is_array( $notice ) ) {
			delete_transient( 'contactpanda_newsletter_notice_' . get_current_user_id() );
			echo '<div class="notice notice-' . ( ! empty( $notice['success'] ) ? 'success' : 'error' ) . ' is-dismissible"><p>' . esc_html( $notice['message'] ) . '</p></div>';
		}
		echo '<form id="contactpanda-newsletter-editor" method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '"><input type="hidden" name="action" value="contactpanda_save_template"><input type="hidden" name="template_id" value="' . esc_attr( $template['id'] ) . '"><input type="hidden" name="from_name" value="' . esc_attr( $template['from_name'] ) . '"><input type="hidden" name="reply_to" value="' . esc_attr( $template['reply_to'] ) . '"><input type="hidden" id="contactpanda-content-json" name="content_json" value="' . esc_attr( wp_json_encode( $blocks ) ) . '">';
		wp_nonce_field( self::NONCE_ACTION );
		echo '<section class="contactpanda-card contactpanda-newsletter-topbar"><div class="contactpanda-newsletter-meta"><div class="contactpanda-newsletter-primary-fields">';
		self::editor_field( 'name', __( 'Email name', 'contactpanda' ), $template['name'], 'text', true );
		self::editor_field( 'subject', __( 'Email subject', 'contactpanda' ), $template['subject'], 'text', true );
		self::editor_field( 'preview_text', __( 'Preview text', 'contactpanda' ), $template['preview_text'] );
		$published = 'published' === ( $template['status'] ?? 'draft' );
		echo '<div class="contactpanda-newsletter-editor-actions"><div class="contactpanda-newsletter-primary-buttons"><button type="submit" name="template_status" value="draft" class="button">' . esc_html__( 'Save draft', 'contactpanda' ) . '</button><button type="submit" name="template_status" value="published" class="button button-primary"' . ( $id ? '' : ' disabled aria-describedby="contactpanda-publish-hint"' ) . '>' . esc_html( $published ? __( 'Update', 'contactpanda' ) : __( 'Publish', 'contactpanda' ) ) . '</button><button type="button" class="button" id="contactpanda-preview-template">' . esc_html__( 'Preview', 'contactpanda' ) . '</button></div>' . ( $id ? '' : '<p id="contactpanda-publish-hint" class="description">' . esc_html__( 'Save a draft before publishing.', 'contactpanda' ) . '</p>' ) . '<div class="contactpanda-newsletter-test-row"><label><span>' . esc_html__( 'Test recipient', 'contactpanda' ) . '</span><input type="email" id="contactpanda-test-email" value="' . esc_attr( wp_get_current_user()->user_email ) . '"></label><button type="button" class="button" id="contactpanda-send-test">' . esc_html__( 'Send test', 'contactpanda' ) . '</button></div><p id="contactpanda-test-message" class="contactpanda-newsletter-message" aria-live="polite"></p></div>';
		$placeholder_labels = array(
			'{salutation}'       => __( 'Salutation', 'contactpanda' ),
			'{title_prefix}'     => __( 'Title before the name', 'contactpanda' ),
			'{first_name}'       => __( 'First name', 'contactpanda' ),
			'{last_name}'        => __( 'Last name', 'contactpanda' ),
			'{title_suffix}'     => __( 'Title after the name', 'contactpanda' ),
			'{full_name}'        => __( 'Full name', 'contactpanda' ),
			'{company}'          => __( 'Company', 'contactpanda' ),
			'{address}'          => __( 'Address', 'contactpanda' ),
			'{email}'            => __( 'Email address', 'contactpanda' ),
			'{unsubscribe_link}' => __( 'Unsubscribe link', 'contactpanda' ),
			'{unsubscribe_url}'  => __( 'Unsubscribe URL', 'contactpanda' ),
		);
		echo '<div class="contactpanda-newsletter-placeholders"><strong>' . esc_html__( 'Available placeholders', 'contactpanda' ) . '</strong><div class="contactpanda-newsletter-placeholder-list">';
		foreach ( $placeholder_labels as $placeholder => $placeholder_label ) {
			echo '<span><span>' . esc_html( $placeholder_label ) . '</span> <code>' . esc_html( $placeholder ) . '</code></span>';
		}
		echo '</div><p>' . esc_html__( 'Add a fallback with a vertical bar, for example {first_name|there}.', 'contactpanda' ) . '</p></div></div></div><aside class="contactpanda-newsletter-template-sidebar"><h2>' . esc_html__( 'Email appearance', 'contactpanda' ) . '</h2><div class="contactpanda-newsletter-sidebar-fields">';
		self::editor_field( 'email_background', __( 'Email background color', 'contactpanda' ), $template['email_background'] ?? self::settings()['background_color'], 'color' );
		self::editor_field( 'accent_color', __( 'Accent color', 'contactpanda' ), $template['accent_color'] ?? self::settings()['base_color'], 'color' );
		self::editor_field( 'content_background', __( 'Content background', 'contactpanda' ), $template['content_background'] ?? self::settings()['body_color'], 'color' );
		self::editor_field( 'text_color', __( 'Text color', 'contactpanda' ), $template['text_color'] ?? self::settings()['text_color'], 'color' );
		self::editor_font_field( $template['font_family'] ?? self::settings()['font_family'] );
		self::editor_field( 'content_width', __( 'Email content width', 'contactpanda' ), $template['content_width'] ?? self::settings()['container_width'], 'number' );
		echo '<button type="submit" name="reapply_defaults" value="1" class="button" onclick="return confirm(' . esc_attr( wp_json_encode( __( 'Reapply the global email appearance? Content blocks remain unchanged.', 'contactpanda' ) ) ) . ');">' . esc_html__( 'Reapply global defaults', 'contactpanda' ) . '</button>';
		echo '</div></aside></section>';
		echo '<div class="contactpanda-newsletter-editor-layout panda-editor" data-panda-editor><main class="contactpanda-card contactpanda-newsletter-builder" data-panda-editor-canvas><div class="contactpanda-email-canvas" id="contactpanda-newsletter-blocks"></div><p id="contactpanda-no-blocks" class="contactpanda-email-drop-hint">' . esc_html__( 'Drag blocks here or double-click a block in the element panel.', 'contactpanda' ) . '</p></main><aside class="contactpanda-card contactpanda-newsletter-sidebar" data-panda-editor-sidebar><div class="panda-editor__tabs" role="tablist"><button type="button" class="is-active" role="tab" data-panda-editor-tab="elements">' . esc_html__( 'Add elements', 'contactpanda' ) . '</button><button type="button" role="tab" data-panda-editor-tab="edit">' . esc_html__( 'Edit element', 'contactpanda' ) . '</button></div><section class="contactpanda-newsletter-palette" data-panda-editor-panel="elements"><h2>' . esc_html__( 'Content blocks', 'contactpanda' ) . '</h2><p>' . esc_html__( 'Drag a block into the email or double-click it to append it.', 'contactpanda' ) . '</p><div class="contactpanda-block-palette" aria-label="' . esc_attr__( 'Add content block', 'contactpanda' ) . '">';
		$palette = array( 'heading' => 'heading', 'text' => 'text', 'image' => 'format-image', 'button' => 'button', 'divider' => 'minus', 'spacer' => 'image-flip-vertical', 'gallery' => 'format-gallery', 'posts' => 'admin-post' );
		$palette = (array) apply_filters( 'contactpanda_newsletter_block_palette', $palette );
		foreach ( $palette as $type => $icon ) {
			echo '<button type="button" draggable="true" class="contactpanda-add-block" data-type="' . esc_attr( $type ) . '"><span class="dashicons dashicons-' . esc_attr( $icon ) . '"></span><span>' . esc_html( self::block_label( $type ) ) . '</span></button>';
		}
		echo '</div><p class="contactpanda-palette-help"><a href="' . esc_url( admin_url( 'admin.php?page=contactpanda-settings&tab=newsletter' ) ) . '">' . esc_html__( 'Edit footer defaults and email style', 'contactpanda' ) . '</a></p></section>';
		echo '<section class="contactpanda-newsletter-inspector" data-panda-editor-panel="edit" hidden><h2>' . esc_html__( 'Block settings', 'contactpanda' ) . '</h2><div id="contactpanda-block-inspector"><p class="contactpanda-muted">' . esc_html__( 'Select a block in the email to edit it.', 'contactpanda' ) . '</p></div></section></aside></div></form>';
		echo '<div id="contactpanda-newsletter-preview-modal" class="contactpanda-consent-modal contactpanda-preview-modal" hidden><div class="contactpanda-preview-panel"><header class="contactpanda-preview-header"><div><h2>' . esc_html__( 'Newsletter preview', 'contactpanda' ) . '</h2><div class="contactpanda-preview-modes"><button type="button" class="button is-active" data-preview-width="email" title="' . esc_attr__( 'Desktop', 'contactpanda' ) . '" aria-label="' . esc_attr__( 'Desktop', 'contactpanda' ) . '"><span class="dashicons dashicons-desktop"></span></button><button type="button" class="button" data-preview-width="768px" title="' . esc_attr__( 'Tablet', 'contactpanda' ) . '" aria-label="' . esc_attr__( 'Tablet', 'contactpanda' ) . '"><span class="dashicons dashicons-tablet"></span></button><button type="button" class="button" data-preview-width="390px" title="' . esc_attr__( 'Mobile', 'contactpanda' ) . '" aria-label="' . esc_attr__( 'Mobile', 'contactpanda' ) . '"><span class="dashicons dashicons-smartphone"></span></button></div></div><button type="button" class="button contactpanda-preview-close" id="contactpanda-close-newsletter-preview" title="' . esc_attr__( 'Close', 'contactpanda' ) . '" aria-label="' . esc_attr__( 'Close', 'contactpanda' ) . '"><span class="dashicons dashicons-no-alt"></span></button></header><div class="contactpanda-newsletter-preview-stage"><iframe id="contactpanda-newsletter-preview-frame" title="' . esc_attr__( 'Newsletter preview', 'contactpanda' ) . '"></iframe></div></div></div>';
		echo '</div>';
	}

	private static function render_imported_template( $template ) {
		echo '<div class="wrap contactpanda-wrap contactpanda-newsletter-page"><header class="contactpanda-heading"><div><p class="contactpanda-eyebrow">ContactPanda</p><h1>' . esc_html( $template['name'] ) . '</h1><p>' . esc_html__( 'Protected migration email archive', 'contactpanda' ) . '</p></div><a class="button contactpanda-heading-action" href="' . esc_url( admin_url( 'admin.php?page=contactpanda-newsletters' ) ) . '">' . esc_html__( 'Back to Emails & Templates', 'contactpanda' ) . '</a></header>';
		echo '<section class="contactpanda-card"><div class="notice notice-info inline"><p>' . esc_html__( 'This imported original is read only. Duplicate it to create an editable ContactPanda email.', 'contactpanda' ) . '</p></div><p><strong>' . esc_html__( 'Subject', 'contactpanda' ) . ':</strong> ' . esc_html( $template['subject'] ?: '—' ) . '</p><p><strong>' . esc_html__( 'Migration source ID', 'contactpanda' ) . ':</strong> ' . esc_html( $template['external_id'] ) . '</p>';
		self::row_action_form( $template['id'], 'duplicate', __( 'Create editable copy', 'contactpanda' ) );
		echo '<div class="contactpanda-newsletter-preview-stage" style="margin-top:20px"><iframe sandbox="allow-popups allow-popups-to-escape-sandbox" style="width:100%;min-height:680px;border:1px solid #dcdcde;background:#fff" title="' . esc_attr__( 'Imported email preview', 'contactpanda' ) . '" srcdoc="' . esc_attr( $template['content_html'] ) . '"></iframe></div></section></div>';
	}

	private static function render_locked_template( $template ) {
		echo '<div class="wrap contactpanda-wrap contactpanda-newsletter-page"><header class="contactpanda-heading"><div><p class="contactpanda-eyebrow">ContactPanda</p><h1>' . esc_html( $template['name'] ) . '</h1><p>' . esc_html__( 'Sent newsletter template', 'contactpanda' ) . '</p></div><a class="button contactpanda-heading-action" href="' . esc_url( admin_url( 'admin.php?page=contactpanda-newsletters' ) ) . '">' . esc_html__( 'Back to Emails & Templates', 'contactpanda' ) . '</a></header>';
		echo '<section class="contactpanda-card"><div class="notice notice-info inline"><p>' . esc_html__( 'This template has already been sent as a newsletter and is permanently read only. Create an editable copy for further changes.', 'contactpanda' ) . '</p></div><p><strong>' . esc_html__( 'Subject', 'contactpanda' ) . ':</strong> ' . esc_html( $template['subject'] ?: '—' ) . '</p>';
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '"><input type="hidden" name="action" value="contactpanda_template_action"><input type="hidden" name="operation" value="duplicate"><input type="hidden" name="template_id" value="' . esc_attr( $template['id'] ) . '">';
		wp_nonce_field( self::NONCE_ACTION );
		echo '<button type="submit" class="button button-primary">' . esc_html__( 'Create editable copy', 'contactpanda' ) . '</button></form>';
		echo '<div class="contactpanda-imported-email-preview">' . wp_kses_post( $template['content_html'] ?? '' ) . '</div></section></div>';
	}

	private static function editor_field( $name, $label, $value, $type = 'text', $required = false ) {
		if ( 'color' === $type ) {
			$value = self::sanitize_css_color( $value, '#ffffff' );
			$native_value = sanitize_hex_color( $value ) ?: '#ffffff';
			echo '<label class="contactpanda-settings-color-field contactpanda-email-color-field"><span>' . esc_html( $label ) . '</span><input type="color" data-contactpanda-color-value="' . esc_attr( $value ) . '" name="' . esc_attr( $name ) . '" value="' . esc_attr( $native_value ) . '"' . ( $required ? ' required' : '' ) . '></label>';
			return;
		}
		echo '<label><span>' . esc_html( $label ) . '</span><input type="' . esc_attr( $type ) . '" name="' . esc_attr( $name ) . '" value="' . esc_attr( $value ) . '"' . ( $required ? ' required' : '' ) . '></label>';
	}

	private static function editor_font_field( $current ) {
		$fonts = array(
			'Arial, sans-serif'                         => 'Arial',
			'Helvetica, Arial, sans-serif'              => 'Helvetica',
			'Georgia, serif'                            => 'Georgia',
			'"Times New Roman", Times, serif'           => 'Times New Roman',
			'Verdana, Arial, sans-serif'                 => 'Verdana',
			'Tahoma, Arial, sans-serif'                  => 'Tahoma',
			'"Trebuchet MS", Arial, sans-serif'         => 'Trebuchet MS',
		);
		$current = sanitize_text_field( $current );
		/* translators: Placeholder values are replaced with the record-specific values shown in this message. */
		if ( $current && ! isset( $fonts[ $current ] ) ) $fonts[ $current ] = sprintf( __( 'Previously saved: %s', 'contactpanda' ), $current );
		echo '<label><span>' . esc_html__( 'Font family', 'contactpanda' ) . '</span><select name="font_family">';
		foreach ( $fonts as $value => $label ) echo '<option value="' . esc_attr( $value ) . '"' . selected( $current, $value, false ) . '>' . esc_html( $label ) . '</option>';
		echo '</select></label>';
	}

	private static function block_label( $type ) {
		$labels = array(
			'heading' => __( 'Heading', 'contactpanda' ), 'text' => __( 'Text', 'contactpanda' ),
			'hero' => __( 'Hero', 'contactpanda' ), 'social' => __( 'Social media', 'contactpanda' ),
			'image' => __( 'Image', 'contactpanda' ), 'gallery' => __( 'Image gallery', 'contactpanda' ), 'video' => __( 'Video', 'contactpanda' ), 'button' => __( 'Button', 'contactpanda' ),
			'columns' => __( 'Columns', 'contactpanda' ), 'phone_button' => __( 'Phone button', 'contactpanda' ), 'email_button' => __( 'Email button', 'contactpanda' ), 'whatsapp_button' => __( 'WhatsApp button', 'contactpanda' ),
			'divider' => __( 'Divider', 'contactpanda' ), 'spacer' => __( 'Spacer', 'contactpanda' ),
			'products' => __( 'Products', 'contactpanda' ), 'events' => __( 'Events', 'contactpanda' ), 'posts' => __( 'Posts', 'contactpanda' ), 'footer' => __( 'Footer', 'contactpanda' ),
		);
		return isset( $labels[ $type ] ) ? $labels[ $type ] : $type;
	}

	/** Free newsletter operations remain available; paid blocks use the extension's operation policy. */
	public static function content_operation_allowed( $content, $operation = 'write' ) {
		return (bool) apply_filters( 'contactpanda_premium_content_allowed', true, $content, $operation );
	}
	public static function require_content_operation( $content, $operation = 'write' ) {
		if ( ! self::content_operation_allowed( $content, $operation ) ) wp_die( esc_html__( 'This content uses paid features in archive mode. Renew the license to edit, duplicate or send it. Existing data is retained.', 'contactpanda' ), '', array( 'response' => 403 ) );
	}

	public static function save_template() {
		check_admin_referer( self::admin_nonce_action() );
		global $wpdb;
		ContactPanda_Newsletter_Schema::install();
		$table = ContactPanda_Newsletter_Schema::table_names()['templates'];
		$id = isset( $_POST['template_id'] ) ? absint( $_POST['template_id'] ) : 0;
		$publish = isset( $_POST['template_status'] ) && 'published' === sanitize_key( wp_unslash( $_POST['template_status'] ) );
		if ( $publish && ! $id ) {
			self::notice_redirect( false, __( 'Save a draft before publishing.', 'contactpanda' ), 0, true );
		}
		if ( $id ) {
			$existing = self::get_template( $id );
			if ( ! $existing ) {
				self::notice_redirect( false, __( 'The email was not found.', 'contactpanda' ) );
			}
			self::require_content_operation( $existing );
			if ( $existing && ! empty( $existing['imported_readonly'] ) ) {
				self::notice_redirect( false, __( 'Imported originals are read only. Duplicate the template before editing it.', 'contactpanda' ), $id );
			}
			if ( $existing && self::template_sent_as_newsletter( $id ) ) self::notice_redirect( false, __( 'Emails already sent in a broadcast are read only. Create an editable copy instead.', 'contactpanda' ), $id );
		}
		$name = isset( $_POST['name'] ) ? sanitize_text_field( wp_unslash( $_POST['name'] ) ) : '';
		$subject = isset( $_POST['subject'] ) ? sanitize_text_field( wp_unslash( $_POST['subject'] ) ) : '';
		if ( '' === $name || '' === $subject ) {
			self::notice_redirect( false, __( 'Email name and subject are required.', 'contactpanda' ), $id, true );
		}
		$blocks = self::sanitize_blocks( isset( $_POST['content_json'] ) && is_string( $_POST['content_json'] ) ? wp_unslash( $_POST['content_json'] ) : '[]' ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- String-only JSON is bounded/decoded in sanitize_blocks; allowed block types and every stored value are sanitized there, preserving permitted rich text via wp_kses_post.
		self::require_content_operation( $blocks );
		$use_defaults = ! empty( $_POST['reapply_defaults'] ); $global_style = self::settings();
		$email_background = $use_defaults ? $global_style['background_color'] : self::sanitize_css_color( sanitize_text_field( wp_unslash( $_POST['email_background'] ?? '' ) ), $global_style['background_color'] );
		$accent_color = $use_defaults ? $global_style['base_color'] : self::sanitize_css_color( sanitize_text_field( wp_unslash( $_POST['accent_color'] ?? '' ) ), $global_style['base_color'] );
		$content_background = $use_defaults ? $global_style['body_color'] : self::sanitize_css_color( sanitize_text_field( wp_unslash( $_POST['content_background'] ?? '' ) ), $global_style['body_color'] );
		$text_color = $use_defaults ? $global_style['text_color'] : self::sanitize_css_color( sanitize_text_field( wp_unslash( $_POST['text_color'] ?? '' ) ), $global_style['text_color'] );
		$font_family = $use_defaults ? $global_style['font_family'] : sanitize_text_field( wp_unslash( $_POST['font_family'] ?? $global_style['font_family'] ) );
		$content_width = $use_defaults ? absint( $global_style['container_width'] ) : min( 760, max( 480, absint( $_POST['content_width'] ?? $global_style['container_width'] ) ) );
		$data = array(
			'name' => $name,
			'subject' => $subject,
			'preview_text' => isset( $_POST['preview_text'] ) ? sanitize_text_field( wp_unslash( $_POST['preview_text'] ) ) : '',
			'from_name' => isset( $_POST['from_name'] ) ? sanitize_text_field( wp_unslash( $_POST['from_name'] ) ) : '',
			'reply_to' => isset( $_POST['reply_to'] ) ? sanitize_email( wp_unslash( $_POST['reply_to'] ) ) : '',
			'status' => $publish ? 'published' : 'draft',
			'gallery_source_id' => null,
			'content_json' => wp_json_encode( $blocks ),
			'email_background' => $email_background,
			'accent_color' => $accent_color, 'content_background' => $content_background, 'text_color' => $text_color, 'font_family' => $font_family,
			'content_width' => $content_width,
			'content_html' => self::render_email( $blocks, isset( $_POST['preview_text'] ) ? sanitize_text_field( wp_unslash( $_POST['preview_text'] ) ) : '', array( 'background_color' => $email_background, 'base_color' => $accent_color, 'body_color' => $content_background, 'text_color' => $text_color, 'font_family' => $font_family, 'container_width' => $content_width ) ),
			'updated_at' => current_time( 'mysql' ),
		);
		if ( $id ) {
			$success = false !== $wpdb->update( $table, $data, array( 'id' => $id ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Owned ContactPanda tables have no WordPress object API; this repository method uses wpdb CRUD escaping or prepared identifiers/values, with authorization enforced at its entry points. Fresh CRM/recipient/import state is required for the next decision; no persistent result cache is used because consent, suppression, merges and external writers must be observed immediately.
		} else {
			$data['created_by'] = get_current_user_id();
			$data['created_at'] = current_time( 'mysql' );
			$success = false !== $wpdb->insert( $table, $data ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery -- Owned ContactPanda tables have no WordPress object API; this repository method uses wpdb CRUD escaping or prepared identifiers/values, with authorization enforced at its entry points.
			$id = $success ? (int) $wpdb->insert_id : 0;
		}
		self::notice_redirect( $success && $id, $success && $id ? __( 'The email was saved.', 'contactpanda' ) : __( 'The email could not be saved.', 'contactpanda' ), $id, true );
	}

	public static function template_action() {
		check_admin_referer( self::admin_nonce_action() );
		global $wpdb;
		$table = ContactPanda_Newsletter_Schema::table_names()['templates'];
		$id = isset( $_POST['template_id'] ) ? absint( $_POST['template_id'] ) : 0;
		$operation = isset( $_POST['operation'] ) ? sanitize_key( wp_unslash( $_POST['operation'] ) ) : '';
		$template = self::get_template( $id );
		$success = false;
		$message = __( 'The email action could not be completed.', 'contactpanda' );
		if ( in_array( $operation, array( 'duplicate', 'make_template', 'use_template', 'restore' ), true ) ) self::require_content_operation( $template );
		if ( $template && 'archive' === $operation ) {
			$usage = self::template_usage( $id );
			if ( $usage['campaigns'] || $usage['flows'] ) { $message = __( 'This email is still used by a broadcast or automation and cannot be archived.', 'contactpanda' ); }
			else { $success = false !== $wpdb->update( $table, array( 'status' => 'archived', 'gallery_source_id' => null, 'updated_at' => current_time( 'mysql' ) ), array( 'id' => $id ) ); $message = $success ? __( 'The email was archived.', 'contactpanda' ) : $message; } // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Owned ContactPanda tables have no WordPress object API; this repository method uses wpdb CRUD escaping or prepared identifiers/values, with authorization enforced at its entry points. Fresh CRM/recipient/import state is required for the next decision; no persistent result cache is used because consent, suppression, merges and external writers must be observed immediately.
		} elseif ( $template && 'make_template' === $operation && self::gallery_sources( array( $id ) ) ) {
			$success = true;
			$message = __( 'This email is already saved as a template.', 'contactpanda' );
		} elseif ( $template && in_array( $operation, array( 'duplicate', 'make_template', 'use_template' ), true ) ) {
			unset( $template['id'] );
			$template['gallery_source_id'] = null;
			if ( 'make_template' === $operation ) {
				$template['status'] = 'template';
				$template['gallery_source_id'] = $id;
			} else {
				/* translators: Placeholder values are replaced with the record-specific values shown in this message. */
				$template['name'] = sprintf( __( '%s (copy)', 'contactpanda' ), $template['name'] );
				$template['status'] = 'draft';
			}
			$template['external_source'] = '';
			$template['external_id'] = 0;
			$template['imported_readonly'] = 0;
			$template['created_by'] = get_current_user_id();
			$template['created_at'] = current_time( 'mysql' );
			$template['updated_at'] = current_time( 'mysql' );
			// A second request can race the initial lookup. The unique key protects the first copy.
			$suppress_errors = $wpdb->suppress_errors( true );
			$success = false !== $wpdb->insert( $table, $template ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery -- Owned table with authorized, nonce-protected entry.
			$wpdb->suppress_errors( $suppress_errors );
			if ( 'make_template' === $operation ) {
				$success = $success || self::gallery_sources( array( $id ) );
				if ( $success ) $message = __( 'The email was saved as a template.', 'contactpanda' );
			} elseif ( $success ) {
				$id = (int) $wpdb->insert_id;
				$message = __( 'A new email draft was created.', 'contactpanda' );
			}
		}
		set_transient( 'contactpanda_newsletter_notice_' . get_current_user_id(), array( 'success' => $success, 'message' => $message ), MINUTE_IN_SECONDS );
		$url = self::list_url();
		if ( $success && in_array( $operation, array( 'duplicate', 'use_template' ), true ) ) {
			$url = admin_url( 'admin.php?page=contactpanda-newsletters&action=edit&template_id=' . $id );
		} elseif ( 'make_template' === $operation && isset( $_POST['return_url'] ) && is_string( $_POST['return_url'] ) ) {
			$query = wp_parse_url( sanitize_url( wp_unslash( $_POST['return_url'] ) ), PHP_URL_QUERY );
			wp_parse_str( (string) $query, $filters );
			$filters['template_view'] = 'mine';
			$url = self::list_url( $filters );
		}
		wp_safe_redirect( $url );
		exit;
	}

	public static function preview_ajax() {
		check_ajax_referer( self::ajax_nonce_action(), 'nonce' );
		$blocks = self::sanitize_blocks( isset( $_POST['content_json'] ) && is_string( $_POST['content_json'] ) ? wp_unslash( $_POST['content_json'] ) : '[]' ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- String-only JSON is bounded/decoded in sanitize_blocks; allowed block types and every stored value are sanitized there, preserving permitted rich text via wp_kses_post.
		$preview_text = isset( $_POST['preview_text'] ) ? sanitize_text_field( wp_unslash( $_POST['preview_text'] ) ) : '';
		$overrides = self::posted_email_style( $_POST );
		wp_send_json_success( array( 'html' => self::replace_placeholders( self::render_email( $blocks, $preview_text, $overrides ) ) ) );
	}

	public static function test_ajax() {
		check_ajax_referer( self::ajax_nonce_action(), 'nonce' );
		$recipient = isset( $_POST['recipient'] ) ? sanitize_email( wp_unslash( $_POST['recipient'] ) ) : '';
		$subject = isset( $_POST['subject'] ) ? sanitize_text_field( wp_unslash( $_POST['subject'] ) ) : '';
		$reply_to = isset( $_POST['reply_to'] ) ? sanitize_email( wp_unslash( $_POST['reply_to'] ) ) : '';
		$from_name = isset( $_POST['from_name'] ) ? sanitize_text_field( wp_unslash( $_POST['from_name'] ) ) : '';
		if ( ! is_email( $recipient ) || '' === $subject ) {
			wp_send_json_error( array( 'message' => __( 'Please enter a valid recipient and subject.', 'contactpanda' ) ), 400 );
		}
		$blocks = self::sanitize_blocks( isset( $_POST['content_json'] ) && is_string( $_POST['content_json'] ) ? wp_unslash( $_POST['content_json'] ) : '[]' ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- String-only JSON is bounded/decoded in sanitize_blocks; allowed block types and every stored value are sanitized there, preserving permitted rich text via wp_kses_post.
		$html = self::replace_placeholders( self::render_email( $blocks, isset( $_POST['preview_text'] ) ? sanitize_text_field( wp_unslash( $_POST['preview_text'] ) ) : '', self::posted_email_style( $_POST ) ) );
		$headers = array( 'Content-Type: text/html; charset=UTF-8' );
		$newsletter_settings = self::settings();
		$site_sender = sanitize_email( $newsletter_settings['from_email'] ?: get_option( 'admin_email' ) );
		if ( $site_sender ) {
			$headers[] = 'From: ' . ( $from_name ?: wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES ) ) . ' <' . $site_sender . '>';
		}
		if ( $reply_to ) {
			$headers[] = 'Reply-To: ' . ( $from_name ? $from_name . ' ' : '' ) . '<' . $reply_to . '>';
		}
		$sent = wp_mail( $recipient, '[TEST] ' . $subject, $html, $headers );
		if ( ! $sent ) {
			wp_send_json_error( array( 'message' => __( 'WordPress could not hand the test email to the configured mail system.', 'contactpanda' ) ), 500 );
		}
		/* translators: Placeholder values are replaced with the record-specific values shown in this message. */
		wp_send_json_success( array( 'message' => sprintf( __( 'The test email was sent to %s.', 'contactpanda' ), $recipient ) ) );
	}

	public static function products_ajax() {
		check_ajax_referer( self::ajax_nonce_action(), 'nonce' );
		if ( ! class_exists( 'WooCommerce' ) ) {
			wp_send_json_error( array( 'message' => __( 'WooCommerce is currently unavailable.', 'contactpanda' ) ), 503 );
		}
		$blocks = self::sanitize_blocks( wp_json_encode( array( isset( $_POST['block'] ) && is_string( $_POST['block'] ) ? json_decode( wp_unslash( $_POST['block'] ), true ) : array() ) ) ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- String-only JSON goes through sanitize_blocks, which bounds the JSON and sanitizes each allowed block value, URL, CSS value and rich-text fragment.
		$block = $blocks && 'products' === $blocks[0]['type'] ? $blocks[0] : array( 'type' => 'products', 'source' => 'latest', 'count' => 2 );
		$products = array_map(
			static function ( $product ) use ( $block ) {
				$categories = wp_get_post_terms( $product->get_id(), 'product_cat', array( 'fields' => 'names' ) );
				$brands = array(); foreach ( array( 'product_brand', 'pwb-brand', 'yith_product_brand', 'pa_hersteller', 'pa_produzent' ) as $taxonomy ) { if ( taxonomy_exists( $taxonomy ) ) { $terms = wp_get_post_terms( $product->get_id(), $taxonomy, array( 'fields' => 'names' ) ); if ( ! is_wp_error( $terms ) && $terms ) { $brands = $terms; break; } } }
				return array(
					'id'    => $product->get_id(),
					'name'  => html_entity_decode( $product->get_name(), ENT_QUOTES | ENT_HTML5, 'UTF-8' ),
					'image' => wp_get_attachment_image_url( $product->get_image_id(), 'woocommerce_thumbnail' ) ?: wc_placeholder_img_src( 'woocommerce_thumbnail' ),
					'price' => html_entity_decode( wp_strip_all_tags( $product->get_price_html() ), ENT_QUOTES, get_bloginfo( 'charset' ) ),
					'extra' => self::product_field_text( $product, $block['extra_field'] ?? '' ),
					'categories' => is_wp_error( $categories ) ? '' : implode( ', ', $categories ),
					'brands' => implode( ', ', $brands ),
				);
			},
			self::resolve_products( $block )
		);
		wp_send_json_success( array( 'products' => $products ) );
	}

	private static function posted_email_style( $request ) {
		$settings = self::settings();
		return array( 'background_color' => self::sanitize_css_color( sanitize_text_field( wp_unslash( $request['email_background'] ?? '' ) ), $settings['background_color'] ), 'base_color' => self::sanitize_css_color( sanitize_text_field( wp_unslash( $request['accent_color'] ?? '' ) ), $settings['base_color'] ), 'body_color' => self::sanitize_css_color( sanitize_text_field( wp_unslash( $request['content_background'] ?? '' ) ), $settings['body_color'] ), 'text_color' => self::sanitize_css_color( sanitize_text_field( wp_unslash( $request['text_color'] ?? '' ) ), $settings['text_color'] ), 'font_family' => sanitize_text_field( wp_unslash( $request['font_family'] ?? $settings['font_family'] ) ), 'container_width' => min( 760, max( 480, absint( $request['content_width'] ?? $settings['container_width'] ) ) ) );
	}

	private static function sanitize_blocks( $json ) {
		if ( ! is_string( $json ) || strlen( $json ) > 1024 * 1024 ) return array();
		$decoded = json_decode( $json, true, 64 );
		$blocks = array();
		foreach ( is_array( $decoded ) ? $decoded : array() as $block ) {
			if ( ! is_array( $block ) ) continue;
			$type = isset( $block['type'] ) ? sanitize_key( $block['type'] ) : '';
			if ( ! in_array( $type, array( 'heading', 'text', 'hero', 'social', 'image', 'gallery', 'video', 'columns', 'button', 'phone_button', 'email_button', 'whatsapp_button', 'divider', 'spacer', 'products', 'events', 'posts' ), true ) ) {
				continue;
			}
			$clean = array(
				'id'        => isset( $block['id'] ) ? sanitize_key( $block['id'] ) : wp_generate_uuid4(),
				'type'      => $type,
				'alignment' => isset( $block['alignment'] ) && in_array( $block['alignment'], array( 'left', 'center', 'right' ), true ) ? $block['alignment'] : 'left',
				'background_color' => self::sanitize_css_color( $block['background_color'] ?? '' ),
			);
			$default_padding = array( 'top' => 0, 'right' => 0, 'bottom' => 0, 'left' => 0 );
			$default_margin = array( 'top' => 0, 'right' => 0, 'bottom' => 20, 'left' => 0 );
			$default_radius = array( 'top_left' => 0, 'top_right' => 0, 'bottom_right' => 0, 'bottom_left' => 0 );
			$clean['padding'] = self::sanitize_box_values( $block['padding'] ?? array(), $default_padding );
			$clean['margin'] = self::sanitize_box_values( $block['margin'] ?? array(), $default_margin );
			$clean['padding_linked'] = ! isset( $block['padding_linked'] ) || ! empty( $block['padding_linked'] );
			$clean['margin_linked'] = ! isset( $block['margin_linked'] ) || ! empty( $block['margin_linked'] );
			$clean['border_radius'] = self::sanitize_box_values( $block['border_radius'] ?? array(), $default_radius );
			$clean['radius_linked'] = ! isset( $block['radius_linked'] ) || ! empty( $block['radius_linked'] );
			$clean['radius_unit'] = isset( $block['radius_unit'] ) && '%' === $block['radius_unit'] ? '%' : 'px';
			if ( in_array( $type, array( 'heading', 'text' ), true ) ) {
				$clean['content'] = isset( $block['content'] ) ? wp_kses_post( $block['content'] ) : '';
				if ( 'heading' === $type ) {
					$clean['level'] = isset( $block['level'] ) && in_array( strtolower( $block['level'] ), array( 'h1', 'h2', 'h3', 'h4', 'h5', 'h6' ), true ) ? strtolower( $block['level'] ) : 'h2';
					$clean['text_color'] = self::sanitize_css_color( $block['text_color'] ?? '' );
				}
			} elseif ( 'hero' === $type ) {
				$clean['image_url'] = isset( $block['image_url'] ) ? esc_url_raw( $block['image_url'] ) : '';
				$clean['image_id'] = absint( $block['image_id'] ?? 0 );
				$clean['heading'] = sanitize_text_field( $block['heading'] ?? '' );
				$clean['content'] = wp_kses_post( $block['content'] ?? '' );
				$clean['button_label'] = sanitize_text_field( $block['button_label'] ?? '' );
				$clean['button_url'] = esc_url_raw( $block['button_url'] ?? '' );
				$clean['overlay_color'] = self::sanitize_css_color( $block['overlay_color'] ?? '', '#182433' );
				$clean['text_color'] = self::sanitize_css_color( $block['text_color'] ?? '', '#ffffff' );
				$clean['overlay_opacity'] = min( 90, max( 0, absint( $block['overlay_opacity'] ?? 45 ) ) );
			} elseif ( 'social' === $type ) {
				$clean['label'] = sanitize_text_field( $block['label'] ?? '' );
				$clean['icon_color'] = self::sanitize_css_color( $block['icon_color'] ?? '', '#4253b5' );
				$clean['icon_background'] = self::sanitize_css_color( $block['icon_background'] ?? '', '#ffffff' );
				$clean['border_color'] = self::sanitize_css_color( $block['border_color'] ?? '', 'transparent' );
				$clean['border_radius'] = min( 50, max( 0, absint( $block['border_radius'] ?? 50 ) ) );
				$clean['links'] = array();
				foreach ( array( 'website', 'facebook', 'instagram', 'linkedin', 'x', 'whatsapp', 'email', 'youtube', 'tiktok' ) as $network ) {
					$url = 'email' === $network ? sanitize_email( $block['links'][ $network ] ?? '' ) : esc_url_raw( $block['links'][ $network ] ?? '' );
					if ( $url ) $clean['links'][ $network ] = $url;
				}
			} elseif ( 'image' === $type ) {
				$clean['url'] = isset( $block['url'] ) ? esc_url_raw( $block['url'] ) : '';
				$clean['alt'] = isset( $block['alt'] ) ? sanitize_text_field( $block['alt'] ) : '';
				$link = is_string( $block['link'] ?? null ) ? esc_url_raw( $block['link'], array( 'http', 'https' ) ) : '';
				$clean['link'] = wp_parse_url( $link, PHP_URL_SCHEME ) && wp_parse_url( $link, PHP_URL_HOST ) ? $link : '';
				$clean['attachment_id'] = isset( $block['attachment_id'] ) ? absint( $block['attachment_id'] ) : 0;
				$clean = array_merge( $clean, self::image_crop_settings( $block ) );
				$clean['width_unit'] = isset( $block['width_unit'] ) && 'px' === $block['width_unit'] ? 'px' : '%';
				$maximum = 'px' === $clean['width_unit'] ? 760 : 100;
				$clean['width'] = min( $maximum, max( 10, isset( $block['width'] ) ? absint( $block['width'] ) : ( 'px' === $clean['width_unit'] ? 600 : 100 ) ) );
				$clean = array_merge( $clean, self::sanitize_caption_values( $block ) );
			} elseif ( 'video' === $type ) {
				$clean['url'] = isset( $block['url'] ) ? esc_url_raw( $block['url'] ) : '';
				$clean['thumbnail_url'] = isset( $block['thumbnail_url'] ) ? esc_url_raw( $block['thumbnail_url'] ) : '';
				$clean['thumbnail_id'] = isset( $block['thumbnail_id'] ) ? absint( $block['thumbnail_id'] ) : 0;
				$clean['title'] = isset( $block['title'] ) ? sanitize_text_field( $block['title'] ) : '';
				$clean['show_button'] = ! isset( $block['show_button'] ) || ! empty( $block['show_button'] );
				$clean['button_label'] = isset( $block['button_label'] ) ? sanitize_text_field( $block['button_label'] ) : __( 'Watch video', 'contactpanda' );
				$clean['show_provider_badge'] = ! isset( $block['show_provider_badge'] ) || ! empty( $block['show_provider_badge'] );
				$clean['badge_position'] = isset( $block['badge_position'] ) && 'top' === $block['badge_position'] ? 'top' : 'bottom';
			} elseif ( 'gallery' === $type ) {
				$clean['columns'] = min( 3, max( 1, absint( $block['columns'] ?? 3 ) ) );
				$clean['tablet_columns'] = min( 3, max( 1, absint( $block['tablet_columns'] ?? 2 ) ) );
				$clean['mobile_columns'] = min( 3, max( 1, absint( $block['mobile_columns'] ?? 1 ) ) );
				$clean['layout'] = isset( $block['layout'] ) && 'masonry' === $block['layout'] ? 'masonry' : 'grid';
				$clean['image_format'] = isset( $block['image_format'] ) && 'original' === $block['image_format'] ? 'original' : 'fixed';
				$clean['image_ratio'] = isset( $block['image_ratio'] ) && in_array( $block['image_ratio'], array( '1:1', '4:5', '4:3', '16:9' ), true ) ? $block['image_ratio'] : '1:1';
				$clean['image_fit'] = isset( $block['image_fit'] ) && 'contain' === $block['image_fit'] ? 'contain' : 'cover';
				$clean['images'] = array();
				foreach ( array_slice( is_array( $block['images'] ?? null ) ? $block['images'] : array(), 0, 6 ) as $image ) {
					$url = esc_url_raw( $image['url'] ?? '' );
					if ( ! $url ) continue;
					$clean['images'][] = array_merge( array( 'url' => $url, 'attachment_id' => absint( $image['attachment_id'] ?? 0 ), 'alt' => sanitize_text_field( $image['alt'] ?? '' ), 'link' => esc_url_raw( $image['link'] ?? '' ) ), self::sanitize_caption_values( $image ) );
				}
			} elseif ( 'columns' === $type ) {
				$clean['columns'] = min( 3, max( 2, absint( $block['columns'] ?? 2 ) ) );
				$clean['children'] = array();
				foreach ( array_slice( is_array( $block['children'] ?? null ) ? $block['children'] : array(), 0, $clean['columns'] ) as $column ) {
					$children = self::sanitize_blocks( wp_json_encode( is_array( $column ) ? $column : array() ) );
					$clean['children'][] = array_values( array_filter( $children, static function ( $child ) { return 'columns' !== ( $child['type'] ?? '' ); } ) );
				}
				while ( count( $clean['children'] ) < $clean['columns'] ) $clean['children'][] = array();
			} elseif ( in_array( $type, array( 'phone_button', 'email_button', 'whatsapp_button' ), true ) ) {
				$clean['label'] = sanitize_text_field( $block['label'] ?? self::block_label( $type ) );
				$clean['value'] = sanitize_text_field( $block['value'] ?? '' );
				$clean['message'] = sanitize_textarea_field( $block['message'] ?? '' );
				foreach ( array( 'button_color', 'text_color' ) as $color ) $clean[ $color ] = self::sanitize_css_color( $block[ $color ] ?? '' );
				$clean['full_width'] = ! empty( $block['full_width'] );
			} elseif ( 'button' === $type ) {
				$clean['label'] = isset( $block['label'] ) ? sanitize_text_field( $block['label'] ) : __( 'Read more', 'contactpanda' );
				$clean['url'] = isset( $block['url'] ) ? esc_url_raw( $block['url'] ) : '';
				foreach ( array( 'button_color', 'border_color', 'text_color' ) as $color ) $clean[ $color ] = self::sanitize_css_color( $block[ $color ] ?? '' );
				$clean['full_width'] = ! empty( $block['full_width'] );
				$clean['uppercase'] = ! empty( $block['uppercase'] );
			} elseif ( 'divider' === $type ) {
				$clean['line_style'] = isset( $block['line_style'] ) && in_array( $block['line_style'], array( 'solid', 'double', 'dotted' ), true ) ? $block['line_style'] : 'solid';
				$clean['line_width'] = min( 12, max( 1, absint( $block['line_width'] ?? 1 ) ) );
				$clean['line_color'] = self::sanitize_css_color( $block['line_color'] ?? '', '#d9dee4' );
			} elseif ( 'spacer' === $type ) {
				$clean['height'] = min( 120, max( 8, isset( $block['height'] ) ? absint( $block['height'] ) : 24 ) );
			} elseif ( 'products' === $type ) {
				$clean['source'] = isset( $block['source'] ) && in_array( $block['source'], array( 'latest', 'category', 'producer', 'featured', 'sale', 'manual' ), true ) ? $block['source'] : 'latest';
				$clean['count'] = min( 6, max( 1, absint( $block['count'] ?? 2 ) ) );
				$clean['columns'] = min( 3, max( 1, absint( $block['columns'] ?? 2 ) ) );
				$clean['image_ratio'] = isset( $block['image_ratio'] ) && in_array( $block['image_ratio'], array( 'original', '1:1', '4:5', '4:3', '16:9' ), true ) ? $block['image_ratio'] : '1:1';
				$clean['category_id'] = isset( $block['category_id'] ) ? absint( $block['category_id'] ) : 0;
				$clean['producer_taxonomy'] = isset( $block['producer_taxonomy'] ) ? sanitize_key( $block['producer_taxonomy'] ) : '';
				$clean['producer_term_id'] = isset( $block['producer_term_id'] ) ? absint( $block['producer_term_id'] ) : 0;
				$ids = isset( $block['product_ids'] ) && is_array( $block['product_ids'] ) ? array_map( 'absint', $block['product_ids'] ) : array();
				$clean['product_ids'] = array_slice( array_values( array_filter( array_unique( $ids ) ) ), 0, 6 );
				$clean['extra_field'] = preg_replace( '/[^a-zA-Z0-9._-]/', '', (string) ( $block['extra_field'] ?? '' ) );
				$clean['show_price'] = ! isset( $block['show_price'] ) || ! empty( $block['show_price'] );
				$clean['show_categories'] = ! empty( $block['show_categories'] );
				$clean['show_brands'] = ! empty( $block['show_brands'] );
			} elseif ( 'events' === $type ) {
				$ids = isset( $block['event_ids'] ) && is_array( $block['event_ids'] ) ? array_map( 'absint', $block['event_ids'] ) : array();
				$clean['event_ids'] = array_slice( array_values( array_filter( array_unique( $ids ) ) ), 0, 6 );
				$legacy_source = isset( $block['source'] ) ? sanitize_key( $block['source'] ) : '';
				$clean['source'] = in_array( $legacy_source, array( 'manual', 'upcoming', 'current', 'past', 'all' ), true ) ? $legacy_source : ( $clean['event_ids'] ? 'manual' : 'upcoming' );
				$clean['category_id'] = absint( $block['category_id'] ?? 0 );
				$clean['featured_only'] = ! empty( $block['featured_only'] ) || 'featured' === $legacy_source;
				$clean['event_order'] = isset( $block['event_order'] ) && 'desc' === $block['event_order'] ? 'desc' : 'asc';
				$clean['count'] = min( 6, max( 1, absint( $block['count'] ?? 2 ) ) );
				$clean['columns'] = min( 3, max( 1, absint( $block['columns'] ?? 2 ) ) );
				$clean['show_image'] = ! isset( $block['show_image'] ) || ! empty( $block['show_image'] );
				$clean['show_date'] = ! isset( $block['show_date'] ) || ! empty( $block['show_date'] );
				$clean['show_location'] = ! empty( $block['show_location'] );
				$clean['text_alignment'] = isset( $block['text_alignment'] ) && 'center' === $block['text_alignment'] ? 'center' : 'left';
				$clean['image_format'] = isset( $block['image_format'] ) && 'original' === $block['image_format'] ? 'original' : 'fixed';
				$clean['image_fit'] = isset( $block['image_fit'] ) && 'contain' === $block['image_fit'] ? 'contain' : 'cover';
				$clean['image_ratio'] = isset( $block['image_ratio'] ) && in_array( $block['image_ratio'], array( '1:1', '4:5', '4:3', '16:9' ), true ) ? $block['image_ratio'] : '1:1';
			} elseif ( 'posts' === $type ) {
				$post_type = isset( $block['post_type'] ) ? sanitize_key( $block['post_type'] ) : 'post';
				$post_type_object = get_post_type_object( $post_type );
				if ( ! $post_type_object || empty( $post_type_object->public ) || in_array( $post_type, array( 'attachment', 'product', 'tribe_events' ), true ) ) {
					$post_type = 'post';
				}
				$post_taxonomy = isset( $block['post_taxonomy'] ) ? sanitize_key( $block['post_taxonomy'] ) : '';
				if ( ! $post_taxonomy ) {
					$post_taxonomy = self::preferred_post_taxonomy( $post_type );
				}
				if ( $post_taxonomy && ! in_array( $post_taxonomy, get_object_taxonomies( $post_type ), true ) ) {
					$post_taxonomy = '';
				}
				$clean['source'] = isset( $block['source'] ) && in_array( $block['source'], array( 'latest', 'category', 'manual' ), true ) ? $block['source'] : 'latest';
				$clean['post_type'] = $post_type;
				$clean['post_taxonomy'] = $post_taxonomy;
				$clean['count'] = min( 6, max( 1, absint( $block['count'] ?? 2 ) ) );
				$clean['columns'] = min( 3, max( 1, absint( $block['columns'] ?? 2 ) ) );
				$clean['image_ratio'] = isset( $block['image_ratio'] ) && in_array( $block['image_ratio'], array( 'original', '1:1', '4:5', '4:3', '16:9' ), true ) ? $block['image_ratio'] : '1:1';
				$clean['category_id'] = absint( $block['category_id'] ?? 0 );
				$ids = isset( $block['post_ids'] ) && is_array( $block['post_ids'] ) ? array_map( 'absint', $block['post_ids'] ) : array();
				$clean['post_ids'] = array_slice( array_values( array_filter( array_unique( $ids ) ) ), 0, 6 );
				$clean['show_image'] = ! isset( $block['show_image'] ) || ! empty( $block['show_image'] );
				$clean['show_title'] = ! isset( $block['show_title'] ) || ! empty( $block['show_title'] );
				$clean['show_excerpt'] = ! isset( $block['show_excerpt'] ) || ! empty( $block['show_excerpt'] );
				if ( ! $clean['show_image'] && ! $clean['show_title'] && ! $clean['show_excerpt'] ) {
					$clean['show_title'] = true;
				}
			}
			$blocks[] = $clean;
		}
		return array_slice( $blocks, 0, 100 );
	}

	private static function sanitize_box_values( $values, $defaults ) {
		$values = is_array( $values ) ? $values : array();
		$result = array();
		foreach ( $defaults as $key => $default ) {
			$result[ $key ] = min( 200, max( 0, isset( $values[ $key ] ) ? absint( $values[ $key ] ) : absint( $default ) ) );
		}
		return $result;
	}

	private static function sanitize_css_color( $value, $fallback = '' ) {
		return function_exists( 'contactpanda_sanitize_css_color' ) ? contactpanda_sanitize_css_color( $value, $fallback ) : ( sanitize_hex_color( $value ) ?: $fallback );
	}

	private static function hex_to_rgb( $color ) {
		if ( preg_match( '/^rgba?\(\s*(\d{1,3})\s*,\s*(\d{1,3})\s*,\s*(\d{1,3})/i', (string) $color, $matches ) ) {
			return array( min( 255, absint( $matches[1] ) ), min( 255, absint( $matches[2] ) ), min( 255, absint( $matches[3] ) ) );
		}
		$color = ltrim( sanitize_hex_color( $color ) ?: '#182433', '#' );
		if ( 3 === strlen( $color ) ) {
			$color = $color[0] . $color[0] . $color[1] . $color[1] . $color[2] . $color[2];
		}
		return array( hexdec( substr( $color, 0, 2 ) ), hexdec( substr( $color, 2, 2 ) ), hexdec( substr( $color, 4, 2 ) ) );
	}

	private static function sanitize_caption_values( $source ) {
		return array(
			'caption' => sanitize_text_field( $source['caption'] ?? '' ),
			'caption_position' => isset( $source['caption_position'] ) && in_array( $source['caption_position'], array( 'top', 'center', 'bottom', 'outside' ), true ) ? $source['caption_position'] : 'bottom',
			'caption_background' => self::sanitize_css_color( $source['caption_background'] ?? '', 'rgba(0,0,0,0.65)' ),
			'caption_color' => self::sanitize_css_color( $source['caption_color'] ?? '', '#ffffff' ),
			'caption_size' => min( 36, max( 10, absint( $source['caption_size'] ?? 14 ) ) ),
			'caption_weight' => isset( $source['caption_weight'] ) && in_array( (string) $source['caption_weight'], array( '400', '600', '700' ), true ) ? (string) $source['caption_weight'] : '600',
			'caption_uppercase' => ! empty( $source['caption_uppercase'] ),
			'caption_radius' => min( 40, max( 0, absint( $source['caption_radius'] ?? 4 ) ) ),
		);
	}

	private static function block_box_style( $block ) {
		$padding = self::sanitize_box_values( $block['padding'] ?? array(), array( 'top' => 0, 'right' => 0, 'bottom' => 0, 'left' => 0 ) );
		$margin = self::sanitize_box_values( $block['margin'] ?? array(), array( 'top' => 0, 'right' => 0, 'bottom' => 20, 'left' => 0 ) );
		$radius = self::sanitize_box_values( $block['border_radius'] ?? array(), array( 'top_left' => 0, 'top_right' => 0, 'bottom_right' => 0, 'bottom_left' => 0 ) );
		$unit = isset( $block['radius_unit'] ) && '%' === $block['radius_unit'] ? '%' : 'px';
		$style = 'box-sizing:border-box;';
		if ( ! empty( $block['background_color'] ) ) $style .= 'background:' . self::sanitize_css_color( $block['background_color'] ) . ';';
		$style .= sprintf( 'padding:%dpx %dpx %dpx %dpx;', $padding['top'], $padding['right'], $padding['bottom'], $padding['left'] );
		$style .= sprintf( 'margin:%dpx %dpx %dpx %dpx;', $margin['top'], $margin['right'], $margin['bottom'], $margin['left'] );
		$style .= sprintf( 'border-radius:%d%s %d%s %d%s %d%s;', $radius['top_left'], $unit, $radius['top_right'], $unit, $radius['bottom_right'], $unit, $radius['bottom_left'], $unit );
		return $style;
	}

	private static function caption_html( $source, $font ) {
		if ( empty( $source['caption'] ) ) return '';
		$position = $source['caption_position'] ?? 'bottom';
		if ( 'outside' === $position ) return '<span class="contactpanda-email-caption is-outside" style="display:block;box-sizing:border-box;margin-top:6px;padding:5px 9px;background:' . self::sanitize_css_color( $source['caption_background'] ?? '', 'rgba(0,0,0,0.65)' ) . ';color:' . self::sanitize_css_color( $source['caption_color'] ?? '', '#ffffff' ) . ';border-radius:' . absint( $source['caption_radius'] ?? 4 ) . 'px;font:' . esc_attr( $source['caption_weight'] ?? '600' ) . ' ' . absint( $source['caption_size'] ?? 14 ) . 'px/1.25 ' . esc_attr( $font ) . ';text-align:center;text-transform:' . ( ! empty( $source['caption_uppercase'] ) ? 'uppercase' : 'none' ) . '">' . esc_html( $source['caption'] ) . '</span>';
		$position_style = 'top' === $position ? 'top:5px;' : ( 'center' === $position ? 'top:50%;transform:translate(-50%,-50%);' : 'bottom:5px;' );
		$transform = 'center' === $position ? '' : 'transform:translateX(-50%);';
		return '<span class="contactpanda-email-caption" style="position:absolute;z-index:2;left:50%;' . esc_attr( $position_style . $transform ) . 'display:inline-block;box-sizing:border-box;max-width:calc(100% - 10px);overflow-wrap:anywhere;padding:5px 9px;background:' . self::sanitize_css_color( $source['caption_background'] ?? '', 'rgba(0,0,0,0.65)' ) . ';color:' . self::sanitize_css_color( $source['caption_color'] ?? '', '#ffffff' ) . ';border-radius:' . absint( $source['caption_radius'] ?? 4 ) . 'px;font:' . esc_attr( $source['caption_weight'] ?? '600' ) . ' ' . absint( $source['caption_size'] ?? 14 ) . 'px/1.25 ' . esc_attr( $font ) . ';text-align:center;text-transform:' . ( ! empty( $source['caption_uppercase'] ) ? 'uppercase' : 'none' ) . ';white-space:normal">' . esc_html( $source['caption'] ) . '</span>';
	}

	private static function image_crop_settings( $block ) {
		$ratio = $block['image_ratio'] ?? '';
		$crop = array( 'image_ratio' => 'original' );
		if ( is_string( $ratio ) && preg_match( '/^[1-9][0-9]{0,2}:[1-9][0-9]{0,2}$/D', $ratio ) ) {
			list( $w, $h ) = explode( ':', $ratio );
			if ( max( $w, $h ) <= 10 * min( $w, $h ) ) $crop['image_ratio'] = $ratio;
		}
		foreach ( array( 'crop_x' => 50, 'crop_y' => 50, 'crop_zoom' => 100 ) as $key => $default ) {
			$value = is_numeric( $block[ $key ] ?? null ) ? (int) $block[ $key ] : $default;
			$crop[ $key ] = 'crop_zoom' === $key ? max( 100, min( 300, $value ) ) : max( 0, min( 100, $value ) );
		}
		return $crop;
	}

	// Mail clients may ignore object-fit. Cache a separate raster copy for local public media.
	private static function cropped_media_url( $block, $crop ) {
		$id = absint( $block['attachment_id'] ?? 0 );
		if ( ! $id || wp_get_attachment_url( $id ) !== $block['url'] || ! is_post_publicly_viewable( $id ) ) return '';
		$uploads = wp_get_upload_dir();
		$file = realpath( get_attached_file( $id ) ?: '' );
		$base = realpath( $uploads['basedir'] );
		if ( ! $base || ! $file || 0 !== strpos( $file, $base . DIRECTORY_SEPARATOR ) || ! is_file( $file ) ) return '';
		$ext = strtolower( pathinfo( $file, PATHINFO_EXTENSION ) );
		if ( ! in_array( $ext, array( 'jpg', 'jpeg', 'png', 'webp' ), true ) ) return '';
		$key = md5( wp_json_encode( array( $id, $file, filemtime( $file ), $crop ) ) );
		$name = 'cp-newsletter-' . $key . '.' . $ext;
		$target = dirname( $file ) . '/' . $name;
		$url = trailingslashit( $uploads['baseurl'] ) . ltrim( wp_normalize_path( substr( $target, strlen( $base ) ) ), '/' );
		if ( is_file( $target ) && filesize( $target ) ) return $url;
		$editor = wp_get_image_editor( $file );
		if ( is_wp_error( $editor ) ) return '';
		$size = $editor->get_size();
		list( $w, $h ) = explode( ':', $crop['image_ratio'] );
		$scale = min( $size['width'] / $w, $size['height'] / $h ) * 100 / $crop['crop_zoom'];
		$cw = max( 1, round( $w * $scale ) );
		$ch = max( 1, round( $h * $scale ) );
		$x = round( ( $size['width'] - $cw ) * $crop['crop_x'] / 100 );
		$y = round( ( $size['height'] - $ch ) * $crop['crop_y'] / 100 );
		$factor = min( 1, 1520 / max( $cw, $ch ) );
		if ( is_wp_error( $editor->crop( $x, $y, $cw, $ch, max( 1, round( $cw * $factor ) ), max( 1, round( $ch * $factor ) ) ) ) ) return '';
		$saved = $editor->save( $target );
		return ! is_wp_error( $saved ) && is_file( $target ) ? $url : '';
	}

	private static function single_image_html( $block, $contain = false ) {
		$crop = self::image_crop_settings( $block );
		$fixed = 'original' !== $crop['image_ratio'];
		$url = $fixed && ! $contain ? self::cropped_media_url( $block, $crop ) : '';
		$style = 'display:block;width:100%;max-width:100%;height:auto;border:0';
		if ( $fixed && $contain ) {
			$style .= ';aspect-ratio:' . str_replace( ':', '/', $crop['image_ratio'] ) . ';object-fit:contain';
		} elseif ( $fixed && ! $url ) {
			$position = $crop['crop_x'] . '% ' . $crop['crop_y'] . '%';
			$style .= ';aspect-ratio:' . str_replace( ':', '/', $crop['image_ratio'] ) . ';object-fit:cover;object-position:' . $position . ';transform-origin:' . $position . ';transform:scale(' . ( $crop['crop_zoom'] / 100 ) . ')';
		}
		$image = '<img src="' . esc_url( $url ?: $block['url'] ) . '" alt="' . esc_attr( $block['alt'] ?? '' ) . '" style="' . esc_attr( $style ) . '">';
		return $fixed && ! $url ? '<span style="display:block;overflow:hidden">' . $image . '</span>' : $image;
	}

	private static function link_image( $image, $url ) {
		$href = esc_url( $url );
		return $href ? '<a href="' . $href . '" target="_blank" rel="noopener noreferrer" style="display:block;text-decoration:none">' . $image . '</a>' : $image;
	}

	private static function render_fragment( $blocks, $settings ) {
		$html = self::render_email( $blocks, '', $settings );
		$styles = '';
		if ( preg_match_all( '/<style[^>]*>(.*?)<\/style>/s', $html, $style_matches ) ) foreach ( $style_matches[1] as $style ) $styles .= '<style>' . $style . '</style>';
		return preg_match( '/<!--contactpanda-content-start-->(.*)<!--contactpanda-content-end-->/sU', $html, $match ) ? $styles . $match[1] : '';
	}

	private static function render_email( $blocks, $preview_text = '', $overrides = array() ) {
		$settings = wp_parse_args( (array) $overrides, self::settings() );
		$font = esc_attr( $settings['font_family'] );
		$text_color = self::sanitize_css_color( $settings['text_color'] ?? '', '#39495a' );
		$base_color = self::sanitize_css_color( $settings['base_color'] ?? '', '#4253b5' );
		$body = '';
		$responsive_css = '';
		foreach ( $blocks as $block ) {
			$type = $block['type'];
			$alignment = isset( $block['alignment'] ) ? $block['alignment'] : 'left';
			$box_style = self::block_box_style( $block );
			if ( 'heading' === $type ) {
				$level = in_array( $block['level'] ?? 'h2', array( 'h1', 'h2', 'h3', 'h4', 'h5', 'h6' ), true ) ? $block['level'] : 'h2';
				$size = array( 'h1' => 34, 'h2' => 28, 'h3' => 23, 'h4' => 19, 'h5' => 17, 'h6' => 15 )[ $level ];
				$body .= '<' . $level . ' style="' . esc_attr( $box_style ) . 'color:' . esc_attr( ! empty( $block['text_color'] ) ? $block['text_color'] : $text_color ) . ';text-align:' . esc_attr( $alignment ) . ';font:700 ' . $size . 'px/1.25 ' . $font . '">' . wp_kses_post( $block['content'] ) . '</' . $level . '>';
			} elseif ( 'text' === $type ) {
				$body .= '<div style="' . esc_attr( $box_style ) . 'color:' . esc_attr( $text_color ) . ';text-align:' . esc_attr( $alignment ) . ';font:16px/1.6 ' . $font . '">' . wpautop( wp_kses_post( $block['content'] ) ) . '</div>';
			} elseif ( 'hero' === $type ) {
				$hero_color = ! empty( $block['text_color'] ) ? $block['text_color'] : '#ffffff';
				$overlay = ! empty( $block['overlay_color'] ) ? $block['overlay_color'] : '#182433';
				$opacity = min( 90, max( 0, absint( $block['overlay_opacity'] ?? 45 ) ) ) / 100;
				$background = ! empty( $block['image_url'] ) ? 'background-image:linear-gradient(rgba(' . implode( ',', self::hex_to_rgb( $overlay ) ) . ',' . $opacity . '),rgba(' . implode( ',', self::hex_to_rgb( $overlay ) ) . ',' . $opacity . ')),url(' . esc_url( $block['image_url'] ) . ');background-size:cover;background-position:center;' : 'background:' . esc_attr( $overlay ) . ';';
				$button = ! empty( $block['button_label'] ) && ! empty( $block['button_url'] ) ? '<p style="margin:22px 0 0"><a href="' . esc_url( $block['button_url'] ) . '" style="display:inline-block;border-radius:5px;background:' . esc_attr( $base_color ) . ';color:#fff;padding:12px 20px;font:700 15px/1.2 ' . $font . ';text-decoration:none">' . esc_html( $block['button_label'] ) . '</a></p>' : '';
				$body .= '<div style="' . esc_attr( $box_style . $background ) . 'box-sizing:border-box;min-height:260px;padding:54px 34px;color:' . esc_attr( $hero_color ) . ';text-align:' . esc_attr( $alignment ) . '"><h2 style="margin:0 0 14px;color:' . esc_attr( $hero_color ) . ';font:700 32px/1.2 ' . $font . '">' . esc_html( $block['heading'] ) . '</h2><div style="font:17px/1.55 ' . $font . '">' . wpautop( wp_kses_post( $block['content'] ) ) . '</div>' . $button . '</div>';
			} elseif ( 'social' === $type ) {
				$network_labels = array( 'website' => 'WWW', 'facebook' => 'f', 'instagram' => '◎', 'linkedin' => 'in', 'x' => 'X', 'whatsapp' => 'WA', 'email' => '@', 'youtube' => '▶', 'tiktok' => '♪' );
				$icons = '';
				foreach ( (array) ( $block['links'] ?? array() ) as $network => $url ) {
					if ( ! isset( $network_labels[ $network ] ) || ! $url ) continue;
					$href = 'email' === $network ? 'mailto:' . sanitize_email( $url ) : $url;
					$icons .= '<a href="' . esc_url( $href, array( 'https', 'http', 'mailto' ) ) . '" target="_blank" rel="noopener noreferrer" aria-label="' . esc_attr( ucfirst( $network ) ) . '" style="display:inline-block;min-width:18px;margin:4px;border:' . esc_attr( max( 0, absint( $block['border_width'] ?? 1 ) ) ) . 'px solid ' . esc_attr( $block['border_color'] ?? 'transparent' ) . ';border-radius:' . esc_attr( min( 50, absint( $block['border_radius'] ?? 50 ) ) ) . '%;background:' . esc_attr( $block['icon_background'] ?? '#ffffff' ) . ';color:' . esc_attr( $block['icon_color'] ?? $base_color ) . ';padding:9px;text-align:center;font:700 13px/18px Arial,sans-serif;text-decoration:none">' . esc_html( $network_labels[ $network ] ) . '</a>';
				}
				$body .= '<div style="' . esc_attr( $box_style ) . 'text-align:' . esc_attr( $alignment ) . '">' . ( ! empty( $block['label'] ) ? '<p style="margin:0 0 8px;color:' . esc_attr( $text_color ) . ';font:15px/1.4 ' . $font . '">' . esc_html( $block['label'] ) . '</p>' : '' ) . $icons . '</div>';
			} elseif ( 'image' === $type && ! empty( $block['url'] ) ) {
				$unit = isset( $block['width_unit'] ) && 'px' === $block['width_unit'] ? 'px' : '%';
				$image = self::single_image_html( $block );
				$body .= '<p style="' . esc_attr( $box_style ) . 'text-align:' . esc_attr( $alignment ) . '"><span style="position:relative;display:inline-block;width:' . absint( $block['width'] ?? 100 ) . $unit . ';max-width:100%">' . self::link_image( $image, $block['link'] ?? '' ) . self::caption_html( $block, $font ) . '</span></p>';
			} elseif ( 'video' === $type && ! empty( $block['url'] ) ) {
				$thumbnail = $block['thumbnail_url'] ?? '';
				if ( ! $thumbnail && preg_match( '~(?:youtu\\.be/|youtube(?:-nocookie)?\\.com/(?:watch\\?v=|embed/|shorts/))([A-Za-z0-9_-]{6,})~', $block['url'], $match ) ) $thumbnail = 'https://i.ytimg.com/vi/' . rawurlencode( $match[1] ) . '/hqdefault.jpg';
				$label = $block['button_label'] ?: __( 'Watch video', 'contactpanda' );
				$provider = preg_match( '/youtu(?:\.be|be\.com)/i', $block['url'] ) ? 'YouTube' : ( preg_match( '/vimeo\.com/i', $block['url'] ) ? 'Vimeo' : '' );
				$badge = $provider && ! empty( $block['show_provider_badge'] ) ? '<span class="contactpanda-video-provider-email" style="position:absolute;right:8px;' . ( 'top' === ( $block['badge_position'] ?? 'bottom' ) ? 'top:8px' : 'bottom:8px' ) . ';display:inline-block;border-radius:4px;background:' . ( 'YouTube' === $provider ? '#ff0000' : '#1ab7ea' ) . ';color:#fff;padding:4px 7px;font:700 11px/1 ' . esc_attr( $font ) . '">▶ ' . esc_html( $provider ) . '</span>' : '';
				$button = ! empty( $block['show_button'] ) ? '<span class="contactpanda-email-video-button" style="display:inline-block;margin-top:' . ( $thumbnail ? '12px' : '0' ) . ';border-radius:5px;background:' . esc_attr( $base_color ) . ';color:#fff;padding:10px 18px;font:700 15px/1.2 ' . $font . ';text-align:center">▶ ' . esc_html( $label ) . '</span>' : '';
				$visual = $thumbnail ? '<span class="contactpanda-email-video-visual" style="display:block;position:relative"><img src="' . esc_url( $thumbnail ) . '" alt="' . esc_attr( $block['title'] ?: $label ) . '" style="display:block;width:100%;max-width:100%;height:auto;border:0">' . $badge . '</span>' . $button : $button;
				$body .= '<p style="' . esc_attr( $box_style ) . 'text-align:' . esc_attr( $alignment ) . '"><a class="contactpanda-email-video-link" href="' . esc_url( $block['url'] ) . '" target="_blank" rel="noopener noreferrer" style="display:inline-block;max-width:100%;text-decoration:none">' . $visual . '</a></p>';
			} elseif ( 'gallery' === $type && ! empty( $block['images'] ) ) {
				$columns = min( 3, max( 1, absint( $block['columns'] ?? 3 ) ) ); $width = 100 / $columns;
				$tablet_columns = min( 3, max( 1, absint( $block['tablet_columns'] ?? 2 ) ) );
				$mobile_columns = min( 3, max( 1, absint( $block['mobile_columns'] ?? 1 ) ) );
				$gallery_class = 'contactpanda-gallery-' . sanitize_html_class( $block['id'] ?? wp_generate_uuid4() );
				$responsive_css .= '@media only screen and (max-width:900px){.' . $gallery_class . ' .contactpanda-gallery-item{width:' . ( 100 / $tablet_columns ) . '%!important}.' . $gallery_class . '.is-masonry{column-count:' . $tablet_columns . '!important}}';
				$responsive_css .= '@media only screen and (max-width:600px){.' . $gallery_class . ' .contactpanda-gallery-item{width:' . ( 100 / $mobile_columns ) . '%!important}.' . $gallery_class . '.is-masonry{column-count:' . $mobile_columns . '!important}}';
				$image_html = static function ( $image ) use ( $block, $font ) {
					$fixed = 'fixed' === ( $block['image_format'] ?? 'fixed' );
					$ratio = $block['image_ratio'] ?? '1:1';
					$image['image_ratio'] = $fixed && in_array( $ratio, array( '1:1', '4:5', '4:3', '16:9' ), true ) ? $ratio : ( $fixed ? '1:1' : 'original' );
					$contain = 'contain' === ( $block['image_fit'] ?? 'cover' );
					$html = '<span style="position:relative;display:block">' . self::single_image_html( $image, $contain ) . self::caption_html( $image, $font ) . '</span>';
					return self::link_image( $html, $image['link'] ?? '' );
				};
				if ( 'masonry' === ( $block['layout'] ?? 'grid' ) ) { $body .= '<div class="' . esc_attr( $gallery_class ) . ' is-masonry" style="' . esc_attr( $box_style ) . 'column-count:' . absint( $columns ) . ';column-gap:8px">'; foreach ( $block['images'] as $image ) $body .= '<div style="break-inside:avoid;margin:0 0 8px">' . $image_html( $image ) . '</div>'; $body .= '</div>'; }
				else { $body .= '<div class="' . esc_attr( $gallery_class ) . '" style="' . esc_attr( $box_style ) . 'font-size:0">'; foreach ( $block['images'] as $image ) $body .= '<div class="contactpanda-gallery-item" style="display:inline-block;box-sizing:border-box;width:' . esc_attr( $width ) . '%;padding:4px;vertical-align:top">' . $image_html( $image ) . '</div>'; $body .= '</div>'; }
			} elseif ( 'columns' === $type && ! empty( $block['children'] ) ) {
				$columns = min( 3, max( 2, absint( $block['columns'] ?? 2 ) ) ); $width = 100 / $columns;
				$body .= '<table role="presentation" width="100%" cellspacing="0" cellpadding="0" border="0" style="' . esc_attr( $box_style ) . '"><tr>';
				foreach ( array_slice( $block['children'], 0, $columns ) as $children ) $body .= '<td class="contactpanda-column-cell" width="' . esc_attr( $width ) . '%" valign="top" style="box-sizing:border-box;padding:6px">' . self::render_fragment( $children, $settings ) . '</td>';
				$body .= '</tr></table>';
			} elseif ( in_array( $type, array( 'phone_button', 'email_button', 'whatsapp_button' ), true ) && ! empty( $block['value'] ) ) {
				$value = trim( (string) $block['value'] ); $icon = '☎'; $href = 'tel:' . preg_replace( '/[^+0-9]/', '', $value );
				if ( 'email_button' === $type ) { $icon = '✉'; $href = 'mailto:' . sanitize_email( $value ); }
				if ( 'whatsapp_button' === $type ) { $icon = '●'; $href = 'https://wa.me/' . preg_replace( '/\D+/', '', $value ); if ( ! empty( $block['message'] ) ) $href .= '?text=' . rawurlencode( $block['message'] ); }
				$button_color = ! empty( $block['button_color'] ) ? $block['button_color'] : $base_color;
				$body .= '<p style="' . esc_attr( $box_style ) . 'text-align:' . esc_attr( $alignment ) . '"><a href="' . esc_url( $href, array( 'tel', 'mailto', 'https' ) ) . '" style="display:' . ( ! empty( $block['full_width'] ) ? 'block' : 'inline-block' ) . ';box-sizing:border-box;' . ( ! empty( $block['full_width'] ) ? 'width:100%;text-align:center;' : '' ) . 'border-radius:5px;background:' . esc_attr( $button_color ) . ';color:' . esc_attr( ! empty( $block['text_color'] ) ? $block['text_color'] : '#ffffff' ) . ';padding:12px 20px;font:700 15px/1.2 ' . $font . ';text-decoration:none"><span aria-hidden="true">' . esc_html( $icon ) . '</span>&nbsp; ' . esc_html( $block['label'] ) . '</a></p>';
			} elseif ( 'button' === $type && ! empty( $block['url'] ) ) {
				$button_color = ! empty( $block['button_color'] ) ? $block['button_color'] : $base_color;
				$body .= '<p style="' . esc_attr( $box_style ) . 'text-align:' . esc_attr( $alignment ) . '"><a href="' . esc_url( $block['url'] ) . '" style="display:' . ( ! empty( $block['full_width'] ) ? 'block' : 'inline-block' ) . ';box-sizing:border-box;' . ( ! empty( $block['full_width'] ) ? 'width:100%;text-align:center;' : '' ) . 'border:1px solid ' . esc_attr( ! empty( $block['border_color'] ) ? $block['border_color'] : $button_color ) . ';border-radius:5px;background:' . esc_attr( $button_color ) . ';color:' . esc_attr( ! empty( $block['text_color'] ) ? $block['text_color'] : '#ffffff' ) . ';padding:12px 20px;font:700 15px/1.2 ' . $font . ';text-decoration:none;text-transform:' . ( ! empty( $block['uppercase'] ) ? 'uppercase' : 'none' ) . '">' . esc_html( $block['label'] ) . '</a></p>';
			} elseif ( 'divider' === $type ) {
				$body .= '<div style="' . esc_attr( $box_style ) . '"><hr style="margin:0;border:0;border-top:' . esc_attr( min( 12, max( 1, absint( $block['line_width'] ?? 1 ) ) ) ) . 'px ' . esc_attr( in_array( $block['line_style'] ?? 'solid', array( 'solid', 'double', 'dotted' ), true ) ? $block['line_style'] : 'solid' ) . ' ' . esc_attr( self::sanitize_css_color( $block['line_color'] ?? '', '#dfe5eb' ) ) . '"></div>';
			} elseif ( 'spacer' === $type ) {
				$body .= '<div style="' . esc_attr( $box_style ) . 'height:' . absint( $block['height'] ) . 'px;line-height:' . absint( $block['height'] ) . 'px">&nbsp;</div>';
			} elseif ( 'products' === $type ) {
				$content = self::render_products( $block, $settings );
				$body .= '<div style="' . esc_attr( $box_style ) . '">' . $content . '</div>';
			} elseif ( 'events' === $type ) {
				$content = self::render_events( $block, $settings );
				$body .= '<div style="' . esc_attr( $box_style ) . '">' . $content . '</div>';
			} elseif ( 'posts' === $type ) {
				$content = self::render_posts( $block, $settings );
				$body .= '<div style="' . esc_attr( $box_style ) . '">' . $content . '</div>';
			}
		}
		$footer = self::render_footer( $settings );
		if ( false === strpos( $footer, '{unsubscribe_link}' ) ) {
			$footer .= '<p>{unsubscribe_link}</p>';
		}
		if ( 'woocommerce' === ( $settings['email_layout'] ?? '' ) && class_exists( 'WooCommerce' ) ) {
			// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- All dynamic values are escaped; the remaining markup is generated by ContactPanda.
			ob_start(); do_action( 'woocommerce_email_header', '', null ); echo '<!--contactpanda-content-start-->' . wp_kses_post( $body ) . '<!--contactpanda-content-end-->'; echo '<div style="margin-top:28px;padding-top:18px;border-top:1px solid #dfe5eb;text-align:center;color:#6b7785;font:11px/1.5 ' . esc_attr( $font ) . '">' . wp_kses_post( $footer ) . '</div>'; do_action( 'woocommerce_email_footer', null ); return (string) ob_get_clean(); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WooCommerce owns these integration hooks; renaming them would break email/order rendering.
		}
		$logo = $settings['logo_url'] ? '<p style="margin:0 0 24px;text-align:center"><img src="' . esc_url( $settings['logo_url'] ) . '" alt="' . esc_attr( $settings['company_name'] ) . '" style="display:inline-block;max-width:220px;max-height:90px;width:auto;height:auto"></p>' : '';
		$mobile_css = '@media only screen and (max-width:600px){body.contactpanda-email-body{padding:10px!important;background:' . esc_attr( $settings['body_color'] ) . '!important}.contactpanda-email-container{border-radius:0!important}.contactpanda-email-content{padding:18px 10px!important}.contactpanda-email-footer{padding:15px 10px!important}.contactpanda-product-cell,.contactpanda-post-cell,.contactpanda-event-cell,.contactpanda-column-cell{display:block!important;width:100%!important;box-sizing:border-box!important}.contactpanda-video-provider-email{display:none!important}.contactpanda-email-video-link{display:block!important;width:100%!important;max-width:100%!important;text-align:center!important}.contactpanda-email-video-button{display:block!important;box-sizing:border-box!important;width:100%!important}}';
		return '<!doctype html><html><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><style>' . $responsive_css . $mobile_css . '</style><title></title></head><body class="contactpanda-email-body" style="margin:0;background:' . esc_attr( $settings['background_color'] ) . ';padding:24px"><div style="display:none;max-height:0;overflow:hidden;opacity:0">' . esc_html( $preview_text ) . '</div><table role="presentation" width="100%" cellspacing="0" cellpadding="0" border="0"><tr><td align="center"><table class="contactpanda-email-container" role="presentation" width="' . absint( $settings['container_width'] ) . '" cellspacing="0" cellpadding="0" border="0" style="width:100%;max-width:' . absint( $settings['container_width'] ) . 'px;background:' . esc_attr( $settings['body_color'] ) . ';border-radius:8px"><tr><td class="contactpanda-email-content" style="padding:36px">' . $logo . '<!--contactpanda-content-start-->' . $body . '<!--contactpanda-content-end--></td></tr><tr><td class="contactpanda-email-footer" style="padding:18px 36px;border-top:1px solid #dfe5eb;background:#f7f8fa;text-align:center;color:#6b7785;font:11px/1.5 ' . $font . '">' . $footer . '</td></tr></table></td></tr></table></body></html>';
	}

	public static function template( $id ) {
		return self::get_template( $id );
	}

	public static function templates() {
		global $wpdb;
		ContactPanda_Newsletter_Schema::install();
		$table = ContactPanda_Newsletter_Schema::table_names()['templates'];
		return $wpdb->get_results( $wpdb->prepare( "SELECT * FROM %i WHERE status='published' AND imported_readonly=0 ORDER BY updated_at DESC", $table ), ARRAY_A ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Owned ContactPanda tables have no WordPress object API; this repository method uses wpdb CRUD escaping or prepared identifiers/values, with authorization enforced at its entry points. Fresh CRM/recipient/import state is required for the next decision; no persistent result cache is used because consent, suppression, merges and external writers must be observed immediately.
	}

	public static function render_for_recipient( $template, $recipient, $unsubscribe_url, $context = array() ) {
		$blocks = json_decode( (string) ( $template['content_json'] ?? '' ), true );
		$style = array();
		if ( ! empty( $template['email_background'] ) ) $style['background_color'] = $template['email_background'];
		if ( ! empty( $template['accent_color'] ) ) $style['base_color'] = $template['accent_color'];
		if ( ! empty( $template['content_background'] ) ) $style['body_color'] = $template['content_background'];
		if ( ! empty( $template['text_color'] ) ) $style['text_color'] = $template['text_color'];
		if ( ! empty( $template['font_family'] ) ) $style['font_family'] = $template['font_family'];
		if ( ! empty( $template['content_width'] ) ) $style['container_width'] = $template['content_width'];
		$html = self::render_email( is_array( $blocks ) ? $blocks : array(), (string) ( $template['preview_text'] ?? '' ), $style );
		return self::personalize( $html, $recipient, $unsubscribe_url, true, $context );
	}

	public static function personalize_text( $text, $recipient, $context = array() ) {
		return wp_strip_all_tags( self::personalize( $text, $recipient, '', false, $context ) );
	}

	public static function render_for_archive( $template ) {
		$blocks = json_decode( (string) ( $template['content_json'] ?? '' ), true );
		if ( ! $blocks || ! is_array( $blocks ) ) {
			return self::personalize( (string) ( $template['content_html'] ?? '' ), array(), '' );
		}
		return self::render_for_recipient( $template, array(), '' );
	}

	private static function personalize( $text, $recipient, $unsubscribe_url, $html = true, $context = array() ) {
		$contact = ! empty( $recipient['contact_id'] ) ? ContactPanda_Plugin::extension_contact( absint( $recipient['contact_id'] ) ) : array();
		$meta = is_array( $contact ) && isset( $contact['meta'] ) ? (array) $contact['meta'] : array();
		$first = sanitize_text_field( $recipient['first_name'] ?? ContactPanda_Plugin::extension_value( $contact, array( 'first_name' ) ) );
		$last = sanitize_text_field( $recipient['last_name'] ?? ContactPanda_Plugin::extension_value( $contact, array( 'last_name' ) ) );
		$prefix = sanitize_text_field( $meta['titel_vorangestellt'] ?? '' );
		$suffix = sanitize_text_field( $meta['titel_nachgestellt'] ?? '' );
		$full_name = trim( implode( ' ', array_filter( array( $prefix, $first, $last ) ) ) . ( $suffix ? ', ' . $suffix : '' ) );
		$company = sanitize_text_field( $meta['company_name'] ?? $meta['company'] ?? '' );
		$address = trim( implode( ', ', array_filter( array( $meta['address_1'] ?? '', trim( ( $meta['postcode'] ?? '' ) . ' ' . ( $meta['city'] ?? '' ) ), $meta['country'] ?? '' ) ) ) );
		$salutation_key = sanitize_key( $meta['anrede'] ?? 'neutral' );
		$salutation = array( 'mr' => __( 'Dear Mr', 'contactpanda' ), 'ms' => __( 'Dear Ms', 'contactpanda' ), 'family' => __( 'Dear family', 'contactpanda' ), 'neutral' => __( 'Hello', 'contactpanda' ) )[ $salutation_key ] ?? __( 'Hello', 'contactpanda' );
		$event_data = is_array( $context['event_data'] ?? null ) ? $context['event_data'] : array();
		$values = array( 'first_name' => $first, 'last_name' => $last, 'title_prefix' => $prefix, 'title_suffix' => $suffix, 'full_name' => $full_name, 'company' => $company, 'address' => $address, 'salutation' => $salutation, 'email' => sanitize_email( $recipient['email'] ?? '' ), 'unsubscribe_url' => esc_url_raw( $unsubscribe_url ) );
		foreach ( array( 'order_number', 'order_date', 'order_total', 'product_name', 'product_quantity', 'product_price', 'product_url', 'event_name', 'event_date', 'event_time', 'event_location', 'event_url', 'registration_status' ) as $key ) $values[ $key ] = sanitize_text_field( $event_data[ $key ] ?? '' );
		foreach ( $values as $key => $value ) $text = str_replace( '{' . $key . '}', $html ? esc_html( $value ) : $value, $text );
		$text = preg_replace_callback( '/\{([a-z_]+)\|([^{}]*)\}/', static function ( $match ) use ( $values, $html ) { if ( ! array_key_exists( $match[1], $values ) ) return $match[0]; $value = $values[ $match[1] ] ?: $match[2]; return $html ? esc_html( $value ) : $value; }, $text );
		$text = preg_replace_callback(
			'/\{(?:custom:|meta\.)?([a-zA-Z0-9_-]+)\}/',
			static function ( $match ) use ( $meta, $html ) {
				$key = sanitize_key( $match[1] );
				if ( ! $key ) return $match[0];
				$aliases = array(
					'phone' => array( 'primary_phone', 'billing_phone' ),
					'mobile_phone' => array( 'primary_phone', 'billing_phone' ),
					'line1' => array( 'address_1', 'street_address_1' ),
					'line2' => array( 'address_2', 'street_address_2' ),
					'zip' => array( 'postcode', 'postal_zip' ),
					'country_code' => array( 'country' ),
				);
				$candidates = array_merge( array( $key, 'contactpanda_custom_' . $key ), $aliases[ $key ] ?? array() );
				$found = false;
				$value = '';
				foreach ( $candidates as $candidate ) {
					if ( ! array_key_exists( $candidate, $meta ) || is_object( $meta[ $candidate ] ) ) continue;
					$value = is_array( $meta[ $candidate ] ) ? implode( ', ', array_map( 'sanitize_text_field', $meta[ $candidate ] ) ) : sanitize_text_field( (string) $meta[ $candidate ] );
					$found = true;
					break;
				}
				if ( ! $found ) return $match[0];
				return $html ? esc_html( $value ) : $value;
			},
			$text
		);
		$unsubscribe = $unsubscribe_url ? '<a href="' . esc_url( $unsubscribe_url ) . '" style="color:#6676c5">' . esc_html__( 'Unsubscribe from newsletter', 'contactpanda' ) . '</a>' : '<a href="#" style="color:#6676c5">' . esc_html__( 'Unsubscribe from newsletter', 'contactpanda' ) . '</a>';
		return str_replace( '{unsubscribe_link}', $html ? $unsubscribe : '', $text );
	}

	private static function resolve_products( $block ) {
		if ( ! class_exists( 'WooCommerce' ) ) {
			return array();
		}
		$manual_ids = array_values( array_unique( array_filter( array_map( 'absint', (array) ( $block['product_ids'] ?? array() ) ) ) ) );
		$count = min( 6, max( 'manual' === ( $block['source'] ?? '' ) ? count( $manual_ids ) : 1, absint( $block['count'] ?? 2 ) ) );
		$source = isset( $block['source'] ) ? $block['source'] : 'latest';
		$args = array( 'limit' => $count, 'status' => 'publish', 'orderby' => 'date', 'order' => 'DESC', 'return' => 'objects' );
		if ( 'category' === $source && ! empty( $block['category_id'] ) ) {
			$term = get_term( absint( $block['category_id'] ), 'product_cat' );
			if ( $term && ! is_wp_error( $term ) ) {
				$args['category'] = array( $term->slug );
			}
		} elseif ( 'featured' === $source ) {
			$args['featured'] = true;
		} elseif ( 'sale' === $source ) {
			$args['include'] = array_slice( wc_get_product_ids_on_sale(), 0, $count );
		} elseif ( 'manual' === $source ) {
			$args['include'] = array_slice( $manual_ids, 0, 6 );
			$args['limit'] = count( $args['include'] );
			$args['orderby'] = 'include';
		} elseif ( 'producer' === $source && ! empty( $block['producer_taxonomy'] ) && ! empty( $block['producer_term_id'] ) && taxonomy_exists( $block['producer_taxonomy'] ) ) {
			$ids = get_posts(
				array(
					'post_type' => 'product', 'post_status' => 'publish', 'posts_per_page' => $count, 'fields' => 'ids',
					'tax_query' => array( array( 'taxonomy' => $block['producer_taxonomy'], 'field' => 'term_id', 'terms' => absint( $block['producer_term_id'] ) ) ), // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_tax_query -- bounded editor query.
				)
			);
			$args['include'] = $ids;
			$args['orderby'] = 'include';
		}
		if ( isset( $args['include'] ) && ! $args['include'] ) {
			return array();
		}
		return array_values( array_filter( wc_get_products( $args ), static function ( $product ) { return $product instanceof WC_Product && $product->is_visible(); } ) );
	}

	private static function render_products( $block, $settings ) {
		if ( ! class_exists( 'WooCommerce' ) ) {
			return '<p style="color:#7b8794;font:14px/1.5 Arial,sans-serif">' . esc_html__( 'WooCommerce is currently unavailable.', 'contactpanda' ) . '</p>';
		}
		$products = self::resolve_products( $block );
		if ( ! $products ) {
			return '<p style="color:#7b8794;font:14px/1.5 Arial,sans-serif">' . esc_html__( 'No matching products were found.', 'contactpanda' ) . '</p>';
		}
		$font = esc_attr( $settings['font_family'] );
		$image_ratio_key = isset( $block['image_ratio'] ) && in_array( $block['image_ratio'], array( 'original', '1:1', '4:5', '4:3', '16:9' ), true ) ? $block['image_ratio'] : '1:1';
		$image_style = 'original' === $image_ratio_key ? 'height:auto' : 'aspect-ratio:' . str_replace( ':', '/', $image_ratio_key ) . ';object-fit:cover';
		$html = '<table role="presentation" width="100%" cellspacing="0" cellpadding="0" border="0" style="margin:0 0 22px">';
		$columns = min( 3, max( 1, absint( $block['columns'] ?? 2 ) ) );
		foreach ( array_chunk( $products, $columns ) as $row ) {
			$html .= '<tr>';
			foreach ( $row as $product ) {
				$image = wp_get_attachment_image_url( $product->get_image_id(), 'large' ) ?: wc_placeholder_img_src( 'woocommerce_single' );
				$details = array_filter( array( self::product_field_text( $product, $block['extra_field'] ?? '' ) ), 'strlen' );
				if ( ! empty( $block['show_categories'] ) ) { $names = wp_get_post_terms( $product->get_id(), 'product_cat', array( 'fields' => 'names' ) ); if ( ! is_wp_error( $names ) && $names ) $details[] = implode( ', ', $names ); }
				if ( ! empty( $block['show_brands'] ) ) foreach ( array( 'product_brand', 'pwb-brand', 'yith_product_brand', 'pa_hersteller', 'pa_produzent' ) as $taxonomy ) { if ( taxonomy_exists( $taxonomy ) ) { $names = wp_get_post_terms( $product->get_id(), $taxonomy, array( 'fields' => 'names' ) ); if ( ! is_wp_error( $names ) && $names ) { $details[] = implode( ', ', $names ); break; } } }
				$html .= '<td class="contactpanda-product-cell" width="' . floor( 100 / $columns ) . '%" valign="top" style="padding:10px;text-align:center"><a href="' . esc_url( $product->get_permalink() ) . '" style="color:' . esc_attr( $settings['text_color'] ) . ';text-decoration:none"><img src="' . esc_url( $image ) . '" alt="' . esc_attr( $product->get_name() ) . '" style="display:block;width:100%;' . esc_attr( $image_style ) . ';margin:0 auto 10px;border:0"><strong style="font:700 15px/1.35 ' . $font . '">' . esc_html( $product->get_name() ) . '</strong></a>' . ( $details ? '<div style="margin-top:5px;color:#6b7785;font:12px/1.35 ' . $font . '">' . esc_html( implode( ' · ', $details ) ) . '</div>' : '' ) . ( ! empty( $block['show_price'] ) ? '<div style="margin-top:6px;color:' . esc_attr( $settings['base_color'] ) . ';font:700 14px/1.3 ' . $font . '">' . wp_kses_post( $product->get_price_html() ) . '</div>' : '' ) . '</td>';
			}
			for ( $empty = count( $row ); $empty < $columns; $empty++ ) $html .= '<td width="' . floor( 100 / $columns ) . '%"></td>';
			$html .= '</tr>';
		}
		return $html . '</table>';
	}

	private static function render_posts( $block, $settings ) {
		$count = min( 6, max( 1, absint( $block['count'] ?? 2 ) ) ); $source = $block['source'] ?? 'latest';
		$post_type = isset( $block['post_type'] ) ? sanitize_key( $block['post_type'] ) : 'post';
		$post_type_object = get_post_type_object( $post_type );
		if ( ! $post_type_object || empty( $post_type_object->public ) || in_array( $post_type, array( 'attachment', 'product', 'tribe_events' ), true ) ) $post_type = 'post';
		$post_taxonomy = ! empty( $block['post_taxonomy'] ) ? sanitize_key( $block['post_taxonomy'] ) : self::preferred_post_taxonomy( $post_type );
		$args = array( 'post_type' => $post_type, 'post_status' => 'publish', 'posts_per_page' => $count, 'orderby' => 'date', 'order' => 'DESC' );
		if ( 'category' === $source && ! empty( $block['category_id'] ) && $post_taxonomy && in_array( $post_taxonomy, get_object_taxonomies( $post_type ), true ) ) $args['tax_query'] = array( array( 'taxonomy' => $post_taxonomy, 'field' => 'term_id', 'terms' => absint( $block['category_id'] ) ) ); // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_tax_query -- bounded newsletter query.
		elseif ( 'manual' === $source ) { $args['post__in'] = array_slice( (array) ( $block['post_ids'] ?? array() ), 0, $count ); $args['orderby'] = 'post__in'; }
		$posts = get_posts( $args ); if ( ! $posts ) return '<p style="color:#7b8794">' . esc_html__( 'No matching posts were found.', 'contactpanda' ) . '</p>';
		$columns = min( 3, max( 1, absint( $block['columns'] ?? 2 ) ) ); $font = esc_attr( $settings['font_family'] ); $image_ratio_key = isset( $block['image_ratio'] ) && in_array( $block['image_ratio'], array( 'original', '1:1', '4:5', '4:3', '16:9' ), true ) ? $block['image_ratio'] : '1:1'; $image_style = 'original' === $image_ratio_key ? 'height:auto' : 'aspect-ratio:' . str_replace( ':', '/', $image_ratio_key ) . ';object-fit:cover'; $html = '<table role="presentation" width="100%" cellspacing="0" cellpadding="0" border="0" style="margin:0 0 22px">';
		foreach ( array_chunk( $posts, $columns ) as $row ) { $html .= '<tr>'; foreach ( $row as $post ) { $image = get_the_post_thumbnail_url( $post, 'large' ); $html .= '<td class="contactpanda-post-cell" width="' . floor( 100 / $columns ) . '%" valign="top" style="padding:10px">' . ( ! empty( $block['show_image'] ) && $image ? '<img src="' . esc_url( $image ) . '" alt="" style="display:block;width:100%;' . esc_attr( $image_style ) . ';margin-bottom:10px">' : '' ) . ( ! empty( $block['show_title'] ) ? '<a href="' . esc_url( get_permalink( $post ) ) . '" style="color:' . esc_attr( $settings['text_color'] ) . ';text-decoration:none"><strong style="font:700 16px/1.35 ' . $font . '">' . esc_html( get_the_title( $post ) ) . '</strong></a>' : '' ) . ( ! empty( $block['show_excerpt'] ) ? '<p style="font:13px/1.5 ' . $font . '">' . esc_html( wp_trim_words( wp_strip_all_tags( get_the_excerpt( $post ) ), 24 ) ) . '</p>' : '' ) . '</td>'; } $html .= '</tr>'; }
		return $html . '</table>';
	}

	private static function render_events( $block, $settings ) {
		$count = min( 6, max( 1, absint( $block['count'] ?? 2 ) ) );
		$columns = min( 3, max( 1, absint( $block['columns'] ?? 2 ) ) );
		$image_ratio = str_replace( ':', '/', isset( $block['image_ratio'] ) && in_array( $block['image_ratio'], array( '1:1', '4:5', '4:3', '16:9' ), true ) ? $block['image_ratio'] : '1:1' );
		$source = isset( $block['source'] ) ? sanitize_key( $block['source'] ) : ( ! empty( $block['event_ids'] ) ? 'manual' : 'upcoming' );
		if ( 'featured' === $source || 'category' === $source ) $source = 'all'; // Compatibility with blocks saved before combined filters were introduced.
		$ids = array();
		if ( 'manual' === $source ) {
			$ids = array_slice( array_filter( array_map( 'absint', (array) ( $block['event_ids'] ?? array() ) ) ), 0, $count );
		} else {
			$now = current_time( 'mysql' );
			$args = array( 'post_type' => 'tribe_events', 'post_status' => 'publish', 'posts_per_page' => $count, 'fields' => 'ids', 'meta_key' => '_EventStartDate', 'orderby' => 'meta_value', 'order' => 'desc' === ( $block['event_order'] ?? '' ) ? 'DESC' : 'ASC' ); // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- bounded dynamic newsletter query.
			$meta_query = array( 'relation' => 'AND' );
			if ( 'upcoming' === $source ) $meta_query[] = array( 'key' => '_EventStartDate', 'value' => $now, 'compare' => '>=', 'type' => 'DATETIME' );
			elseif ( 'past' === $source ) $meta_query[] = array( 'key' => '_EventEndDate', 'value' => $now, 'compare' => '<', 'type' => 'DATETIME' );
			elseif ( 'current' === $source ) { $meta_query[] = array( 'key' => '_EventStartDate', 'value' => $now, 'compare' => '<=', 'type' => 'DATETIME' ); $meta_query[] = array( 'key' => '_EventEndDate', 'value' => $now, 'compare' => '>=', 'type' => 'DATETIME' ); }
			if ( ! empty( $block['featured_only'] ) ) $meta_query[] = array( 'key' => '_tribe_featured', 'value' => '1' );
			if ( count( $meta_query ) > 1 ) $args['meta_query'] = $meta_query; // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- bounded dynamic newsletter query.
			if ( ! empty( $block['category_id'] ) ) $args['tax_query'] = array( array( 'taxonomy' => 'tribe_events_cat', 'field' => 'term_id', 'terms' => absint( $block['category_id'] ) ) ); // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_tax_query -- bounded dynamic newsletter query.
			$ids = get_posts( $args );
		}
		if ( ! $ids ) return '<p style="color:#7b8794">' . esc_html__( 'No matching events were found.', 'contactpanda' ) . '</p>';
		$html = '<table role="presentation" width="100%" cellspacing="0" cellpadding="0" border="0" style="margin:0 0 22px">';
		foreach ( array_chunk( $ids, $columns ) as $row ) {
			$html .= '<tr>';
			foreach ( $row as $event_id ) {
				if ( 'publish' !== get_post_status( $event_id ) ) continue;
				$date = function_exists( 'tribe_get_start_date' ) ? tribe_get_start_date( $event_id, false, get_option( 'date_format' ) . ' ' . get_option( 'time_format' ) ) : get_the_date( '', $event_id );
				$image = get_the_post_thumbnail_url( $event_id, 'large' );
				$image_style = 'original' === ( $block['image_format'] ?? '' ) ? 'height:auto' : 'aspect-ratio:' . esc_attr( $image_ratio ) . ';object-fit:' . ( 'contain' === ( $block['image_fit'] ?? '' ) ? 'contain' : 'cover' );
				$location = function_exists( 'tribe_get_venue' ) ? (string) tribe_get_venue( $event_id ) : '';
				$alignment = 'center' === ( $block['text_alignment'] ?? '' ) ? 'center' : 'left';
				$html .= '<td class="contactpanda-event-cell" width="' . floor( 100 / $columns ) . '%" valign="top" style="padding:10px;text-align:' . esc_attr( $alignment ) . '">' . ( ! empty( $block['show_image'] ) && $image ? '<img src="' . esc_url( $image ) . '" alt="" style="display:block;width:100%;' . $image_style . ';margin-bottom:10px">' : '' ) . '<strong style="font:700 17px/1.35 ' . esc_attr( $settings['font_family'] ) . '"><a href="' . esc_url( get_permalink( $event_id ) ) . '" style="color:' . esc_attr( $settings['text_color'] ) . '">' . esc_html( get_the_title( $event_id ) ) . '</a></strong>' . ( ! empty( $block['show_date'] ) && $date ? '<br><span style="font:14px/1.5 ' . esc_attr( $settings['font_family'] ) . '">' . esc_html( $date ) . '</span>' : '' ) . ( ! empty( $block['show_location'] ) && $location ? '<br><span style="font:14px/1.5 ' . esc_attr( $settings['font_family'] ) . '">' . esc_html( $location ) . '</span>' : '' ) . '</td>';
			}
			$html .= '</tr>';
		}
		return $html . '</table>';
	}

	private static function render_footer( $settings ) {
		$company = $settings['legal_name'] ?: $settings['company_name'];
		$address = array_filter( array( $settings['street'], trim( $settings['postcode'] . ' ' . $settings['city'] ), $settings['country'] ) );
		$legal = array_filter( array( $settings['vat_id'], $settings['company_register'] ) );
		$contact = array_filter( array( $settings['phone'], $settings['email'], $settings['website'] ) );
		$links = array();
		if ( $settings['privacy_url'] ) {
			$links[] = '<a style="color:inherit" href="' . esc_url( $settings['privacy_url'] ) . '">' . esc_html__( 'Privacy policy', 'contactpanda' ) . '</a>';
		}
		if ( $settings['imprint_url'] ) {
			$links[] = '<a style="color:inherit" href="' . esc_url( $settings['imprint_url'] ) . '">' . esc_html__( 'Imprint', 'contactpanda' ) . '</a>';
		}
		$parts = array();
		if ( $company ) {
			$parts[] = '<strong>' . esc_html( $company ) . '</strong>';
		}
		if ( $address ) {
			$parts[] = esc_html( implode( ', ', $address ) );
		}
		if ( $legal ) {
			$parts[] = esc_html( implode( ' · ', $legal ) );
		}
		if ( $contact ) {
			$parts[] = esc_html( implode( ' · ', $contact ) );
		}
		if ( $settings['footer_text'] ) {
			$parts[] = wp_kses_post( wpautop( $settings['footer_text'] ) );
		}
		if ( $links ) {
			$parts[] = implode( ' · ', $links );
		}
		$parts[] = '{unsubscribe_link}';
		return implode( '<br>', $parts );
	}

	private static function replace_placeholders( $html ) {
		$user = wp_get_current_user();
		$replacements = array(
			'{first_name}' => $user->first_name ?: __( 'First name', 'contactpanda' ),
			'{last_name}' => $user->last_name ?: __( 'Last name', 'contactpanda' ),
			'{company}' => get_bloginfo( 'name' ),
			'{salutation}' => __( 'Hello', 'contactpanda' ),
			'{unsubscribe_link}' => '<a href="#" style="color:#6676c5">' . esc_html__( 'Unsubscribe from newsletter', 'contactpanda' ) . '</a>',
		);
		return strtr( $html, $replacements );
	}

	private static function get_template( $id ) {
		global $wpdb;
		$table = ContactPanda_Newsletter_Schema::table_names()['templates'];
		return $wpdb->get_row( $wpdb->prepare( "SELECT * FROM %i WHERE id = %d LIMIT 1", $table, absint( $id ) ), ARRAY_A ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Owned ContactPanda tables have no WordPress object API; this repository method uses wpdb CRUD escaping or prepared identifiers/values, with authorization enforced at its entry points. Fresh CRM/recipient/import state is required for the next decision; no persistent result cache is used because consent, suppression, merges and external writers must be observed immediately.
	}

	private static function admin_nonce_action() {
		if ( ! current_user_can( self::capability() ) ) {
			wp_die( esc_html__( 'You do not have permission to manage email templates.', 'contactpanda' ) );
		}
		return self::NONCE_ACTION;
	}

	private static function ajax_nonce_action() {
		if ( ! current_user_can( self::capability() ) ) {
			wp_send_json_error( array( 'message' => __( 'You do not have permission.', 'contactpanda' ) ), 403 );
		}
		return self::NONCE_ACTION;
	}

	private static function notice_redirect( $success, $message, $id = 0, $return_to_editor = false ) {
		set_transient( 'contactpanda_newsletter_notice_' . get_current_user_id(), array( 'success' => $success, 'message' => $message ), MINUTE_IN_SECONDS );
		$url = $id ? admin_url( 'admin.php?page=contactpanda-newsletters&action=edit&template_id=' . absint( $id ) ) : admin_url( 'admin.php?page=contactpanda-newsletters' );
		if ( ! $id && $return_to_editor ) {
			$url = add_query_arg( 'action', 'new', $url );
		}
		wp_safe_redirect( $url );
		exit;
	}
}
