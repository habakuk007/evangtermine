<?php
/**
 * The stylesheets as the AMP plugin reads them (#315): its CSS parser does not know @container and mixes up the rules after it.
 * composer.json pins the version that the AMP plugin ships (8.5.1 in 2.5.5); raise it together with the plugin.
 *
 * @package evangtermine
 */

use Sabberworm\CSS\Parser;
use Sabberworm\CSS\Property\AtRule;
use Sabberworm\CSS\RuleSet\AtRuleSet;
use Sabberworm\CSS\Settings;

class AmpStylesTest extends Et_Test_Case {

	/**
	 * Own stylesheets that pages with events load.
	 *
	 * @return array
	 */
	public static function stylesheets(): array {
		$files = array();
		foreach ( glob( dirname( __DIR__, 2 ) . '/assets/styles/et_*.css' ) as $file ) {
			$files[ basename( $file ) ] = array( $file );
		}
		return $files;
	}

	/**
	 * Every at-rule keeps its condition, and @container is the last rule with one rule inside.
	 *
	 * @dataProvider stylesheets
	 * @param string $file Path of the stylesheet.
	 */
	#[\PHPUnit\Framework\Attributes\DataProvider( 'stylesheets' )]
	public function test_the_amp_parser_keeps_all_conditions( string $file ): void {
		$css = file_get_contents( $file );
		preg_match_all( '/^@([a-z-]+)/m', $css, $source );

		$parser = new Parser( $css, Settings::create()->withMultibyteSupport( false ) );
		$parsed = array();
		$broken = array();
		$rules  = $parser->parse()->getContents();
		foreach ( $rules as $index => $rule ) {
			if ( ! $rule instanceof AtRule ) {
				continue;
			}
			$parsed[] = $rule->atRuleName();
			if ( $rule instanceof AtRuleSet && 'font-face' !== $rule->atRuleName() ) {
				$broken[] = $rule->atRuleName();
				$this->assertSame( count( $rules ) - 1, $index, 'Rules after or inside @container lose their condition.' );
			}
		}

		$this->assertSame( $source[1], $parsed );
		$this->assertSame( array(), array_diff( $broken, array( 'container' ) ) );
	}
}
