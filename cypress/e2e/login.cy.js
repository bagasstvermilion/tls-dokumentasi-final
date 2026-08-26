// Spec contoh: memastikan aplikasi hidup dan halaman login ter-render.
// Jalankan XAMPP (Apache + MySQL) sebelum menjalankan test ini.
describe('Halaman Login', () => {
  it('menampilkan form login', () => {
    cy.visit('/');

    cy.title().should('contain', 'Login');
    cy.get('input[name="username"]').should('be.visible');
    cy.get('input[name="passwrd"]').should('be.visible');
  });

  it('melakukan login (berhasil)', () => {
    cy.visit('/');

    cy.title().should('contain', 'Login');
    cy.get('input[name="username"]').type('admin');
    cy.wait(100);
    cy.get('input[name="passwrd"]').type('a');
    cy.get('button[type=submit').click();
    cy.wait(100)
    cy.url().should('include', '/home')
    
  })

  it('melakukan login (gagal - username salah)', () => {
    cy.visit('/');

    cy.title().should('contain', 'Login');
    cy.get('input[name="username"]').type('admin12345678987654321');
    cy.wait(100);
    cy.get('input[name="passwrd"]').type('a');
    cy.get('button[type=submit').click();
    cy.contains('Username atau Password salah.').should('be.visible')
  })

  it('melakukan login (gagal - password salah)', () => {
    cy.visit('/');

    cy.title().should('contain', 'Login');
    cy.get('input[name="username"]').type('admin');
    cy.wait(100);
    cy.get('input[name="passwrd"]').type('sdgnvsdnvnsdjnvkdrngvksdnvlnsnvkgsnkgnsknksngkjsngks');
    cy.get('button[type=submit').click();
    cy.contains('Username atau Password salah.').should('be.visible')
  })
});
