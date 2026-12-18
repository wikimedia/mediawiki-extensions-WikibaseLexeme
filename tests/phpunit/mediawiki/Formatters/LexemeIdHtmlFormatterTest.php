<?php

namespace Wikibase\Lexeme\Tests\MediaWiki\Formatters;

use MediaWiki\Title\Title;
use PHPUnit\Framework\TestCase;
use Wikibase\DataModel\Entity\ItemId;
use Wikibase\DataModel\Services\Lookup\InMemoryEntityLookup;
use Wikibase\DataModel\Services\Lookup\LabelDescriptionLookup;
use Wikibase\DataModel\Term\Term;
use Wikibase\Lexeme\Domain\Model\LexemeId;
use Wikibase\Lexeme\Presentation\Formatters\LexemeIdHtmlFormatter;
use Wikibase\Lexeme\Tests\Unit\DataModel\NewLexeme;
use Wikibase\Lib\Formatters\NonExistingEntityIdHtmlFormatter;
use Wikibase\Lib\Store\EntityTitleLookup;
use Wikibase\View\DummyLocalizedTextProvider;

/**
 * @covers \Wikibase\Lexeme\Presentation\Formatters\LexemeIdHtmlFormatter
 *
 * @license GPL-2.0-or-later
 */
class LexemeIdHtmlFormatterTest extends TestCase {

	private const SINGLE_LEMMA_LEXEME_ID = 'L313';
	private const MULTIPLE_LEMMA_LEXEME_ID = 'L323';
	private const LEMMA = 'artichoke';
	private const OTHER_LEMMA = 'garlic';
	private const LANGUAGE_ID = 'Q100';
	private const LANGUAGE = 'English';
	private const LEXICAL_CATEGORY_ID = 'Q200';
	private const LEXICAL_CATEGORY = 'noun';

	/** @var string */
	private $lemmaLanguage;

	protected function setUp(): void {
		parent::setUp();

		$this->lemmaLanguage = 'en';
	}

	public function testFormatReturnsLinkWithLexemeLemmaAsContents() {
		$formatter = $this->newFormatter();
		$formattedId = $formatter->formatEntityId( new LexemeId( self::SINGLE_LEMMA_LEXEME_ID ) );

		$this->assertStringEndsWith(
			'<span lang="en">' . self::LEMMA . '</span></a>',
			$formattedId
		);
	}

	/**
	 * @dataProvider lemmaLanguageProvider
	 */
	public function testFormatReturnsLinkWithLemmasWrappedInLangCodedSpans( $lemmaLang, $langAttr ) {
		$this->lemmaLanguage = $lemmaLang;
		$formatter = $this->newFormatter();
		$formattedId = $formatter->formatEntityId( new LexemeId( self::SINGLE_LEMMA_LEXEME_ID ) );

		$this->assertStringEndsWith(
			"<span lang=\"$langAttr\">" . self::LEMMA . '</span></a>',
			$formattedId
		);
	}

	public static function lemmaLanguageProvider() {
		yield 'BCP 47 compliant language code' => [ 'en', 'en' ];
		yield 'mediawiki language code mapped to BCP 47' => [ 'mo', 'ro-Cyrl-MD' ];
	}

	public function testFormatReturnsLinkWithLexemePageAsUrl() {
		$formatter = $this->newFormatter();
		$formattedId = $formatter->formatEntityId( new LexemeId( self::SINGLE_LEMMA_LEXEME_ID ) );

		$this->assertStringStartsWith(
			'<a href="http://url.for/Lexeme:' . self::SINGLE_LEMMA_LEXEME_ID . '"',
			$formattedId
		);
	}

	public function testFormatReturnsLinkWithLexemeIdAndLanguageAndLexicalCategoryLabelsAsTitle() {
		$formatter = $this->newFormatter();
		$formattedId = $formatter->formatEntityId( new LexemeId( self::SINGLE_LEMMA_LEXEME_ID ) );

		$this->assertStringContainsString(
			'title="(wikibaselexeme-lexeme-link-title: ' . self::SINGLE_LEMMA_LEXEME_ID .
			', (wikibaselexeme-presentation-lexeme-secondary-label: ' .
			self::LANGUAGE . ', ' . self::LEXICAL_CATEGORY . '))"',
			$formattedId
		);
	}

	public function testGivenLexemeWithMultipleLemmas_allLemmasAreDisplayedInLink() {
		$formatter = $this->newFormatter();
		$formattedId = $formatter->formatEntityId( new LexemeId( self::MULTIPLE_LEMMA_LEXEME_ID ) );

		$this->assertStringContainsString(
			'<span lang="en">' . self::LEMMA . '</span>' .
			'<span>(wikibaselexeme-presentation-lexeme-display-label-separator-multiple-lemma)</span>' .
			'<span lang="en-foo">' . self::OTHER_LEMMA . '</span>',
			$formattedId
		);
	}

	public function testGivenLexemeDoesNotExist_returnsProperMessage() {
		$formatter = $this->newFormatter();
		$formattedId = $formatter->formatEntityId( new LexemeId( 'L314' ) );

		$this->assertStringStartsWith(
			'L314 <span class="wb-entity-undefinedinfo">',
			$formattedId
		);
	}

	public function testGivenLexicalCategoryWithoutLabel_showsItemId() {
		$lookup = $this->createMock( LabelDescriptionLookup::class );
		$lookup->method( $this->anything() )
			->willReturn( null );
		$formatter = new LexemeIdHtmlFormatter(
			$this->newEntityLookup(),
			$lookup,
			$this->newTitleLookup(),
			new DummyLocalizedTextProvider(),
			new NonExistingEntityIdHtmlFormatter(
				'wikibaselexeme-deletedentity-'
			)
		);

		$html = $formatter->formatEntityId( new LexemeId( self::SINGLE_LEMMA_LEXEME_ID ) );
		$this->assertStringContainsString(
			'(wikibaselexeme-presentation-lexeme-secondary-label: ' .
			self::LANGUAGE_ID . ', ' . self::LEXICAL_CATEGORY_ID . ')',
			$html
		);
	}

	// TODO: test non-lexeme-id case

	private function newFormatter() {
		return new LexemeIdHtmlFormatter(
			$this->newEntityLookup(),
			$this->newLabelDescriptionLookup(),
			$this->newTitleLookup(),
			new DummyLocalizedTextProvider(),
			new NonExistingEntityIdHtmlFormatter(
				'wikibaselexeme-deletedentity-'
			)
		);
	}

	private function newEntityLookup() {
		$lexeme = NewLexeme::havingId( self::SINGLE_LEMMA_LEXEME_ID )
			->withLanguage( self::LANGUAGE_ID )
			->withLexicalCategory( self::LEXICAL_CATEGORY_ID )
			->withLemma( $this->lemmaLanguage, self::LEMMA )
			->build();

		$otherLexeme = NewLexeme::havingId( self::MULTIPLE_LEMMA_LEXEME_ID )
			->withLemma( $this->lemmaLanguage, self::LEMMA )
			->withLemma( 'en-foo', self::OTHER_LEMMA )
			->build();

		$lookup = new InMemoryEntityLookup();
		$lookup->addEntity( $lexeme );
		$lookup->addEntity( $otherLexeme );

		return $lookup;
	}

	/**
	 * @return LabelDescriptionLookup
	 */
	private function newLabelDescriptionLookup() {
		$lookup = $this->createMock( LabelDescriptionLookup::class );

		$lookup->method( $this->anything() )
			->willReturnCallback( static function ( ItemId $id ) {
				if ( $id->getSerialization() === self::LANGUAGE_ID ) {
					$text = self::LANGUAGE;
				} else {
					$text = self::LEXICAL_CATEGORY;
				}
				return new Term( 'en', $text );
			} );

		return $lookup;
	}

	/**
	 * @return EntityTitleLookup
	 */
	private function newTitleLookup() {
		$lookup = $this->createMock( EntityTitleLookup::class );

		$lookup->method( 'getTitleForId' )
			->willReturnCallback( function ( LexemeId $id ) {
				$title = $this->createMock( Title::class );

				$title->method( 'isLocal' )->willReturn( true );
				$title->method( 'getLocalURL' )
					->willReturn( 'http://url.for/Lexeme:' . $id->getSerialization() );

				return $title;
			} );

		return $lookup;
	}

}
