<?php
/**
 * Enregistre les groupes de champs ACF générés (inc/acf/champs-sections.php).
 *
 * Les champs vivent dans le code, pas en base : ils sont versionnés, et la
 * régénération depuis les descriptions Figma produit les mêmes clés.
 * Fonctionne avec ACF Pro ou Secure Custom Fields (Flexible Content requis).
 *
 * @package Permalliance
 */

defined( 'ABSPATH' ) || exit;

add_action(
	'acf/include_fields',
	static function (): void {
		if ( ! function_exists( 'acf_add_local_field_group' ) ) {
			return;
		}
		foreach ( require PA_THEME_DIR . '/inc/acf/champs-sections.php' as $groupe ) {
			acf_add_local_field_group( $groupe );
		}
	}
);

/** Sans ACF, l'administration le dit au lieu d'afficher des pages vides. */
add_action(
	'admin_notices',
	static function (): void {
		if ( function_exists( 'acf_add_local_field_group' ) || ! current_user_can( 'activate_plugins' ) ) {
			return;
		}
		echo '<div class="notice notice-error"><p><strong>Thème Permalliance :</strong> ACF Pro ou Secure Custom Fields doit être actif. Les sections des pages en dépendent.</p></div>';
	}
);
