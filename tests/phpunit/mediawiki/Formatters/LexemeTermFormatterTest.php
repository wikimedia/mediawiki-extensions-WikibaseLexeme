<?php

namespace Wikibase\Lexeme\Tests\MediaWiki\Formatters;

use PHPUnit\Framework\TestCase;
use Wikibase\DataModel\Term\Term;
use Wikibase\DataModel\Term\TermList;
use Wikibase\Lexeme\Presentation\Formatters\LexemeTermFormatter;

/**
 * @covers \Wikibase\Lexeme\Presentation\Formatters\LexemeTermFormatter
 * @license GPL-2.0-or-later
 */
class LexemeTermFormatterTest extends TestCase {

	public function testGivenSingleLemma_formatsWithLangAttributes() {
		$formatter = $this->newFormatter();

		$html = $formatter->format( new TermList( [ new Term( 'en', 'potato' ) ] ) );
		$this->assertSame(
			'<span class="mw-content-ltr" dir="ltr" lang="en">potato</span>',
			$html
		);
	}

	public function testGivenMultipleLemmas_concatenatesWithSeparatorAndLangAttributes() {
		$separator = '---';
		$formatter = $this->newFormatter( $separator );
		$lemma1 = 'color';
		$lemma2 = 'colour';
		$lang1 = 'en';
		$lang2 = 'en-GB';
		$lemmas = new TermList( [ new Term( $lang1, $lemma1 ), new Term( $lang2, $lemma2 ) ] );

		$html = $formatter->format( $lemmas );
		$this->assertSame(
			"<span class=\"mw-content-ltr\" dir=\"ltr\" lang=\"$lang1\">$lemma1</span>" .
			$separator .
			"<span class=\"mw-content-ltr\" dir=\"ltr\" lang=\"$lang2\">$lemma2</span>",
			$html
		);
	}

	public function testGivenLemmaInRtlLanguage_usesRtlDir() {
		$lemma = 'صِفْر';
		$formatter = $this->newFormatter();

		$html = $formatter->format( new TermList( [ new Term( 'ar', $lemma ) ] ) );
		$this->assertSame(
			"<span class=\"mw-content-rtl\" dir=\"rtl\" lang=\"ar\">$lemma</span>",
			$html
		);
	}

	private function newFormatter( $separator = '' ) {
		return new LexemeTermFormatter( $separator );
	}

}
