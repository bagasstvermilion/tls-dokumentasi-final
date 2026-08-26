const { defineConfig } = require('cypress');

module.exports = defineConfig({
  e2e: {
    // Apache XAMPP di mesin ini melayani port 443 (port 80 dipakai http.sys/IIS).
    // Sesuaikan jika folder htdocs / virtual host berbeda.
    baseUrl: 'http://localhost:2606/papertechtls',
    specPattern: 'cypress/e2e/**/*.cy.js',
    supportFile: 'cypress/support/e2e.js',
    video: false,
  },
});
