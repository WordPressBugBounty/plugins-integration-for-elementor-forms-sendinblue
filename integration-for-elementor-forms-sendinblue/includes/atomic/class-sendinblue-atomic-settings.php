<?php

// Exit if accessed directly
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

use Elementor\Modules\AtomicWidgets\Controls\Section;
use Elementor\Modules\AtomicWidgets\Controls\Types\Chips_Control;
use Elementor\Modules\AtomicWidgets\Controls\Types\Select_Control;
use Elementor\Modules\AtomicWidgets\Controls\Types\Switch_Control;
use Elementor\Modules\AtomicWidgets\Controls\Types\Text_Control;
use Elementor\Modules\AtomicWidgets\Elements\Atomic_Form\Atomic_Form;
use Elementor\Modules\AtomicWidgets\PropDependencies\Manager as Dependency_Manager;
use Elementor\Modules\AtomicWidgets\PropTypes\Primitives\Boolean_Prop_Type;
use Elementor\Modules\AtomicWidgets\PropTypes\Primitives\String_Prop_Type;
use Elementor\Modules\AtomicWidgets\PropTypes\Prop_Sensitivity;
use Elementor\Modules\Components\PropTypes\Overridable_Prop_Type;

/**
 * Adds the Brevo settings (props + editor panel) to the Elementor V4 "Form" element (e-form).
 *
 * Elementor MCP reads the same props schema, so every prop below carries a description
 * that tells an AI agent how to fill it. The API key is never configurable through MCP.
 *
 * The prop keys are the same as in the Pro version, so a form keeps working when you upgrade.
 */
class Sendinblue_Atomic_Settings {

	const ACTIONS_PROP = 'actions-after-submit';

	const ACTION_SUBSCRIBE   = 'brevo';
	const ACTION_UNSUBSCRIBE = 'brevo-unsubscribe';

	const API_KEY_SOURCE_DEFAULT = 'default';
	const API_KEY_SOURCE_CUSTOM  = 'custom';

	// Same priority as Elementor's own Mailchimp action, so the actions prop already exists.
	const PROPS_SCHEMA_PRIORITY = 5;

	public function __construct() {
		add_filter( 'elementor/atomic-widgets/props-schema', [ $this, 'register_props' ], self::PROPS_SCHEMA_PRIORITY );
		add_filter( 'elementor/atomic-widgets/controls', [ $this, 'register_controls' ], 10, 2 );
	}

	/**
	 * Build a dependency that shows a prop only when one (or both) of our actions is selected.
	 *
	 * @param bool  $subscribe   Show for the subscribe action.
	 * @param bool  $unsubscribe Show for the unsubscribe action.
	 * @param array $extra       Optional extra term (AND).
	 * @return array|null
	 */
	private function dependencies( $subscribe, $unsubscribe, array $extra = [] ) {
		if ( $subscribe && $unsubscribe ) {
			// Either action selected (relation OR).
			return Dependency_Manager::make( Dependency_Manager::RELATION_OR )
				->where( $this->contains_term( self::ACTION_SUBSCRIBE ) )
				->where( $this->contains_term( self::ACTION_UNSUBSCRIBE ) )
				->get();
		}

		$dependencies = Dependency_Manager::make( Dependency_Manager::RELATION_AND )
			->where( $this->contains_term( $subscribe ? self::ACTION_SUBSCRIBE : self::ACTION_UNSUBSCRIBE ) );

		if ( ! empty( $extra ) ) {
			$dependencies->where( $extra );
		}

		return $dependencies->get();
	}

	private function eq_term( $prop, $value = true ) {
		return [
			'operator' => 'eq',
			'path'     => [ $prop ],
			'value'    => $value,
			'effect'   => 'hide',
		];
	}

	private function contains_term( $action ) {
		return [
			'operator' => 'contains',
			'path'     => [ self::ACTIONS_PROP ],
			'value'    => $action,
			'effect'   => 'hide',
		];
	}

	public function register_props( array $schema ) {
		if ( ! isset( $schema[ self::ACTIONS_PROP ] ) ) {
			return $schema;
		}

		$description = $schema[ self::ACTIONS_PROP ]->get_meta()['description'] ?? '';
		$schema[ self::ACTIONS_PROP ]->description( trim(
			$description . ' Also valid: brevo (adds or updates the contact in Brevo, with optional double opt-in) and brevo-unsubscribe (DELETES the submitted email address from Brevo).'
		) );

		$ignore_overridable = Overridable_Prop_Type::ignore();

		// --- Shared: API key -------------------------------------------------
		$schema['brevo-api-key-source'] = String_Prop_Type::make()
			->enum( [ self::API_KEY_SOURCE_DEFAULT, self::API_KEY_SOURCE_CUSTOM ] )
			->default( self::API_KEY_SOURCE_DEFAULT )
			->set_dependencies( $this->dependencies( true, true ) )
			->meta( $ignore_overridable )
			->meta( 'llm_configurable', false )
			->meta( Prop_Sensitivity::not_exportable() )
			->description( 'Which Brevo API key the form uses: "default" is the global key saved under Settings > Brevo, "custom" is a key entered on this form in the editor (agents cannot read or set that key). Keep "default" unless the user already entered a custom key in the editor.' );

		$schema['brevo-api-key'] = String_Prop_Type::make()
			->default( '' )
			// Only shown when the source is "custom" (the source select itself only shows for our actions).
			->set_dependencies( Dependency_Manager::make( Dependency_Manager::RELATION_AND )
				->where( [
					'operator' => 'eq',
					'path'     => [ 'brevo-api-key-source' ],
					'value'    => self::API_KEY_SOURCE_CUSTOM,
					'effect'   => 'hide',
				] )
				->get() )
			->meta( $ignore_overridable )
			->meta( 'llm_configurable', false )
			->meta( Prop_Sensitivity::sensitive() )
			->description( 'Editor only: Brevo API key when brevo-api-key-source is "custom". Set in the editor, never via MCP.' );

		// --- Subscribe -------------------------------------------------------
		$subscribe = $this->dependencies( true, false );

		$schema['brevo-email-field'] = String_Prop_Type::make()
			->default( 'e-form-email' )
			->set_dependencies( $subscribe )
			->meta( $ignore_overridable )
			->description( 'ID (the field\'s CSS ID, set under its Advanced settings) of the form field that holds the email address to subscribe.' );

		$schema['brevo-list-ids'] = String_Prop_Type::make()
			->default( '' )
			->set_dependencies( $subscribe )
			->meta( $ignore_overridable )
			->description( 'Numeric ID of the Brevo list the contact is added to, e.g. "5". The free version supports one list. Agents cannot look up list IDs: only set it when the user gives the ID.' );

		$schema['brevo-firstname-attribute'] = String_Prop_Type::make()
			->default( 'FIRSTNAME' )
			->set_dependencies( $subscribe )
			->meta( $ignore_overridable )
			->description( 'Exact name of the Brevo contact attribute that receives the first name, e.g. FIRSTNAME (or VORNAME on German accounts). Leave empty to skip. Can also be SMS or WHATSAPP to send a phone number.' );

		$schema['brevo-firstname-field'] = String_Prop_Type::make()
			->default( 'e-form-first-name' )
			->set_dependencies( $subscribe )
			->meta( $ignore_overridable )
			->description( 'ID (the field\'s CSS ID) of the form field whose value is sent to brevo-firstname-attribute. Leave empty to skip. Empty submitted values are never sent, so existing Brevo data is not overwritten.' );

		$schema['brevo-firstname-country-code'] = String_Prop_Type::make()
			->default( '32' )
			->set_dependencies( $subscribe )
			->meta( $ignore_overridable )
			->description( 'Only used when brevo-firstname-attribute is SMS or WHATSAPP: country code without + or 00 (32 = Belgium, 1 = USA). A local number like 0471234567 becomes 32471234567.' );

		$schema['brevo-lastname-attribute'] = String_Prop_Type::make()
			->default( 'LASTNAME' )
			->set_dependencies( $subscribe )
			->meta( $ignore_overridable )
			->description( 'Exact name of the Brevo contact attribute that receives the last name, e.g. LASTNAME (or NACHNAME on German accounts). Leave empty to skip. Can also be SMS or WHATSAPP to send a phone number.' );

		$schema['brevo-lastname-field'] = String_Prop_Type::make()
			->default( 'e-form-last-name' )
			->set_dependencies( $subscribe )
			->meta( $ignore_overridable )
			->description( 'ID (the field\'s CSS ID) of the form field whose value is sent to brevo-lastname-attribute. Leave empty to skip. Empty submitted values are never sent, so existing Brevo data is not overwritten.' );

		$schema['brevo-lastname-country-code'] = String_Prop_Type::make()
			->default( '32' )
			->set_dependencies( $subscribe )
			->meta( $ignore_overridable )
			->description( 'Only used when brevo-lastname-attribute is SMS or WHATSAPP: country code without + or 00 (32 = Belgium, 1 = USA).' );

		$schema['brevo-gdpr'] = Boolean_Prop_Type::make()
			->default( false )
			->set_dependencies( $subscribe )
			->meta( $ignore_overridable )
			->description( 'When true, the contact is only sent to Brevo if the acceptance / checkbox field in brevo-gdpr-field is checked.' );

		$schema['brevo-gdpr-field'] = String_Prop_Type::make()
			->default( '' )
			->set_dependencies( $this->dependencies( true, false, $this->eq_term( 'brevo-gdpr', true ) ) )
			->meta( $ignore_overridable )
			->description( 'Used when brevo-gdpr is true. ID of the acceptance / checkbox field. If it is not checked, nothing is sent to Brevo.' );

		$schema['brevo-double-opt-in'] = Boolean_Prop_Type::make()
			->default( false )
			->set_dependencies( $subscribe )
			->meta( $ignore_overridable )
			->description( 'When true, Brevo sends a double opt-in confirmation email instead of adding the contact directly. Requires brevo-doi-template-id.' );

		$doi = $this->dependencies( true, false, $this->eq_term( 'brevo-double-opt-in', true ) );

		$schema['brevo-doi-template-id'] = String_Prop_Type::make()
			->default( '' )
			->set_dependencies( $doi )
			->meta( $ignore_overridable )
			->description( 'Numeric ID of the Brevo double opt-in template. Only used when brevo-double-opt-in is true. Agents cannot look it up: only set it when the user gives the ID.' );

		$schema['brevo-doi-redirect-url'] = String_Prop_Type::make()
			->default( '' )
			->set_dependencies( $doi )
			->meta( $ignore_overridable )
			->description( 'Absolute URL the contact lands on after confirming the double opt-in. Defaults to the site URL.' );

		$schema['brevo-doi-skip-existing'] = Boolean_Prop_Type::make()
			->default( false )
			->set_dependencies( $doi )
			->meta( $ignore_overridable )
			->description( 'When true, contacts that already exist in Brevo skip the double opt-in email (their fields are still updated).' );

		// --- Unsubscribe -----------------------------------------------------
		$unsubscribe = $this->dependencies( false, true );

		$schema['brevo-unsubscribe-email-field'] = String_Prop_Type::make()
			->default( 'e-form-email' )
			->set_dependencies( $unsubscribe )
			->meta( $ignore_overridable )
			->description( 'ID (the field\'s CSS ID) of the form field that holds the email address to remove from Brevo. WARNING: this action DELETES the contact in Brevo.' );

		$schema['brevo-unsubscribe-gdpr'] = Boolean_Prop_Type::make()
			->default( false )
			->set_dependencies( $unsubscribe )
			->meta( $ignore_overridable )
			->description( 'When true, the contact is only deleted if the checkbox field in brevo-unsubscribe-gdpr-field is checked.' );

		$schema['brevo-unsubscribe-gdpr-field'] = String_Prop_Type::make()
			->default( '' )
			->set_dependencies( $this->dependencies( false, true, $this->eq_term( 'brevo-unsubscribe-gdpr', true ) ) )
			->meta( $ignore_overridable )
			->description( 'Used when brevo-unsubscribe-gdpr is true. ID of an acceptance / checkbox field. If it is not checked, nothing is deleted.' );

		return $schema;
	}

	public function register_controls( array $controls, $element ) {
		if ( ! ( $element instanceof Atomic_Form ) ) {
			return $controls;
		}

		$this->add_action_chips( $controls );

		$position = count( $controls );
		foreach ( $controls as $index => $control ) {
			if ( $control instanceof Section && 'settings' === $control->get_id() ) {
				$position = $index;
				break;
			}
		}

		array_splice( $controls, $position, 0, [ $this->make_section() ] );

		return $controls;
	}

	private function add_action_chips( array $controls ) {
		foreach ( $controls as $control ) {
			if ( ! ( $control instanceof Section ) ) {
				continue;
			}

			foreach ( $control->get_items() as $item ) {
				if ( $item instanceof Chips_Control && self::ACTIONS_PROP === $item->get_bind() ) {
					$item->set_options( array_merge( $item->get_props()['options'] ?? [], [
						[
							'label' => __( 'Brevo', 'sendinblue-elementor-integration' ),
							'value' => self::ACTION_SUBSCRIBE,
						],
						[
							'label' => __( 'Brevo Unsubscribe', 'sendinblue-elementor-integration' ),
							'value' => self::ACTION_UNSUBSCRIBE,
						],
					] ) );

					return;
				}
			}
		}
	}

	private function make_section() {
		return Section::make()
			->set_label( __( 'Brevo', 'sendinblue-elementor-integration' ) )
			->set_items( [
				Select_Control::bind_to( 'brevo-api-key-source' )
					->set_options( [
						[ 'value' => self::API_KEY_SOURCE_DEFAULT, 'label' => __( 'Global key (plugin settings)', 'sendinblue-elementor-integration' ) ],
						[ 'value' => self::API_KEY_SOURCE_CUSTOM, 'label' => __( 'Custom', 'sendinblue-elementor-integration' ) ],
					] )
					->set_label( __( 'API key', 'sendinblue-elementor-integration' ) )
					->set_description( sprintf(
						/* translators: %s: URL of the plugin settings page */
						__( 'Set the global key under %s', 'sendinblue-elementor-integration' ),
						admin_url( 'options-general.php?page=webtica-sendinblue-free' )
					) ),
				Text_Control::bind_to( 'brevo-api-key' )
					->set_label( __( 'Custom API key', 'sendinblue-elementor-integration' ) ),
				Text_Control::bind_to( 'brevo-list-ids' )
					->set_label( __( 'Brevo List ID', 'sendinblue-elementor-integration' ) )
					->set_description( __( 'Enter your list number', 'sendinblue-elementor-integration' ) ),
				Text_Control::bind_to( 'brevo-email-field' )
					->set_label( __( 'Email Field ID', 'sendinblue-elementor-integration' ) )
					->set_description( __( 'Enter the email field id - you can find this under the email field advanced tab', 'sendinblue-elementor-integration' ) ),
				Text_Control::bind_to( 'brevo-firstname-attribute' )
					->set_label( __( 'Name Field attribute (Optional)', 'sendinblue-elementor-integration' ) )
					->set_description( __( 'Exact Brevo attribute name for the first name, e.g. FIRSTNAME - Leave empty to skip this field', 'sendinblue-elementor-integration' ) ),
				Text_Control::bind_to( 'brevo-firstname-field' )
					->set_label( __( 'Name Field ID (Optional)', 'sendinblue-elementor-integration' ) )
					->set_description( __( 'Enter the name field id - you can find this under the name field advanced tab', 'sendinblue-elementor-integration' ) ),
				Text_Control::bind_to( 'brevo-firstname-country-code' )
					->set_label( __( 'Name: country code (SMS/WHATSAPP only)', 'sendinblue-elementor-integration' ) )
					->set_description( __( 'Only used when the attribute is SMS or WHATSAPP. Without + or 00 (e.g., 32 for Belgium)', 'sendinblue-elementor-integration' ) ),
				Text_Control::bind_to( 'brevo-lastname-attribute' )
					->set_label( __( 'Lastname Field attribute (Optional)', 'sendinblue-elementor-integration' ) )
					->set_description( __( 'Exact Brevo attribute name for the last name, e.g. LASTNAME - Leave empty to skip this field', 'sendinblue-elementor-integration' ) ),
				Text_Control::bind_to( 'brevo-lastname-field' )
					->set_label( __( 'Lastname Field ID (Optional)', 'sendinblue-elementor-integration' ) )
					->set_description( __( 'Enter the lastname field id - you can find this under the lastname field advanced tab', 'sendinblue-elementor-integration' ) ),
				Text_Control::bind_to( 'brevo-lastname-country-code' )
					->set_label( __( 'Lastname: country code (SMS/WHATSAPP only)', 'sendinblue-elementor-integration' ) )
					->set_description( __( 'Only used when the attribute is SMS or WHATSAPP. Without + or 00 (e.g., 32 for Belgium)', 'sendinblue-elementor-integration' ) ),
				Switch_Control::bind_to( 'brevo-gdpr' )
					->set_label( __( 'GDPR Checkbox', 'sendinblue-elementor-integration' ) ),
				Text_Control::bind_to( 'brevo-gdpr-field' )
					->set_label( __( 'Acceptance Field ID', 'sendinblue-elementor-integration' ) )
					->set_description( __( 'Enter the acceptance checkbox field id - you can find this under the acceptance field advanced tab - if the acceptance checkbox is not checked then the email and extra information will not be added to the list', 'sendinblue-elementor-integration' ) ),
				Switch_Control::bind_to( 'brevo-double-opt-in' )
					->set_label( __( 'Double Opt-in', 'sendinblue-elementor-integration' ) ),
				Text_Control::bind_to( 'brevo-doi-template-id' )
					->set_label( __( 'Double Opt-in Template ID', 'sendinblue-elementor-integration' ) )
					->set_description( __( 'Enter your double opt-in template ID', 'sendinblue-elementor-integration' ) ),
				Text_Control::bind_to( 'brevo-doi-redirect-url' )
					->set_label( __( 'Double Opt-in Redirect URL', 'sendinblue-elementor-integration' ) )
					->set_description( __( 'Enter the url you want to redirect to after the subscriber confirms double opt-in', 'sendinblue-elementor-integration' ) ),
				Switch_Control::bind_to( 'brevo-doi-skip-existing' )
					->set_label( __( 'Check if user already exists - Skip Double Opt-in', 'sendinblue-elementor-integration' ) )
					->set_description( __( 'Note: This will skip the notification email. This will still update the users fields', 'sendinblue-elementor-integration' ) ),
				Text_Control::bind_to( 'brevo-unsubscribe-email-field' )
					->set_label( __( 'Unsubscribe: email field ID', 'sendinblue-elementor-integration' ) )
					->set_description( __( 'Warning: this action deletes the contact in Brevo.', 'sendinblue-elementor-integration' ) ),
				Switch_Control::bind_to( 'brevo-unsubscribe-gdpr' )
					->set_label( __( 'Unsubscribe: GDPR Checkbox', 'sendinblue-elementor-integration' ) ),
				Text_Control::bind_to( 'brevo-unsubscribe-gdpr-field' )
					->set_label( __( 'Unsubscribe: Acceptance Field ID', 'sendinblue-elementor-integration' ) )
					->set_description( __( 'Enter the acceptance checkbox field id - if the checkbox is not checked then the contact is not removed', 'sendinblue-elementor-integration' ) ),
			] );
	}
}
