<?php

// Exit if accessed directly
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

use ElementorPro\Modules\AtomicForm\Actions\Action_Base;

/**
 * Shared helpers for the Brevo actions of the Elementor V4 form (e-form).
 */
trait Sendinblue_Atomic_Action_Helpers {

	/**
	 * Elementor only catches Exceptions around actions: a PHP Error would break the submit
	 * request without any message. Catch everything, log it and return a failed result.
	 */
	public function execute( array $form_data, array $widget_settings, array $context ): array {
		try {
			return $this->do_execute( $form_data, $widget_settings, $context );
		} catch ( \Throwable $e ) {
			error_log( 'Brevo V4 form action error (' . $this->get_type() . '): ' . $e->getMessage() . ' in ' . $e->getFile() . ':' . $e->getLine() );
			return $this->failure( __( 'Brevo action failed, see the PHP error log', 'sendinblue-elementor-integration' ) );
		}
	}

	private function get_string( array $settings, $key ) {
		$value = isset( $settings[ $key ] ) ? $settings[ $key ] : '';
		return is_string( $value ) ? trim( $value ) : '';
	}

	/**
	 * Resolve the API key (global or custom). Returns '' when none is available.
	 */
	private function resolve_api_key( array $settings ) {
		if ( Sendinblue_Atomic_Settings::API_KEY_SOURCE_CUSTOM === $this->get_string( $settings, 'brevo-api-key-source' ) ) {
			return $this->get_string( $settings, 'brevo-api-key' );
		}

		$options = get_option( 'webtica_sendinblue_option_name' );
		return ( is_array( $options ) && isset( $options['global_api_key_webtica_sendinblue'] ) ) ? trim( (string) $options['global_api_key_webtica_sendinblue'] ) : '';
	}

	/**
	 * The V4 form posts values keyed by element ID, while the settings refer to the
	 * field's CSS ID. Translate every referenced field ID and return a flat map.
	 *
	 * @param array $form_data Submitted values keyed by element ID.
	 * @param array $context   Action context (contains cssid_map).
	 * @return array Submitted values keyed by both element ID and CSS ID.
	 */
	private function build_fields( array $form_data, array $context ) {
		$fields    = $form_data;
		$cssid_map = isset( $context['cssid_map'] ) && is_array( $context['cssid_map'] ) ? $context['cssid_map'] : [];

		foreach ( $cssid_map as $cssid => $element_id ) {
			if ( array_key_exists( $element_id, $form_data ) ) {
				$fields[ $cssid ] = $form_data[ $element_id ];
			}
		}

		return $fields;
	}

	/**
	 * Allow "[field id="x"]" and plain IDs for field references.
	 */
	private function clean_field_id( $value ) {
		$value = trim( (string) $value );
		if ( preg_match( '/\[field id=["\']?([^"\'\]]+)["\']?\]/', $value, $matches ) ) {
			return $matches[1];
		}
		return $value;
	}

	/**
	 * The shared Brevo logic expects "on" for a checked box.
	 */
	private function normalize_checkbox( $value ) {
		if ( is_array( $value ) ) {
			$value = implode( '', array_map( 'strval', $value ) );
		}
		$value = strtolower( trim( (string) $value ) );
		return ( '' === $value || in_array( $value, [ '0', 'false', 'no', 'off' ], true ) ) ? '' : 'on';
	}

	/**
	 * Log a failed Brevo call (always, so a lost lead is never silent) and return a failed result.
	 *
	 * @param WP_Error $error Error returned by the shared Brevo logic.
	 */
	private function failure_from_error( $error ) {
		error_log( 'Brevo V4 form action (' . $this->get_type() . '): ' . $error->get_error_message() );

		return $this->failure( __( 'Brevo could not process this submission, see the PHP error log', 'sendinblue-elementor-integration' ) );
	}
}

/**
 * Brevo "subscribe" action for Elementor V4 forms.
 */
class Sendinblue_Atomic_Subscribe_Action extends Action_Base {

	use Sendinblue_Atomic_Action_Helpers;

	public function get_type(): string {
		return Sendinblue_Atomic_Settings::ACTION_SUBSCRIBE;
	}

	private function do_execute( array $form_data, array $widget_settings, array $context ): array {
		$api_key = $this->resolve_api_key( $widget_settings );
		if ( '' === $api_key ) {
			return $this->failure( __( 'Brevo API key is not set', 'sendinblue-elementor-integration' ) );
		}

		$fields      = $this->build_fields( $form_data, $context );
		$email_field = $this->clean_field_id( $this->get_string( $widget_settings, 'brevo-email-field' ) );

		if ( '' === $email_field ) {
			return $this->failure( __( 'Brevo email field ID is not set', 'sendinblue-elementor-integration' ) );
		}

		$email = isset( $fields[ $email_field ] ) && is_string( $fields[ $email_field ] ) ? trim( $fields[ $email_field ] ) : '';
		if ( '' === $email || ! is_email( $email ) ) {
			return $this->failure( __( 'Brevo requires a valid email address', 'sendinblue-elementor-integration' ) );
		}
		$fields[ $email_field ] = $email;

		$list_id = $this->get_string( $widget_settings, 'brevo-list-ids' );
		if ( '' === $list_id || ! ctype_digit( $list_id ) || (int) $list_id < 1 ) {
			return $this->failure( __( 'Brevo list ID is not set (enter one numeric list ID)', 'sendinblue-elementor-integration' ) );
		}

		// Build the v3 style settings so the proven Brevo logic is shared.
		$settings = [
			'sendinblue_use_global_api_key' => '',
			'sendinblue_api'                => $api_key,
			'sendinblue_email_field'        => $email_field,
			'sendinblue_list'               => $list_id,
		];

		$gdpr_field = ! empty( $widget_settings['brevo-gdpr'] ) ? $this->clean_field_id( $this->get_string( $widget_settings, 'brevo-gdpr-field' ) ) : '';
		if ( '' !== $gdpr_field ) {
			$settings['sendinblue_gdpr_checkbox']       = 'yes';
			$settings['sendinblue_gdpr_checkbox_field'] = $gdpr_field;
			$fields[ $gdpr_field ] = $this->normalize_checkbox( isset( $fields[ $gdpr_field ] ) ? $fields[ $gdpr_field ] : '' );

			if ( 'on' !== $fields[ $gdpr_field ] ) {
				return $this->success(
					__( 'Skipped: consent checkbox not checked', 'sendinblue-elementor-integration' ),
					[ 'log' => __( 'The GDPR checkbox was not checked, nothing was sent to Brevo.', 'sendinblue-elementor-integration' ) ]
				);
			}
		} elseif ( ! empty( $widget_settings['brevo-gdpr'] ) ) {
			return $this->failure( __( 'Brevo acceptance field ID is not set', 'sendinblue-elementor-integration' ) );
		}

		if ( ! empty( $widget_settings['brevo-double-opt-in'] ) ) {
			$template = $this->get_string( $widget_settings, 'brevo-doi-template-id' );
			if ( '' === $template || ! ctype_digit( $template ) ) {
				return $this->failure( __( 'Brevo double opt-in template ID is not set', 'sendinblue-elementor-integration' ) );
			}
			$settings['sendinblue_double_optin']              = 'yes';
			$settings['sendinblue_double_optin_template']     = $template;
			$settings['sendinblue_double_optin_redirect_url'] = esc_url_raw( $this->get_string( $widget_settings, 'brevo-doi-redirect-url' ) );
			if ( ! empty( $widget_settings['brevo-doi-skip-existing'] ) ) {
				$settings['sendinblue_double_optin_check_if_email_exists'] = 'yes';
			}
		}

		// First name and last name: attribute name + form field ID (+ country code for SMS/WHATSAPP).
		$name_field = $this->clean_field_id( $this->get_string( $widget_settings, 'brevo-firstname-field' ) );
		$settings['sendinblue_name_attribute_field'] = $this->get_string( $widget_settings, 'brevo-firstname-attribute' );
		$settings['sendinblue_name_field']           = $name_field;
		$settings['sendinblue_name_country_code']    = $this->get_string( $widget_settings, 'brevo-firstname-country-code' );

		$lastname_field = $this->clean_field_id( $this->get_string( $widget_settings, 'brevo-lastname-field' ) );
		$settings['sendinblue_last_name_attribute_field'] = $this->get_string( $widget_settings, 'brevo-lastname-attribute' );
		$settings['sendinblue_last_name_field']           = $lastname_field;
		$settings['sendinblue_last_name_country_code']    = $this->get_string( $widget_settings, 'brevo-lastname-country-code' );

		$result = Sendinblue_Integration_Action_After_Submit::instance()->process_submission( $settings, $fields );

		if ( is_wp_error( $result ) ) {
			return $this->failure_from_error( $result );
		}

		return $this->success( __( 'Contact sent to Brevo', 'sendinblue-elementor-integration' ) );
	}
}

/**
 * Brevo "unsubscribe" action for Elementor V4 forms (deletes the contact).
 */
class Sendinblue_Atomic_Unsubscribe_Action extends Action_Base {

	use Sendinblue_Atomic_Action_Helpers;

	public function get_type(): string {
		return Sendinblue_Atomic_Settings::ACTION_UNSUBSCRIBE;
	}

	private function do_execute( array $form_data, array $widget_settings, array $context ): array {
		$api_key = $this->resolve_api_key( $widget_settings );
		if ( '' === $api_key ) {
			return $this->failure( __( 'Brevo API key is not set', 'sendinblue-elementor-integration' ) );
		}

		$fields      = $this->build_fields( $form_data, $context );
		$email_field = $this->clean_field_id( $this->get_string( $widget_settings, 'brevo-unsubscribe-email-field' ) );

		if ( '' === $email_field ) {
			return $this->failure( __( 'Brevo email field ID is not set', 'sendinblue-elementor-integration' ) );
		}

		$email = isset( $fields[ $email_field ] ) && is_string( $fields[ $email_field ] ) ? trim( $fields[ $email_field ] ) : '';
		if ( '' === $email || ! is_email( $email ) ) {
			return $this->failure( __( 'Brevo requires a valid email address', 'sendinblue-elementor-integration' ) );
		}
		$fields[ $email_field ] = $email;

		$settings = [
			'sendinblue_unsubscribe_use_global_api_key' => '',
			'sendinblue_unsubscribe_api'                => $api_key,
			'sendinblue_unsubscribe_email_field'        => $email_field,
		];

		$gdpr_field = ! empty( $widget_settings['brevo-unsubscribe-gdpr'] ) ? $this->clean_field_id( $this->get_string( $widget_settings, 'brevo-unsubscribe-gdpr-field' ) ) : '';
		if ( '' !== $gdpr_field ) {
			$settings['sendinblue_unsubscribe_gdpr_checkbox']       = 'yes';
			$settings['sendinblue_unsubscribe_gdpr_checkbox_field'] = $gdpr_field;
			$fields[ $gdpr_field ] = $this->normalize_checkbox( isset( $fields[ $gdpr_field ] ) ? $fields[ $gdpr_field ] : '' );

			if ( 'on' !== $fields[ $gdpr_field ] ) {
				return $this->success(
					__( 'Skipped: consent checkbox not checked', 'sendinblue-elementor-integration' ),
					[ 'log' => __( 'The checkbox was not checked, nothing was sent to Brevo.', 'sendinblue-elementor-integration' ) ]
				);
			}
		} elseif ( ! empty( $widget_settings['brevo-unsubscribe-gdpr'] ) ) {
			return $this->failure( __( 'Brevo acceptance field ID is not set', 'sendinblue-elementor-integration' ) );
		}

		$result = Sendinblue_Integration_Unsubscribe_Action_After_Submit::instance()->process_submission( $settings, $fields );

		if ( is_wp_error( $result ) ) {
			return $this->failure_from_error( $result );
		}

		return $this->success( __( 'Unsubscribe request sent to Brevo', 'sendinblue-elementor-integration' ) );
	}
}
