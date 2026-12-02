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
use Wikibase\Lexeme\Domain\Model\SenseSet;
use Wikibase\Lexeme\Interactors\UseCaseError;
use Wikibase\Lexeme\Validation\ItemIdValidator;
use Wikibase\Lexeme\Validation\LexemeTermsValidator;
use Wikibase\Repo\Domains\Statements\Application\Validation\StatementsValidator;
use Wikibase\Repo\Domains\Statements\Application\Validation\StatementValidator;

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
			forms: $this->validateForms(
				$patchedSerialization[ 'forms' ] ?? [],
				$originalSerialization[ 'forms' ] ?? [],
				$originalLexeme->getForms()
			),
			nextSenseId: $originalLexeme->getNextSenseId(),
			senses: $this->validateSenses(
				$patchedSerialization[ 'senses' ] ?? [],
				$originalSerialization[ 'senses' ] ?? [],
				$originalLexeme->getSenses()
			),
		);

		$this->assertNoReadOnlyStatementModifications(
			$patchedSerialization[ 'statements' ] ?? [],
			$patchedLexeme->getStatements(),
			$originalLexeme->getStatements(),
			'/statements'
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

		$validationError = $this->statementsValidator->validateModifiedStatements(
			$originalStatementsSerialization,
			$originalStatements,
			$patchedStatementsSerialization,
			$path
		);
		if ( $validationError ) {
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
				default => new LogicException(
					"Unexpected validation error code: {$validationError->getCode()}"
				),
			};
		}

		return $this->statementsValidator->getValidatedStatements();
	}

	/**
	 * Senses without the ID of an existing sense are validated but not added yet.
	 *
	 * @throws UseCaseError
	 */
	private function validateSenses(
		array $patchedSensesSerialization,
		array $originalSensesSerialization,
		SenseSet $originalSenses
	): SenseSet {
		$existingSenses = $originalSenses->toArray();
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

		$patchedSenses = new SenseSet();
		foreach ( $patchedSensesSerialization as $index => $patchedSense ) {
			$id = $patchedSense[ 'id' ] ?? null;
			$existingSense = is_string( $id ) ? $sensesById[ $id ] ?? null : null;
			$validatedSense = $this->validatePatchedSense(
				$patchedSense,
				"/senses/$index",
				$existingSense ?? new BlankSense(),
				$existingSense ? $originalSenseStatementsSerialization[ $id ] ?? [] : []
			);

			if ( $existingSense ) {
				$patchedSenses->add( $validatedSense );
			}
		}

		return $patchedSenses;
	}

	/**
	 * @throws UseCaseError
	 */
	private function validatePatchedSense(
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
		$statements = $this->validateStatements(
			$patchedSense[ 'statements' ] ?? [],
			$originalSense->getStatements(),
			$originalStatementsSerialization,
			"$path/statements"
		);
		$this->assertNoReadOnlyStatementModifications(
			$patchedSense[ 'statements' ] ?? [],
			$statements,
			$originalSense->getStatements(),
			"$path/statements"
		);

		return new Sense( $originalSense->getId(), $glosses, $statements );
	}

	/**
	 * Forms without the ID of an existing form are validated but not added yet.
	 *
	 * @throws UseCaseError
	 */
	private function validateForms(
		array $patchedFormsSerialization,
		array $originalFormsSerialization,
		FormSet $originalForms
	): FormSet {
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

		$patchedForms = new FormSet();
		foreach ( $patchedFormsSerialization as $index => $patchedForm ) {
			$id = $patchedForm[ 'id' ] ?? null;
			$existingForm = is_string( $id ) ? $formsById[ $id ] ?? null : null;
			$validatedForm = $this->validatePatchedForm(
				$patchedForm,
				"/forms/$index",
				$existingForm ?? new BlankForm(),
				$existingForm ? $originalFormStatementsSerialization[ $id ] ?? [] : []
			);

			if ( $existingForm ) {
				$patchedForms->add( $validatedForm );
			}
		}
		return $patchedForms;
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
		if ( !is_array( $patchedForm ) ) {
			throw UseCaseError::newPatchResultInvalidValue( $patchedForm, $path );
		}
		if ( !array_key_exists( 'representations', $patchedForm ) ) {
			throw UseCaseError::newMissingFieldInPatchResult( $path, 'representations' );
		}

		$representations = $this->validateTerms( $patchedForm[ 'representations' ], "$path/representations" );

		$patchedForm[ 'grammatical_features' ] ??= [];
		$this->assertFieldIsList( 'grammatical_features', $patchedForm, $path );

		$grammaticalFeatures = [];
		foreach ( $patchedForm[ 'grammatical_features' ] as $index => $itemIdSerialization ) {
			$grammaticalFeatures[] = $this->validateItemId(
				$itemIdSerialization,
				"$path/grammatical_features/$index"
			);
		}

		$statements = $this->validateStatements(
			$patchedForm[ 'statements' ] ?? [],
			$originalForm->getStatements(),
			$originalStatementsSerialization,
			"$path/statements"
		);

		$this->assertNoReadOnlyStatementModifications(
			$patchedForm[ 'statements' ] ?? [],
			$statements,
			$originalForm->getStatements(),
			"$path/statements"
		);

		return new Form( $originalForm->getId(), $representations, $grammaticalFeatures, $statements );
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
