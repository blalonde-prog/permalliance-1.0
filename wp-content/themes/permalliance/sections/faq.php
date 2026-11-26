<?php
/**
 * FAQ — « Sections/FAQ » (295:1252). Champs : surtitre, titre ●, questions (question ●, reponse ●), balisage_faq.
 * Accordéon (spécification des états, section J) : bouton dans un titre, aria-expanded,
 * réponses présentes dans le HTML au chargement, plusieurs panneaux ouverts à la fois.
 *
 * @package Permalliance
 */

defined( 'ABSPATH' ) || exit;

$R = PA_Section_Rendu::class;
$questions = array_values( array_filter( (array) ( $r['questions'] ?? [] ), static fn( $q ) => is_array( $q ) && ! empty( $q['question'] ) ) );
$base      = 'pa-faq-' . (int) ( $contexte['rang'] ?? 0 );
?>
<div class="pa-entete-section">
	<?php echo $R::surtitre( $r['surtitre'] ?? '' ); // phpcs:ignore ?>
	<?php echo $R::titre( $r['titre'] ?? '' ); // phpcs:ignore ?>
</div>
<div class="pa-grille pa-grille--2 pa-faq" data-pa-faq>
	<?php foreach ( $questions as $i => $q ) : ?>
		<div class="pa-faq__item">
			<span class="pa-faq__numero" aria-hidden="true"><?php echo esc_html( str_pad( (string) ( $i + 1 ), 2, '0', STR_PAD_LEFT ) ); ?></span>
			<h3 class="pa-faq__question">
				<button type="button" aria-expanded="false" aria-controls="<?php echo esc_attr( "{$base}-{$i}" ); ?>" id="<?php echo esc_attr( "{$base}-{$i}-q" ); ?>">
					<span><?php echo $R::t( $q['question'] ); // phpcs:ignore ?></span>
					<svg class="pa-faq__chevron" viewBox="0 0 16 16" aria-hidden="true" focusable="false"><path d="M3 6l5 5 5-5" fill="none" stroke="currentColor" stroke-width="1.5"/></svg>
				</button>
			</h3>
			<div class="pa-faq__reponse" id="<?php echo esc_attr( "{$base}-{$i}" ); ?>" role="region" aria-labelledby="<?php echo esc_attr( "{$base}-{$i}-q" ); ?>">
				<div class="pa-faq__reponse-interieur pa-prose"><?php echo $R::riche( $q['reponse'] ?? '' ); // phpcs:ignore ?></div>
			</div>
		</div>
	<?php endforeach; ?>
</div>
<?php
if ( $questions && ! empty( $r['balisage_faq'] ) ) {
	$schema = [
		'@context'   => 'https://schema.org',
		'@type'      => 'FAQPage',
		'mainEntity' => array_map(
			static fn( $q ) => [
				'@type'          => 'Question',
				'name'           => wp_strip_all_tags( (string) $q['question'] ),
				'acceptedAnswer' => [ '@type' => 'Answer', 'text' => wp_kses_post( (string) ( $q['reponse'] ?? '' ) ) ],
			],
			$questions
		),
	];
	echo '<script type="application/ld+json">' . wp_json_encode( $schema, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE ) . '</script>';
}
