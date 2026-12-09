<?php

defined( 'ABSPATH' ) || exit;

/** Present the general newsletter signup as an Avada Builder element. */
final class ContactPanda_Avada_Newsletter {
	const SHORTCODE = 'contactpanda_avada_newsletter';

	public static function register() {
		if ( ! function_exists( 'fusion_builder_map' ) || ! function_exists( 'fusion_builder_visibility_options' ) ) {
			return;
		}

		fusion_builder_map(
			array(
				'name'      => __( 'ContactPanda Newsletter Signup', 'contactpanda' ),
				'shortcode' => self::SHORTCODE,
				'icon'      => 'fusiona-envelope',
				'params'    => array(
					array(
						'type'       => 'radio_button_set',
						'heading'    => __( 'Form layout', 'contactpanda' ),
						'param_name' => 'layout',
						'default'    => 'wide',
						'value'      => array(
							'wide'    => __( 'Wide (fields side by side)', 'contactpanda' ),
							'stacked' => __( 'Tall (fields stacked)', 'contactpanda' ),
						),
					),
					array(
						'type'        => 'checkbox_button_set',
						'heading'     => __( 'Element Visibility', 'contactpanda' ),
						'param_name'  => 'hide_on_mobile',
						'default'     => fusion_builder_visibility_options( 'values' ),
						'value'       => fusion_builder_visibility_options( 'full' ),
						'description' => __( 'Choose which screen sizes display the signup form.', 'contactpanda' ),
					),
				),
			)
		);
		add_action( 'wp_enqueue_scripts', array( __CLASS__, 'enqueue_preview_styles' ) );
	}

	public static function shortcode( $attributes = array() ) {
		$attributes = shortcode_atts( array( 'layout' => 'wide', 'hide_on_mobile' => '' ), $attributes, self::SHORTCODE );
		$layout = 'stacked' === $attributes['layout'] ? 'stacked' : 'wide';
		$form = ContactPanda_Registration::newsletter_shortcode( array( 'layout' => 'stacked' === $layout ? 'compact' : 'wide' ) );
		if ( '' === $form ) {
			return '';
		}

		$wrapper = array( 'class' => 'contactpanda-avada-newsletter contactpanda-avada-newsletter--' . $layout );
		if ( function_exists( 'fusion_builder_visibility_atts' ) && function_exists( 'fusion_builder_visibility_options' ) ) {
			$visible = array_intersect( fusion_builder_visibility_options( 'values' ), array_map( 'trim', explode( ',', $attributes['hide_on_mobile'] ) ) );
			$wrapper = fusion_builder_visibility_atts( $visible, $wrapper );
		}

		return '<div class="' . esc_attr( $wrapper['class'] ) . '">' . $form . '</div>';
	}

	/** Include the form stylesheet when inserting the first signup in Live Builder. */
	public static function enqueue_preview_styles() {
		if ( function_exists( 'fusion_is_preview_frame' ) && fusion_is_preview_frame() ) {
			wp_enqueue_style( 'contactpanda-registration', CONTACTPANDA_URL . 'assets/contactpanda-registration.css', array(), CONTACTPANDA_ASSET_VERSION );
		}
	}
}
