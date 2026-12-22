import { LexemePage } from '../support/pageObjects/LexemePage';
import { hasConfirmEditInstalled } from './utils/ce.helper';

import { Util } from 'cypress-wikibase-api';

const lexemePage = new LexemePage();

describe( 'Lexeme:Header', () => {

	beforeEach( () => {
		cy.task( 'MwLexemeApi:CreateLexeme' ).as( 'lexemeId' );
		const testLabel = Util.getTestString( 'editHeaderTestItem-' );
		cy.task( 'MwApi:CreateItem', { label: testLabel } ).as( 'itemId' );
	} );

	it( 'can edit the language and lexical category of a Lexeme', () => {
		cy.getStringAlias( '@lexemeId' )
			.then( ( lexemeId ) => cy.getStringAlias( '@itemId' )
				.then( ( itemId ) => {
					lexemePage.open( lexemeId );

					// edit the language
					lexemePage.startHeaderEditMode();
					lexemePage.setLexemeLanguageItem( itemId );

					// edit the lexical category
					lexemePage.startHeaderEditMode();
					lexemePage.setLexicalCategoryItem( itemId );

					// verify both via the API
					cy.task( 'MwApi:GetEntityData', { entityId: lexemeId } )
						.then( ( lexemeData ) => {
							expect( lexemeData.language ).to.eq( itemId );
							expect( lexemeData.lexicalCategory ).to.eq( itemId );
						} );
				} ) );
	} );

	it( 'submits the hCaptcha token when editing the Lexeme header', function () {
		hasConfirmEditInstalled().then( ( installed ) => {
			if ( !installed ) {
				this.skip();
			}
		} );

		cy.getStringAlias( '@lexemeId' ).then( ( lexemeId ) => {
			lexemePage.open( lexemeId );

			cy.window().its( 'mw' ).then( ( mw ) => {
				mw.config.set( 'wgConfirmEditCaptchaNeededForGenericEdit', 'hcaptcha' );

				return mw.loader.using( 'ext.confirmEdit.CaptchaWidget' ).then( () => {
					cy.stub( mw.libs.confirmEdit, 'CaptchaWidget' ).returns( {
						renderCaptcha: () => Cypress.Promise.resolve(),
						getCaptchaDataForSubmission: () => Cypress.Promise.resolve( {
							captchaid: '',
							captchaword: 'test-token',
						} ),
					} );
				} );
			} );

			cy.intercept( {
				method: 'POST',
				pathname: '**/api.php',
				query: { action: 'wbeditentity' },
			}, ( req ) => {
				const params = new URLSearchParams( req.body );
				expect( params.get( 'captchaword' ) ).to.eq( 'test-token' );

				req.reply( {
					body: {
						success: 1,
						entity: {
							id: lexemeId,
							lemmas: {
								en: { language: 'en', value: 'captcha test' },
							},
							language: 'Q1',
							lexicalCategory: 'Q2',
							lastrevid: 123,
						},
					},
				} );
			} ).as( 'saveLexeme' );

			lexemePage.setNthLemma( 0, 'captcha test', 'en' );

			cy.wait( '@saveLexeme' );
		} );
	} );

	it( 'retries the Lexeme header save after a CAPTCHA error', function () {
		hasConfirmEditInstalled().then( ( installed ) => {
			if ( !installed ) {
				this.skip();
			}
		} );

		cy.getStringAlias( '@lexemeId' ).then( ( lexemeId ) => {
			lexemePage.open( lexemeId );

			cy.window().its( 'mw' ).then( ( mw ) => {
				mw.config.set( 'wgConfirmEditCaptchaNeededForGenericEdit', null );

				return mw.loader.using( 'ext.confirmEdit.CaptchaWidget' ).then( () => {
					cy.stub( mw.libs.confirmEdit, 'CaptchaWidget' ).returns( {
						updateForFailure: () => Cypress.Promise.resolve(),
						renderCaptcha: () => Cypress.Promise.resolve(),
						getCaptchaDataForSubmission: () => Cypress.Promise.resolve( {
							captchaid: '',
							captchaword: 'test-token',
						} ),
					} );
				} );
			} );

			let saveAttempts = 0;

			cy.intercept( {
				method: 'POST',
				pathname: '**/api.php',
				query: { action: 'wbeditentity' },
			}, ( req ) => {
				const params = new URLSearchParams( req.body );
				saveAttempts++;

				if ( saveAttempts === 1 ) {
					expect( params.has( 'captchaword' ) ).to.eq( false );

					req.reply( {
						body: {
							errors: [ {
								code: 'failed-save',
								data: {
									captcha: {
										type: 'hcaptcha',
										error: 'missing-token',
									},
								},
							} ],
						},
					} );
					return;
				}

				expect( params.get( 'captchaword' ) ).to.eq( 'test-token' );

				req.reply( {
					body: {
						success: 1,
						entity: {
							id: lexemeId,
							lemmas: {
								en: { language: 'en', value: 'captcha retry test' },
							},
							language: 'Q1',
							lexicalCategory: 'Q2',
							lastrevid: 123,
						},
					},
				} );
			} ).as( 'saveLexeme' );

			lexemePage.setNthLemma( 0, 'captcha retry test', 'en' );

			cy.wait( '@saveLexeme' );
			cy.wait( '@saveLexeme' ).then( () => {
				expect( saveAttempts ).to.eq( 2 );
			} );
		} );
	} );

} );
