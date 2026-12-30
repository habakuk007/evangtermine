// Takes the screenshots for WordPress.org (.wordpress-org) and the documentation (docs/assets/screenshots).
// Run with: npm run screenshots (see README.md in this folder).
const { spawn } = require( 'child_process' );
const fs = require( 'fs' );
const path = require( 'path' );
const { chromium } = require( '@playwright/test' );

const root = path.join( __dirname, '..', '..' );
const tmp = path.join( __dirname, '.tmp' );
const WPORG = path.join( root, '.wordpress-org' );
const DOCS = path.join( root, 'docs', 'assets', 'screenshots' );
const port = process.env.ET_SHOTS_PORT || '8882';
const base = `http://127.0.0.1:${ port }`;
const EVENT = 'Lichterabend im Pfarrgarten';
const BLOCK_THEME = 'et_theme=twentytwentyfive';
// Names in the documentation; the position is the number of the file and of the caption in readme.txt.
const NAMES = [ 'veranstaltungsseite', 'liste', 'kacheln', 'kalender', 'teaser', 'veranstaltungsseite-telefon', 'einstellungen', 'widget' ];

// The drawings in "images" become the PNG files that demo-host.php delivers as event images.
async function drawings( browser ) {
	const page = await browser.newPage( { viewport: { width: 1200, height: 750 } } );
	for ( const file of fs.readdirSync( path.join( __dirname, 'images' ) ) ) {
		const svg = fs.readFileSync( path.join( __dirname, 'images', file ), 'utf8' );
		await page.setContent( `<style>body{margin:0}svg{display:block}</style>${ svg }` );
		await page.screenshot( { path: path.join( tmp, file.replace( '.svg', '.png' ) ) } );
	}
	await page.close();
}

// Waits until the last step of the blueprint has created the pages.
async function ready( context, server ) {
	const end = Date.now() + 300000;
	while ( Date.now() < end ) {
		if ( server && null !== server.exitCode ) {
			throw new Error( `The test site has stopped (exit code ${ server.exitCode }), see the messages above.` );
		}
		try {
			const response = await context.request.get( `${ base }/kalender/`, { timeout: 60000 } );
			if ( 200 === response.status() && ( await response.text() ).includes( 'et_minicalendar' ) ) {
				return;
			}
		} catch ( error ) {
			// Not started yet.
		}
		await new Promise( ( resolve ) => setTimeout( resolve, 3000 ) );
	}
	throw new Error( `The test site at ${ base } is not ready.` );
}

async function open( context, url, width, height ) {
	const page = await context.newPage();
	await page.setViewportSize( { width, height } );
	await page.goto( base + url, { waitUntil: 'load', timeout: 120000 } );
	await page.evaluate( async () => {
		document.querySelectorAll( 'img' ).forEach( ( image ) => ( image.loading = 'eager' ) );
		await document.fonts.ready;
		await Promise.all( [ ...document.images ].map( ( image ) => image.decode().catch( () => {} ) ) );
	} );
	return page;
}

// Picture of an element with a margin around it, cut off at "maxHeight".
async function shot( page, selector, file, { margin = 24, maxHeight = 2000 } = {} ) {
	const box = await page.locator( selector ).first().boundingBox();
	const scroll = await page.evaluate( () => window.scrollY );
	const top = Math.max( 0, box.y + scroll - margin );
	const left = Math.max( 0, box.x - margin );
	await page.screenshot( {
		path: file,
		fullPage: true,
		animations: 'disabled',
		clip: { x: left, y: top, width: Math.min( page.viewportSize().width - left, box.width + 2 * margin ), height: Math.min( maxHeight, box.height + 2 * margin ) },
	} );
}

const out = ( name ) => path.join( tmp, `shot-${ name }.png` );

// Puts pictures (name and share of the width) next to each other in one picture.
async function sideBySide( context, parts, width, name ) {
	const page = await context.newPage();
	await page.setViewportSize( { width, height: 900 } );
	const cells = parts.map( ( [ part, share ] ) => `<div style="flex:${ share }"><img style="width:100%;display:block" src="data:image/png;base64,${ fs.readFileSync( out( part ), 'base64' ) }"></div>` );
	await page.setContent( `<style>body{margin:0;background:#fff}main{display:flex;gap:32px;align-items:flex-start;padding:24px}</style><main>${ cells.join( '' ) }</main>` );
	await page.evaluate( () => Promise.all( [ ...document.images ].map( ( image ) => image.decode() ) ) );
	await shot( page, 'main', out( name ), { margin: 0 } );
}

// Address of the page of the highlight event, taken from the list.
async function eventAddress( context ) {
	const page = await open( context, `/termine/?${ BLOCK_THEME }`, 1100, 900 );
	const href = await page.getByRole( 'link', { name: EVENT } ).first().getAttribute( 'href' );
	await page.close();
	return `${ new URL( href, base ).pathname }?${ BLOCK_THEME }`;
}

const SHOTS = {
	async veranstaltungsseite( context ) {
		const page = await open( context, await eventAddress( context ), 1000, 900 );
		await shot( page, 'main', out( 'veranstaltungsseite' ), { margin: 0, maxHeight: 1500 } );
	},
	async liste( context ) {
		const page = await open( context, `/termine/?${ BLOCK_THEME }`, 900, 900 );
		// et_count.js empties this line for a moment, so that screen readers announce it.
		await page.locator( '.et_count' ).filter( { hasText: /\d/ } ).waitFor();
		await page.waitForTimeout( 300 );
		// End below the third event, not in the middle of a row.
		const bottom = await page.locator( '#et_container a' ).filter( { hasText: EVENT } ).first().evaluate( ( link ) => link.closest( '.et_content_title' ).parentElement.getBoundingClientRect().bottom );
		const main = await page.locator( 'main' ).boundingBox();
		await shot( page, 'main', out( 'liste' ), { margin: 0, maxHeight: bottom - main.y } );
	},
	async kacheln( context ) {
		// The plugin loads four new images per page view, so the second view has all of them.
		await ( await open( context, `/kacheln/?${ BLOCK_THEME }`, 1100, 900 ) ).close();
		const page = await open( context, `/kacheln/?${ BLOCK_THEME }`, 1100, 900 );
		await shot( page, 'main', out( 'kacheln' ), { margin: 0, maxHeight: 1150 } );
	},
	async kalender( context ) {
		const page = await open( context, `/kalender/?${ BLOCK_THEME }`, 1000, 900 );
		await page.locator( '.ui-datepicker-next' ).click();
		const day = page.locator( '#et_minicalendar td.et_day a' ).nth( 2 );
		await day.waitFor();
		await day.click();
		const link = page.getByRole( 'link', { name: EVENT } ).first();
		await link.waitFor();
		await page.waitForTimeout( 500 );
		// The calendar and the list of the day, which may stick out on the right and at the bottom.
		const clip = await link.evaluate( ( element ) => {
			const calendar = document.querySelector( '.et_minical .ui-datepicker' ).getBoundingClientRect();
			let list = element;
			while ( list.parentElement !== document.body && 'absolute' !== getComputedStyle( list ).position ) {
				list = list.parentElement;
			}
			const day = list.getBoundingClientRect();
			const x = calendar.left - 8;
			const y = calendar.top - 8;
			return { x, y, width: Math.max( calendar.right, day.right ) + 16 - x, height: Math.max( calendar.bottom, day.bottom ) + 20 - y };
		} );
		await page.screenshot( { path: out( 'kalender-monat' ), animations: 'disabled', clip } );
		await link.click();
		const popup = page.locator( 'dialog.et_popup[open]' );
		await popup.getByText( 'Band „Himmelblau“ spielt' ).waitFor();
		await page.waitForTimeout( 800 );
		// White instead of the dimmed page behind the rounded corners.
		await page.addStyleTag( { content: 'dialog.et_popup::backdrop{background:#fff!important}dialog.et_popup{outline:1px solid #ccc;outline-offset:-1px}' } );
		await popup.screenshot( { path: out( 'kalender-popup' ), animations: 'disabled' } );
		await sideBySide( context, [ [ 'kalender-monat', 4 ], [ 'kalender-popup', 5 ] ], 1200, 'kalender' );
	},
	async teaser( context ) {
		const page = await open( context, `/naechste/?${ BLOCK_THEME }`, 900, 900 );
		await shot( page, 'main', out( 'teaser' ), { margin: 0 } );
	},
	async 'veranstaltungsseite-telefon'( context ) {
		const page = await open( context, await eventAddress( context ), 390, 1100 );
		await page.screenshot( { path: out( 'veranstaltungsseite-telefon' ) } );
	},
	async einstellungen( context ) {
		const page = await open( context, '/wp-admin/options-general.php?page=options.php', 1100, 1200 );
		// Notices of the first visit and the address of the test site are of no interest to the readers.
		await page.addStyleTag( { content: '.wrap > .notice-info, #wpadminbar{display:none!important}' } );
		await page.evaluate( ( address ) => {
			const walker = document.createTreeWalker( document.body, NodeFilter.SHOW_TEXT );
			while ( walker.nextNode() ) {
				walker.currentNode.data = walker.currentNode.data.replace( address, 'https://www.example.org' );
			}
		}, base );
		const box = await page.locator( '.wrap #submit' ).boundingBox();
		const start = await page.locator( '.wrap' ).boundingBox();
		await shot( page, '.wrap', out( 'einstellungen' ), { margin: 16, maxHeight: box.y + box.height - start.y + 40 } );
	},
	async widget( context ) {
		const output = await open( context, '/kalender/', 1100, 900 );
		await output.locator( '.widget-area .widget' ).first().screenshot( { path: out( 'widget-ausgabe' ) } );
		const settings = await open( context, '/wp-admin/widgets.php', 1100, 1400 );
		const widget = settings.locator( '#widgets-right .widget[id*="etwidget-2"]' );
		await widget.locator( '.widget-action' ).click();
		await settings.waitForTimeout( 600 );
		await widget.screenshot( { path: out( 'widget-einstellungen' ) } );
		await sideBySide( context, [ [ 'widget-einstellungen', 1 ], [ 'widget-ausgabe', 1 ] ], 900, 'widget' );
	},
};

// Is something answering on the port already? Then the pictures could come from an old test site.
async function portInUse() {
	try {
		await fetch( `${ base }/wp-includes/images/blank.gif`, { signal: AbortSignal.timeout( 5000 ) } );
		return true;
	} catch ( error ) {
		return 'TimeoutError' === error.name;
	}
}

( async () => {
	// Only some of them: npm run screenshots -- liste kacheln
	const wanted = process.argv.slice( 2 );
	const unknown = wanted.filter( ( name ) => ! NAMES.includes( name ) );
	if ( unknown.length ) {
		throw new Error( `Unknown: ${ unknown.join( ', ' ) }. Possible names: ${ NAMES.join( ', ' ) }` );
	}
	const running = '1' === process.env.ET_SHOTS_RUNNING;
	if ( ! running && ( await portInUse() ) ) {
		throw new Error( `Port ${ port } is in use. Stop the program there or set ET_SHOTS_PORT.` );
	}
	fs.mkdirSync( tmp, { recursive: true } );
	fs.mkdirSync( DOCS, { recursive: true } );
	const browser = await chromium.launch();
	let server = null;
	try {
		await drawings( browser );
		if ( ! running ) {
			// The file behind the command wp-playground-cli: started directly, so that kill() stops the site itself and not a shell.
			const cli = path.join( root, 'node_modules', '@wp-playground', 'cli', 'wp-playground.js' );
			server = spawn( process.execPath, [ cli, 'server', '--auto-mount', '--login', `--port=${ port }`, '--blueprint=tests/screenshots/blueprint.json' ], { cwd: root, stdio: 'inherit' } );
		}
		const context = await browser.newContext( { deviceScaleFactor: 2, locale: 'de-DE', timezoneId: 'Europe/Berlin' } );
		await ready( context, server );
		for ( const name of NAMES.filter( ( entry ) => ! wanted.length || wanted.includes( entry ) ) ) {
			await SHOTS[ name ]( context );
			fs.copyFileSync( out( name ), path.join( WPORG, `screenshot-${ NAMES.indexOf( name ) + 1 }.png` ) );
			fs.copyFileSync( out( name ), path.join( DOCS, `${ name }.png` ) );
			console.log( `Taken: ${ name }` );
		}
	} finally {
		await browser.close();
		if ( server ) {
			server.kill();
		}
	}
} )().catch( ( error ) => {
	console.error( error );
	process.exitCode = 1;
} );
