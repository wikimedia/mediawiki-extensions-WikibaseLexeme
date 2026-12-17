<?php

namespace Wikibase\Lexeme\Tests\MediaWiki\Scribunto;

use MediaWiki\MainConfigNames;
use MediaWiki\Registration\ExtensionRegistry;
use Wikibase\Client\Tests\Integration\DataAccess\Scribunto\WikibaseLibraryTestCase;
use Wikibase\Client\WikibaseClient;
use Wikibase\Lexeme\Tests\Unit\DataModel\NewForm;
use Wikibase\Lexeme\Tests\Unit\DataModel\NewLexeme;
use Wikibase\Lexeme\Tests\Unit\DataModel\NewSense;
use Wikibase\Lib\Tests\MockRepository;
use Wikimedia\TestingAccessWrapper;

if (
	!ExtensionRegistry::getInstance()->isLoaded( 'WikibaseClient' ) ||
	!ExtensionRegistry::getInstance()->isLoaded( 'Scribunto' )
) {
	/**
	 * Fake base class in case Scribunto or Wikibase client is not available.
	 *
	 * @phpcs:disable Generic.Classes.DuplicateClassName.Found
	 * @phpcs:disable Generic.Files.OneObjectStructurePerFile.MultipleFound
	 */
	abstract class WikibaseLexemeLibraryTestCase extends \PHPUnit\Framework\TestCase {

		protected function setUp(): void {
			$this->markTestSkipped( 'WikibaseClient and Scribunto extensions are needed to run the tests' );
		}

		public function testPlaceholder() {
			$this->fail( 'PHPunit expects this class to have tests. This should never run.' );
		}

	}

} else {

	/**
	 * Real base class when deps are available.
	 */
	class WikibaseLexemeLibraryTestCase extends WikibaseLibraryTestCase {

		protected function setUp(): void {
			parent::setUp();

			$this->overrideConfigValue( MainConfigNames::LanguageCode, 'en' );
			$this->overrideConfigValue( 'LexemeEnableDataTransclusion', true );

			/** @var MockRepository $mockRepository */
			$mockRepository = WikibaseClient::getStore()->getSiteLinkLookup();
			$lexeme = NewLexeme::havingId( 'L1' )
				->withLemma( 'en', 'English lemma' )
				->withLemma( 'en-gb', 'British English lemma' )
				->withLanguage( 'Q1' )
				->withLexicalCategory( 'Q2' )
				->withForm(
					NewForm::havingId( 'F1' )
						->andRepresentation( 'en', 'English representation' )
						->andRepresentation( 'en-gb', 'British English representation' )
						->andGrammaticalFeature( 'Q1' )
				)
				->withSense(
					NewSense::havingId( 'S1' )
						->withGloss( 'en', 'English gloss' )
						->withGloss( 'en-gb', 'British English gloss' )
				)
				->build();
			$mockRepository->putEntity( $lexeme );
			foreach ( $lexeme->getForms()->toArrayUnordered() as $form ) {
				$mockRepository->putEntity( $form );
			}
			foreach ( $lexeme->getSenses()->toArrayUnordered() as $sense ) {
				$mockRepository->putEntity( $sense );
			}
		}

		protected function newScribuntoLuaWikibaseLexemeLibrary( string $klass ) {
			$engine = $this->getEngine();
			$engine->load();
			return new $klass( $engine );
		}

		private static function getParserOutputFromRedirectUsageAccumulator( $redirectUsageAccumulator ) {
			$innerAccumulator = TestingAccessWrapper::newFromObject( $redirectUsageAccumulator )->innerUsageAccumulator;
			return TestingAccessWrapper::newFromObject( $innerAccumulator )->getParserOutput();
		}

		public function makeParserOutputUsageAccumulatorAssertions( string $klass ): void {
			$luaWikibaseLibrary = $this->newScribuntoLuaWikibaseLexemeLibrary( $klass );
			$libraryWithMemberAccess = TestingAccessWrapper::newFromObject( $luaWikibaseLibrary );
			$parserOutput = $libraryWithMemberAccess->getParser()->getOutput();
			$usageAccumulator = $libraryWithMemberAccess->getUsageAccumulator();
			$this->assertSame(
				$parserOutput,
				self::getParserOutputFromRedirectUsageAccumulator( $usageAccumulator ),
				"Current engine parser output should be used by usage accumulator"
			);
			$libraryWithMemberAccess->getParser()->resetOutput();
			$newUsageAccumulator = $libraryWithMemberAccess->getUsageAccumulator();
			$this->assertSame( $usageAccumulator, $newUsageAccumulator,
				"Usage accumulator should not be reconstructed after parser output reset"
			);
			$newParserOutput = $libraryWithMemberAccess->getParser()->getOutput();
			$this->assertNotSame( $newParserOutput, $parserOutput,
				"Engine should have a new parser output after a reset"
			);
			$this->assertSame(
				$newParserOutput,
				self::getParserOutputFromRedirectUsageAccumulator( $newUsageAccumulator ),
				"Usage accumulator should be using the new parser output"
			);
		}

	}
}
