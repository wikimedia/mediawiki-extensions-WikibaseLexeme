<?php

namespace Wikibase\Lexeme\Tests\MediaWiki\View;

use PHPUnit\Framework\TestCase;
use Wikibase\DataModel\Statement\StatementList;
use Wikibase\DataModel\Term\Term;
use Wikibase\DataModel\Term\TermList;
use Wikibase\Lexeme\Domain\Model\Sense;
use Wikibase\Lexeme\Domain\Model\SenseId;
use Wikibase\Lexeme\Domain\Model\SenseSet;
use Wikibase\Lexeme\Presentation\View\SensesView;
use Wikibase\Lexeme\Presentation\View\Template\LexemeTemplateFactory;
use Wikibase\Lexeme\Tests\Unit\DataModel\NewSense;
use Wikibase\Lib\LanguageNameLookup;
use Wikibase\Repo\WikibaseRepo;
use Wikibase\View\DummyLocalizedTextProvider;
use Wikibase\View\StatementGroupListView;

/**
 * @covers \Wikibase\Lexeme\Presentation\View\SensesView
 *
 * @license GPL-2.0-or-later
 */
class SensesViewTest extends TestCase {

	private const STATEMENT_SECTION_HTML = '<div class="statement-section"/>';

	public function testHtmlContainsTheSensesHeadline() {
		$view = $this->newSensesView();
		$html = $view->getHtml( new SenseSet( [] ) );

		$this->assertMatchesRegularExpression(
			'/<h2 [^>]+\bid="senses">\(wikibaselexeme-header-senses\)<\/h2>/',
			$html
		);
	}

	public function testHtmlContainsSensesContainer() {
		$view = $this->newSensesView();
		$html = $view->getHtml( new SenseSet( [] ) );

		$this->assertStringContainsString( '<div class="wikibase-lexeme-senses">', $html );
	}

	public function testHtmlContainsGlossWithId() {
		$view = $this->newSensesView();
		$html = $view->getHtml( new SenseSet( [
			new Sense(
				new SenseId( 'L1-S1' ),
				new TermList( [ new Term( 'en', 'test gloss' ) ] ),
				new StatementList()
			),
		] ) );

		$this->assertMatchesRegularExpression(
			'/<div class="wikibase-lexeme-sense"[^>]+>.*' .
				'<div class="wikibase-lexeme-sense-id">L1-S1<\/div>.*' .
				'<span>English<\/span>.*' .
				'<td class="wikibase-lexeme-sense-gloss-value-cell" dir="ltr" lang="en">.*' .
				'<span [^>]+>\s*test gloss\s*<\/span>/s',
			$html
		);
	}

	public function testHtmlContainsStatementSection() {
		$view = $this->newSensesView();
		$html = $view->getHtml( new SenseSet( [
			new Sense(
				new SenseId( 'L1-S1' ),
				new TermList( [ new Term( 'en', 'test gloss' ) ] ),
				new StatementList()
			),
		] ) );

		$this->assertStringContainsString( self::STATEMENT_SECTION_HTML, $html );
	}

	public function testStatementGroupsHaveSenseIdPrefix() {
		$statementGroupListView = $this->createMock( StatementGroupListView::class );
		$senseView = new SensesView(
			new DummyLocalizedTextProvider(),
			WikibaseRepo::getLanguageDirectionalityLookup(),
			$this->newTemplateFactory(),
			$statementGroupListView,
			$this->getLanguageNameMock()
		);

		$senseId = 'L2-S3';
		$sense = NewSense::havingId( new SenseId( $senseId ) )
			->andLexeme( 'L2' )
			->build();
		$statementGroupListView->expects( $this->once() )
			->method( 'getHtml' )
			->with( [], 'S3' );

		$senseView->getHtml( new SenseSet( [ $sense ] ) );
	}

	public function testGlossesOrder() {
		$sensesView = $this->newSensesView();

		$senseId = 'L2-S3';
		$sense = NewSense::havingId( new SenseId( $senseId ) )
			->andLexeme( 'L2' )
			->withGloss( 'en', 'Foo' )
			->withGloss( 'fa', 'Bar' )
			->build();

		$html = $sensesView->getHtml( new SenseSet( [ $sense ] ) );
		$this->assertMatchesRegularExpression(
			'/<td class="wikibase-lexeme-sense-gloss-value-cell" dir="ltr" lang="en">\s*' .
				'<span class="wikibase-lexeme-sense-gloss-value">\s*Foo\s*<\/span>\s*<\/td>/',
			$html
		);

		$this->assertStringContainsString(
			'<td class="wikibase-lexeme-sense-gloss-value-cell" dir="rtl" lang="fa">',
			explode( '<tr class="wikibase-lexeme-sense-gloss">', $html, 3 )[2]
		);
	}

	private function newSensesView(): SensesView {
		$statementGroupListView = $this->createMock( StatementGroupListView::class );
		$statementGroupListView->method( 'getHtml' )
			->willReturn( self::STATEMENT_SECTION_HTML );

		return new SensesView(
			new DummyLocalizedTextProvider(),
			WikibaseRepo::getLanguageDirectionalityLookup(),
			$this->newTemplateFactory(),
			$statementGroupListView,
			$this->getLanguageNameMock()
		);
	}

	private function newTemplateFactory(): LexemeTemplateFactory {
		return LexemeTemplateFactory::factory();
	}

	private function getLanguageNameMock(): LanguageNameLookup {
		$lookup = $this->createMock( LanguageNameLookup::class );
		$lookup->method( 'getName' )
			->willReturn( 'English' );
		return $lookup;
	}

}
