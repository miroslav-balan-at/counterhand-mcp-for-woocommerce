/* Counterhand MCP — shop helper: fixed sentences and cards the store filled in. */
( function () {
	'use strict';

	var panel = document.getElementById( 'counterhand-shop-helper' );

	if ( ! panel ) {
		return;
	}

	var settings = panel.dataset;
	var words = JSON.parse( settings.words );
	var log = panel.querySelector( '.counterhand-shop-helper__log' );
	var form = panel.querySelector( '.counterhand-shop-helper__form' );
	var input = form.querySelector( 'textarea' );
	var send = form.querySelector( 'button' );
	// Only here, never in the browser's storage: a reload starts a new conversation.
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
		// The server leaves out what may not be shown.
		[ [ 'price', product.price ], [ 'stock', product.stock ] ].forEach( function ( part ) {
			if ( part[ 1 ] ) {
				body.appendChild( el( 'span', 'counterhand-shop-helper__' + part[ 0 ], part[ 1 ] ) );
			}
		} );
		if ( product.quote ) {
			body.appendChild( el( 'span', 'counterhand-shop-helper__note', words.quoteFrom ) );
			body.appendChild( el( 'q', 'counterhand-shop-helper__quote', product.quote ) );
		}
		if ( product.caution ) {
			body.appendChild( el( 'p', 'counterhand-shop-helper__caution', product.caution ) );
		}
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
		card.appendChild( el( 'span', 'counterhand-shop-helper__price', option.cost || words.costAtCheckout ) );
		return card;
	}

	/* The server counts what it last showed, so only the newest answer can be called wrong. */
	function wrongButton() {
		var button = el( 'button', 'counterhand-shop-helper__wrong', words.wrong );
		button.type = 'button';
		button.addEventListener( 'click', function () {
			var thanks = el( 'p', 'counterhand-shop-helper__note' );
			thanks.tabIndex = -1;
			thanks.textContent = words.waiting;
			button.replaceWith( thanks );
			thanks.focus();
			post( settings.wrongUrl, { conversation_id: conversationId } )
				.then( function ( result ) {
					thanks.textContent = result.counted ? words.wrongSent : words.failed;
				} )
				.catch( function () {
					thanks.textContent = words.failed;
				} );
		} );
		return button;
	}

	function post( url, fields ) {
		var headers = { 'Content-Type': 'application/json' };
		if ( settings.nonce ) {
			headers[ 'X-WP-Nonce' ] = settings.nonce;
		}

		return fetch( url, { method: 'POST', credentials: 'same-origin', headers: headers, body: JSON.stringify( fields ) } )
			.then( function ( response ) {
				if ( ! response.ok ) {
					throw new Error( String( response.status ) );
				}
				return response.json();
			} );
	}

	function addAnswer( answer ) {
		log.querySelectorAll( '.counterhand-shop-helper__wrong' ).forEach( function ( button ) {
			button.remove();
		} );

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
		if ( answer.products.some( function ( product ) {
			return product.price;
		} ) ) {
			row.appendChild( el( 'p', 'counterhand-shop-helper__note', words.priceNote ) );
		}
		if ( settings.wrongUrl && answer.can_be_wrong ) {
			row.appendChild( wrongButton() );
		}

		log.appendChild( row );
		log.scrollTop = log.scrollHeight;
	}

	function failed() {
		addAnswer( { text: words.failed, products: [], passages: [], shipping: [] } );
	}

	function ask( question ) {
		if ( busy || ! question.trim() ) {
			return;
		}

		var wasOnButton = document.activeElement === send;
		busy = true;
		send.disabled = true;
		log.appendChild( el( 'div', 'counterhand-shop-helper__message counterhand-shop-helper__message--shopper', question ) );
		log.scrollTop = log.scrollHeight;
		var waiting = el( 'p', 'counterhand-shop-helper__note', words.waiting );
		log.appendChild( waiting );
		log.scrollTop = log.scrollHeight;

		post( settings.url, { message: question, conversation_id: conversationId, locale: settings.locale } )
			.then( function ( answer ) {
				conversationId = answer.conversation_id;
				addAnswer( answer );
			} )
			.catch( failed )
			.then( function () {
				waiting.remove();
				busy = false;
				send.disabled = false;
				// The button lost focus when it was disabled. Someone reading elsewhere keeps their place.
				if ( form.contains( document.activeElement ) || ( wasOnButton && document.activeElement === document.body ) ) {
					input.focus();
				}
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

	var widget = document.getElementById( 'counterhand-shop-helper-widget' );

	if ( ! widget ) {
		return;
	}

	var shopWindow = document.getElementById( 'counterhand-shop-helper-window' );
	var open = document.getElementById( 'counterhand-shop-helper-open' );

	function show( isOpen ) {
		shopWindow.hidden = ! isOpen;
		open.setAttribute( 'aria-expanded', String( isOpen ) );
		( isOpen ? input : open ).focus();
	}

	widget.hidden = false;
	open.addEventListener( 'click', function () {
		show( shopWindow.hidden );
	} );
	document.getElementById( 'counterhand-shop-helper-close' ).addEventListener( 'click', function () {
		show( false );
	} );
	shopWindow.addEventListener( 'keydown', function ( event ) {
		if ( 'Escape' === event.key ) {
			show( false );
		}
	} );
}() );
