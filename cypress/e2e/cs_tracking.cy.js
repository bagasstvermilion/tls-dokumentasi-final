describe('CS Tracking', () => {
    beforeEach(() => {
        cy.loginTLS('admin', 'a');
        cy.visit('/index.php/login/home');
    })

    it('Data terload', () => {
        cy.visit('/index.php/cs/tracking');
        cy.contains('Data dimuat').should('be.visible');
    })
})