type Winner = [ name: string, type: 'professor' | 'student' ];

const award = (
  id: number,
  year: number,
  grantor: string | null,
  category: string,
  scope: 'national' | 'international',
  winners: Winner[],
) => ({
  id,
  title: `Prêmio ${id}`,
  granting_type_name: 'Evento',
  grantor_name: grantor,
  year,
  category_name: category,
  scope,
  description: `Descrição do prêmio ${id}.`,
  url: null,
  winners: winners.map(([ name, recipient_type ]) => ({ name, recipient_type })),
});

const awards = [
  award(1, 2025, 'SBES', 'Best paper', 'national', [ [ 'Carla Mendes', 'professor' ], [ 'Ána Souza', 'student' ] ]),
  award(2, 2024, 'Google', 'Fellowship', 'international', [ [ 'Carla Mendes', 'professor' ] ]),
  award(3, 2023, null, 'Menção Honrosa', 'national', [ [ 'ana  souza', 'student' ] ]),
  award(4, 2023, 'SBES', 'Best paper', 'international', [ [ 'Bruno Lima', 'student' ] ]),
];

const count = (text: string) => cy.get('[data-testid="public-count"]').should('have.text', text);

const choose = (id: string, option: string) => {
  cy.get(`#filter-${id}`).click();
  cy.contains('[role="option"]', option).click();
};

const searchAndChoose = (id: string, search: string, option: string) => {
  cy.get(`#filter-${id}`).click();
  cy.get('[cmdk-input]').type(search);
  cy.contains('[role="option"]', option).click();
};

const visit = (path = '/premios') => {
  cy.intercept('GET', '**/api/public/awards', { data: awards }).as('awards');
  cy.visit(path);
  cy.wait('@awards');
};

describe('Filtros da página pública de prêmios', () => {
  it('abre sem login e chama as pessoas de premiadas', () => {
    visit();
    count('4 prêmios');
    cy.contains('th', 'Premiado(s)').should('be.visible');
  });

  it('leva /premio para /premios com os filtros', () => {
    visit('/premio?concedente=SBES&de=2023&ate=2023');
    cy.location('pathname').should('eq', '/premios');
    cy.location('search').should('eq', '?concedente=SBES&de=2023&ate=2023');
    count('1 prêmio de 4');
    cy.get('#filter-year').should('contain.text', '2023');
  });

  it('filtra um ano só, sem abrir o período', () => {
    visit();
    choose('year', '2023');
    count('2 prêmios de 4');
    cy.location('search').should('eq', '?de=2023&ate=2023');
    cy.get('#filter-from').should('not.exist');

    choose('year', 'Qualquer ano');
    count('4 prêmios');
  });

  it('filtra um período e mantém os campos abertos com limites iguais', () => {
    visit();
    choose('year', 'Período…');
    count('4 prêmios');
    choose('from', '2024');
    count('2 prêmios de 4');
    choose('to', '2024');
    count('1 prêmio de 4');
    cy.get('#filter-from').should('be.visible');

    cy.contains('button', 'Limpar filtros').click();
    count('4 prêmios');
    cy.get('#filter-from').should('not.exist');
  });

  it('abre links antigos com só um dos limites', () => {
    visit('/premios?de=2024');
    count('2 prêmios de 4');
    cy.get('#filter-year').should('contain.text', 'Período');
    cy.get('#filter-from').should('contain.text', '2024');
    cy.get('#filter-to').should('contain.text', 'Qualquer');
  });

  it('acha a categoria sem acento', () => {
    visit();
    searchAndChoose('category', 'mencao', 'Menção Honrosa');
    count('1 prêmio de 4');
    cy.get('#filter-category').should('contain.text', 'Menção Honrosa');
  });

  it('acha a pessoa sem acento e junta grafias diferentes', () => {
    visit();
    searchAndChoose('person', 'ana souza', 'Ána Souza');
    count('2 prêmios de 4');
  });

  it('combina abrangência e concedente, e limpa ao escolher de novo', () => {
    visit();
    choose('scope', 'Internacional');
    count('2 prêmios de 4');
    searchAndChoose('grantor', 'sbes', 'SBES');
    count('1 prêmio de 4');
    cy.location('search').should('eq', '?abrangencia=internacional&concedente=SBES');

    choose('grantor', 'SBES');
    count('2 prêmios de 4');
  });

  it('ignora abrangência desconhecida na URL', () => {
    visit('/premios?abrangencia=lunar');
    count('4 prêmios');
    cy.get('#filter-scope').should('contain.text', 'Qualquer abrangência');
  });

  it('tem link na tela de login', () => {
    cy.intercept('GET', '**/api/public/awards', { data: awards });
    cy.visit('/login');
    cy.contains('a', 'Ver prêmios do programa').click();
    cy.location('pathname').should('eq', '/premios');
    count('4 prêmios');
  });

  it('tem link em "Meus Prêmios"', () => {
    cy.intercept('GET', '**/api/**', { data: [] });
    cy.intercept('GET', '**/api/user', { id: 1, name: 'Ana', type: 'professor', is_approved: true });
    cy.intercept('GET', '**/api/public/awards', { data: awards });
    cy.visit('/portal/awards', {
      onBeforeLoad: ({ localStorage }) => localStorage.setItem('auth-token', 'token-de-teste'),
    });
    cy.contains('h1', 'Meus Prêmios').should('be.visible');
    cy.contains('a', 'Ver prêmios do programa').click();
    cy.location('pathname').should('eq', '/premios');
    count('4 prêmios');
  });
});
