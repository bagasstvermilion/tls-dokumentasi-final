Cypress.Commands.add('loginTLS', (username, password) => {
  cy.session([username, password], () => {
    cy.visit('/index.php/login')
    cy.get('input[name="username"]').type(username)
    cy.get('input[name="passwrd"]').type(password)
    cy.get('button[type="submit"]').click()
    cy.url().should('include', '/home') // pastiin login berhasil
  })
})