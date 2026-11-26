<?php
/**
 * Coordonnées — « Sections/Coordonnées » (278:388). Champs : titre, telephone, adresse, heures (jours, plage).
 * Balisage EmploymentAgency : nom, téléphone, adresse — trois valeurs saisies. Les heures ne sont pas
 * balisées : schema.org attend « Mo-Fr 09:00-17:00 » et les champs sont du texte libre.
 *
 * @package Permalliance
 */

defined( 'ABSPATH' ) || exit;

$R = PA_Section_Rendu::class;
$tel     = trim( (string) ( $r['telephone'] ?? '' ) );
$adresse = trim( (string) ( $r['adresse'] ?? '' ) );
$heures  = array_filter( (array) ( $r['heures'] ?? [] ), static fn( $h ) => is_array( $h ) && ( ! empty( $h['jours'] ) || ! empty( $h['plage'] ) ) );
?>
<?php echo $R::titre( $r['titre'] ?? '' ); // phpcs:ignore ?>
<div class="pa-coordonnees">
	<?php if ( '' !== $tel ) : ?>
		<div class="pa-coordonnees__bloc">
			<p class="pa-corps-s">Téléphone</p>
			<p class="pa-titre-composant"><a href="tel:<?php echo esc_attr( preg_replace( '~[^\d+]~', '', $tel ) ); ?>"><?php echo esc_html( $tel ); ?></a></p>
		</div>
	<?php endif; ?>
	<?php if ( '' !== $adresse ) : ?>
		<div class="pa-coordonnees__bloc">
			<p class="pa-corps-s">Adresse</p>
			<p class="pa-titre-composant"><?php echo nl2br( esc_html( $adresse ) ); ?></p>
		</div>
	<?php endif; ?>
	<?php if ( $heures ) : ?>
		<div class="pa-coordonnees__bloc pa-coordonnees__bloc--heures">
			<p class="pa-accent pa-accent-m">Heures d'ouverture</p>
			<p>
				<?php foreach ( $heures as $h ) : ?>
					<?php echo $R::t( $h['jours'] ?? '' ); // phpcs:ignore ?> : <?php echo $R::t( $h['plage'] ?? '' ); // phpcs:ignore ?><br>
				<?php endforeach; ?>
			</p>
		</div>
	<?php endif; ?>
</div>
<?php
$schema = array_filter(
	[
		'@context'  => 'https://schema.org',
		'@type'     => 'EmploymentAgency',
		'name'      => 'Permalliance',
		'url'       => home_url( '/' ),
		'telephone' => $tel ?: null,
		'address'   => $adresse ?: null,
	]
);
echo '<script type="application/ld+json">' . wp_json_encode( $schema, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE ) . '</script>';
