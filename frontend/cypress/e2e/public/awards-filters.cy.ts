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

/** Abre a página com sessão; com `ready`, a resposta de `/api/user` só sai quando ele resolve. */
const visitLoggedIn = (path: string, ready?: Promise<void>) => {
  cy.intercept('GET', '**/api/**', { data: [] });
  cy.intercept('GET', '**/api/user', async (req) => {
    await ready;
    req.reply({ id: 1, name: 'Ana', type: 'professor', is_approved: true });
  });
  cy.intercept('GET', '**/api/public/awards', { data: awards });
  cy.visit(path, {
    onBeforeLoad: ({ localStorage }) => localStorage.setItem('auth-token', 'token-de-teste'),
  });
};

describe('Filtros da página pública de prêmios', { viewportWidth: 1280 }, () => {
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

  [ 'lunar', 'toString' ].forEach((value) => {
    it(`ignora abrangência desconhecida na URL: ${value}`, () => {
      visit(`/premios?abrangencia=${value}`);
      count('4 prêmios');
      cy.get('#filter-scope').should('contain.text', 'Qualquer abrangência');
    });
  });

  it('não deixa escolher um período invertido', () => {
    visit('/premios?de=2024&ate=2025');
    cy.get('#filter-to').click();
    cy.contains('[role="option"]', '2023').should('have.attr', 'aria-disabled', 'true');
    cy.contains('[role="option"]', '2024').should('not.have.attr', 'aria-disabled');
    cy.get('body').type('{esc}');

    choose('to', '2024');
    cy.get('#filter-from').click();
    cy.contains('[role="option"]', '2025').should('have.attr', 'aria-disabled', 'true');
    cy.contains('[role="option"]', '2023').should('not.have.attr', 'aria-disabled');
    cy.contains('[role="option"]', 'Qualquer').should('not.have.attr', 'aria-disabled');
  });

  it('põe em ordem o período invertido que vem no link', () => {
    visit('/premios?de=2025&ate=2024');
    count('2 prêmios de 4');
    cy.get('#filter-from').should('contain.text', '2024');
    cy.get('#filter-to').should('contain.text', '2025');

    choose('from', '2023');
    cy.location('search').should('eq', '?de=2023&ate=2025');
  });

  it('ignora ano que não é um ano', () => {
    visit('/premios?de=abc&ate=20');
    count('4 prêmios');
    cy.get('#filter-year').should('contain.text', 'Qualquer ano');
  });

  it('mostra o ano do link mesmo sem prêmio nele', () => {
    visit('/premios?de=1999&ate=1999');
    count('0 prêmios de 4');
    cy.get('#filter-year').should('contain.text', '1999');
  });

  it('busca só pelo nome, não pelo tipo da pessoa', () => {
    visit();
    cy.get('#filter-person').click();
    cy.get('[cmdk-input]').type('student');
    cy.contains('Ninguém com esse nome entre os premiados.').should('be.visible');
    cy.get('[cmdk-input]').clear();
    cy.get('[cmdk-input]').type('souza ana');
    cy.get('[role="option"]').should('have.length', 1).and('contain.text', 'Ána Souza');
  });

  it('mostra o filtro do link que não existe mais na lista', () => {
    visit('/premios?categoria=Extinta&concedente=Antigo&pessoa=student:fulano');
    count('0 prêmios de 4');
    cy.get('#filter-category').should('contain.text', 'Extinta');
    cy.get('#filter-grantor').should('contain.text', 'Antigo');
    cy.get('#filter-person').should('contain.text', 'Pessoa não encontrada');
  });

  it('volta à primeira página ao filtrar', () => {
    const many = Array.from({ length: 12 }, (_, i) =>
      award(i + 1, i === 0 ? 2020 : 2024, 'SBES', 'Best paper', 'national', [ [ 'Carla Mendes', 'professor' ] ]));
    cy.intercept('GET', '**/api/public/awards', { data: many }).as('awards');
    cy.visit('/premios');
    cy.wait('@awards');
    cy.contains('button', 'Próxima').click();
    cy.get('[aria-label="Ir para a página"]').should('have.text', '2');
    choose('year', '2020');
    count('1 prêmio de 12');
    cy.contains('td', 'Prêmio 1').should('be.visible');
  });

  it('mostra só o essencial na tabela e o resto nos detalhes', () => {
    visit();
    cy.contains('th', 'Descrição').should('not.exist');
    cy.contains('td', 'Google').click();
    cy.get('[role="dialog"]').should('contain.text', 'Prêmio 2')
      .and('contain.text', 'Descrição do prêmio 2.')
      .and('contain.text', 'Evento')
      .and('contain.text', 'Carla Mendes')
      .and('not.contain.text', 'Link');
    cy.get('body').type('{esc}');
    cy.get('[role="dialog"]').should('not.exist');
  });

  it('abre os detalhes pelo botão do prêmio e devolve o foco a ele', () => {
    visit();
    cy.contains('button', 'Prêmio 3').focus();
    cy.focused().click();
    cy.get('[role="dialog"]').should('contain.text', 'Não informado');
    cy.contains('[role="dialog"] button', 'Close').click();
    cy.focused().should('have.text', 'Prêmio 3');
  });

  it('mostra a tabela a partir de 768 px', () => {
    cy.viewport(768, 900);
    visit();
    cy.contains('td', 'Google').should('be.visible');
  });

  it('abre os detalhes pelo cartão no celular', () => {
    cy.viewport(390, 800);
    visit();
    cy.contains('button:visible', 'Ver detalhes').click();
    cy.get('[role="dialog"]').should('contain.text', 'Descrição do prêmio 1.');
  });

  it('tem link na tela de login', () => {
    cy.intercept('GET', '**/api/public/awards', { data: awards });
    cy.visit('/login');
    cy.contains('a', 'Ver prêmios do programa').click();
    cy.location('pathname').should('eq', '/premios');
    count('4 prêmios');
  });

  it('não tem link em "Meus Prêmios"', () => {
    visitLoggedIn('/portal/awards');
    cy.contains('h1', 'Meus Prêmios').should('be.visible');
    cy.contains('button', 'Importar do Lattes').should('be.visible');
    cy.get('a[href^="/premios"]').should('not.exist');
  });
});

describe('Cabeçalho das páginas públicas', { viewportWidth: 1280 }, () => {
  it('mostra "Entrar" a quem não tem sessão', () => {
    visit();
    cy.contains('header a', 'Entrar').should('have.attr', 'href', '/login');
    cy.contains('header a', 'Voltar ao portal').should('not.exist');
  });

  [ '/premios', '/internacionalizacao' ].forEach((path) => {
    it(`mostra "Voltar ao portal" a quem tem sessão em ${path}`, () => {
      visitLoggedIn(path);
      cy.contains('header a', 'Voltar ao portal').should('be.visible');
      cy.contains('header a', 'Entrar').should('not.exist');
      cy.contains('header a', 'Voltar ao portal').click();
      cy.location('pathname').should('eq', '/');
    });
  });

  it('não mostra "Entrar" enquanto a sessão carrega', () => {
    let release: () => void;
    const released = new Promise<void>((resolve) => {
      release = resolve;
    });
    visitLoggedIn('/premios', released);
    count('4 prêmios');
    cy.contains('header a', 'Entrar').should('not.exist');
    cy.contains('header a', 'Voltar ao portal').should('not.exist').then(() => release());
    cy.contains('header a', 'Voltar ao portal').should('be.visible');
  });
});
