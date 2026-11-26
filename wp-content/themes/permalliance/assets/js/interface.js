/**
 * Les deux comportements que le HTML seul ne donne pas :
 *   · l'accordéon de la FAQ (spécification des états, section J) ;
 *   · les puces de filtres des grilles (section I).
 * Sans script, la FAQ reste entièrement lisible et les grilles complètes.
 */
( function () {
	'use strict';

	document.documentElement.classList.add( 'pa-js' );

	// ------------------------------------------------------------ FAQ
	document.querySelectorAll( '[data-pa-faq] .pa-faq__question button' ).forEach( function ( bouton ) {
		bouton.addEventListener( 'click', function () {
			var ouvert = 'true' === bouton.getAttribute( 'aria-expanded' );
			bouton.setAttribute( 'aria-expanded', ouvert ? 'false' : 'true' );
			bouton.closest( '.pa-faq__item' ).classList.toggle( 'est-ouvert', ! ouvert );
		} );
	} );

	// ------------------------------------------------------------ Filtres
	document.querySelectorAll( '[data-pa-filtres]' ).forEach( function ( groupe ) {
		var section = groupe.closest( '.pa-section__contenu' ) || groupe.parentNode;
		var grille = section.querySelector( '[data-pa-filtrable]' );
		var vide = section.querySelector( '[data-pa-vide]' );
		var annonce = groupe.querySelector( '[data-pa-annonce]' );
		var puces = groupe.querySelectorAll( '[data-pa-filtre]' );
		if ( ! grille ) {
			return;
		}

		function appliquer( terme ) {
			var visibles = 0;
			grille.querySelectorAll( '[data-pa-termes]' ).forEach( function ( carte ) {
				var garde = '' === terme || ( ' ' + carte.getAttribute( 'data-pa-termes' ) + ' ' ).indexOf( ' ' + terme + ' ' ) !== -1;
				carte.hidden = ! garde;
				visibles += garde ? 1 : 0;
			} );
			puces.forEach( function ( p ) {
				p.setAttribute( 'aria-pressed', p.getAttribute( 'data-pa-filtre' ) === terme ? 'true' : 'false' );
			} );
			if ( vide ) {
				vide.hidden = visibles > 0;
			}
			if ( annonce ) {
				annonce.textContent = visibles + ( visibles > 1 ? ' résultats' : ' résultat' );
			}
		}

		puces.forEach( function ( p ) {
			p.addEventListener( 'click', function () {
				var deja = 'true' === p.getAttribute( 'aria-pressed' );
				// Re-cliquer une puce active revient à « Tous ».
				appliquer( deja ? '' : p.getAttribute( 'data-pa-filtre' ) );
			} );
		} );
	} );
} )();
