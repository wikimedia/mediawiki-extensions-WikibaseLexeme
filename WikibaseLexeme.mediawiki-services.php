<?php

use MediaWiki\CommentStore\CommentStore;
use MediaWiki\Context\RequestContext;
use MediaWiki\MainConfigNames;
use MediaWiki\MediaWikiServices;
use MediaWiki\Rest\ConditionalHeaderUtil;
use MediaWiki\Rest\Reporter\ErrorReporter;
use MediaWiki\Rest\Reporter\MWErrorReporter;
use Wikibase\DataModel\Deserializers\TermDeserializer;
use Wikibase\DataModel\Entity\ItemIdParser;
use Wikibase\DataModel\Services\Statement\GuidGenerator;
use Wikibase\Lexeme\DataAccess\ChangeOp\Validation\LexemeTermLanguageValidator;
use Wikibase\Lexeme\DataAccess\ChangeOp\Validation\LexemeTermSerializationValidator;
use Wikibase\Lexeme\DataAccess\ChangeOp\Validation\LexemeTermValueValidator;
use Wikibase\Lexeme\DataAccess\JsonDiffJsonPatchValidator;
use Wikibase\Lexeme\DataAccess\JsonDiffLexemeJsonPatcher;
use Wikibase\Lexeme\DataAccess\LexemeEditSummaryFormatter;
use Wikibase\Lexeme\DataAccess\Store\EntityLookupLemmaLookup;
use Wikibase\Lexeme\DataAccess\Store\EntityRevisionLookupLexemeRetriever;
use Wikibase\Lexeme\DataAccess\Store\EntityRevisionLookupLexemeRevisionMetadataRetriever;
use Wikibase\Lexeme\DataAccess\Store\EntityUpdaterLexemeUpdater;
use Wikibase\Lexeme\DataAccess\Store\LexemeReadModelConverter;
use Wikibase\Lexeme\DataAccess\Store\MediaWikiLexemeRedirector;
use Wikibase\Lexeme\DataAccess\Store\NullLabelDescriptionLookup;
use Wikibase\Lexeme\Domain\EntityReferenceExtractors\FormsStatementEntityReferenceExtractor;
use Wikibase\Lexeme\Domain\EntityReferenceExtractors\LexemeStatementEntityReferenceExtractor;
use Wikibase\Lexeme\Domain\EntityReferenceExtractors\SensesStatementEntityReferenceExtractor;
use Wikibase\Lexeme\Domain\Merge\LexemeFormsMerger;
use Wikibase\Lexeme\Domain\Merge\LexemeMerger;
use Wikibase\Lexeme\Domain\Merge\LexemeSensesMerger;
use Wikibase\Lexeme\Domain\Merge\NoCrossReferencingLexemeStatements;
use Wikibase\Lexeme\Domain\Storage\SenseLabelDescriptionLookup;
use Wikibase\Lexeme\Infrastructure\ChangeTagsStoreTagsRetriever;
use Wikibase\Lexeme\Infrastructure\ContentLanguagesLexemeTermLanguageCodeValidator;
use Wikibase\Lexeme\Infrastructure\EntityLookupItemExistenceChecker;
use Wikibase\Lexeme\Infrastructure\WikibaseEntityPermissionChecker;
use Wikibase\Lexeme\Interactors\AddLexemeForm\AddLexemeForm;
use Wikibase\Lexeme\Interactors\AddLexemeForm\AddLexemeFormValidator;
use Wikibase\Lexeme\Interactors\AddLexemeSense\AddLexemeSense;
use Wikibase\Lexeme\Interactors\AddLexemeSense\AddLexemeSenseValidator;
use Wikibase\Lexeme\Interactors\AddLexemeStatement\AddLexemeStatement;
use Wikibase\Lexeme\Interactors\AddLexemeStatement\AddLexemeStatementValidator;
use Wikibase\Lexeme\Interactors\AssertUserIsAuthorized;
use Wikibase\Lexeme\Interactors\CreateLexeme\CreateLexeme;
use Wikibase\Lexeme\Interactors\CreateLexeme\CreateLexemeValidator;
use Wikibase\Lexeme\Interactors\GetLatestLexemeRevisionMetadata;
use Wikibase\Lexeme\Interactors\GetLexeme\GetLexeme;
use Wikibase\Lexeme\Interactors\GetLexeme\GetLexemeValidator;
use Wikibase\Lexeme\Interactors\MergeLexemes\MergeLexemesInteractor;
use Wikibase\Lexeme\Interactors\PatchLexeme\PatchedLexemeValidator;
use Wikibase\Lexeme\Interactors\PatchLexeme\PatchLexeme;
use Wikibase\Lexeme\Interactors\PatchLexeme\PatchLexemeValidator;
use Wikibase\Lexeme\Presentation\ChangeOp\Deserialization\EditFormChangeOpDeserializer;
use Wikibase\Lexeme\Presentation\ChangeOp\Deserialization\ItemIdListDeserializer;
use Wikibase\Lexeme\Presentation\ChangeOp\Deserialization\RepresentationsChangeOpDeserializer;
use Wikibase\Lexeme\Presentation\RestSerialization\FormSerializer;
use Wikibase\Lexeme\Presentation\RestSerialization\FormsSerializer;
use Wikibase\Lexeme\Presentation\RestSerialization\GlossesSerializer;
use Wikibase\Lexeme\Presentation\RestSerialization\GrammaticalFeaturesSerializer;
use Wikibase\Lexeme\Presentation\RestSerialization\LemmasSerializer;
use Wikibase\Lexeme\Presentation\RestSerialization\LexemeSerializer;
use Wikibase\Lexeme\Presentation\RestSerialization\RepresentationsSerializer;
use Wikibase\Lexeme\Presentation\RestSerialization\SenseSerializer;
use Wikibase\Lexeme\Presentation\RestSerialization\SensesSerializer;
use Wikibase\Lexeme\Search\Elastic\WikibaseLexemeCirrusSearch;
use Wikibase\Lexeme\UseCaseRequestValidation\EditMetadataRequestValidator;
use Wikibase\Lexeme\UseCaseRequestValidation\FormValidator;
use Wikibase\Lexeme\UseCaseRequestValidation\LexemeIdValidator;
use Wikibase\Lexeme\UseCaseRequestValidation\LexemeTermsRequestValidator;
use Wikibase\Lexeme\UseCaseRequestValidation\SenseValidator;
use Wikibase\Lexeme\UseCaseRequestValidation\StatementsValidationErrorConverter;
use Wikibase\Lexeme\Validation\ItemIdValidator;
use Wikibase\Lexeme\Validation\LexemeTermsValidator;
use Wikibase\Lexeme\WikibaseLexemeServices;
use Wikibase\Lib\StaticContentLanguages;
use Wikibase\Lib\Store\CachingItemOrderProvider;
use Wikibase\Lib\Store\ItemOrderProvider;
use Wikibase\Lib\Store\LookupConstants;
use Wikibase\Lib\Store\WikiPageItemOrderProvider;
use Wikibase\Lib\UnionContentLanguages;
use Wikibase\Lib\WikibaseContentLanguages;
use Wikibase\Repo\Api\EntityIdSearchHelper;
use Wikibase\Repo\Api\EntitySearchHelper;
use Wikibase\Repo\ChangeOp\Deserialization\ClaimsChangeOpDeserializer;
use Wikibase\Repo\Domains\Crud\Infrastructure\DataAccess\EntityUpdater;
use Wikibase\Repo\Domains\Crud\WbCrud;
use Wikibase\Repo\Domains\Statements\Application\Serialization\PropertyValuePairSerializer;
use Wikibase\Repo\Domains\Statements\Application\Serialization\ReferenceSerializer;
use Wikibase\Repo\Domains\Statements\Application\Serialization\StatementListSerializer;
use Wikibase\Repo\Domains\Statements\Application\Serialization\StatementSerializer;
use Wikibase\Repo\Domains\Statements\Application\Validation\StatementsValidator;
use Wikibase\Repo\Domains\Statements\Application\Validation\StatementValidator;
use Wikibase\Repo\Domains\Statements\Domain\Services\StatementReadModelConverter;
use Wikibase\Repo\EntityReferenceExtractors\StatementEntityReferenceExtractor;
use Wikibase\Repo\MediaWikiLocalizedTextProvider;
use Wikibase\Repo\RestApi\Middleware\LagInfoProvider;
use Wikibase\Repo\RestApi\Middleware\MaxLagMiddleware;
use Wikibase\Repo\RestApi\Middleware\PreconditionMiddlewareFactory;
use Wikibase\Repo\RestApi\Middleware\UnexpectedErrorHandlerMiddleware;
use Wikibase\Repo\Store\Store;
use Wikibase\Repo\Validators\EntityExistsValidator;
use Wikibase\Repo\WikibaseRepo;

// TODO Replace by framework-agnostic DI container.
// Pimple e.g. is well known in the free world and yet part of mediawiki-vendor
// Challenge: Dedicated API endpoints (e.g. AddForm) need to have it passed w/o singletons/globals
return call_user_func( static function () {
	// TODO Problem when removing a code after such a Lexeme exists in DB?!
	// These are not supported by Wikibase for monolingual text and some should probably not be supported here either,
	// but keep these for backwards compatibility.
	$additionalTermLanguages = [
		'bat-smg',
		'be-x-old',
		'ccp-beng', // T272442
		'cdz-beng', // T371773
		'de-formal',
		'eo-hsistemo', // T257422
		'eo-xsistemo', // T257422
		'es-formal',
		'fiu-vro',
		'ha-arab', // T282512
		'hu-formal',
		'ksy-beng', // T371773
		'kyw-beng', // T371773
		'kyw-deva', // T371773
		'lad-hebr', // T308794
		'mjx-beng', // T371773
		'nl-informal',
		'nn-hognorsk', // T235344
		'pt-ao1990', // T270043
		'pt-colb1945', // T270043
		'rhg-rohg', // T272442
		'roa-rup',
		'sat-latn', // T262967
		'sat-beng', // T262967
		'sat-orya', // T262967
		'simple',
		'sux-latn', // T282512
		'sux-xsux', // T282512
		'syl-beng', // T267480
		'txo-beng', // T371773
		'zh-classical',
		'zh-min-nan',
		'zh-yue',
	];

	return [
		'WikibaseLexeme.FormSearchHelper' => static function (
			MediaWikiServices $services
		): EntitySearchHelper {
			if ( $services->getExtensionRegistry()->isLoaded( 'WikibaseLexemeCirrusSearch' )
				&& $services->getMainConfig()->get( 'LexemeUseCirrus' ) ) {
				// @phan-suppress-next-line PhanUndeclaredClassMethod WikibaseLexemeCirrusSearch is ok here
				return WikibaseLexemeCirrusSearch::getFormSearchHelper( $services );
			}

			return new EntityIdSearchHelper(
				WikibaseRepo::getEntityLookup( $services ),
				WikibaseRepo::getEntityIdParser( $services ),
				new NullLabelDescriptionLookup(),
				WikibaseRepo::getEnabledEntityTypes( $services )
			);
		},
		'WikibaseLexeme.LexemeSearchHelper' => static function (
			MediaWikiServices $services
		): EntitySearchHelper {
			if ( $services->getExtensionRegistry()->isLoaded( 'WikibaseLexemeCirrusSearch' )
				&& $services->getMainConfig()->get( 'LexemeUseCirrus' ) ) {
				// @phan-suppress-next-line PhanUndeclaredClassMethod WikibaseLexemeCirrusSearch is ok here
				return WikibaseLexemeCirrusSearch::getLexemeSearchHelper( $services );
			}

			return new EntityIdSearchHelper(
				WikibaseRepo::getEntityLookup( $services ),
				WikibaseRepo::getEntityIdParser( $services ),
				new NullLabelDescriptionLookup(),
				WikibaseRepo::getEnabledEntityTypes( $services )
			);
		},
		'WikibaseLexeme.SenseSearchHelper' => static function (
			MediaWikiServices $services
		): EntitySearchHelper {
			$entityLookup = WikibaseRepo::getEntityLookup( $services );
			$userLanguage = RequestContext::getMain()->getLanguage();
			$senseLabelDescriptionLookup = new SenseLabelDescriptionLookup(
				$entityLookup,
				WikibaseRepo::getLanguageFallbackChainFactory( $services )->newFromLanguage( $userLanguage ),
				new MediaWikiLocalizedTextProvider( $userLanguage )
			);

			return new EntityIdSearchHelper(
				$entityLookup,
				WikibaseRepo::getEntityIdParser( $services ),
				$senseLabelDescriptionLookup,
				WikibaseRepo::getEnabledEntityTypes( $services )
			);
		},
		'WikibaseLexemeTermLanguages' => static function (
			MediaWikiServices $mediawikiServices
		) use (
			$additionalTermLanguages
		): UnionContentLanguages {
			return new UnionContentLanguages(
				new StaticContentLanguages( $additionalTermLanguages ),
				WikibaseContentLanguages::getDefaultMonolingualTextLanguages(
					$mediawikiServices->getLanguageNameUtils()
				)
			);
		},
		'WikibaseLexemeMobileView' =>
			static function ( MediaWikiServices $mediawikiServices ): bool {
				if ( $mediawikiServices->hasService( 'MobileFrontend.Context' ) ) {
						$mobileContext = $mediawikiServices->getService( 'MobileFrontend.Context' );
						return $mobileContext->shouldDisplayMobileView();
				}
				return false;
			},
		'WikibaseLexemeLemmaLookup' =>
			static function ( MediaWikiServices $mediawikiServices ): EntityLookupLemmaLookup {
				return new EntityLookupLemmaLookup( WikibaseRepo::getEntityLookup( $mediawikiServices ) );
			},
		'WikibaseLexemeLexemeTermValueValidator' => static function (
			MediaWikiServices $services
		): LexemeTermValueValidator {
			// TODO: move to setting
			return new LexemeTermValueValidator( LexemeTermValueValidator::MAX_LENGTH );
		},
		'WikibaseLexemeEditFormChangeOpDeserializer' => static function (
			MediaWikiServices $mediaWikiServices
		): EditFormChangeOpDeserializer {
			$entityLookup = WikibaseRepo::getStore( $mediaWikiServices )->getEntityLookup(
				Store::LOOKUP_CACHING_DISABLED,
				LookupConstants::LATEST_FROM_MASTER
			);
			return new EditFormChangeOpDeserializer(
				new RepresentationsChangeOpDeserializer(
					new TermDeserializer(),
					WikibaseRepo::getStringNormalizer( $mediaWikiServices ),
					new LexemeTermSerializationValidator(
						new LexemeTermLanguageValidator(
							WikibaseLexemeServices::getTermLanguages( $mediaWikiServices )
						),
						WikibaseLexemeServices::getLexemeTermValueValidator( $mediaWikiServices ),
					)
				),
				new ItemIdListDeserializer( new ItemIdParser() ),
				new ClaimsChangeOpDeserializer(
					WikibaseRepo::getExternalFormatStatementDeserializer( $mediaWikiServices ),
					WikibaseRepo::getChangeOpFactoryProvider( $mediaWikiServices )
						->getStatementChangeOpFactory()
				),
				new EntityExistsValidator( $entityLookup, 'item' )
			);
		},
		'WikibaseLexemeGrammaticalFeaturesOrderProvider' => static function (
			MediaWikiServices $mediaWikiServices
		): ItemOrderProvider {
			$grammaticalFeaturesOrderProvider = new CachingItemOrderProvider(
				new WikiPageItemOrderProvider(
					$mediaWikiServices->getWikiPageFactory(),
					$mediaWikiServices->getTitleFactory()
						->makeTitle( NS_MEDIAWIKI, 'WikibaseLexeme-SortedGrammaticalFeatures' )
				),
				$mediaWikiServices->getObjectCacheFactory()->getLocalClusterInstance(),
				'wikibaseLexeme-grammaticalFeaturesOrderProvider'
			);

			return $grammaticalFeaturesOrderProvider;
		},
		'WikibaseLexeme.GetLexeme' => static function ( MediaWikiServices $services ): GetLexeme {
			return new GetLexeme(
				new EntityRevisionLookupLexemeRetriever(
					WikibaseRepo::getEntityRevisionLookup( $services ),
					$services->get( 'WikibaseLexeme.LexemeReadModelConverter' ),
				),
				new EntityRevisionLookupLexemeRevisionMetadataRetriever(
					WikibaseRepo::getEntityRevisionLookup()
				),
				new GetLexemeValidator( new LexemeIdValidator() ),
			);
		},
		'WikibaseLexeme.CreateLexeme' => static function ( MediaWikiServices $services ): CreateLexeme {
			return new CreateLexeme(
				$services->get( 'WikibaseLexeme.LexemeUpdater' ),
				new CreateLexemeValidator(
					$services->get( 'WikibaseLexeme.LexemeTermsRequestValidator' ),
					$services->get( 'WikibaseLexeme.ItemIdValidator' ),
					new StatementsValidator(
						new StatementValidator( WbCrud::getStatementDeserializer( $services ) )
					),
					new StatementsValidationErrorConverter(),
					new FormValidator(
						$services->get( 'WikibaseLexeme.LexemeTermsRequestValidator' ),
						new StatementsValidator(
							new StatementValidator( WbCrud::getStatementDeserializer( $services ) )
						),
						new StatementsValidationErrorConverter(),
						$services->get( 'WikibaseLexeme.ItemIdValidator' ),
					),
					new SenseValidator(
						$services->get( 'WikibaseLexeme.LexemeTermsRequestValidator' ),
						new StatementsValidator(
							new StatementValidator( WbCrud::getStatementDeserializer( $services ) )
						),
						new StatementsValidationErrorConverter(),
					),
					new EditMetadataRequestValidator(
						new ChangeTagsStoreTagsRetriever( $services->getChangeTagsStore() ),
						CommentStore::COMMENT_CHARACTER_LIMIT,
					),
				),
				new AssertUserIsAuthorized(
					new WikibaseEntityPermissionChecker(
						WikibaseRepo::getEntityPermissionChecker( $services ),
						$services->getUserFactory()
					)
				),
			);
		},
		'WikibaseLexeme.LexemeReadModelConverter' => static function (
			MediaWikiServices $services
		): LexemeReadModelConverter {
			return new LexemeReadModelConverter( new StatementReadModelConverter(
				WikibaseRepo::getStatementGuidParser( $services ),
				WikibaseRepo::getPropertyDataTypeLookup( $services ),
			) );
		},
		'WikibaseLexeme.LexemeTermsValidator' => static function (
			MediaWikiServices $services
		): LexemeTermsValidator {
			return new LexemeTermsValidator(
				new ContentLanguagesLexemeTermLanguageCodeValidator(
					WikibaseLexemeServices::getTermLanguages( $services )
				),
				// this validator is also used for representations and glosses, and we've decided that the same limit
				// of 1000 characters is fine for all of them.
				LexemeTermValueValidator::MAX_LENGTH,
			);
		},
		'WikibaseLexeme.LexemeTermsRequestValidator' => static function (
			MediaWikiServices $services
		): LexemeTermsRequestValidator {
			return new LexemeTermsRequestValidator(
				$services->get( 'WikibaseLexeme.LexemeTermsValidator' )
			);
		},
		'WikibaseLexeme.ItemIdValidator' => static function (
			MediaWikiServices $services
		): ItemIdValidator {
			return new ItemIdValidator(
				new EntityLookupItemExistenceChecker(
					WikibaseRepo::getStore( $services )->getEntityLookup(
						Store::LOOKUP_CACHING_DISABLED,
						LookupConstants::LATEST_FROM_MASTER
					)
				),
			);
		},
		'WikibaseLexeme.AddLexemeStatement' => static function ( MediaWikiServices $services ): AddLexemeStatement {
			return new AddLexemeStatement(
				new EntityRevisionLookupLexemeRetriever(
					WikibaseRepo::getEntityRevisionLookup( $services ),
					$services->get( 'WikibaseLexeme.LexemeReadModelConverter' ),
				),
				$services->get( 'WikibaseLexeme.LexemeUpdater' ),
				new GuidGenerator(),
				new AddLexemeStatementValidator(
					new LexemeIdValidator(),
					new StatementValidator( WbCrud::getStatementDeserializer( $services ) ),
					new StatementsValidationErrorConverter(),
					new EditMetadataRequestValidator(
						new ChangeTagsStoreTagsRetriever( $services->getChangeTagsStore() ),
						CommentStore::COMMENT_CHARACTER_LIMIT,
					),
				),
				new EntityRevisionLookupLexemeRevisionMetadataRetriever(
					WikibaseRepo::getEntityRevisionLookup( $services )
				),
				new AssertUserIsAuthorized(
					new WikibaseEntityPermissionChecker(
						WikibaseRepo::getEntityPermissionChecker( $services ),
						$services->getUserFactory()
					)
				),
			);
		},
		'WikibaseLexeme.AddLexemeForm' => static function ( MediaWikiServices $services ): AddLexemeForm {
			return new AddLexemeForm(
				new EntityRevisionLookupLexemeRetriever(
					WikibaseRepo::getEntityRevisionLookup( $services ),
					$services->get( 'WikibaseLexeme.LexemeReadModelConverter' ),
				),
				$services->get( 'WikibaseLexeme.LexemeUpdater' ),
				new AddLexemeFormValidator(
					new LexemeIdValidator(),
					new FormValidator(
						$services->get( 'WikibaseLexeme.LexemeTermsRequestValidator' ),
						new StatementsValidator(
							new StatementValidator( WbCrud::getStatementDeserializer( $services ) )
						),
						new StatementsValidationErrorConverter(),
						$services->get( 'WikibaseLexeme.ItemIdValidator' ),
					),
					new EditMetadataRequestValidator(
						new ChangeTagsStoreTagsRetriever( $services->getChangeTagsStore() ),
						CommentStore::COMMENT_CHARACTER_LIMIT,
					),

				),
				new EntityRevisionLookupLexemeRevisionMetadataRetriever(
					WikibaseRepo::getEntityRevisionLookup( $services )
				),
				new AssertUserIsAuthorized(
					new WikibaseEntityPermissionChecker(
						WikibaseRepo::getEntityPermissionChecker( $services ),
						$services->getUserFactory()
					)
				),
			);
		},
		'WikibaseLexeme.AddLexemeSense' => static function ( MediaWikiServices $services ): AddLexemeSense {
			return new AddLexemeSense(
				new EntityRevisionLookupLexemeRetriever(
					WikibaseRepo::getEntityRevisionLookup( $services ),
					$services->get( 'WikibaseLexeme.LexemeReadModelConverter' ),
				),
				$services->get( 'WikibaseLexeme.LexemeUpdater' ),
				new AddLexemeSenseValidator(
					new LexemeIdValidator(),
					new SenseValidator(
						$services->get( 'WikibaseLexeme.LexemeTermsRequestValidator' ),
						new StatementsValidator(
							new StatementValidator( WbCrud::getStatementDeserializer( $services ) )
						),
						new StatementsValidationErrorConverter(),
					),
					new EditMetadataRequestValidator(
						new ChangeTagsStoreTagsRetriever( $services->getChangeTagsStore() ),
						CommentStore::COMMENT_CHARACTER_LIMIT,
					),
				),
				new EntityRevisionLookupLexemeRevisionMetadataRetriever(
					WikibaseRepo::getEntityRevisionLookup( $services )
				),
				new AssertUserIsAuthorized(
					new WikibaseEntityPermissionChecker(
						WikibaseRepo::getEntityPermissionChecker( $services ),
						$services->getUserFactory()
					)
				),
			);
		},
		'WikibaseLexeme.PatchLexeme' => static function ( MediaWikiServices $services ): PatchLexeme {
			$lexemeRetriever = new EntityRevisionLookupLexemeRetriever(
				WikibaseRepo::getEntityRevisionLookup( $services ),
				$services->get( 'WikibaseLexeme.LexemeReadModelConverter' ),
			);

			return new PatchLexeme(
				new GetLatestLexemeRevisionMetadata(
					new EntityRevisionLookupLexemeRevisionMetadataRetriever(
						WikibaseRepo::getEntityRevisionLookup( $services )
					)
				),
				$lexemeRetriever,
				$services->get( 'WikibaseLexeme.LexemeSerializer' ),
				new JsonDiffLexemeJsonPatcher(),
				$lexemeRetriever,
				$services->get( 'WikibaseLexeme.LexemeUpdater' ),
				new PatchLexemeValidator(
					new LexemeIdValidator(),
					new JsonDiffJsonPatchValidator(),
					new EditMetadataRequestValidator(
						new ChangeTagsStoreTagsRetriever( $services->getChangeTagsStore() ),
						CommentStore::COMMENT_CHARACTER_LIMIT,
					),
				),
				new AssertUserIsAuthorized(
					new WikibaseEntityPermissionChecker(
						WikibaseRepo::getEntityPermissionChecker( $services ),
						$services->getUserFactory()
					)
				),
				new PatchedLexemeValidator(
					$services->get( 'WikibaseLexeme.LexemeTermsValidator' ),
					$services->get( 'WikibaseLexeme.ItemIdValidator' ),
					new StatementsValidator(
						new StatementValidator( WbCrud::getStatementDeserializer( $services ) )
					),
				),
			);
		},
		'WikibaseLexeme.LexemeUpdater' => static function ( MediaWikiServices $services ): EntityUpdaterLexemeUpdater {
			return new EntityUpdaterLexemeUpdater(
				new EntityUpdater(
					RequestContext::getMain(),
					WikibaseRepo::getEditEntityFactory( $services ),
					WikibaseRepo::getLogger( $services ),
					new LexemeEditSummaryFormatter( WikibaseRepo::getSummaryFormatter( $services ) ),
					$services->getPermissionManager(),
					new GuidGenerator(),
					WikibaseRepo::getSettings( $services ),
				),
				WbCrud::getEntityIdAllocator( $services ),
				$services->get( 'WikibaseLexeme.LexemeReadModelConverter' ),
				new GuidGenerator(),
			);
		},
		'WikibaseLexeme.FormSerializer' => static function ( MediaWikiServices $services ): FormSerializer {
			return new FormSerializer(
				new RepresentationsSerializer(),
				new GrammaticalFeaturesSerializer(),
				$services->get( 'WikibaseLexeme.StatementListSerializer' ),
			);
		},
		'WikibaseLexeme.SenseSerializer' => static function ( MediaWikiServices $services ): SenseSerializer {
			return new SenseSerializer(
				new GlossesSerializer(),
				$services->get( 'WikibaseLexeme.StatementListSerializer' ),
			);
		},
		'WikibaseLexeme.StatementListSerializer' => static function (
			MediaWikiServices $services
		): StatementListSerializer {
			$propertyValuePairSerializer = new PropertyValuePairSerializer();

			return new StatementListSerializer(
				new StatementSerializer(
					$propertyValuePairSerializer,
					new ReferenceSerializer( $propertyValuePairSerializer )
				)
			);
		},
		'WikibaseLexeme.LexemeSerializer' => static function (
			MediaWikiServices $services
		): LexemeSerializer {
			return new LexemeSerializer(
				new LemmasSerializer(),
				$services->get( 'WikibaseLexeme.StatementListSerializer' ),
				new FormsSerializer( $services->get( 'WikibaseLexeme.FormSerializer' ) ),
				new SensesSerializer( $services->get( 'WikibaseLexeme.SenseSerializer' ) ),
			);
		},
		'WikibaseLexeme.ErrorReporter' => static function ( MediaWikiServices $services ): ErrorReporter {
			return new MWErrorReporter();
		},
		'WikibaseLexeme.MaxLagMiddleware' => static function ( MediaWikiServices $services ): MaxLagMiddleware {
			return new MaxLagMiddleware(
				new LagInfoProvider(
					$services->getDBLoadBalancer(),
					$services->getJobQueueGroup(),
					$services->getHookContainer(),
					$services->getMainConfig()->get( MainConfigNames::JobQueueIncludeInMaxLagFactor ),
				),
			);
		},
		'WikibaseLexeme.PreconditionMiddlewareFactory' => static function (
			MediaWikiServices $services
		): PreconditionMiddlewareFactory {
			return new PreconditionMiddlewareFactory(
				WikibaseRepo::getEntityRevisionLookup( $services ),
				WikibaseRepo::getEntityIdParser( $services ),
				new ConditionalHeaderUtil()
			);
		},
		'WikibaseLexeme.UnexpectedErrorHandlerMiddleware' => static function (
			MediaWikiServices $services
		): UnexpectedErrorHandlerMiddleware {
			return new UnexpectedErrorHandlerMiddleware( $services->get( 'WikibaseLexeme.ErrorReporter' ) );
		},
		'WikibaseLexemeMergeLexemesInteractor' => static function (
			MediaWikiServices $mediaWikiServices
		): MergeLexemesInteractor {
			// this service wiring creates quite a few intermediate services,
			// which so far haven’t been needed as separate services;
			// there’s no particular reason against extracting them either, though,
			// if that’s needed in future :)

			$baseExtractor = new StatementEntityReferenceExtractor(
				WikibaseRepo::getItemUrlParser( $mediaWikiServices )
			);
			$noCrossReferencingLexemeStatements = new NoCrossReferencingLexemeStatements(
				new LexemeStatementEntityReferenceExtractor(
					$baseExtractor,
					new FormsStatementEntityReferenceExtractor( $baseExtractor ),
					new SensesStatementEntityReferenceExtractor( $baseExtractor )
				)
			);

			$statementsMerger = WikibaseRepo::getChangeOpFactoryProvider( $mediaWikiServices )
				->getMergeFactory()
				->getStatementsMerger();
			$guidGenerator = new GuidGenerator();
			$lexemeMerger = new LexemeMerger(
				$statementsMerger,
				new LexemeFormsMerger(
					$statementsMerger,
					$guidGenerator
				),
				new LexemeSensesMerger(
					$guidGenerator
				),
				$noCrossReferencingLexemeStatements
			);

			$entityPermissionChecker = WikibaseRepo::getEntityPermissionChecker( $mediaWikiServices );

			$store = WikibaseRepo::getStore( $mediaWikiServices );
			$entityRevisionLookup = $store->getEntityRevisionLookup( Store::LOOKUP_CACHING_DISABLED );
			$summaryFormatter = WikibaseRepo::getSummaryFormatter( $mediaWikiServices );
			$entityTitleStoreLookup = WikibaseRepo::getEntityTitleStoreLookup( $mediaWikiServices );
			$lexemeRedirector = new MediaWikiLexemeRedirector(
				$entityRevisionLookup,
				WikibaseRepo::getEntityStore( $mediaWikiServices ),
				$entityPermissionChecker,
				$summaryFormatter,
				WikibaseRepo::getEditFilterHookRunner( $mediaWikiServices ),
				$store->getEntityRedirectLookup(),
				$entityTitleStoreLookup,
				$mediaWikiServices->getTempUserCreator()
			);

			return new MergeLexemesInteractor(
				$lexemeMerger,
				$summaryFormatter,
				$lexemeRedirector,
				$entityPermissionChecker,
				$mediaWikiServices->getPermissionManager(),
				$entityTitleStoreLookup,
				$mediaWikiServices->getWatchedItemStore(),
				$entityRevisionLookup,
				WikibaseRepo::getEditEntityFactory( $mediaWikiServices ),
				$mediaWikiServices->getFormatterFactory(),
			);
		},
	];
} );
