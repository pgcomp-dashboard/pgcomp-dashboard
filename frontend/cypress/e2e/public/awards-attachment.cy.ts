const publicAward = {
  id: 1,
  title: 'Melhor Artigo',
  granting_type_name: null,
  grantor_name: 'SBC',
  year: 2025,
  category_name: 'Best paper',
  scope: 'national',
  description: 'Descrição do prêmio.',
  url: null,
  winners: [ { name: 'Discente de Teste', recipient_type: 'student' } ],
};

const PNG = 'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNk+M9QDwADhgGAWjR9awAAAABJRU5ErkJggg==';

const image = () => ({
  headers: { 'content-type': 'image/png' },
  body: Cypress.Buffer.from(PNG, 'base64').buffer,
});

/** Abre os detalhes do prêmio; sem `role`, como visitante. */
const openDetails = (role?: 'user' | 'admin') => {
  cy.intercept('GET', '**/api/public/awards', { data: [ publicAward ] });
  cy.intercept('GET', '**/api/user', { id: 1, name: 'Ana', type: 'professor', role, is_approved: true });
  cy.visit('/premios', {
    onBeforeLoad: ({ localStorage }) => {
      if (role) localStorage.setItem('auth-token', 'token-de-teste');
    },
  });
  cy.contains('td', 'SBC').click();
  cy.contains('[role="dialog"]', 'Melhor Artigo').should('be.visible');
};

const attachment = () => cy.contains('[role="dialog"] dt', 'Anexo').parent();

describe('Anexo nos detalhes do prêmio', { viewportWidth: 1280 }, () => {
  it('não consulta nem mostra o anexo ao visitante', () => {
    cy.intercept('GET', /\/api\/(portal|admin)\//, cy.spy().as('restricted'));
    openDetails();
    cy.contains('[role="dialog"] dt', 'Anexo').should('not.exist');
    cy.get('@restricted').should('not.have.been.called');
  });

  it('não mostra o anexo a quem não é envolvido no prêmio', () => {
    cy.intercept('GET', '**/api/portal/awards', { data: [ { id: 2, attachment_name: 'outro.pdf' } ] }).as('mine');
    openDetails('user');
    cy.wait('@mine');
    cy.contains('[role="dialog"] dt', 'Anexo').should('not.exist');
  });

  it('mostra a imagem ao envolvido, com o login na requisição', () => {
    cy.intercept('GET', '**/api/portal/awards', { data: [ { id: 1, attachment_name: 'certificado.png' } ] });
    cy.intercept('GET', '**/api/portal/awards/1/attachment', image()).as('file');
    openDetails('user');
    cy.wait('@file').its('request.headers.authorization').should('eq', 'Bearer token-de-teste');
    attachment().find('img').should('be.visible').and(($img) => {
      expect(($img[0] as HTMLImageElement).naturalWidth).to.be.greaterThan(0);
    });
    attachment().contains('a', 'certificado.png').should('have.attr', 'target', '_blank');
  });

  it('dá à coordenação um link para abrir o PDF', () => {
    cy.intercept('GET', '**/api/admin/awards', { data: [ { id: 1, attachment_name: 'certificado.pdf' } ] });
    cy.intercept('GET', '**/api/admin/awards/1/attachment', {
      headers: { 'content-type': 'application/pdf' },
      body: '%PDF-1.4',
    });
    openDetails('admin');
    attachment().contains('a', 'certificado.pdf').should('have.attr', 'href').and('match', /^blob:/);
    attachment().find('img').should('not.exist');
  });

  it('avisa quando o anexo não carrega e permite tentar de novo', () => {
    cy.intercept('GET', '**/api/portal/awards', { data: [ { id: 1, attachment_name: 'certificado.png' } ] });
    cy.intercept('GET', '**/api/portal/awards/1/attachment', { statusCode: 404 }).as('missing');
    openDetails('user');
    attachment().should('contain.text', 'Não foi possível carregar o anexo.');
    cy.intercept('GET', '**/api/portal/awards/1/attachment', image());
    attachment().contains('button', 'Tentar novamente').click();
    attachment().find('img').should('be.visible');
  });
});
