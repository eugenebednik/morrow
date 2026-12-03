#!/usr/bin/env node
/**
 * Loads pages in a real browser (headless Chrome, driven over the DevTools
 * protocol) and reports what a visitor's browser would complain about:
 * Content-Security-Policy violations, console errors, failed or blocked
 * requests, and requests to another origin.
 *
 *   node bin/browser-check.mjs [options] <url> [<url> ...]
 *
 *   --header "Name: value"   send this header with every request (repeatable),
 *                            for example "X-Origin-Auth: test-secret"
 *   --login <user>           log in at <origin>/wp-login.php first; the password
 *                            is read from the WP_PASSWORD environment variable
 *   --eval "<js expression>" print its value for every page after it settled,
 *                            for example the text of the board's clock
 *   --screenshot <dir>       save a PNG of every page there
 *   --settle <ms>            wait this long after the network went quiet (1500)
 *
 * No dependencies: Node 22 or newer, and Google Chrome (set CHROME to its path
 * when it is not in the usual place; CHROME_ARGS adds flags, for example
 * "--no-sandbox" on a CI runner). Exits 1 when any page had a CSP violation,
 * a console error or a failed request (a page that answers 404 counts as one);
 * 0 otherwise; 2 when Chrome or the arguments are the problem.
 */
import { spawn } from 'node:child_process';
import { existsSync, mkdirSync, mkdtempSync, readFileSync, rmSync, writeFileSync } from 'node:fs';
import { tmpdir } from 'node:os';
import { join } from 'node:path';

const options = { headers: {}, login: null, evaluate: null, screenshot: null, settle: 1500 };
const urls = [];
for ( let i = 2; i < process.argv.length; i++ ) {
	const arg = process.argv[ i ];
	const next = () => process.argv[ ++i ] ?? usage( `${ arg } needs a value` );
	if ( arg === '--header' ) {
		const [ name, ...rest ] = next().split( ':' );
		options.headers[ name.trim() ] = rest.join( ':' ).trim();
	} else if ( arg === '--login' ) {
		options.login = next();
	} else if ( arg === '--eval' ) {
		options.evaluate = next();
	} else if ( arg === '--screenshot' ) {
		options.screenshot = next();
	} else if ( arg === '--settle' ) {
		options.settle = Number( next() );
	} else if ( arg.startsWith( '--' ) ) {
		usage( `unknown option ${ arg }` );
	} else {
		urls.push( arg );
	}
}
if ( ! urls.length ) {
	usage( 'no URL given' );
}

function usage( message ) {
	console.error( `${ message }\nusage: node bin/browser-check.mjs [--header "Name: value"] [--login user] [--eval js] [--screenshot dir] <url>...` );
	process.exit( 2 );
}

const chromePath =
	process.env.CHROME ||
	[
		'/Applications/Google Chrome.app/Contents/MacOS/Google Chrome',
		'/usr/bin/google-chrome',
		'/usr/bin/google-chrome-stable',
		'/usr/bin/chromium',
		'/usr/bin/chromium-browser',
	].find( existsSync );
if ( ! chromePath ) {
	console.error( 'Google Chrome not found; set CHROME to its path.' );
	process.exit( 2 );
}

const sleep = ( ms ) => new Promise( ( resolve ) => setTimeout( resolve, ms ) );

// --- start Chrome with a throwaway profile ----------------------------------
const profile = mkdtempSync( join( tmpdir(), 'morrow-browser-check-' ) );
const chrome = spawn(
	chromePath,
	[
		'--headless=new',
		'--remote-debugging-port=0',
		`--user-data-dir=${ profile }`,
		'--no-first-run',
		'--no-default-browser-check',
		'--disable-extensions',
		// A CI runner has no keyring and no GPU; without these Chrome can wait
		// for one or the other before it opens the DevTools port.
		'--password-store=basic',
		'--disable-gpu',
		'--window-size=1366,900',
		...( process.env.CHROME_ARGS ?? '' ).split( /\s+/ ).filter( Boolean ),
		'about:blank',
	],
	{ stdio: [ 'ignore', 'ignore', 'pipe' ] }
);

// Chrome's own messages are kept (the last 40 lines) and shown only when it
// fails to start: otherwise "Chrome did not start" says nothing about why.
const chromeSaid = [];
let chromeExit = null;
chrome.stderr.setEncoding( 'utf8' );
chrome.stderr.on( 'data', ( text ) => {
	chromeSaid.push( ...text.split( '\n' ).filter( Boolean ) );
	chromeSaid.splice( 0, Math.max( 0, chromeSaid.length - 40 ) );
} );
chrome.on( 'exit', ( code, signal ) => {
	chromeExit = signal ?? code;
} );
const cleanUp = () => {
	chrome.kill();
	try {
		rmSync( profile, { recursive: true, force: true, maxRetries: 5 } );
	} catch {}
};
process.on( 'exit', cleanUp );

// Chrome writes the port to a file in its profile and also prints it; a cold
// CI runner can take well over ten seconds to get there.
let port;
for ( let i = 0; i < 450 && ! port && chromeExit === null; i++ ) {
	await sleep( 100 );
	try {
		port = readFileSync( join( profile, 'DevToolsActivePort' ), 'utf8' ).split( '\n' )[ 0 ];
	} catch {}
	port = port || chromeSaid.join( '\n' ).match( /DevTools listening on ws:\/\/[^:]+:(\d+)\// )?.[ 1 ];
}
if ( ! port ) {
	console.error(
		chromeExit === null
			? 'Chrome did not open its DevTools port within 45 seconds.'
			: `Chrome exited before it was ready (${ chromeExit }).`
	);
	console.error( `Path: ${ chromePath }` );
	console.error( chromeSaid.length ? 'Its last messages:\n  ' + chromeSaid.join( '\n  ' ) : 'It printed nothing.' );
	process.exit( 2 );
}
const { webSocketDebuggerUrl } = await ( await fetch( `http://127.0.0.1:${ port }/json/version` ) ).json();

// --- a minimal DevTools protocol client -------------------------------------
const socket = new WebSocket( webSocketDebuggerUrl );
await new Promise( ( resolve, reject ) => {
	socket.onopen = resolve;
	socket.onerror = reject;
} );
let lastId = 0;
const pending = new Map();
const listeners = new Set();
socket.onmessage = ( { data } ) => {
	const message = JSON.parse( data );
	if ( message.id ) {
		const { resolve, reject } = pending.get( message.id );
		pending.delete( message.id );
		message.error ? reject( new Error( message.error.message ) ) : resolve( message.result );
	} else {
		listeners.forEach( ( listener ) => listener( message ) );
	}
};
const send = ( method, params = {}, sessionId ) =>
	new Promise( ( resolve, reject ) => {
		const id = ++lastId;
		pending.set( id, { resolve, reject } );
		socket.send( JSON.stringify( { id, method, params, sessionId } ) );
	} );

const { targetId } = await send( 'Target.createTarget', { url: 'about:blank' } );
const { sessionId } = await send( 'Target.attachToTarget', { targetId, flatten: true } );
const page = ( method, params ) => send( method, params, sessionId );

await page( 'Page.enable' );
await page( 'Runtime.enable' );
await page( 'Network.enable' );
await page( 'Log.enable' );
await page( 'Audits.enable' );
if ( Object.keys( options.headers ).length ) {
	await page( 'Network.setExtraHTTPHeaders', { headers: options.headers } );
}
// Every document, frames included, records its own CSP violations.
await page( 'Page.addScriptToEvaluateOnNewDocument', {
	source: `document.addEventListener( 'securitypolicyviolation', ( e ) => {
		console.error( 'CSP-VIOLATION ' + e.effectiveDirective + ' blocked ' + ( e.blockedURI || 'inline' ) + ' in ' + e.documentURI );
	} );`,
} );

// --- what happens while a page loads -----------------------------------------
let seen;
let inflight;
let lastActivity;
const requests = new Map();
const reset = () => {
	seen = { csp: new Set(), errors: new Set(), failed: new Set(), origins: new Map(), requests: 0, bytes: 0, status: null, methods: new Map() };
	inflight = new Set();
	lastActivity = Date.now();
	requests.clear();
};
reset();

listeners.add( ( { method, params } ) => {
	switch ( method ) {
		case 'Network.requestWillBeSent': {
			inflight.add( params.requestId );
			lastActivity = Date.now();
			requests.set( params.requestId, params.request );
			if ( ! params.request.url.startsWith( 'data:' ) && ! params.request.url.startsWith( 'blob:' ) ) {
				seen.requests++;
				const origin = new URL( params.request.url ).origin;
				seen.origins.set( origin, ( seen.origins.get( origin ) ?? 0 ) + 1 );
				seen.methods.set( params.request.method, ( seen.methods.get( params.request.method ) ?? 0 ) + 1 );
			}
			break;
		}
		case 'Network.responseReceived': {
			if ( params.type === 'Document' && seen.status === null ) {
				seen.status = params.response.status;
			}
			if ( params.response.status >= 400 ) {
				seen.failed.add( `${ params.response.status } ${ requests.get( params.requestId )?.method ?? '' } ${ params.response.url }` );
			}
			break;
		}
		case 'Network.loadingFinished':
			seen.bytes += params.encodedDataLength;
			inflight.delete( params.requestId );
			lastActivity = Date.now();
			break;
		case 'Network.loadingFailed': {
			inflight.delete( params.requestId );
			lastActivity = Date.now();
			// A navigation away cancels what was still loading: not a failure.
			if ( ! params.canceled ) {
				const request = requests.get( params.requestId );
				seen.failed.add( `${ params.blockedReason ?? params.errorText } ${ request?.method ?? '' } ${ request?.url ?? '' }` );
			}
			break;
		}
		case 'Runtime.consoleAPICalled': {
			const text = params.args.map( ( a ) => a.value ?? a.description ?? '' ).join( ' ' );
			if ( text.startsWith( 'CSP-VIOLATION ' ) ) {
				seen.csp.add( text.slice( 14 ) );
			} else if ( params.type === 'error' ) {
				seen.errors.add( text );
			}
			break;
		}
		case 'Runtime.exceptionThrown':
			seen.errors.add( params.exceptionDetails.exception?.description ?? params.exceptionDetails.text );
			break;
		case 'Log.entryAdded':
			if ( params.entry.level === 'error' ) {
				// "Refused to ..." lines are CSP reports; a failed request is listed under failed.
				if ( /Content Security Policy/i.test( params.entry.text ) ) {
					seen.csp.add( params.entry.text );
				} else if ( params.entry.source !== 'network' ) {
					seen.errors.add( params.entry.text );
				}
			}
			break;
		case 'Audits.issueAdded':
			if ( params.issue.code === 'ContentSecurityPolicyIssue' ) {
				const d = params.issue.details.contentSecurityPolicyIssueDetails;
				seen.csp.add( `${ d.violatedDirective } blocked ${ d.blockedURL || 'inline' } (${ d.contentSecurityPolicyViolationType })` );
			}
			break;
	}
} );

async function settle() {
	// Loaded, and then no request started or finished for a while.
	const deadline = Date.now() + 45000;
	while ( Date.now() < deadline ) {
		await sleep( 200 );
		if ( inflight.size === 0 && Date.now() - lastActivity > options.settle ) {
			return;
		}
		// The editor keeps a few long requests open; do not wait for ever.
		if ( Date.now() - lastActivity > options.settle * 4 ) {
			return;
		}
	}
}

async function open( url ) {
	reset();
	const loaded = new Promise( ( resolve ) => {
		const listener = ( { method } ) => {
			if ( method === 'Page.loadEventFired' ) {
				listeners.delete( listener );
				resolve();
			}
		};
		listeners.add( listener );
	} );
	await page( 'Page.navigate', { url } );
	await Promise.race( [ loaded, sleep( 45000 ) ] );
	await settle();
}

const evaluate = async ( expression ) =>
	( await page( 'Runtime.evaluate', { expression, returnByValue: true, awaitPromise: true } ) ).result.value;

// --- log in -------------------------------------------------------------------
if ( options.login ) {
	const password = process.env.WP_PASSWORD;
	if ( ! password ) {
		console.error( '--login needs the password in the WP_PASSWORD environment variable.' );
		process.exit( 2 );
	}
	const origin = new URL( urls[ 0 ] ).origin;
	await open( `${ origin }/wp-login.php` );
	const navigated = new Promise( ( resolve ) => {
		const listener = ( { method } ) => {
			if ( method === 'Page.loadEventFired' ) {
				listeners.delete( listener );
				resolve();
			}
		};
		listeners.add( listener );
	} );
	await evaluate( `( () => {
		document.querySelector( '#user_login' ).value = ${ JSON.stringify( options.login ) };
		document.querySelector( '#user_pass' ).value = ${ JSON.stringify( password ) };
		document.querySelector( '#loginform' ).submit();
	} )()` );
	await Promise.race( [ navigated, sleep( 30000 ) ] );
	await settle();
	const where = await evaluate( 'location.pathname' );
	if ( ! where.startsWith( '/wp-admin' ) ) {
		console.error( `Login failed: ended on ${ where }` );
		process.exit( 2 );
	}
	console.log( `Logged in as ${ options.login }.\n` );
}

// --- the pages ------------------------------------------------------------------
if ( options.screenshot ) {
	mkdirSync( options.screenshot, { recursive: true } );
}
let problems = 0;
for ( const [ index, url ] of urls.entries() ) {
	await open( url );
	const self = new URL( url ).origin;
	const others = [ ...seen.origins.keys() ].filter( ( origin ) => origin !== self );
	const methods = [ ...seen.methods ].map( ( [ m, n ] ) => `${ m } ${ n }` ).join( ', ' );

	console.log( url );
	console.log( `  status ${ seen.status }, ${ seen.requests } requests (${ methods }), ${ Math.round( seen.bytes / 1024 ) } KB transferred` );
	console.log( `  other origins: ${ others.length ? others.join( ', ' ) : 'none' }` );
	console.log( `  CSP violations: ${ seen.csp.size || 'none' }` );
	seen.csp.forEach( ( line ) => console.log( `    - ${ line }` ) );
	console.log( `  console errors: ${ seen.errors.size || 'none' }` );
	seen.errors.forEach( ( line ) => console.log( `    - ${ line.split( '\n' )[ 0 ] }` ) );
	console.log( `  failed requests: ${ seen.failed.size || 'none' }` );
	seen.failed.forEach( ( line ) => console.log( `    - ${ line }` ) );
	if ( options.evaluate ) {
		console.log( `  ${ options.evaluate } = ${ JSON.stringify( await evaluate( options.evaluate ) ) }` );
	}
	if ( options.screenshot ) {
		const { data } = await page( 'Page.captureScreenshot', { format: 'png' } );
		const file = join( options.screenshot, `page-${ index + 1 }.png` );
		writeFileSync( file, Buffer.from( data, 'base64' ) );
		console.log( `  screenshot: ${ file }` );
	}
	console.log( '' );
	problems += seen.csp.size + seen.errors.size + seen.failed.size;
}

socket.close();
cleanUp();
console.log( problems ? `${ problems } problem(s) found.` : 'No problems found.' );
process.exit( problems ? 1 : 0 );
