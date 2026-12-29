/**
 * ReactWoo AI Insights beacon.
 *
 * Runs only when the site owner enabled it. Sets no cookie, reads no cookie, stores no IP.
 * Sends once per tab session, and only when the visit came from another site or carries utm_source:
 * the referrer (capped), utm_source (capped), and the page's post ID and context printed by the server.
 * The server decides whether the visit is from an AI assistant.
 */
( function () {
	'use strict';

	var cfg = window.rwaiBeacon;
	if ( ! cfg || ! cfg.url || ! navigator.sendBeacon ) {
		return;
	}
	if ( cfg.gpc && navigator.globalPrivacyControl ) {
		return;
	}

	var referrer = '';
	try {
		if ( document.referrer ) {
			var ref = new URL( document.referrer );
			if ( ref.host !== window.location.host ) {
				referrer = document.referrer.slice( 0, 200 );
			}
		}
	} catch ( e ) {
		referrer = '';
	}

	var utm = '';
	try {
		utm = ( new URLSearchParams( window.location.search ).get( 'utm_source' ) || '' ).slice( 0, 100 );
	} catch ( e2 ) {
		utm = '';
	}

	if ( ! referrer && ! utm ) {
		return;
	}

	// Once per tab session. sessionStorage is cleared when the tab closes and is never sent anywhere.
	try {
		if ( window.sessionStorage.getItem( 'rwai_b' ) ) {
			return;
		}
		window.sessionStorage.setItem( 'rwai_b', '1' );
	} catch ( e3 ) {
		// Storage blocked: send anyway. The server rate limit still applies.
	}

	var body = JSON.stringify( { r: referrer, u: utm, pid: cfg.pid || 0, x: cfg.ctx || 'other' } );
	try {
		navigator.sendBeacon( cfg.url, new Blob( [ body ], { type: 'application/json' } ) );
	} catch ( e4 ) {
		// Ignore: a lost beacon is a lost data point, nothing more.
	}
}() );
