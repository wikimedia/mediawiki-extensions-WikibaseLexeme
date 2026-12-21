<?php declare( strict_types = 1 );

namespace Wikibase\Lexeme\Interactors\PatchLexeme;

use LogicException;
use Wikibase\DataModel\Entity\ItemId;
use Wikibase\DataModel\Statement\Statement;
use Wikibase\DataModel\Statement\StatementList;
use Wikibase\DataModel\Term\TermList;
use Wikibase\Lexeme\Domain\DummyObjects\BlankForm;
use Wikibase\Lexeme\Domain\DummyObjects\BlankSense;
use Wikibase\Lexeme\Domain\Model\Form;
use Wikibase\Lexeme\Domain\Model\FormSet;
use Wikibase\Lexeme\Domain\Model\Lexeme;
use Wikibase\Lexeme\Domain\Model\Sense;
use Wikibase\Lexeme\Interactors\UseCaseError;
use Wikibase\Lexeme\Validation\ItemIdValidator;
use Wikibase\Lexeme\Validation\LexemeTermsValidator;
use Wikibase\Repo\Domains\Statements\Application\Validation\StatementsValidator;
use Wikibase\Repo\Domains\Statements\Application\Validation\StatementValidator;
use Wikibase\Repo\Domains\Statements\Application\Validation\ValidationError;

/**
 * @license GPL-2.0-or-later
 */
class PatchedLexemeValidator {

	public function __construct(
		private LexemeTermsValidator $lexemeTermsValidator,
		private ItemIdValidator $itemIdValidator,
		private StatementsValidator $statementsValidator,
	) {
	}

	/**
	 * @throws UseCaseError
	 */
	public function validateAndDeserialize(
		array $patchedSerialization,
		Lexeme $originalLexeme,
		array $originalSerialization
	): Lexeme {
		$this->assertNoMissingMandatoryFields( $patchedSerialization );
		$this->assertIdNotModified( $patchedSerialization, $originalLexeme );
		$this->assertFieldIsList( 'senses', $patchedSerialization );
		$this->assertFieldIsList( 'forms', $patchedSerialization );

		$patchedLexeme = new Lexeme(
			$originalLexeme->getId(),
			$this->validateTerms( $patchedSerialization[ 'lemmas' ], '/lemmas' ),
			$this->validateItemId( $patchedSerialization[ 'lexical_category' ], '/lexical_category' ),
			$this->validateItemId( $patchedSerialization[ 'language' ], '/language' ),
			$this->validateStatements(
				$patchedSerialization['statements'] ?? [],
				$originalLexeme->getStatements(),
				$originalSerialization['statements'],
				'/statements'
			),
			nextFormId: $originalLexeme->getNextFormId(),
			nextSenseId: $originalLexeme->getNextSenseId(),
		);

		$this->applyPatchedSenses(
			$patchedSerialization[ 'senses' ] ?? [],
			$originalSerialization[ 'senses' ] ?? [],
			$originalLexeme,
			$patchedLexeme
		);
		$this->applyPatchedForms(
			$patchedSerialization['forms'] ?? [],
			$originalSerialization['forms'] ?? [],
			$originalLexeme->getForms(),
			$patchedLexeme,
		);

		return $patchedLexeme;
	}

	/**
	 * @throws UseCaseError
	 */
	private function assertNoMissingMandatoryFields( array $patchedSerialization ): void {
		foreach ( [ 'lemmas', 'lexical_category', 'language' ] as $field ) {
			if ( !isset( $patchedSerialization[$field] ) ) {
				throw UseCaseError::newMissingFieldInPatchResult( '', $field );
			}
		}
	}

	/**
	 * @throws UseCaseError
	 */
	private function assertIdNotModified(
		array $patchedSerialization,
		Lexeme $originalLexeme
	): void {
		if (
			isset( $patchedSerialization['id'] ) &&
			$patchedSerialization['id'] !== $originalLexeme->getId()->getSerialization()
		) {
			throw UseCaseError::newPatchResultModifiedReadOnlyValue( '/id' );
		}
	}

	/**
	 * @throws UseCaseError
	 */
	private function assertNoSubEntityIdModification(
		string $path,
		array $originalIds,
		array $patchedSerialization
	): void {
		$patchedIds = array_map( static fn ( $patched ) => $patched[ 'id' ] ?? null, $patchedSerialization );

		$seenIds = []; // track which IDs have been seen in the patch result to detect duplicates

		foreach ( $patchedIds as $index => $id ) {
			if ( $id && (
				!in_array( $id, $originalIds, true ) ||
				in_array( $id, $seenIds, true )
			) ) {
				throw UseCaseError::newPatchResultModifiedReadOnlyValue(
					"$path/$index/id"
				);
			}

			$seenIds[] = $id;
		}
	}

	/**
	 * @throws UseCaseError
	 */
	private function validateTerms( mixed $patchedTerms, string $path ): TermList {
		$validationError = $this->lexemeTermsValidator->validate( $patchedTerms, $path );
		if ( $validationError ) {
			throw match ( $validationError->code ) {
				LexemeTermsValidator::CODE_INVALID_KEY => UseCaseError::newPatchResultInvalidKey(
					$validationError->context[ LexemeTermsValidator::CONTEXT_PATH ],
					$validationError->context[ LexemeTermsValidator::CONTEXT_KEY ]
				),
				LexemeTermsValidator::CODE_VALUE_TOO_LONG => UseCaseError::newPatchResultValueTooLong(
					$validationError->context[ LexemeTermsValidator::CONTEXT_PATH ],
					$validationError->context[ LexemeTermsValidator::CONTEXT_LIMIT ]
				),
				LexemeTermsValidator::CODE_INVALID_VALUE => UseCaseError::newPatchResultInvalidValue(
					$validationError->context[ LexemeTermsValidator::CONTEXT_VALUE ],
					$validationError->context[ LexemeTermsValidator::CONTEXT_PATH ]
				),
			};
		}

		return $this->lexemeTermsValidator->getValidatedTerms();
	}

	private function validateItemId( mixed $itemId, string $path ): ItemId {
		$error = $this->itemIdValidator->validate( $itemId, $path );

		if ( $error ) {
			throw match ( $error->code ) {
				ItemIdValidator::CODE_INVALID_VALUE
				=> UseCaseError::newPatchResultInvalidValue( $itemId, $path ),
				ItemIdValidator::CODE_REFERENCED_RESOURCE_NOT_FOUND
				=> UseCaseError::newPatchResultReferencedResourceNotFound( $path, $itemId )
			};
		}

		return $this->itemIdValidator->getValidatedId();
	}

	/**
	 * @throws UseCaseError
	 */
	private function validateStatements(
		mixed $patchedStatementsSerialization,
		StatementList $originalStatements,
		array $originalStatementsSerialization,
		string $path
	): StatementList {
		if ( !is_array( $patchedStatementsSerialization ) ) {
			throw UseCaseError::newPatchResultInvalidValue( $patchedStatementsSerialization, $path );
		}

		$this->throwIfStatementValidationFailed(
			$this->statementsValidator->validateModifiedStatements(
				$originalStatementsSerialization,
				$originalStatements,
				$patchedStatementsSerialization,
				$path
			)
		);

		$patchedStatements = $this->statementsValidator->getValidatedStatements();

		$this->assertNoReadOnlyStatementModifications(
			$patchedStatementsSerialization,
			$patchedStatements,
			$originalStatements,
			$path
		);

		return $patchedStatements;
	}

	/**
	 * @throws UseCaseError
	 */
	private function validateNewSubEntityStatements(
		mixed $patchedStatementsSerialization,
		string $path
	): StatementList {
		if ( !is_array( $patchedStatementsSerialization ) ) {
			throw UseCaseError::newPatchResultInvalidValue( $patchedStatementsSerialization, $path );
		}

		$this->throwIfStatementValidationFailed(
			$this->statementsValidator->validateNewStatements(
				$patchedStatementsSerialization,
				$path
			)
		);

		return $this->statementsValidator->getValidatedStatements();
	}

	/**
	 * @throws UseCaseError
	 */
	private function throwIfStatementValidationFailed(
		?ValidationError $validationError
	): void {
		if ( !$validationError ) {
			return;
		}

		$context = $validationError->getContext();

		throw match ( $validationError->getCode() ) {
			StatementsValidator::CODE_STATEMENTS_NOT_ASSOCIATIVE,
			StatementsValidator::CODE_STATEMENT_GROUP_NOT_SEQUENTIAL,
			StatementsValidator::CODE_STATEMENT_NOT_ARRAY => UseCaseError::newPatchResultInvalidValue(
				$context[ StatementsValidator::CONTEXT_VALUE ],
				$context[ StatementsValidator::CONTEXT_PATH ]
			),
			StatementsValidator::CODE_PROPERTY_ID_MISMATCH =>
			UseCaseError::newPatchedStatementGroupPropertyIdMismatch(
				$context[ StatementsValidator::CONTEXT_PATH ],
				$context[ StatementsValidator::CONTEXT_PROPERTY_ID_KEY ],
				$context[ StatementsValidator::CONTEXT_PROPERTY_ID_VALUE ]
			),
			StatementValidator::CODE_INVALID_FIELD,
			StatementValidator::CODE_INVALID_FIELD_TYPE => UseCaseError::newPatchResultInvalidValue(
				$context[ StatementValidator::CONTEXT_VALUE ],
				$context[ StatementValidator::CONTEXT_PATH ]
			),
			StatementValidator::CODE_MISSING_FIELD => UseCaseError::newMissingFieldInPatchResult(
				$context[ StatementValidator::CONTEXT_PATH ],
				$context[ StatementValidator::CONTEXT_FIELD ]
			),
			StatementValidator::CODE_PROPERTY_NOT_FOUND => UseCaseError::newPatchResultReferencedResourceNotFound(
				$context[ StatementValidator::CONTEXT_PATH ],
				$context[ StatementValidator::CONTEXT_VALUE ]
			),
			// TEMPORARY EDIT, Replace with StatementsValidator::CODE_MODIFIED_READ_ONLY_VALUE from Wikibase once added
			'statements-validator-code-modified-read-only-value' =>
			UseCaseError::newPatchResultModifiedReadOnlyValue(
				$context[ StatementsValidator::CONTEXT_PATH ]
			),
			default => new LogicException(
				"Unexpected validation error code: {$validationError->getCode()}"
			),
		};
	}

	/**
	 * @throws UseCaseError
	 */
	private function applyPatchedSenses(
		array $patchedSensesSerialization,
		array $originalSensesSerialization,
		Lexeme $originalLexeme,
		Lexeme $patchedLexeme
	): void {
		$existingSenses = $originalLexeme->getSenses()->toArray();
		$this->assertNoSubEntityIdModification(
			'/senses',
			array_map( static fn ( Sense $s ) => $s->getId()->getSerialization(), $existingSenses ),
			$patchedSensesSerialization,
		);

		$sensesById = array_combine(
			array_map( static fn ( Sense $sense ) => $sense->getId()->getSerialization(), $existingSenses ),
			$existingSenses
		);

		$originalSenseStatementsSerialization = array_column( $originalSensesSerialization, 'statements', 'id' );

		foreach ( $patchedSensesSerialization as $index => $patchedSense ) {
			$id = $patchedSense[ 'id' ] ?? null;
			$existingSense = is_string( $id ) ? $sensesById[ $id ] ?? null : null;
			$patchedLexeme->addOrUpdateSense(
				$existingSense ?
					$this->validateModifiedSense(
						$patchedSense,
						"/senses/$index",
						$existingSense,
						$originalSenseStatementsSerialization[ $id ] ?? []
					) : $this->validateNewSense( $patchedSense, "/senses/$index" )
			);
		}
	}

	/**
	 * @throws UseCaseError
	 */
	private function validateModifiedSense(
		mixed $patchedSense,
		string $path,
		Sense $originalSense,
		array $originalStatementsSerialization
	): Sense {
		if ( !is_array( $patchedSense ) ) {
			throw UseCaseError::newPatchResultInvalidValue( $patchedSense, $path );
		}
		if ( !array_key_exists( 'glosses', $patchedSense ) ) {
			throw UseCaseError::newMissingFieldInPatchResult( $path, 'glosses' );
		}

		$glosses = $this->validateTerms( $patchedSense[ 'glosses' ], "$path/glosses" );

		$patchedStatementsSerialization = $patchedSense[ 'statements' ] ?? [];

		$statements = $this->validateStatements(
			$patchedStatementsSerialization,
			$originalSense->getStatements(),
			$originalStatementsSerialization,
			"$path/statements"
		);

		return new Sense( $originalSense->getId(), $glosses, $statements );
	}

	/**
	 * @throws UseCaseError
	 */
	private function validateNewSense( mixed $patchedSense, string $path ): BlankSense {
		if ( !is_array( $patchedSense ) ) {
			throw UseCaseError::newPatchResultInvalidValue( $patchedSense, $path );
		}
		if ( !array_key_exists( 'glosses', $patchedSense ) ) {
			throw UseCaseError::newMissingFieldInPatchResult( $path, 'glosses' );
		}

		$sense = new BlankSense();
		$sense->getGlosses()->addAll(
			$this->validateTerms( $patchedSense[ 'glosses' ], "$path/glosses" )
		);

		$statements = $patchedSense['statements'] ?? [];
		if ( !is_array( $statements ) ) {
			throw UseCaseError::newPatchResultInvalidValue( $statements, "$path/statements" );
		}

		$statements = $this->validateNewSubEntityStatements(
			$patchedSense[ 'statements' ] ?? [],
			"$path/statements"
		);

		foreach ( $statements as $statement ) {
			$sense->getStatements()->addStatement( $statement );
		}

		return $sense;
	}

	/**
	 * @throws UseCaseError
	 */
	private function applyPatchedForms(
		array $patchedFormsSerialization,
		array $originalFormsSerialization,
		FormSet $originalForms,
		Lexeme $lexemeToBePatched,
	): void {
		$existingForms = $originalForms->toArray();
		$this->assertNoSubEntityIdModification(
			'/forms',
			array_map( static fn ( Form $form ) => $form->getId()->getSerialization(), $existingForms ),
			$patchedFormsSerialization,
		);
		$formsById = array_combine(
			array_map( static fn ( Form $form ) => $form->getId()->getSerialization(), $existingForms ),
			$existingForms
		);
		$originalFormStatementsSerialization = array_column( $originalFormsSerialization, 'statements', 'id' );

		foreach ( $patchedFormsSerialization as $index => $patchedForm ) {
			$id = $patchedForm[ 'id' ] ?? null;
			$lexemeToBePatched->addOrUpdateForm(
				is_string( $id ) && isset( $formsById[ $id ] )
					? $this->validatePatchedForm(
						$patchedForm,
						"/forms/$index",
						$formsById[ $id ],
						$originalFormStatementsSerialization[ $id ],
					)
					: $this->validateAddedForm( "/forms/$index", $patchedForm ),
			);
		}
	}

	/**
	 * @throws UseCaseError
	 */
	private function validatePatchedForm(
		mixed $patchedForm,
		string $path,
		Form $originalForm,
		array $originalStatementsSerialization
	): Form {
		$this->assertRequiredFormFieldsArePresent( $path, $patchedForm );

		return new Form(
			$originalForm->getId(),
			$this->validateTerms( $patchedForm[ 'representations' ], "$path/representations" ),
			$this->validateGrammaticalFeatures( $path, $patchedForm ),
			$this->validateStatements(
				$patchedForm[ 'statements' ] ?? [],
				$originalForm->getStatements(),
				$originalStatementsSerialization,
				"$path/statements",
			)
		);
	}

	/**
	 * @throws UseCaseError
	 */
	private function validateAddedForm( string $path, mixed $formSerialization ): BlankForm {
		$this->assertRequiredFormFieldsArePresent( $path, $formSerialization );
		$newForm = new BlankForm();
		$newForm->setRepresentations(
			$this->validateTerms( $formSerialization['representations'], "$path/representations" ),
		);
		$newForm->setGrammaticalFeatures( $this->validateGrammaticalFeatures( $path, $formSerialization ) );
		$statements = $this->validateNewSubEntityStatements(
			$formSerialization['statements'] ?? [],
			"$path/statements",
		);
		foreach ( $statements as $statement ) {
			$newForm->getStatements()->addStatement( $statement );
		}

		return $newForm;
	}

	/**
	 * @throws UseCaseError
	 */
	private function assertRequiredFormFieldsArePresent( string $path, mixed $patchedForm ): void {
		if ( !is_array( $patchedForm ) ) {
			throw UseCaseError::newPatchResultInvalidValue( $patchedForm, $path );
		}
		if ( !array_key_exists( 'representations', $patchedForm ) ) {
			throw UseCaseError::newMissingFieldInPatchResult( $path, 'representations' );
		}
	}

	/**
	 * @throws UseCaseError
	 */
	private function validateGrammaticalFeatures( string $path, array $patchedForm ): array {
		$patchedForm[ 'grammatical_features' ] ??= [];
		$this->assertFieldIsList( 'grammatical_features', $patchedForm, $path );

		return array_map(
			fn ( $id, $index ) => $this->validateItemId( $id, "$path/grammatical_features/$index" ),
			$patchedForm[ 'grammatical_features' ],
			array_keys( $patchedForm[ 'grammatical_features' ] ),
		);
	}

	/**
	 * @throws UseCaseError
	 */
	private function assertNoReadOnlyStatementModifications(
		array $patchedStatementsSerialization,
		StatementList $patchedStatements,
		StatementList $originalStatements,
		string $path
	): void {
		$originalStatementIds = $this->getStatementIds( $originalStatements );
		foreach ( array_count_values( $this->getStatementIds( $patchedStatements ) ) as $id => $occurrences ) {
			if ( $occurrences > 1 || !in_array( $id, $originalStatementIds, true ) ) {
				throw UseCaseError::newPatchResultModifiedReadOnlyValue(
					$this->getStatementPath( $patchedStatementsSerialization, $id, $path ) . '/id'
				);
			}

			if ( !$patchedStatements->getFirstStatementWithGuid( $id )->getPropertyId()->equals(
				$originalStatements->getFirstStatementWithGuid( $id )->getPropertyId()
			) ) {
				throw UseCaseError::newPatchResultModifiedReadOnlyValue(
					$this->getStatementPath( $patchedStatementsSerialization, $id, $path ) . '/property/id'
				);
			}
		}
	}

	private function getStatementIds( StatementList $statements ): array {
		return array_filter( array_map(
			static fn ( Statement $statement ) => $statement->getGuid(),
			iterator_to_array( $statements )
		) );
	}

	private function getStatementPath( array $statementsSerialization, string $id, string $path ): string {
		foreach ( $statementsSerialization as $propertyId => $statementGroup ) {
			foreach ( $statementGroup as $groupIndex => $statement ) {
				if ( ( $statement['id'] ?? null ) === $id ) {
					return "$path/$propertyId/$groupIndex";
				}
			}
		}

		throw new LogicException( "Statement ID '$id' not found in patch result" );
	}

	/**
	 * @throws UseCaseError
	 */
	private function assertFieldIsList( string $field, array $patchedSerialization, string $path = '' ): void {
		if (
			array_key_exists( $field, $patchedSerialization ) && (
				!is_array( $patchedSerialization[$field] ) ||
				!array_is_list( $patchedSerialization[$field] )
			)
		) {
			throw UseCaseError::newPatchResultInvalidValue(
				$patchedSerialization[$field],
				"$path/$field"
			);
		}
	}
}
