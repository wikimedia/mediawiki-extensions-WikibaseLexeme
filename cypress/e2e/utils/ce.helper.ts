import * as helpers from './functions.helper';

export function hasConfirmEditInstalled(): Cypress.Chainable<boolean> {
	cy.visit( { url: 'index.php', qs: { title: '' } } );
	return helpers.isModuleRegistered( 'ext.confirmEdit.CaptchaWidget' );
}
