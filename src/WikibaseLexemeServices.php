<?php

namespace Wikibase\Lexeme;

use MediaWiki\MediaWikiServices;
use Psr\Container\ContainerInterface;
use Wikibase\Lexeme\DataAccess\ChangeOp\Validation\LexemeTermValueValidator;
use Wikibase\Lexeme\DataAccess\Store\LemmaLookup;
use Wikibase\Lexeme\Interactors\AddLexemeForm\AddLexemeForm;
use Wikibase\Lexeme\Interactors\AddLexemeSense\AddLexemeSense;
use Wikibase\Lexeme\Interactors\AddLexemeStatement\AddLexemeStatement;
use Wikibase\Lexeme\Interactors\CreateLexeme\CreateLexeme;
use Wikibase\Lexeme\Interactors\GetLexeme\GetLexeme;
use Wikibase\Lexeme\Interactors\MergeLexemes\MergeLexemesInteractor;
use Wikibase\Lexeme\Interactors\PatchLexeme\PatchLexeme;
use Wikibase\Lexeme\Presentation\ChangeOp\Deserialization\EditFormChangeOpDeserializer;
use Wikibase\Lexeme\Presentation\RestSerialization\FormSerializer;
use Wikibase\Lexeme\Presentation\RestSerialization\LexemeSerializer;
use Wikibase\Lexeme\Presentation\RestSerialization\SenseSerializer;
use Wikibase\Lib\ContentLanguages;
use Wikibase\Lib\Store\ItemOrderProvider;
use Wikibase\Repo\Api\EntitySearchHelper;
use Wikibase\Repo\RestApi\Middleware\MaxLagMiddleware;
use Wikibase\Repo\RestApi\Middleware\PreconditionMiddlewareFactory;
use Wikibase\Repo\RestApi\Middleware\UnexpectedErrorHandlerMiddleware;

/**
 * @license GPL-2.0-or-later
 */
class WikibaseLexemeServices {

	public static function getFormSearchHelper(
		?ContainerInterface $services = null
	): EntitySearchHelper {
		return ( $services ?: MediaWikiServices::getInstance() )
			->get( 'WikibaseLexeme.FormSearchHelper' );
	}

	public static function getLexemeSearchHelper(
		?ContainerInterface $services = null
	): EntitySearchHelper {
		return ( $services ?: MediaWikiServices::getInstance() )
			->get( 'WikibaseLexeme.LexemeSearchHelper' );
	}

	public static function getSenseSearchHelper(
		?ContainerInterface $services = null
	): EntitySearchHelper {
		return ( $services ?: MediaWikiServices::getInstance() )
			->get( 'WikibaseLexeme.SenseSearchHelper' );
	}

	public static function getTermLanguages(
		?ContainerInterface $services = null
	): ContentLanguages {
		return ( $services ?: MediaWikiServices::getInstance() )
			->get( 'WikibaseLexemeTermLanguages' );
	}

	public static function getMobileView(
		?ContainerInterface $services = null
	): bool {
		return ( $services ?: MediaWikiServices::getInstance() )
			->get( 'WikibaseLexemeMobileView' );
	}

	public static function getLemmaLookup(
		?ContainerInterface $services = null
	): LemmaLookup {
		return ( $services ?: MediaWikiServices::getInstance() )
			->get( 'WikibaseLexemeLemmaLookup' );
	}

	public static function getLexemeTermValueValidator(
		?ContainerInterface $services = null
	): LexemeTermValueValidator {
		return ( $services ?: MediaWikiServices::getInstance() )
			->get( 'WikibaseLexemeLexemeTermValueValidator' );
	}

	public static function getEditFormChangeOpDeserializer(
		?ContainerInterface $services = null
	): EditFormChangeOpDeserializer {
		return ( $services ?: MediaWikiServices::getInstance() )
			->get( 'WikibaseLexemeEditFormChangeOpDeserializer' );
	}

	public static function getGrammaticalFeaturesOrderProvider(
		?ContainerInterface $services = null
	): ItemOrderProvider {
		return ( $services ?: MediaWikiServices::getInstance() )
			->get( 'WikibaseLexemeGrammaticalFeaturesOrderProvider' );
	}

	public static function getMergeLexemesInteractor(
		?ContainerInterface $services = null
	): MergeLexemesInteractor {
		return ( $services ?: MediaWikiServices::getInstance() )
			->get( 'WikibaseLexemeMergeLexemesInteractor' );
	}

	public static function getGetLexeme( ?ContainerInterface $services = null ): GetLexeme {
		return ( $services ?: MediaWikiServices::getInstance() )
			->get( 'WikibaseLexeme.GetLexeme' );
	}

	public static function getCreateLexeme( ?ContainerInterface $services = null ): CreateLexeme {
		return ( $services ?: MediaWikiServices::getInstance() )
			->get( 'WikibaseLexeme.CreateLexeme' );
	}

	public static function getAddLexemeStatement( ?ContainerInterface $services = null ): AddLexemeStatement {
		return ( $services ?: MediaWikiServices::getInstance() )
			->get( 'WikibaseLexeme.AddLexemeStatement' );
	}

	public static function getAddLexemeForm( ?ContainerInterface $services = null ): AddLexemeForm {
		return ( $services ?: MediaWikiServices::getInstance() )
			->get( 'WikibaseLexeme.AddLexemeForm' );
	}

	public static function getFormSerializer( ?ContainerInterface $services = null ): FormSerializer {
		return ( $services ?: MediaWikiServices::getInstance() )
			->get( 'WikibaseLexeme.FormSerializer' );
	}

	public static function getAddLexemeSense( ?ContainerInterface $services = null ): AddLexemeSense {
		return ( $services ?: MediaWikiServices::getInstance() )
			->get( 'WikibaseLexeme.AddLexemeSense' );
	}

	public static function getPatchLexeme( ?ContainerInterface $services = null ): PatchLexeme {
		return ( $services ?: MediaWikiServices::getInstance() )
			->get( 'WikibaseLexeme.PatchLexeme' );
	}

	public static function getSenseSerializer( ?ContainerInterface $services = null ): SenseSerializer {
		return ( $services ?: MediaWikiServices::getInstance() )
			->get( 'WikibaseLexeme.SenseSerializer' );
	}

	public static function getLexemeSerializer( ?ContainerInterface $services = null ): LexemeSerializer {
		return ( $services ?: MediaWikiServices::getInstance() )
			->get( 'WikibaseLexeme.LexemeSerializer' );
	}

	public static function getUnexpectedErrorHandlerMiddleware(
		?ContainerInterface $services = null
	): UnexpectedErrorHandlerMiddleware {
		return ( $services ?: MediaWikiServices::getInstance() )
			->get( 'WikibaseLexeme.UnexpectedErrorHandlerMiddleware' );
	}

	public static function getMaxLagMiddleware( ?ContainerInterface $services = null ): MaxLagMiddleware {
		return ( $services ?: MediaWikiServices::getInstance() )
			->get( 'WikibaseLexeme.MaxLagMiddleware' );
	}

	public static function getPreconditionMiddlewareFactory(
		?ContainerInterface $services = null
	): PreconditionMiddlewareFactory {
		return ( $services ?: MediaWikiServices::getInstance() )
			->get( 'WikibaseLexeme.PreconditionMiddlewareFactory' );
	}

}
