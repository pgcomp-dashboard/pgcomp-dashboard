const picker = 'button[role="combobox"]';
const search = 'input[placeholder="Buscar país…"]';
const testPassword = 'SenhaDeTeste123!';
const countries = [ 'Brasil', 'Canadá', 'Espanha', 'Japão', 'Moçambique', 'Portugal' ];
const catalogUrl = '**/api/public/nationalities';

function chooseCountry(query: string, country: string) {
  cy.contains('label', 'Nacionalidade').click();
  cy.get(search).type(query);
  cy.contains('[role="option"]', country).click();
}

function enterStudentRegistration() {
  cy.visit('/register');
  cy.contains('button', 'Discente de mestrado').click();
  cy.get('input[placeholder="Sua matrícula"]').type('20261222001');
  cy.get('input[placeholder="nome@ufba.br"]').type('aluna@ufba.br');
  cy.get('input[placeholder="voce@email.com"]').type('aluna@example.test');
}

function enterPassword() {
  cy.get('form input[type="password"]').eq(0).type(testPassword, { log: false });
  cy.get('form input[type="password"]').eq(1).type(testPassword, { log: false });
}

describe('Nacionalidade no cadastro e na edição', () => {
  beforeEach(() => {
    cy.intercept('GET', '**/api/**', { body: { data: [] } });
    cy.intercept('GET', catalogUrl, { data: countries }).as('catalog');
  });

  for (const [ role, type ] of [ [ 'Docente', 'professor' ], [ 'Administrador', 'admin' ] ]) {
    it(`envia o país selecionado no cadastro de ${role}`, () => {
      cy.intercept('POST', '**/api/register', { statusCode: 201, body: { nationality: 'Japão' } }).as('register');
      cy.visit('/register');
      cy.contains('button', role).click();
      cy.get(picker).should('contain.text', 'Brasil').click();
      cy.get('[role="option"]').then(($options) => {
        const names = $options.toArray().map((option) => option.textContent ?? '');
        expect(names).to.deep.equal(countries);
        expect(names[0]).to.equal('Brasil');
        expect(names.slice(1)).to.deep.equal(
          names.slice(1).sort((a, b) => a.localeCompare(b, 'pt-BR')),
        );
      });
      cy.get(search).type('Atlantida');
      cy.contains('Nenhum país encontrado.').should('be.visible');
      cy.get(search).clear().type('japao');
      cy.get('[role="option"]').should('have.length', 1).and('contain.text', 'Japão');
      cy.get(search).type('{enter}');
      cy.get(picker).should('contain.text', 'Japão').and('have.focus');
      cy.get('input[name="name"]').type('Pessoa de teste');
      cy.get('input[name="email"]').type('cadastro@example.test');
      enterPassword();
      cy.get('form button[type="submit"]').click();
      cy.wait('@register').its('request.body').should('include', { type, nationality: 'Japão' });
    });
  }

  it('reaproveita o catálogo da sessão ao buscar, trocar de formulário e recarregar', () => {
    cy.visit('/register');
    cy.contains('button', 'Docente').click();
    cy.get(picker).click();
    cy.wait('@catalog');
    cy.get(search).type('japao');
    cy.get('[role="option"]').should('have.length', 1).and('contain.text', 'Japão');
    cy.get(search).type('{esc}');
    cy.get(picker).click();
    cy.get('[role="option"]').first().should('contain.text', 'Brasil');
    cy.get(search).type('{esc}');
    cy.contains('button', 'Voltar').click();
    cy.contains('button', 'Administrador').click();
    cy.get(picker).click();
    cy.get('[role="option"]').should('have.length', countries.length);

    cy.reload();
    cy.contains('button', 'Docente').click();
    cy.get(picker).click();
    cy.get('[role="option"]').should('have.length', countries.length);
    cy.get('@catalog.all').should('have.length', 1);
  });

  it('mostra o carregamento e permite tentar de novo após falha na API', () => {
    cy.intercept(
      { method: 'GET', url: catalogUrl, times: 1 },
      { statusCode: 503, delay: 1200, body: { message: 'Indisponível.' } },
    ).as('catalogFailure');
    cy.visit('/register');
    cy.contains('button', 'Docente').click();
    cy.get(picker).click();
    cy.contains('[role="status"]', 'Carregando países…').should('be.visible');
    cy.wait('@catalogFailure');
    cy.contains('[role="alert"]', 'Não foi possível carregar os países.').should('be.visible');
    cy.contains('button', 'Tentar novamente').click();
    cy.wait('@catalog');
    cy.get('[role="option"]').first().should('contain.text', 'Brasil');
  });

  it('mostra uma falha de conexão e aguarda nova tentativa explícita ao reabrir', () => {
    cy.intercept(
      { method: 'GET', url: catalogUrl, times: 1 },
      { statusCode: 503, body: { message: 'Indisponível.' } },
    ).as('unreachableCatalog');
    cy.visit('/register');
    cy.window().then((win) => win.dispatchEvent(new win.Event('offline')));
    cy.contains('button', 'Docente').click();
    cy.get(picker).click();
    cy.wait('@unreachableCatalog');
    cy.contains('[role="alert"]', 'Não foi possível carregar os países.').should('be.visible');
    cy.get(search).type('{esc}');
    cy.get(picker).click();
    cy.window().then((win) => win.dispatchEvent(new win.Event('online')));
    cy.contains('button', 'Tentar novamente').should('be.visible');
    cy.get('@catalog.all').should('have.length', 0);
    cy.contains('button', 'Tentar novamente').click();
    cy.wait('@catalog');
    cy.get('[role="option"]').first().should('contain.text', 'Brasil');
  });

  it('mantém a seleção quando a matrícula ainda não está cadastrada', () => {
    cy.intercept('POST', '**/api/student-registration/request', {
      statusCode: 404,
      body: { message: 'Matrícula não encontrada.' },
    }).as('lookup');
    cy.intercept('GET', '**/api/student-registration/options', { advisors: [ { id: 1, name: 'Docente de teste' } ] });
    cy.intercept('POST', '**/api/student-registration', {
      statusCode: 422,
      body: { message: 'Resposta simulada.' },
    }).as('registerStudent');

    enterStudentRegistration();
    chooseCountry('portugal', 'Portugal');
    cy.contains('button', 'Continuar').click();
    cy.wait('@lookup').its('request.body.nationality').should('eq', 'Portugal');
    cy.get(picker).should('contain.text', 'Portugal');
    cy.get('input[placeholder="Seu nome"]').type('Discente de teste');
    cy.get('form select').select('Docente de teste');
    enterPassword();
    cy.contains('button', /^Cadastrar$/).click();
    cy.wait('@registerStudent').its('request.body.nationality').should('eq', 'Portugal');
  });

  for (const [ label, nationality, expected ] of [
    [ 'com o país do link', 'Moçambique', 'Moçambique' ],
    [ 'sem um país inválido do link', 'Atlantida', undefined ],
    [ 'sem o campo em um link legado', undefined, undefined ],
  ]) {
    it(`confirma a matrícula ${label}`, () => {
      cy.intercept('POST', '**/api/student-registration/confirm', {
        statusCode: 422,
        body: { message: 'Resposta simulada.' },
      }).as('confirm');
      const params = new URLSearchParams({
        token: 'token-de-teste',
        email: 'aluna@ufba.br',
        secondary_email: 'aluna@example.test',
        registration: '20261222001',
      });
      if (nationality) params.set('nationality', nationality);
      cy.visit(`/student-set-password?${params}`);
      enterPassword();
      cy.get('form button[type="submit"]').click();
      cy.wait('@confirm').its('request.body').should((body) => {
        if (expected) expect(body.nationality).to.equal(expected);
        else expect(body).not.to.have.property('nationality');
      });
      cy.get('@catalog.all').should('have.length', nationality ? 1 : 0);
    });
  }

  it('mantém o país do link ao recuperar a consulta na confirmação', () => {
    cy.intercept(
      { method: 'GET', url: catalogUrl, times: 1 },
      { statusCode: 503, body: { message: 'Indisponível.' } },
    ).as('catalogFailure');
    cy.intercept('POST', '**/api/student-registration/confirm', {
      statusCode: 422,
      body: { message: 'Resposta simulada.' },
    }).as('confirm');
    const params = new URLSearchParams({
      token: 'token-de-teste',
      email: 'aluna@ufba.br',
      secondary_email: 'aluna@example.test',
      registration: '20261222001',
      nationality: 'Moçambique',
    });
    cy.visit(`/student-set-password?${params}`);
    cy.wait('@catalogFailure');
    enterPassword();
    cy.contains('button', 'Confirmar cadastro').should('be.disabled');
    cy.get('@confirm.all').should('have.length', 0);
    cy.contains('button', 'Tentar novamente').click();
    cy.wait('@catalog');
    cy.contains('button', 'Confirmar cadastro').click();
    cy.wait('@confirm').its('request.body.nationality').should('eq', 'Moçambique');
  });

  it('reaproveita o catálogo após sair quando o armazenamento está indisponível', () => {
    cy.intercept('GET', '**/api/user', {
      id: 42,
      name: 'Docente de teste',
      email: 'docente@example.test',
      type: 'professor',
      is_approved: true,
      nationality: 'Portugal',
    });
    cy.intercept('POST', '**/api/logout', { statusCode: 204 });
    cy.viewport(1200, 800);
    cy.visit('/portal/profile', {
      onBeforeLoad(win) {
        win.localStorage.setItem('auth-token', 'token-de-teste');
        const session = win.sessionStorage;
        const setItem = win.Storage.prototype.setItem;
        cy.stub(win.Storage.prototype, 'setItem').callsFake(function (this: Storage, key: string, value: string) {
          if (this === session) throw new win.DOMException('Armazenamento indisponível', 'SecurityError');
          return setItem.call(this, key, value);
        });
      },
    });
    cy.get(picker).should('contain.text', 'Portugal').click();
    cy.wait('@catalog');
    cy.get('[role="option"]').should('have.length', countries.length);
    cy.get(search).type('{esc}');
    cy.contains('header button', 'Docente de teste').click();
    cy.contains('[role="menuitem"]', 'Sair da conta').click();
    cy.location('pathname').should('eq', '/login');
    cy.contains('a', 'Criar conta').click();
    cy.contains('button', 'Docente').click();
    cy.get(picker).click();
    cy.get('[role="option"]').should('have.length', countries.length);
    cy.get('@catalog.all').should('have.length', 1);
  });

  it('carrega o país do perfil e envia a alteração', () => {
    let user = {
      id: 42,
      name: 'Docente de teste',
      email: 'docente@example.test',
      type: 'professor',
      is_approved: true,
      nationality: 'Portugal',
    };
    cy.intercept('GET', '**/api/user', (request) => request.reply(user));
    cy.intercept('GET', '**/api/portal/admin-status', { body: { data: null } });
    cy.intercept('PUT', '**/api/portal/user', (request) => {
      user = { ...user, nationality: request.body.nationality };
      request.reply({ data: user });
    }).as('updateProfile');
    cy.visit('/portal/profile', {
      onBeforeLoad(win) {
        win.localStorage.setItem('auth-token', 'token-de-teste');
      },
    });
    cy.get(picker).should('contain.text', 'Portugal');
    chooseCountry('espanha', 'Espanha');
    cy.contains('button', /^Atualizar$/).click();
    cy.wait('@updateProfile').its('request.body.nationality').should('eq', 'Espanha');
    cy.reload();
    cy.get(picker).should('contain.text', 'Espanha');
  });

  it('edita o país no diálogo administrativo e mostra o valor de cada usuário', () => {
    const admin = {
      id: 1,
      name: 'Gerente de teste',
      email: 'gerente@example.test',
      type: 'manager',
      is_admin: true,
      is_approved: true,
    };
    const saved = { ...admin, id: 2, name: 'Usuário de Portugal', nationality: 'Portugal' };
    const legacy = { ...admin, id: 3, name: 'Usuário sem país', nationality: null };
    cy.intercept('GET', '**/api/user', admin);
    cy.intercept('GET', '**/api/admin/users?*', {
      data: [ saved, legacy ],
      meta: { current_page: 1, last_page: 1, per_page: 20, total: 2 },
    });
    cy.intercept('PUT', '**/api/admin/users/2', { data: { ...saved, nationality: 'Japão' } }).as('updateAdmin');

    cy.viewport(1200, 800);
    cy.visit('/admin/users', {
      onBeforeLoad(win) {
        win.localStorage.setItem('auth-token', 'token-de-teste');
      },
    });
    cy.get('button[title="Editar Usuário de Portugal"]').click();
    cy.get('#admin-user-nationality').should('contain.text', 'Portugal');
    chooseCountry('japao', 'Japão');
    cy.contains('button', 'Salvar alterações').click();
    cy.wait('@updateAdmin').its('request.body.nationality').should('eq', 'Japão');
    cy.get('button[title="Editar Usuário sem país"]').click();
    cy.get('#admin-user-nationality').should('contain.text', 'Selecione o país');
  });
});
