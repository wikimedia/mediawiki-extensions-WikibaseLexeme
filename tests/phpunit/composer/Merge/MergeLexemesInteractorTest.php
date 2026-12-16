<?php

declare( strict_types = 1 );

namespace Wikibase\Lexeme\Tests\Merge;

use MediaWiki\Context\IContextSource;
use MediaWiki\Permissions\PermissionStatus;
use MediaWiki\Request\FauxRequest;
use MediaWiki\Title\Title;
use MediaWiki\Watchlist\WatchedItemStoreInterface;
use MediaWikiIntegrationTestCase;
use PHPUnit\Framework\MockObject\MockObject;
use Wikibase\DataModel\Entity\EntityId;
use Wikibase\DataModel\Services\Statement\GuidGenerator;
use Wikibase\Lexeme\DataAccess\Store\MediaWikiLexemeRedirector;
use Wikibase\Lexeme\Domain\Merge\Exceptions\LexemeLoadingException;
use Wikibase\Lexeme\Domain\Merge\Exceptions\LexemeNotFoundException;
use Wikibase\Lexeme\Domain\Merge\Exceptions\LexemeSaveFailedException;
use Wikibase\Lexeme\Domain\Merge\Exceptions\MergingException;
use Wikibase\Lexeme\Domain\Merge\Exceptions\PermissionDeniedException;
use Wikibase\Lexeme\Domain\Merge\Exceptions\ReferenceSameLexemeException;
use Wikibase\Lexeme\Domain\Merge\LexemeFormsMerger;
use Wikibase\Lexeme\Domain\Merge\LexemeMerger;
use Wikibase\Lexeme\Domain\Merge\LexemeSensesMerger;
use Wikibase\Lexeme\Domain\Merge\NoCrossReferencingLexemeStatements;
use Wikibase\Lexeme\Domain\Model\Lexeme;
use Wikibase\Lexeme\Interactors\MergeLexemes\MergeLexemesInteractor;
use Wikibase\Lexeme\Tests\Unit\DataModel\NewLexeme;
use Wikibase\Lib\Store\EntityRevisionLookup;
use Wikibase\Lib\Store\LatestRevisionIdResult;
use Wikibase\Lib\Store\StorageException;
use Wikibase\Repo\EditEntity\EditEntity;
use Wikibase\Repo\EditEntity\EditEntityStatus;
use Wikibase\Repo\EditEntity\MediaWikiEditEntityFactory;
use Wikibase\Repo\Interactors\EntityRedirectCreationStatus;
use Wikibase\Repo\Store\EntityPermissionChecker;
use Wikibase\Repo\Store\EntityTitleStoreLookup;
use Wikibase\Repo\SummaryFormatter;
use Wikibase\Repo\WikibaseRepo;

/**
 * @covers \Wikibase\Lexeme\Interactors\MergeLexemes\MergeLexemesInteractor
 *
 * @group Database
 * @license GPL-2.0-or-later
 */
class MergeLexemesInteractorTest extends MediaWikiIntegrationTestCase {

	/**
	 * @var LexemeMerger|MockObject
	 */
	private LexemeMerger $lexemeMerger;

	private EntityPermissionChecker $permissionChecker;

	private SummaryFormatter $summaryFormatter;

	/**
	 * @var IContextSource|MockObject
	 */
	private IContextSource $context;

	/**
	 * @var MediaWikiLexemeRedirector|MockObject
	 */
	private MediaWikiLexemeRedirector $redirector;

	private EntityTitleStoreLookup $entityTitleLookup;

	/**
	 * @var WatchedItemStoreInterface|MockObject
	 */
	private WatchedItemStoreInterface $watchedItemStore;

	private ?Lexeme $sourceLexeme;

	private ?Lexeme $targetLexeme;

	protected function setUp(): void {
		parent::setUp();

		$this->sourceLexeme = NewLexeme::havingId( 'L123' )->build();
		$this->targetLexeme = NewLexeme::havingId( 'L321' )->build();

		$this->lexemeMerger = $this->createMock( LexemeMerger::class );
		$this->permissionChecker = $this->createMock( EntityPermissionChecker::class );
		$this->permissionChecker->method( 'getPermissionStatusForEntityId' )
			->willReturn( PermissionStatus::newGood() );
		$this->summaryFormatter = $this->newMockSummaryFormatter();
		$this->context = $this->createMock( IContextSource::class );
		$this->context->method( 'getUser' )
			->willReturnCallback( fn () => $this->getTestUser()->getUser() );
		$this->context->method( 'getRequest' )
			->willReturn( new FauxRequest() );
		$this->context->method( 'getConfig' )
			->willReturn( $this->getServiceContainer()->getMainConfig() );
		$this->context->method( 'msg' )
			->willReturnCallback( wfMessage( ... ) );
		$this->redirector = $this->createMock( MediaWikiLexemeRedirector::class );
		$this->redirector->method( 'createRedirect' )
			->willReturn( EntityRedirectCreationStatus::newGood( [
				'savedTempUser' => null,
				'context' => $this->context,
				// leave out entityRedirect, not used
			] ) );
		$this->entityTitleLookup = $this->newMockTitleLookup();
		$this->watchedItemStore = $this->createMock( WatchedItemStoreInterface::class );
	}

	public function testGivenMergeSucceeds_targetIsChangedCorrectly() {
		$this->sourceLexeme = NewLexeme::havingId( 'L234' )
			->withLanguage( 'Q1860' )
			->withLexicalCategory( 'Q1084' )
			->withLemma( 'en', 'sandbox' )
			->build();
		$this->targetLexeme = NewLexeme::havingId( 'L432' )
			->withLanguage( 'Q1860' )
			->withLexicalCategory( 'Q1084' )
			->withLemma( 'en-gb', 'sand box' )
			->build();

		$this->redirector->expects( $this->once() )
			->method( 'createRedirect' )
			->with( $this->sourceLexeme->getId(), $this->targetLexeme->getId(), false, [], $this->context )
			->willReturn( EntityRedirectCreationStatus::newGood( [
				'savedTempUser' => null,
				'context' => $this->context,
				// leave out entityRedirect, not used
			] ) );

		$statementsMerger = WikibaseRepo::getChangeOpFactoryProvider()
			->getMergeFactory()->getStatementsMerger();

		$crossRefValidator = $this->createMock( NoCrossReferencingLexemeStatements::class );
		$crossRefValidator->method( 'validate' )
			->with( $this->sourceLexeme, $this->targetLexeme )
			->willReturn( true );

		$this->lexemeMerger = new LexemeMerger(
			$statementsMerger,
			new LexemeFormsMerger(
				$statementsMerger,
				new GuidGenerator()
			),
			new LexemeSensesMerger(
				new GuidGenerator()
			),
			$crossRefValidator
		);

		$this->newMergeInteractor()
			->mergeLexemes( $this->sourceLexeme->getId(), $this->targetLexeme->getId(), $this->context );

		$this->assertCount(
			2,
			WikibaseRepo::getEntityLookup( $this->getServiceContainer() )
				->getEntity( $this->targetLexeme->getId() )
				->getLemmas()
		);
	}

	public function testGivenSuccessfulMerge_watchlistIsUpdated() {
		$this->watchedItemStore->expects( $this->once() )
			->method( 'duplicateAllAssociatedEntries' )
			->with(
				Title::newFromText( $this->sourceLexeme->getId()->getSerialization() ),
				Title::newFromText( $this->targetLexeme->getId()->getSerialization() )
			);

		$this->newMergeInteractor()
			->mergeLexemes( $this->sourceLexeme->getId(), $this->targetLexeme->getId(), $this->context );
	}

	public function testGivenIdenticalLexemeIds_throwsException() {
		$this->targetLexeme = $this->sourceLexeme->copy();

		$this->expectException( ReferenceSameLexemeException::class );
		$this->newMergeInteractor()
			->mergeLexemes( $this->sourceLexeme->getId(), $this->targetLexeme->getId(), $this->context );
	}

	public function testGivenLexemeMergerThrowsException_exceptionBubblesUp() {
		$this->lexemeMerger->expects( $this->once() )
			->method( 'merge' )
			->willThrowException( $this->getMockForAbstractClass( MergingException::class ) );

		$this->expectException( MergingException::class );
		$this->newMergeInteractor()
			->mergeLexemes( $this->sourceLexeme->getId(), $this->targetLexeme->getId(), $this->context );
	}

	public function testGivenUserDoesNotHavePermission_throwsException() {
		$this->permissionChecker = $this->createMock( EntityPermissionChecker::class );
		$this->permissionChecker->method( 'getPermissionStatusForEntityId' )
			->willReturn( PermissionStatus::newFatal( 'message' ) );

		$this->expectException( PermissionDeniedException::class );
		$this->newMergeInteractor()
			->mergeLexemes( $this->sourceLexeme->getId(), $this->targetLexeme->getId(), $this->context );
	}

	public function testGivenSourceNotFound_throwsException() {
		$sourceLexemeId = $this->sourceLexeme->getId();
		$this->sourceLexeme = null;

		$this->expectException( LexemeNotFoundException::class );
		$this->newMergeInteractor()
			->mergeLexemes( $sourceLexemeId, $this->targetLexeme->getId(), $this->context );
	}

	public function testGivenTargetNotFound_throwsException() {
		$targetLexemeId = $this->targetLexeme->getId();
		$this->targetLexeme = null;

		$this->expectException( LexemeNotFoundException::class );
		$this->newMergeInteractor()
			->mergeLexemes( $this->sourceLexeme->getId(), $targetLexemeId, $this->context );
	}

	public function testGivenExceptionInLoadEntity_throwsAppropriateException() {
		$throwingEntityRevisionLookup = $this->createMock( EntityRevisionLookup::class );
		$throwingEntityRevisionLookup->method( 'getLatestRevisionId' )
			->willReturn( LatestRevisionIdResult::concreteRevision( 123, '123' ) );
		$throwingEntityRevisionLookup->method( 'getEntityRevision' )
			->willThrowException( new StorageException() );
		$this->setService( 'WikibaseRepo.EntityRevisionLookup', $throwingEntityRevisionLookup );

		$this->expectException( LexemeLoadingException::class );
		$this->newMergeInteractor()
			->mergeLexemes( $this->sourceLexeme->getId(), $this->targetLexeme->getId(), $this->context );
	}

	public function testGivenEntitySaveFails_throwsException() {
		$failingEditEntity = $this->createMock( EditEntity::class );
		$failingEditEntity->method( 'attemptSave' )
			->willReturn( EditEntityStatus::newFatal( 'failed-save' ) );
		$factory = $this->createMock( MediaWikiEditEntityFactory::class );
		$factory->method( 'newEditEntity' )
			->willReturn( $failingEditEntity );
		$this->setService( 'WikibaseRepo.EditEntityFactory', $factory );

		$this->expectException( LexemeSaveFailedException::class );
		$this->newMergeInteractor()
			->mergeLexemes( $this->sourceLexeme->getId(), $this->targetLexeme->getId(), $this->context );
	}

	private function newMergeInteractor(): MergeLexemesInteractor {
		$services = $this->getServiceContainer();
		$entityStore = WikibaseRepo::getEntityStore( $services );
		$user = $this->getTestUser()->getUser();
		if ( $this->sourceLexeme !== null ) {
			$entityStore->saveEntity( $this->sourceLexeme, 'test setup', $user );
		}
		if ( $this->targetLexeme !== null ) {
			$entityStore->saveEntity( $this->targetLexeme, 'test setup', $user );
		}
		$permissionManager = $services->getPermissionManager();

		return new MergeLexemesInteractor(
			$this->lexemeMerger,
			$this->summaryFormatter,
			$this->redirector,
			$this->permissionChecker,
			$permissionManager,
			$this->entityTitleLookup,
			$this->watchedItemStore,
			WikibaseRepo::getEntityRevisionLookup( $services ),
			WikibaseRepo::getEditEntityFactory( $services ),
			$services->getFormatterFactory(),
		);
	}

	private function newMockSummaryFormatter(): SummaryFormatter {
		$summaryFormatter = $this->createMock( SummaryFormatter::class );
		$summaryFormatter->method( 'formatSummary' )
			->willReturn( '' );
		return $summaryFormatter;
	}

	private function newMockTitleLookup(): EntityTitleStoreLookup {
		$lookup = $this->createMock( EntityTitleStoreLookup::class );

		$lookup->method( 'getTitleForId' )
			->willReturnCallback( static function ( EntityId $id ) {
				return Title::newFromText( $id->getSerialization() );
			} );

		return $lookup;
	}

}
