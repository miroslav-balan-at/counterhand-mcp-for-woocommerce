/* Counterhand MCP — shop helper: plain-text answers and cards the store filled in. */
( function () {
	'use strict';

	var i18n = ( window.counterhandShopHelper && window.counterhandShopHelper.i18n ) || {};
	var panel = document.getElementById( 'counterhand-shop-helper' );

	if ( ! panel ) {
		return;
	}

	var settings = panel.dataset;
	var log = panel.querySelector( '.counterhand-shop-helper__log' );
	var form = panel.querySelector( '.counterhand-shop-helper__form' );
	var input = form.querySelector( 'textarea' );
	var send = form.querySelector( 'button' );
	var conversationId = '';
	var busy = false;

	// Everything goes in as text: no answer can become markup.
	function el( tag, className, text ) {
		var node = document.createElement( tag );
		node.className = className;
		if ( text ) {
			node.textContent = text;
		}
		return node;
	}

	function link( address, text ) {
		var node = el( 'a', 'counterhand-shop-helper__link', text );
		// The server takes these from WooCommerce; this keeps any other scheme out all the same.
		if ( /^https?:\/\//i.test( address ) ) {
			node.href = address;
		}
		return node;
	}

	function productCard( product ) {
		var card = el( 'li', 'counterhand-shop-helper__card' );
		var body = el( 'div', 'counterhand-shop-helper__card-body' );

		if ( /^https?:\/\//i.test( product.image ) ) {
			var image = el( 'img', 'counterhand-shop-helper__image' );
			image.src = product.image;
			image.alt = '';
			image.loading = 'lazy';
			card.appendChild( image );
		}

		body.appendChild( link( product.link, product.name ) );
		body.appendChild( el( 'span', 'counterhand-shop-helper__price', product.price ) );
		body.appendChild( el( 'span', 'counterhand-shop-helper__stock', product.stock ) );
		card.appendChild( body );

		return card;
	}

	function passageCard( passage ) {
		var card = el( 'li', 'counterhand-shop-helper__card counterhand-shop-helper__card--text' );
		card.appendChild( el( 'q', 'counterhand-shop-helper__quote', passage.text ) );
		card.appendChild( link( passage.link, passage.page ) );
		return card;
	}

	function shippingCard( option ) {
		var card = el( 'li', 'counterhand-shop-helper__card counterhand-shop-helper__card--text' );
		card.appendChild( el( 'strong', '', option.method ) );
		card.appendChild( el( 'span', '', option.region ) );
		card.appendChild( el( 'span', 'counterhand-shop-helper__price', option.cost || i18n.costAtCheckout ) );
		return card;
	}

	function addAnswer( answer ) {
		var row = el( 'div', 'counterhand-shop-helper__message counterhand-shop-helper__message--helper' );
		var cards = el( 'ul', 'counterhand-shop-helper__cards' );

		row.appendChild( el( 'p', 'counterhand-shop-helper__text', answer.text ) );
		answer.products.forEach( function ( product ) {
			cards.appendChild( productCard( product ) );
		} );
		answer.passages.forEach( function ( passage ) {
			cards.appendChild( passageCard( passage ) );
		} );
		answer.shipping.forEach( function ( option ) {
			cards.appendChild( shippingCard( option ) );
		} );

		if ( cards.children.length ) {
			row.appendChild( cards );
		}
		if ( answer.products.length ) {
			row.appendChild( el( 'p', 'counterhand-shop-helper__note', i18n.priceNote ) );
		}
		if ( answer.caution ) {
			row.appendChild( el( 'p', 'counterhand-shop-helper__caution', answer.caution ) );
		}
		if ( settings.contactUrl ) {
			row.appendChild( link( settings.contactUrl, i18n.contact ) );
		}
		if ( settings.preview && answer.was_replaced ) {
			row.appendChild( el( 'p', 'counterhand-shop-helper__note', i18n.wasReplaced ) );
		}

		log.appendChild( row );
		log.scrollTop = log.scrollHeight;
	}

	function failed() {
		addAnswer( { text: i18n.failed, products: [], passages: [], shipping: [] } );
	}

	function ask( question ) {
		if ( busy || ! question.trim() ) {
			return;
		}

		busy = true;
		send.disabled = true;
		log.appendChild( el( 'div', 'counterhand-shop-helper__message counterhand-shop-helper__message--shopper', question ) );
		log.scrollTop = log.scrollHeight;
		log.setAttribute( 'aria-busy', 'true' );

		var headers = { 'Content-Type': 'application/json' };
		if ( settings.nonce ) {
			headers[ 'X-WP-Nonce' ] = settings.nonce;
		}

		fetch( settings.url, {
			method: 'POST',
			credentials: 'same-origin',
			headers: headers,
			body: JSON.stringify( { message: question, conversation_id: conversationId } )
		} )
			.then( function ( response ) {
				if ( ! response.ok ) {
					throw new Error( String( response.status ) );
				}
				return response.json();
			} )
			.then( function ( answer ) {
				conversationId = answer.conversation_id;
				addAnswer( answer );
			} )
			.catch( failed )
			.then( function () {
				busy = false;
				send.disabled = false;
				log.removeAttribute( 'aria-busy' );
				input.focus();
			} );
	}

	form.addEventListener( 'submit', function ( event ) {
		event.preventDefault();
		if ( busy ) {
			return;
		}
		var question = input.value;
		input.value = '';
		ask( question );
	} );

	document.querySelectorAll( '[data-counterhand-question]' ).forEach( function ( button ) {
		button.addEventListener( 'click', function () {
			ask( button.getAttribute( 'data-counterhand-question' ) );
		} );
	} );
}() );
