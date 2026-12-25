const winners = [ { id: 1, user_id: 1, name: 'Ana Souza', recipient_type: 'student' } ];

const award = (id: number, year: number, scope: 'national' | 'international', grantor: string) => ({
  id,
  title: `Prêmio ${id}`,
  granting_type_name: null,
  grantor_name: grantor,
  year,
  category_name: 'Best paper',
  scope,
  description: `Descrição do prêmio ${id}.`,
  url: null,
  status: 'confirmed',
  missing_fields: [],
  attachment_name: null,
  winners,
});

const awards = [ award(1, 2025, 'national', 'SBES'), award(2, 2023, 'international', 'Google') ];

const visit = (path: string) => {
  cy.intercept('GET', '**/api/**', { data: [] });
  cy.intercept('GET', '**/api/user', { id: 1, name: 'Ana', type: 'student', is_approved: true });
  cy.intercept('GET', '**/api/public/awards', { data: awards });
  cy.intercept('GET', '**/api/portal/awards', { data: awards });
  cy.visit(path, {
    onBeforeLoad: ({ localStorage }) => localStorage.setItem('auth-token', 'token-de-teste'),
  });
};

const count = (text: string) => cy.get('[data-testid="public-count"]').should('have.text', text);

describe('Listas de prêmios do portal', { viewportWidth: 1280 }, () => {
  it('"Todos os Prêmios" tem os filtros e os detalhes da página pública', () => {
    visit('/portal/awards/all?de=2025&ate=2023');
    cy.contains('h1', 'Todos os Prêmios').should('be.visible');
    count('2 prêmios de 2');
    cy.get('#filter-scope').click();
    cy.contains('[role="option"]', 'Internacional').click();
    count('1 prêmio de 2');
    cy.contains('td', 'Google').click();
    cy.get('[role="dialog"]').should('contain.text', 'Descrição do prêmio 2.');
  });

  it('"Todos os Prêmios" mostra cartões em 768 px, ao lado do menu', () => {
    cy.viewport(768, 900);
    visit('/portal/awards/all');
    cy.contains('button', 'Ver detalhes').should('be.visible');
    cy.contains('td', 'Google').should('not.be.visible');
  });

  it('"Meus Prêmios" filtra por concedente e limpa os filtros', () => {
    visit('/portal/awards?concedente=SBES');
    count('1 prêmio de 2');
    cy.contains('td', 'Prêmio 1').should('be.visible');
    cy.contains('td', 'Prêmio 2').should('not.exist');
    cy.contains('button', 'Limpar filtros').click();
    count('2 prêmios');
    cy.location('search').should('eq', '');
  });
});
