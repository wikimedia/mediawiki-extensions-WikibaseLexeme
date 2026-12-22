export function isModuleRegistered( moduleName: string ): Cypress.Chainable<boolean> {
	cy.window()
		.should( 'have.property', 'mw' )
		.and( 'have.property', 'loader' )
		.and( 'have.property', 'getModuleNames' );
	return cy.window().its( 'mw' )
		.then( ( mw ) => mw.loader.getModuleNames().includes( moduleName ) );
}
