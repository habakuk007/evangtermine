// Runs the end-to-end tests against the mock in several independent test sites at the same time (npm run test:e2e:parallel).
// Each part starts its own WordPress Playground on its own port. Arguments are passed on to Playwright, for example a file
// name; ET_E2E_PARTS sets the number of parts (default 3), ET_E2E_PORT the first port (default 8881).
const { spawn } = require( 'child_process' );
const fs = require( 'fs' );
const path = require( 'path' );

const parts = Math.max( 1, parseInt( process.env.ET_E2E_PARTS || '3', 10 ) );
const firstPort = parseInt( process.env.ET_E2E_PORT || '8881', 10 );
const cli = path.join( path.dirname( require.resolve( '@playwright/test/package.json' ) ), 'cli.js' );
const config = path.join( __dirname, 'playwright.config.js' );

// Two sites that start at the same time download WordPress into the same file, and one of them fails. So the other parts
// wait until the first site answers (or its run has ended).
let firstEnded = false;
async function firstSiteReady() {
	while ( ! firstEnded ) {
		try {
			if ( ( await fetch( `http://127.0.0.1:${ firstPort }/wp-includes/images/blank.gif` ) ).ok ) {
				return;
			}
		} catch {}
		await new Promise( ( resolve ) => setTimeout( resolve, 1000 ) );
	}
}

function runPart( index ) {
	return new Promise( ( resolve ) => {
		const args = [ cli, 'test', `--config=${ config }`, '--project=mock', `--shard=${ index + 1 }/${ parts }`, ...process.argv.slice( 2 ) ];
		const child = spawn( process.execPath, args, {
			env: { ...process.env, ET_E2E_PORT: String( firstPort + index ), ET_E2E_RUN: `part${ index + 1 }`, FORCE_COLOR: '0' },
		} );
		// Every part writes its own log, so that the progress can be followed.
		const log = path.join( __dirname, '.tmp', `part${ index + 1 }.log` );
		const stream = fs.createWriteStream( log );
		child.stdout.pipe( stream, { end: false } );
		child.stderr.pipe( stream, { end: false } );
		child.on( 'close', ( code ) => {
			stream.end( () => {
				const output = fs.readFileSync( log, 'utf8' );
				// The output of the site is long; it only helps if the site did not start.
				const lines = output.split( '\n' ).filter( ( line ) => output.includes( 'config.webServer' ) || ! line.startsWith( '[WebServer]' ) );
				console.log( `\n===== part ${ index + 1 } of ${ parts }: exit code ${ code } =====\n${ lines.join( '\n' ) }` );
				resolve( code );
			} );
		} );
	} );
}

fs.mkdirSync( path.join( __dirname, '.tmp' ), { recursive: true } );
const first = runPart( 0 ).finally( () => {
	firstEnded = true;
} );
const others = Array.from( { length: parts - 1 }, ( _, index ) => firstSiteReady().then( () => runPart( index + 1 ) ) );
Promise.all( [ first, ...others ] ).then( ( codes ) => {
	process.exitCode = codes.some( ( code ) => 0 !== code ) ? 1 : 0;
} );
