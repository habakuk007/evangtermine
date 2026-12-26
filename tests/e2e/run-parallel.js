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
				const lines = fs.readFileSync( log, 'utf8' ).split( '\n' ).filter( ( line ) => ! line.startsWith( '[WebServer]' ) );
				console.log( `\n===== part ${ index + 1 } of ${ parts }: exit code ${ code } =====\n${ lines.join( '\n' ) }` );
				resolve( code );
			} );
		} );
	} );
}

fs.mkdirSync( path.join( __dirname, '.tmp' ), { recursive: true } );
Promise.all( Array.from( { length: parts }, ( _, index ) => runPart( index ) ) ).then( ( codes ) => {
	process.exitCode = codes.some( ( code ) => 0 !== code ) ? 1 : 0;
} );
