/**
 * Wortic Agentic Commerce, admin screen.
 * Copy buttons and the Transfer / Pay forms. Sending money is signed by the owner in the wallet of this browser
 * (EIP-1193, window.ethereum): the page builds a USDC transfer(address,uint256) and the wallet asks for approval.
 * Without a browser wallet it shows an EIP-681 link to open in a wallet app. No private key ever reaches this page.
 */
( function () {
	'use strict';

	var cfg = window.worticAc || {};
	var text = cfg.text || {};
	var ADDRESS = /^0x[0-9a-fA-F]{40}$/;

	function units( amount ) {
		var m = /^\s*(\d{1,12})(?:[.,](\d{1,6}))?\s*$/.exec( amount || '' );
		if ( ! m ) {
			return null;
		}
		var value = BigInt( m[ 1 ] ) * 1000000n + BigInt( ( ( m[ 2 ] || '' ) + '000000' ).slice( 0, 6 ) );
		return value > 0n ? value : null;
	}

	function pad( hex ) {
		return ( '0'.repeat( 64 ) + hex ).slice( -64 );
	}

	function readRequest( raw ) {
		raw = ( raw || '' ).trim();
		if ( ADDRESS.test( raw ) ) {
			return { to: raw, units: null };
		}
		var m = /^ethereum:(0x[0-9a-fA-F]{40})(?:@(\d+))?\/transfer\?(.+)$/.exec( raw );
		if ( ! m || m[ 1 ].toLowerCase() !== String( cfg.asset ).toLowerCase() ) {
			return null;
		}
		if ( m[ 2 ] && '0x' + Number( m[ 2 ] ).toString( 16 ) !== cfg.chainId ) {
			return null;
		}
		var q = new URLSearchParams( m[ 3 ] );
		var to = q.get( 'address' ) || '';
		var amount = q.get( 'uint256' );
		if ( ! ADDRESS.test( to ) ) {
			return null;
		}
		return { to: to, units: amount && /^\d+$/.test( amount ) ? BigInt( amount ) : null };
	}

	function show( box, message, link ) {
		box.textContent = message;
		if ( link ) {
			var a = document.createElement( 'a' );
			a.href = link;
			a.textContent = link;
			a.rel = 'noopener noreferrer';
			a.target = '_blank';
			box.appendChild( document.createTextNode( ' ' ) );
			box.appendChild( a );
		}
	}

	function format( value ) {
		var s = value.toString().padStart( 7, '0' );
		return s.slice( 0, -6 ) + '.' + s.slice( -6 ).replace( /0+$/, '' ).padEnd( 2, '0' );
	}

	async function send( form ) {
		var box = form.querySelector( '.wortic-ac__result' );
		var to;
		var value = units( form.elements.amount.value );
		if ( form.elements.request ) {
			var req = readRequest( form.elements.request.value );
			if ( ! req ) {
				show( box, text.badRequest );
				return;
			}
			to = req.to;
			if ( req.units ) {
				value = req.units;
				form.elements.amount.value = format( req.units );
			}
		} else {
			to = ( form.elements.to.value || '' ).trim();
		}
		if ( ! ADDRESS.test( to ) ) {
			show( box, text.badAddress );
			return;
		}
		if ( ! value ) {
			show( box, text.badAmount );
			return;
		}
		var eip681 = 'ethereum:' + cfg.asset + '@' + parseInt( cfg.chainId, 16 ) + '/transfer?address=' + to + '&uint256=' + value.toString();
		if ( ! window.ethereum || ! window.ethereum.request ) {
			show( box, text.noWallet, eip681 );
			return;
		}
		if ( ! window.confirm( text.confirm + ' ' + format( value ) + ' USDC → ' + to + ' (' + cfg.chain + ')' ) ) {
			return;
		}
		try {
			var accounts = await window.ethereum.request( { method: 'eth_requestAccounts' } );
			var from = accounts && accounts[ 0 ] ? accounts[ 0 ] : '';
			if ( cfg.from && from.toLowerCase() !== String( cfg.from ).toLowerCase() ) {
				show( box, text.wrongFrom );
				return;
			}
			try {
				await window.ethereum.request( { method: 'wallet_switchEthereumChain', params: [ { chainId: cfg.chainId } ] } );
			} catch ( e ) {
				if ( e && 4902 === e.code ) {
					await window.ethereum.request( {
						method: 'wallet_addEthereumChain',
						params: [ { chainId: cfg.chainId, chainName: cfg.chain, rpcUrls: [ cfg.rpc ], blockExplorerUrls: [ cfg.explorer ], nativeCurrency: { name: 'Ether', symbol: 'ETH', decimals: 18 } } ],
					} );
				} else {
					throw e;
				}
			}
			var data = '0xa9059cbb' + pad( to.slice( 2 ).toLowerCase() ) + pad( value.toString( 16 ) );
			var tx = await window.ethereum.request( { method: 'eth_sendTransaction', params: [ { from: from, to: cfg.asset, data: data, value: '0x0' } ] } );
			show( box, text.sent, cfg.explorer + '/tx/' + tx );
		} catch ( err ) {
			show( box, text.refused + ' ' + ( err && err.message ? err.message : String( err ) ) );
		}
	}

	document.addEventListener( 'click', function ( ev ) {
		var btn = ev.target.closest( '[data-wortic-copy]' );
		if ( ! btn ) {
			return;
		}
		var el = document.getElementById( btn.getAttribute( 'data-wortic-copy' ) );
		if ( el && navigator.clipboard ) {
			navigator.clipboard.writeText( el.textContent.trim() ).then( function () {
				var old = btn.textContent;
				btn.textContent = text.copied;
				window.setTimeout( function () {
					btn.textContent = old;
				}, 1500 );
			} );
		}
	} );

	document.querySelectorAll( '[data-wortic-send]' ).forEach( function ( form ) {
		form.addEventListener( 'submit', function ( ev ) {
			ev.preventDefault();
			send( form );
		} );
	} );
}() );
