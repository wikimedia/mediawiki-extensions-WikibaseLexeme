'use strict';

const { assert, action, utils } = require( 'api-testing' );
const {
	newCreateLexemeRequestBuilder,
	newGetLexemeRequestBuilder,
	newPatchLexemeRequestBuilder
} = require( './helpers/RequestBuilderFactory' );
const { expect } = require( './helpers/chaiHelper' );
const testValidatesPatch = require( '../../../Wikibase/repo/domains/crud/tests/mocha/helpers/testValidatesPatch' );
const {
	getLatestEditMetadata,
	createRedirectForLexeme,
	getOtherStringPropertyId
} = require( './helpers/entityHelper' );
const {
	getItemId,
	getStringPropertyId
} = require( '../../../Wikibase/repo/domains/crud/tests/mocha/helpers/entityHelper' );
const { assertValidError } = require( './helpers/responseValidator' );

describe( 'PATCH /entities/lexemes/{lexeme_id}', () => {
	let itemId;
	let stringPropertyId;
	let otherStringPropertyId;
	let lexemeId;
	let originalEtag;
	let originalLastModified;

	before( async () => {
		itemId = await getItemId();
		stringPropertyId = await getStringPropertyId();
		otherStringPropertyId = await getOtherStringPropertyId();
		const createLexemeResponse = await newCreateLexemeRequestBuilder( {
			lemmas: { en: `test-lemma-${ utils.uniq() }` },
			lexical_category: itemId,
			language: itemId,
			forms: [
				{
					representations: { en: 'a test form' },
					grammatical_features: [ itemId ],
					statements: {}
				}
			],
			senses: [
				{
					glosses: { en: 'a test sense' },
					statements: {}
				}
			]
		} ).makeRequest();
		lexemeId = createLexemeResponse.body.id;
		originalEtag = createLexemeResponse.header.etag;
		originalLastModified = new Date( createLexemeResponse.header[ 'last-modified' ] );

		// wait 1s so that the last modified timestamp of the next edit is different
		await new Promise( ( resolve ) => {
			setTimeout( resolve, 1000 );
		} );
	} );

	it( 'patches the lemmas', async () => {
		const newLemma = `test-lemma-${ utils.uniq() }`;
		const otherNewLemma = `test-lemma-${ utils.uniq() }`;

		const response = await newPatchLexemeRequestBuilder( lexemeId, [
			{ op: 'replace', path: '/lemmas/en', value: newLemma },
			{ op: 'add', path: '/lemmas/en-gb', value: otherNewLemma }
		] ).makeRequest();

		expect( response ).to.have.status( 200 );
		assert.match( response.header.etag, /^"\d+"$/ );
		assert.notStrictEqual( response.header.etag, originalEtag );
		assert.isAbove(
			new Date( response.header[ 'last-modified' ] ),
			originalLastModified
		);
		const expectedLemmas = { en: newLemma, 'en-gb': otherNewLemma };
		assert.deepStrictEqual( response.body.lemmas, expectedLemmas );

		const getResponse = await newGetLexemeRequestBuilder( lexemeId ).makeRequest();
		assert.deepStrictEqual( getResponse.body.lemmas, expectedLemmas );
	} );

	it( 'patches the lexical category', async () => {
		const newLexicalCategoryId = await getItemId();
		const response = await newPatchLexemeRequestBuilder( lexemeId, [
			{ op: 'replace', path: '/lexical_category', value: newLexicalCategoryId }
		] ).makeRequest();

		expect( response ).to.have.status( 200 );
		assert.strictEqual( response.body.lexical_category, newLexicalCategoryId );
	} );

	it( 'patches the language', async () => {
		const newLanguageId = await getItemId();
		const response = await newPatchLexemeRequestBuilder( lexemeId, [
			{ op: 'replace', path: '/language', value: newLanguageId }
		] ).makeRequest();

		expect( response ).to.have.status( 200 );
		assert.strictEqual( response.body.language, newLanguageId );
	} );

	it( 'adds, modifies and removes statements', async () => {
		const addResponse = await newPatchLexemeRequestBuilder( lexemeId, [ {
			op: 'add',
			path: '/statements',
			value: {
				[ stringPropertyId ]: [ {
					property: { id: stringPropertyId },
					value: { type: 'value', content: 'added statement value' }
				} ]
			}
		} ] ).makeRequest();

		expect( addResponse ).to.have.status( 200 );
		const [ addedStatement ] = addResponse.body.statements[ stringPropertyId ];
		assert.strictEqual( addedStatement.id.split( '$' )[ 0 ], lexemeId );
		assert.strictEqual( addedStatement.value.content, 'added statement value' );

		const modifyResponse = await newPatchLexemeRequestBuilder( lexemeId, [ {
			op: 'replace',
			path: `/statements/${ stringPropertyId }/0/value/content`,
			value: 'modified statement value'
		} ] ).makeRequest();

		expect( modifyResponse ).to.have.status( 200 );
		const [ modifiedStatement ] = modifyResponse.body.statements[ stringPropertyId ];
		assert.strictEqual( modifiedStatement.id, addedStatement.id );
		assert.strictEqual( modifiedStatement.value.content, 'modified statement value' );

		const removeResponse = await newPatchLexemeRequestBuilder( lexemeId, [
			{ op: 'remove', path: `/statements/${ stringPropertyId }` }
		] ).makeRequest();

		expect( removeResponse ).to.have.status( 200 );
		assert.deepStrictEqual( removeResponse.body.statements, {} );
		const getResponse = await newGetLexemeRequestBuilder( lexemeId ).makeRequest();
		assert.deepStrictEqual( getResponse.body.statements, {} );
	} );

	it( 'modifies glosses and statements of an existing sense', async () => {
		const createResponse = await newCreateLexemeRequestBuilder( {
			lemmas: { en: `test-lemma-${ utils.uniq() }` },
			lexical_category: itemId,
			language: itemId,
			senses: [
				{
					glosses: { en: 'original gloss' },
					statements: {
						[ stringPropertyId ]: [ {
							property: { id: stringPropertyId },
							value: { type: 'value', content: 'original sense statement value' }
						} ]
					}
				},
				{ glosses: { en: 'untouched gloss' } }
			]
		} ).makeRequest();
		const lexemeWithSensesId = createResponse.body.id;
		const [ originalSense, untouchedSense ] = createResponse.body.senses;
		const originalStatementId = originalSense.statements[ stringPropertyId ][ 0 ].id;

		const response = await newPatchLexemeRequestBuilder( lexemeWithSensesId, [
			{ op: 'replace', path: '/senses/0/glosses/en', value: 'modified gloss' },
			{ op: 'add', path: '/senses/0/glosses/en-gb', value: 'added gloss' },
			{
				op: 'replace',
				path: `/senses/0/statements/${ stringPropertyId }/0/value/content`,
				value: 'modified sense statement value'
			}
		] ).makeRequest();

		expect( response ).to.have.status( 200 );
		const getResponse = await newGetLexemeRequestBuilder( lexemeWithSensesId ).makeRequest();
		for ( const { body } of [ response, getResponse ] ) {
			const [ patchedSense, otherSense ] = body.senses;
			assert.strictEqual( patchedSense.id, originalSense.id );
			assert.deepStrictEqual( patchedSense.glosses, { en: 'modified gloss', 'en-gb': 'added gloss' } );
			const [ patchedStatement ] = patchedSense.statements[ stringPropertyId ];
			assert.strictEqual( patchedStatement.id, originalStatementId );
			assert.strictEqual( patchedStatement.value.content, 'modified sense statement value' );
			assert.deepStrictEqual( otherSense, untouchedSense );
		}
	} );

	it( 'can add a new sense', async () => {
		const createResponse = await newCreateLexemeRequestBuilder( {
			lemmas: { en: `test-lemma-${ utils.uniq() }` },
			lexical_category: itemId,
			language: itemId,
			senses: [ { glosses: { en: 'original sense gloss' } } ]
		} ).makeRequest();
		const lexemeWithSensesId = createResponse.body.id;

		const response = await newPatchLexemeRequestBuilder( lexemeWithSensesId, [
			{ op: 'add', path: '/senses/1', value: { glosses: { en: 'new sense gloss' } } }
		] ).makeRequest();

		expect( response ).to.have.status( 200 );
		const getResponse = await newGetLexemeRequestBuilder( lexemeWithSensesId ).makeRequest();
		for ( const { body } of [ response, getResponse ] ) {
			const [ existingSense, newSense ] = body.senses;
			assert.isDefined( newSense );
			assert.strictEqual( existingSense.id, `${ lexemeWithSensesId }-S1` );
			assert.deepStrictEqual( existingSense.glosses, { en: 'original sense gloss' } );
			assert.strictEqual( newSense.id, `${ lexemeWithSensesId }-S2` );
			assert.deepStrictEqual( newSense.glosses, { en: 'new sense gloss' } );
		}
	} );

	it( 'strips statement ID from a newly added sense', async () => {
		const createResponse = await newCreateLexemeRequestBuilder( {
			lemmas: { en: `test-lemma-${ utils.uniq() }` },
			lexical_category: itemId,
			language: itemId
		} ).makeRequest();
		const lexemeWithSensesId = createResponse.body.id;

		const response = await newPatchLexemeRequestBuilder( lexemeWithSensesId, [
			{
				op: 'add',
				path: '/senses/0',
				value: {
					glosses: { en: 'new sense gloss' },
					statements: {
						[ stringPropertyId ]: [ {
							id: 'L1-S1$some-statement-id',
							property: { id: stringPropertyId },
							value: { type: 'value', content: 'newly added sense statement value' }
						} ]
					}
				}
			}
		] ).makeRequest();

		expect( response ).to.have.status( 200 );
		const getResponse = await newGetLexemeRequestBuilder( lexemeWithSensesId ).makeRequest();
		for ( const { body } of [ response, getResponse ] ) {
			const newSenseStatement = body.senses[ 0 ].statements[ stringPropertyId ][ 0 ];
			assert.isTrue( newSenseStatement.id.startsWith( response.body.id + '-S1$' ) );
			assert.deepStrictEqual(
				newSenseStatement.value,
				{ type: 'value', content: 'newly added sense statement value' }
			);
		}
	} );

	it( 'can remove a sense', async () => {
		const createResponse = await newCreateLexemeRequestBuilder( {
			lemmas: { en: `test-lemma-${ utils.uniq() }` },
			lexical_category: itemId,
			language: itemId,
			senses: [
				{ glosses: { en: 'sense to remove' } },
				{ glosses: { en: 'kept sense' } }
			]
		} ).makeRequest();
		const lexemeWithSensesId = createResponse.body.id;
		const keptSense = createResponse.body.senses[ 1 ];

		const response = await newPatchLexemeRequestBuilder( lexemeWithSensesId, [
			{ op: 'remove', path: '/senses/0' }
		] ).makeRequest();

		assert.deepStrictEqual( response.body.senses, [ keptSense ] );
	} );

	it( 'modifies representations, grammatical features, and statements of an existing form', async () => {
		const createResponse = await newCreateLexemeRequestBuilder( {
			lemmas: { en: `test-lemma-${ utils.uniq() }` },
			lexical_category: itemId,
			language: itemId,
			forms: [
				{
					representations: { en: 'original representation' },
					grammatical_features: [ itemId ],
					statements: {
						[ stringPropertyId ]: [ {
							property: { id: stringPropertyId },
							value: { type: 'value', content: 'original form statement value' }
						} ]
					}
				},
				{ representations: { en: 'untouched representation' } }
			]
		} ).makeRequest();
		const lexemeWithFormsId = createResponse.body.id;
		const [ originalForm, untouchedForm ] = createResponse.body.forms;
		const originalStatementId = originalForm.statements[ stringPropertyId ][ 0 ].id;

		const response = await newPatchLexemeRequestBuilder( lexemeWithFormsId, [
			{ op: 'replace', path: '/forms/0/representations/en', value: 'modified representation' },
			{ op: 'add', path: '/forms/0/representations/en-gb', value: 'added representation' },
			{ op: 'remove', path: '/forms/0/grammatical_features/0' },
			{
				op: 'replace',
				path: `/forms/0/statements/${ stringPropertyId }/0/value/content`,
				value: 'modified form statement value'
			}
		] ).makeRequest();

		expect( response ).to.have.status( 200 );
		const getResponse = await newGetLexemeRequestBuilder( lexemeWithFormsId ).makeRequest();
		for ( const { body } of [ response, getResponse ] ) {
			const [ patchedForm, otherForm ] = body.forms;
			assert.strictEqual( patchedForm.id, originalForm.id );
			assert.deepStrictEqual(
				patchedForm.representations,
				{ en: 'modified representation', 'en-gb': 'added representation' }
			);
			assert.deepStrictEqual( patchedForm.grammatical_features, [] );
			const [ patchedStatement ] = patchedForm.statements[ stringPropertyId ];
			assert.strictEqual( patchedStatement.id, originalStatementId );
			assert.strictEqual( patchedStatement.value.content, 'modified form statement value' );
			assert.deepStrictEqual( otherForm, untouchedForm );
		}
	} );

	it( 'can add a new form', async () => {
		const createResponse = await newCreateLexemeRequestBuilder( {
			lemmas: { en: `test-lemma-${ utils.uniq() }` },
			lexical_category: itemId,
			language: itemId,
			forms: [ { representations: { en: 'original representation' }, grammatical_features: [ itemId ] } ]
		} ).makeRequest();
		const lexemeWithFormsId = createResponse.body.id;

		const response = await newPatchLexemeRequestBuilder( lexemeWithFormsId, [
			{
				op: 'add',
				path: '/forms/1',
				value: { representations: { en: 'new representation' }, grammatical_features: [ itemId ] }
			}
		] ).makeRequest();

		expect( response ).to.have.status( 200 );
		const [ existingForm, newForm ] = response.body.forms;
		assert.isDefined( newForm );
		assert.strictEqual( existingForm.id, `${ lexemeWithFormsId }-F1` );
		assert.deepStrictEqual( existingForm.representations, { en: 'original representation' } );
		assert.strictEqual( newForm.id, `${ lexemeWithFormsId }-F2` );
		assert.deepStrictEqual( newForm.representations, { en: 'new representation' } );
		assert.deepStrictEqual( newForm.grammatical_features, [ itemId ] );
	} );

	it( 'strips statement ID from a newly added form', async () => {
		const createResponse = await newCreateLexemeRequestBuilder( {
			lemmas: { en: `test-lemma-${ utils.uniq() }` },
			lexical_category: itemId,
			language: itemId
		} ).makeRequest();
		const lexemeWithFormsId = createResponse.body.id;
		const providedStatementId = `${ lexemeWithFormsId }-F1$AAAAAAAA-BBBB-CCCC-DDDD-EEEEEEEEEEEE`;

		const response = await newPatchLexemeRequestBuilder( lexemeWithFormsId, [
			{
				op: 'add',
				path: '/forms/0',
				value: {
					representations: { en: 'new representation' },
					grammatical_features: [],
					statements: {
						[ stringPropertyId ]: [ {
							id: providedStatementId,
							property: { id: stringPropertyId },
							value: { type: 'value', content: 'newly added form statement value' }
						} ]
					}
				}
			}
		] ).makeRequest();

		expect( response ).to.have.status( 200 );
		const newForm = response.body.forms[ 0 ];
		const statement = newForm.statements[ stringPropertyId ][ 0 ];
		assert.notStrictEqual( statement.id, providedStatementId );
		assert.strictEqual( statement.id.split( '$' )[ 0 ], newForm.id );
		assert.deepStrictEqual(
			statement.value,
			{ type: 'value', content: 'newly added form statement value' }
		);
	} );

	it( 'can remove a form', async () => {
		const createResponse = await newCreateLexemeRequestBuilder( {
			lemmas: { en: `test-lemma-${ utils.uniq() }` },
			lexical_category: itemId,
			language: itemId,
			forms: [
				{ representations: { en: 'form to remove' }, grammatical_features: [ itemId ] },
				{ representations: { en: 'kept form' }, grammatical_features: [ itemId ] }
			]
		} ).makeRequest();
		const lexemeWithFormsId = createResponse.body.id;
		const keptForm = createResponse.body.forms[ 1 ];

		const response = await newPatchLexemeRequestBuilder( lexemeWithFormsId, [
			{ op: 'remove', path: '/forms/0' }
		] ).makeRequest();

		assert.deepStrictEqual( response.body.forms, [ keptForm ] );
	} );

	it( 'patches a lexeme with edit metadata provided', async () => {
		const user = await action.robby();
		const tag = await action.makeTag( 'e2e test tag', 'Created during e2e test', true );
		const editSummary = 'omg look i patched a lexeme';
		const newLemma = `test-lemma-${ utils.uniq() }`;
		const otherNewLemma = `test-lemma-${ utils.uniq() }`;

		const response = await newPatchLexemeRequestBuilder( lexemeId, [
			{ op: 'replace', path: '/lemmas/en', value: newLemma },
			{ op: 'add', path: '/lemmas/en-gb', value: otherNewLemma }
		] ).withJsonBodyParam( 'tags', [ tag ] )
			.withJsonBodyParam( 'bot', true )
			.withJsonBodyParam( 'comment', editSummary )
			.withUser( user )
			.makeRequest();

		expect( response ).to.have.status( 200 );
		const editMetadata = await getLatestEditMetadata( lexemeId );
		assert.deepEqual( editMetadata.tags, [ tag ] );
		assert.property( editMetadata, 'bot' );
		assert.strictEqual(
			editMetadata.comment,
			`/* wbeditentity-update:0| */ ${ editSummary }`
		);
		assert.strictEqual( editMetadata.user, user.username );
	} );

	it( 'responds 400 if the lexeme id is invalid', async () => {
		const response = await newPatchLexemeRequestBuilder( 'not-a-lexeme-id', [
			{ op: 'add', path: '/lemmas/en-gb', value: `test-lemma-${ utils.uniq() }` }
		] ).makeRequest();

		expect( response ).to.have.status( 400 );
		assert.strictEqual( response.body.code, 'invalid-path-parameter' );
		assert.deepStrictEqual( response.body.context, { parameter: 'lexeme_id' } );
	} );

	it( 'returns 404 if the lexeme does not exist', async () => {
		const response = await newPatchLexemeRequestBuilder( 'L999999', [] ).makeRequest();

		expect( response ).to.have.status( 404 );
		assert.strictEqual( response.body.code, 'resource-not-found' );
		assert.deepStrictEqual( response.body.context, { resource_type: 'lexeme' } );
	} );

	it( 'returns 409 if the lexeme has been redirected', async () => {
		const sourceLexemeResponse = await newCreateLexemeRequestBuilder( {
			lemmas: { 'en-ca': `redirect-${ utils.uniq() }` },
			lexical_category: itemId,
			language: itemId
		} ).makeRequest();

		const sourceLexemeId = sourceLexemeResponse.body.id;

		await createRedirectForLexeme(
			sourceLexemeId,
			lexemeId
		);

		const response = await newPatchLexemeRequestBuilder( sourceLexemeId, [] )
			.makeRequest();

		expect( response ).to.have.status( 409 );

		assert.deepStrictEqual( response.body, {
			code: 'resource-redirected',
			message: `Resource ${ sourceLexemeId } has been redirected to ${ lexemeId }.`,
			context: {
				redirect_target: lexemeId
			}
		} );
	} );

	testValidatesPatch( ( patch ) => newPatchLexemeRequestBuilder( lexemeId, patch ) );

	describe( '409 error response', () => {
		it( '"path" field target does not exist', async () => {
			const operation = { op: 'remove', path: '/path/does/not/exist' };

			const response = await newPatchLexemeRequestBuilder( lexemeId, [ operation ] ).makeRequest();

			assertValidError( response, 409, 'patch-target-not-found', { path: '/patch/0/path' } );
			assert.strictEqual( response.body.message, 'Target not found on resource' );
		} );

		it( '"from" field target does not exist', async () => {
			const operation = { op: 'copy', from: '/path/does/not/exist', path: '/lemmas/en' };

			const response = await newPatchLexemeRequestBuilder( lexemeId, [ operation ] ).makeRequest();

			assertValidError( response, 409, 'patch-target-not-found', { path: '/patch/0/from' } );
			assert.strictEqual( response.body.message, 'Target not found on resource' );
		} );

		it( 'patch test condition failed', async () => {
			const currentLemma = ( await newGetLexemeRequestBuilder( lexemeId ).makeRequest() ).body.lemmas.en;
			const operation = { op: 'test', path: '/lemmas/en', value: `not-${ currentLemma }` };

			const response = await newPatchLexemeRequestBuilder( lexemeId, [ operation ] ).makeRequest();

			assertValidError( response, 409, 'patch-test-failed', { path: '/patch/0', actual_value: currentLemma } );
			assert.strictEqual( response.body.message, 'Test operation in the provided patch failed' );
		} );
	} );

	describe( '422 error response', () => {
		[ 'lexical_category', 'language' ].forEach( ( field ) => {
			it( `returns 422 if ${ field } is removed`, async () => {
				const response = await newPatchLexemeRequestBuilder( lexemeId, [
					{ op: 'remove', path: `/${ field }` }
				] ).makeRequest();

				assertValidError( response, 422, 'patch-result-missing-field', {
					path: '',
					field: field
				} );
			} );
		} );

		[
			{
				name: 'modifies lexeme ID',
				patch: () => [ { op: 'replace', path: '/id', value: 'L999999' } ],
				path: '/id'
			},
			{
				name: 'modifies form ID',
				patch: () => [ { op: 'replace', path: '/forms/0/id', value: `${ lexemeId }-F999999` } ],
				path: '/forms/0/id'
			},
			{
				name: 'modifies sense ID',
				patch: () => [ { op: 'replace', path: '/senses/0/id', value: `${ lexemeId }-S999999` } ],
				path: '/senses/0/id'
			}
		].forEach( ( { name, patch, path } ) => {
			it( `returns patch-result-modified-read-only-value when patch ${ name }`, async () => {
				const response = await newPatchLexemeRequestBuilder( lexemeId, patch() ).makeRequest();

				assertValidError( response, 422, 'patch-result-modified-read-only-value', {
					path: path
				} );
			} );
		} );

		[
			{
				name: 'invalid lemmas type',
				path: '/lemmas',
				invalidValue: [ 'not', 'an', 'object' ]
			},
			{
				name: 'invalid lemma',
				path: '/lemmas/en',
				invalidValue: 'tab characters \t not allowed'
			},
			{
				name: 'invalid lemma type',
				path: '/lemmas/en',
				invalidValue: { object: 'not allowed' }
			},
			{
				name: 'empty lemma',
				path: '/lemmas/en',
				invalidValue: ''
			},
			{
				name: 'invalid language',
				path: '/language',
				invalidValue: 'P31'
			},
			{
				name: 'invalid language type',
				path: '/language',
				invalidValue: { object: 'not allowed' }
			},
			{
				name: 'empty language',
				path: '/language',
				invalidValue: ''
			},
			{
				name: 'invalid lexical_category',
				path: '/lexical_category',
				invalidValue: 'P31'
			},
			{
				name: 'invalid lexical_category type',
				path: '/lexical_category',
				invalidValue: { object: 'not allowed' }
			},
			{
				name: 'empty lexical_category',
				path: '/lexical_category',
				invalidValue: ''
			},
			{
				name: 'invalid senses type',
				path: '/senses',
				invalidValue: 'not an array'
			},
			{
				name: 'senses not a list',
				path: '/senses',
				invalidValue: { 'not-a-list': { glosses: { en: 'gloss' } } }
			},
			{
				name: 'invalid forms type',
				path: '/forms',
				invalidValue: 'not an array'
			},
			{
				name: 'forms not a list',
				path: '/forms',
				invalidValue: { 'not-a-list': { representations: { en: 'representation' } } }
			}
		].forEach( ( { name, path, invalidValue } ) => {
			it( `responds 422 - ${ name }`, async () => {
				const response = await newPatchLexemeRequestBuilder( lexemeId, [
					{ op: 'replace', path: path, value: invalidValue }
				] ).makeRequest();

				assertValidError( response, 422, 'patch-result-invalid-value', { value: invalidValue, path: path } );
				assert.strictEqual( response.body.message, 'Invalid value in patch result' );
			} );
		} );

		it( 'responds 422 - invalid lemma key', async () => {
			const path = '/lemmas';
			const response = await newPatchLexemeRequestBuilder( lexemeId, [
				{ op: 'add', path: path, value: { 'not-a-valid-language-code': 'color' } }
			] ).makeRequest();

			assertValidError( response, 422, 'patch-result-invalid-key', { path: path, key: 'not-a-valid-language-code' } );
			assert.strictEqual( response.body.message, 'Invalid key in patch result' );
		} );

		it( 'responds 422 - lemma value too long', async () => {
			const path = '/lemmas/en';
			const tooLongValue = 'x'.repeat( 1001 );
			const response = await newPatchLexemeRequestBuilder( lexemeId, [
				{ op: 'replace', path: path, value: tooLongValue }
			] ).makeRequest();

			assertValidError( response, 422, 'patch-result-value-too-long', { path: path, limit: 1000 } );
			assert.strictEqual( response.body.message, 'Patched value is too long' );
		} );

		[
			{
				name: 'statements not an object',
				statements: () => [ 'potato' ],
				expectedCode: 'patch-result-invalid-value',
				expectedContext: () => ( { path: '/statements', value: [ 'potato' ] } )
			},
			{
				name: 'statement group not a list',
				statements: () => ( { [ stringPropertyId ]: { property: { id: stringPropertyId } } } ),
				expectedCode: 'patch-result-invalid-value',
				expectedContext: () => ( {
					path: `/statements/${ stringPropertyId }`,
					value: { property: { id: stringPropertyId } }
				} )
			},
			{
				name: 'statement not an object',
				statements: () => ( { [ stringPropertyId ]: [ 'potato' ] } ),
				expectedCode: 'patch-result-invalid-value',
				expectedContext: () => ( { path: `/statements/${ stringPropertyId }/0`, value: 'potato' } )
			},
			{
				name: 'statement rank invalid',
				statements: () => ( {
					[ stringPropertyId ]: [ {
						property: { id: stringPropertyId },
						value: { type: 'novalue' },
						rank: 'potato'
					} ]
				} ),
				expectedCode: 'patch-result-invalid-value',
				expectedContext: () => ( { path: `/statements/${ stringPropertyId }/0/rank`, value: 'potato' } )
			},
			{
				name: 'statement field missing',
				statements: () => ( { [ stringPropertyId ]: [ { property: { id: stringPropertyId } } ] } ),
				expectedCode: 'patch-result-missing-field',
				expectedContext: () => ( { path: `/statements/${ stringPropertyId }/0`, field: 'value' } )
			},
			{
				name: 'statement property does not exist',
				statements: () => ( {
					P999999999: [ { property: { id: 'P999999999' }, value: { type: 'novalue' } } ]
				} ),
				expectedCode: 'patch-result-referenced-resource-not-found',
				expectedContext: () => ( { path: '/statements/P999999999/0/property/id', value: 'P999999999' } )
			},
			{
				name: 'statement property id does not match the group key',
				statements: () => ( {
					[ stringPropertyId ]: [ { property: { id: otherStringPropertyId }, value: { type: 'novalue' } } ]
				} ),
				expectedCode: 'patched-statement-group-property-id-mismatch',
				expectedContext: () => ( {
					path: `/statements/${ stringPropertyId }/0/property/id`,
					statement_group_property_id: stringPropertyId,
					statement_property_id: otherStringPropertyId
				} )
			}
		].forEach( ( { name, statements, expectedCode, expectedContext } ) => {
			it( `responds 422 - ${ name }`, async () => {
				const response = await newPatchLexemeRequestBuilder( lexemeId, [
					{ op: 'add', path: '/statements', value: statements() }
				] ).makeRequest();

				assertValidError( response, 422, expectedCode, expectedContext() );
			} );
		} );

		[
			{
				name: 'sense glosses missing',
				patch: [ { op: 'remove', path: '/senses/0/glosses' } ],
				expectedCode: 'patch-result-missing-field',
				expectedContext: { path: '/senses/0', field: 'glosses' }
			},
			{
				name: 'empty sense gloss',
				patch: [ { op: 'replace', path: '/senses/0/glosses/en', value: '' } ],
				expectedCode: 'patch-result-invalid-value',
				expectedContext: { path: '/senses/0/glosses/en', value: '' }
			},
			{
				name: 'invalid sense gloss language',
				patch: [ { op: 'add', path: '/senses/0/glosses/not-a-valid-language-code', value: 'gloss' } ],
				expectedCode: 'patch-result-invalid-key',
				expectedContext: { path: '/senses/0/glosses', key: 'not-a-valid-language-code' }
			},
			{
				name: 'sense gloss too long',
				patch: [ { op: 'replace', path: '/senses/0/glosses/en', value: 'x'.repeat( 1001 ) } ],
				expectedCode: 'patch-result-value-too-long',
				expectedContext: { path: '/senses/0/glosses/en', limit: 1000 }
			},
			{
				name: 'sense statement property does not exist',
				patch: [ {
					op: 'add',
					path: '/senses/0/statements/P999999999',
					value: [ { property: { id: 'P999999999' }, value: { type: 'novalue' } } ]
				} ],
				expectedCode: 'patch-result-referenced-resource-not-found',
				expectedContext: { path: '/senses/0/statements/P999999999/0/property/id', value: 'P999999999' }
			},
			{
				name: 'form representations missing',
				patch: [ { op: 'remove', path: '/forms/0/representations' } ],
				expectedCode: 'patch-result-missing-field',
				expectedContext: { path: '/forms/0', field: 'representations' }
			},
			{
				name: 'empty form representation',
				patch: [ { op: 'replace', path: '/forms/0/representations/en', value: '' } ],
				expectedCode: 'patch-result-invalid-value',
				expectedContext: { path: '/forms/0/representations/en', value: '' }
			},
			{
				name: 'invalid form representation language',
				patch: [ {
					op: 'add',
					path: '/forms/0/representations/not-a-valid-language-code',
					value: 'representation'
				} ],
				expectedCode: 'patch-result-invalid-key',
				expectedContext: { path: '/forms/0/representations', key: 'not-a-valid-language-code' }
			},
			{
				name: 'form representation too long',
				patch: [ { op: 'replace', path: '/forms/0/representations/en', value: 'x'.repeat( 1001 ) } ],
				expectedCode: 'patch-result-value-too-long',
				expectedContext: { path: '/forms/0/representations/en', limit: 1000 }
			},
			{
				name: 'grammatical features not an array',
				patch: [ { op: 'replace', path: '/forms/0/grammatical_features', value: { feature: 'Q123' } } ],
				expectedCode: 'patch-result-invalid-value',
				expectedContext: { path: '/forms/0/grammatical_features', value: { feature: 'Q123' } }
			},
			{
				name: 'invalid grammatical feature',
				patch: [ { op: 'replace', path: '/forms/0/grammatical_features/0', value: 'not-an-item-id' } ],
				expectedCode: 'patch-result-invalid-value',
				expectedContext: { path: '/forms/0/grammatical_features/0', value: 'not-an-item-id' }
			},
			{
				name: 'non-existent item as grammatical feature',
				patch: [ { op: 'replace', path: '/forms/0/grammatical_features/0', value: 'Q99999999' } ],
				expectedCode: 'patch-result-referenced-resource-not-found',
				expectedContext: { path: '/forms/0/grammatical_features/0', value: 'Q99999999' }
			},
			{
				name: 'form statement property does not exist',
				patch: [ {
					op: 'add',
					path: '/forms/0/statements/P999999999',
					value: [ { property: { id: 'P999999999' }, value: { type: 'novalue' } } ]
				} ],
				expectedCode: 'patch-result-referenced-resource-not-found',
				expectedContext: { path: '/forms/0/statements/P999999999/0/property/id', value: 'P999999999' }
			}
		].forEach( ( { name, patch, expectedCode, expectedContext } ) => {
			it( `responds 422 - ${ name }`, async () => {
				const response = await newPatchLexemeRequestBuilder( lexemeId, patch ).makeRequest();

				assertValidError( response, 422, expectedCode, expectedContext );
			} );
		} );

		describe( 'read-only statement values', () => {
			let lexemeWithStatementId;
			let existingStatement;

			before( async () => {
				const createResponse = await newCreateLexemeRequestBuilder( {
					lemmas: { en: `test-lemma-${ utils.uniq() }` },
					lexical_category: itemId,
					language: itemId,
					statements: {
						[ stringPropertyId ]: [ {
							property: { id: stringPropertyId },
							value: { type: 'value', content: 'existing statement value' }
						} ]
					}
				} ).makeRequest();
				lexemeWithStatementId = createResponse.body.id;
				existingStatement = createResponse.body.statements[ stringPropertyId ][ 0 ];
			} );

			it( 'responds 422 for a new statement with an id', async () => {
				const response = await newPatchLexemeRequestBuilder( lexemeWithStatementId, [ {
					op: 'add',
					path: `/statements/${ stringPropertyId }/-`,
					value: {
						id: `${ lexemeWithStatementId }$AAAAAAAA-BBBB-CCCC-DDDD-EEEEEEEEEEEE`,
						property: { id: stringPropertyId },
						value: { type: 'novalue' }
					}
				} ] ).makeRequest();

				assertValidError( response, 422, 'patch-result-modified-read-only-value', {
					path: `/statements/${ stringPropertyId }/1/id`
				} );
			} );

			it( 'responds 422 for a duplicate statement id', async () => {
				const response = await newPatchLexemeRequestBuilder( lexemeWithStatementId, [ {
					op: 'copy',
					from: `/statements/${ stringPropertyId }/0`,
					path: `/statements/${ stringPropertyId }/-`
				} ] ).makeRequest();

				assertValidError( response, 422, 'patch-result-modified-read-only-value', {
					path: `/statements/${ stringPropertyId }/0/id`
				} );
			} );

			it( 'responds 422 for a changed statement property', async () => {
				const response = await newPatchLexemeRequestBuilder( lexemeWithStatementId, [ {
					op: 'replace',
					path: '/statements',
					value: {
						[ otherStringPropertyId ]: [ {
							...existingStatement,
							property: { id: otherStringPropertyId }
						} ]
					}
				} ] ).makeRequest();

				assertValidError( response, 422, 'patch-result-modified-read-only-value', {
					path: `/statements/${ otherStringPropertyId }/0/property/id`
				} );
			} );
		} );

		describe( 'read-only sense statement values', () => {
			let lexemeWithSensesId;

			before( async () => {
				const senseWithStatement = ( content ) => ( {
					glosses: { en: `gloss-${ utils.uniq() }` },
					statements: {
						[ stringPropertyId ]: [ {
							property: { id: stringPropertyId },
							value: { type: 'value', content }
						} ]
					}
				} );
				const createResponse = await newCreateLexemeRequestBuilder( {
					lemmas: { en: `test-lemma-${ utils.uniq() }` },
					lexical_category: itemId,
					language: itemId,
					senses: [ senseWithStatement( 'first sense value' ), senseWithStatement( 'second sense value' ) ]
				} ).makeRequest();
				lexemeWithSensesId = createResponse.body.id;
			} );

			it( 'responds 422 for a statement id copied from another sense', async () => {
				const response = await newPatchLexemeRequestBuilder( lexemeWithSensesId, [ {
					op: 'copy',
					from: `/senses/1/statements/${ stringPropertyId }/0`,
					path: `/senses/0/statements/${ stringPropertyId }/-`
				} ] ).makeRequest();

				assertValidError( response, 422, 'patch-result-modified-read-only-value', {
					path: `/senses/0/statements/${ stringPropertyId }/1/id`
				} );
			} );

			it( 'responds 422 for a new sense statement with an id', async () => {
				const response = await newPatchLexemeRequestBuilder( lexemeWithSensesId, [ {
					op: 'add',
					path: `/senses/0/statements/${ stringPropertyId }/-`,
					value: {
						id: `${ lexemeWithSensesId }-S1$AAAAAAAA-BBBB-CCCC-DDDD-EEEEEEEEEEEE`,
						property: { id: stringPropertyId },
						value: { type: 'novalue' }
					}
				} ] ).makeRequest();

				assertValidError( response, 422, 'patch-result-modified-read-only-value', {
					path: `/senses/0/statements/${ stringPropertyId }/1/id`
				} );
			} );

			it( 'responds 422 for a changed sense statement property', async () => {
				const response = await newPatchLexemeRequestBuilder( lexemeWithSensesId, [
					{
						op: 'move',
						from: `/senses/0/statements/${ stringPropertyId }`,
						path: `/senses/0/statements/${ otherStringPropertyId }`
					},
					{
						op: 'replace',
						path: `/senses/0/statements/${ otherStringPropertyId }/0/property/id`,
						value: otherStringPropertyId
					}
				] ).makeRequest();

				assertValidError( response, 422, 'patch-result-modified-read-only-value', {
					path: `/senses/0/statements/${ otherStringPropertyId }/0/property/id`
				} );
			} );
		} );

		describe( 'read-only form statement values', () => {
			let lexemeWithFormsId;

			before( async () => {
				const formWithStatement = ( content ) => ( {
					representations: { en: `form-${ utils.uniq() }` },
					statements: {
						[ stringPropertyId ]: [ {
							property: { id: stringPropertyId },
							value: { type: 'value', content }
						} ]
					}
				} );
				const createResponse = await newCreateLexemeRequestBuilder( {
					lemmas: { en: `test-lemma-${ utils.uniq() }` },
					lexical_category: itemId,
					language: itemId,
					forms: [
						formWithStatement( 'first form value' ),
						formWithStatement( 'second form value' )
					]
				} ).makeRequest();

				expect( createResponse ).to.have.status( 201 );
				lexemeWithFormsId = createResponse.body.id;
			} );

			it( 'responds 422 for a statement id copied from another form', async () => {
				const response = await newPatchLexemeRequestBuilder( lexemeWithFormsId, [ {
					op: 'copy',
					from: `/forms/1/statements/${ stringPropertyId }/0`,
					path: `/forms/0/statements/${ stringPropertyId }/-`
				} ] ).makeRequest();

				assertValidError( response, 422, 'patch-result-modified-read-only-value', {
					path: `/forms/0/statements/${ stringPropertyId }/1/id`
				} );
			} );

			it( 'responds 422 for a new form statement with an id', async () => {
				const response = await newPatchLexemeRequestBuilder( lexemeWithFormsId, [ {
					op: 'add',
					path: `/forms/0/statements/${ stringPropertyId }/-`,
					value: {
						id: `${ lexemeWithFormsId }-F1$AAAAAAAA-BBBB-CCCC-DDDD-EEEEEEEEEEEE`,
						property: { id: stringPropertyId },
						value: { type: 'novalue' }
					}
				} ] ).makeRequest();

				assertValidError( response, 422, 'patch-result-modified-read-only-value', {
					path: `/forms/0/statements/${ stringPropertyId }/1/id`
				} );
			} );

			it( 'responds 422 for a changed form statement property', async () => {
				const response = await newPatchLexemeRequestBuilder( lexemeWithFormsId, [
					{
						op: 'move',
						from: `/forms/0/statements/${ stringPropertyId }`,
						path: `/forms/0/statements/${ otherStringPropertyId }`
					},
					{
						op: 'replace',
						path: `/forms/0/statements/${ otherStringPropertyId }/0/property/id`,
						value: otherStringPropertyId
					}
				] ).makeRequest();

				assertValidError( response, 422, 'patch-result-modified-read-only-value', {
					path: `/forms/0/statements/${ otherStringPropertyId }/0/property/id`
				} );
			} );
		} );
	} );
} );
