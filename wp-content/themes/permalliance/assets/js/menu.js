/**
 * Panneau du menu. Ouvert par le bouton, refermé par le bouton, Échap, un
 * clic sur un lien ou un clic hors du panneau. Le focus revient au bouton.
 */
( function () {
	'use strict';

	var bouton = document.querySelector( '[data-pa-menu]' );
	var panneau = document.querySelector( '[data-pa-panneau]' );
	if ( ! bouton || ! panneau ) {
		return;
	}
	var libelle = bouton.querySelector( '[data-pa-menu-libelle]' );
	var racine = document.documentElement;

	function ouvrir() {
		panneau.hidden = false;
		bouton.setAttribute( 'aria-expanded', 'true' );
		if ( libelle ) {
			libelle.textContent = 'Fermer le menu';
		}
		racine.classList.add( 'pa-menu-ouvert' );
		var premier = panneau.querySelector( 'a' );
		if ( premier ) {
			premier.focus();
		}
	}

	function fermer( rendreFocus ) {
		panneau.hidden = true;
		bouton.setAttribute( 'aria-expanded', 'false' );
		if ( libelle ) {
			libelle.textContent = 'Ouvrir le menu';
		}
		racine.classList.remove( 'pa-menu-ouvert' );
		if ( rendreFocus ) {
			bouton.focus();
		}
	}

	bouton.addEventListener( 'click', function () {
		if ( panneau.hidden ) {
			ouvrir();
		} else {
			fermer( true );
		}
	} );

	document.addEventListener( 'keydown', function ( e ) {
		if ( 'Escape' === e.key && ! panneau.hidden ) {
			fermer( true );
		}
	} );

	panneau.addEventListener( 'click', function ( e ) {
		if ( e.target.closest( 'a' ) ) {
			fermer( false );
		}
	} );

	document.addEventListener( 'click', function ( e ) {
		if ( ! panneau.hidden && ! panneau.contains( e.target ) && ! bouton.contains( e.target ) ) {
			fermer( false );
		}
	} );
} )();
