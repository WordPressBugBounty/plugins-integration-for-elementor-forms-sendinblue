<?php

// Exit if accessed directly
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// Load migration class early to handle version upgrades
include_once( dirname(__FILE__).'/includes/class-sendinblue-attributes-manager.php' );
include_once( dirname(__FILE__).'/includes/class-sendinblue-migration.php' );

add_action( 'elementor_pro/init', function() {
	// Here its safe to include our action class file
	include_once( dirname(__FILE__).'/includes/class-sendinblue-integration-action.php' );
	include_once( dirname(__FILE__).'/includes/class-sendinblue-integration-unsubscribe-action.php' );

	// Instantiate the action class
	$sendinblue_integration_action = Sendinblue_Integration_Action_After_Submit::instance();
	$sendinblue_integration_unsubscribe_action = Sendinblue_Integration_Unsubscribe_Action_After_Submit::instance();

	// Register the action with form widget
	\ElementorPro\Plugin::instance()->modules_manager->get_modules( 'forms' )->add_form_action( $sendinblue_integration_action->get_name(), $sendinblue_integration_action );
	\ElementorPro\Plugin::instance()->modules_manager->get_modules( 'forms' )->add_form_action( $sendinblue_integration_unsubscribe_action->get_name(), $sendinblue_integration_unsubscribe_action );
});

/**
 * Elementor V4 (atomic) form support.
 *
 * Registers the Brevo actions for the "e-form" element. Does nothing when Elementor Pro's
 * atomic form module is not available (older Elementor / Pro, or experiment off), and
 * steps aside when the Pro version of this plugin already registered the same actions.
 */
add_action( 'elementor_pro/init', function() {
	if ( ! class_exists( '\ElementorPro\Modules\AtomicForm\Actions\Action_Runner' ) || ! class_exists( '\ElementorPro\Modules\AtomicForm\Actions\Action_Base' ) ) {
		return;
	}

	// The Pro version registers the same "brevo" actions (priority 20): do not register them twice.
	if ( class_exists( 'Sendinblue_PRO_Atomic_Settings', false ) ) {
		return;
	}

	include_once( dirname(__FILE__).'/includes/class-sendinblue-integration-action.php' );
	include_once( dirname(__FILE__).'/includes/class-sendinblue-integration-unsubscribe-action.php' );
	include_once( dirname(__FILE__).'/includes/atomic/class-sendinblue-atomic-settings.php' );
	include_once( dirname(__FILE__).'/includes/atomic/class-sendinblue-atomic-actions.php' );

	// Editor panel + props schema (also what Elementor MCP reads).
	new Sendinblue_Atomic_Settings();

	$register = function() {
		\ElementorPro\Modules\AtomicForm\Actions\Action_Runner::register_action( new Sendinblue_Atomic_Subscribe_Action() );
		\ElementorPro\Modules\AtomicForm\Actions\Action_Runner::register_action( new Sendinblue_Atomic_Unsubscribe_Action() );
	};

	if ( did_action( 'elementor_pro/atomic_forms/actions/register' ) ) {
		$register();
	} else {
		add_action( 'elementor_pro/atomic_forms/actions/register', $register );
	}
}, 25 );
