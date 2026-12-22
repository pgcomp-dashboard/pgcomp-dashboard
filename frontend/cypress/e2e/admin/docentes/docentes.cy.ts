// O login usa a API real; a lista e a gravação são simuladas para conferir o que a tela envia.
const docente = (id: number, name: string, extra: object) => ({
  id,
  name,
  type: 'professor',
  email: `docente${id}@ufba.br`,
  siape: 1000000 + id,
  category: null,
  lattes_url: null,
  orcid: null,
  is_admin: false,
  is_approved: true,
  is_external: false,
  pq: false,
  is_senior: false,
  ...extra,
});

const docentes = [
  docente(201, 'Docente Sem Orcid', {}),
  docente(202, 'Docente Com Zeros', { orcid: '0000-0000-0000-0000' }),
  docente(203, 'Docente Com Orcid', { orcid: '0000-0002-1825-0097' }),
  docente(204, 'Docente Sem Contato', { email: null, siape: null }),
  docente(205, 'Docente Permanente', { category: 'permanente' }),
];

// Aviso do navegador ao abrir os selects; não é erro da tela.
Cypress.on('uncaught:exception', (error) => !error.message.includes('ResizeObserver loop'));

// Uma sessão só: a API limita a 5 logins por minuto.
const entrar = () =>
  cy.session('coordenacao', () => {
    cy.login(Cypress.env('admin_email'), Cypress.env('admin_password'));
    cy.location('pathname').should('not.eq', '/login');
  });

const telas = [
  { nome: 'desktop', largura: 1440, altura: 900 },
  { nome: 'celular', largura: 390, altura: 664 },
];

telas.forEach(({ nome, largura, altura }) => {
  describe(`Edição de docente (${nome})`, () => {
    const abrir = (name: string) => {
      if (nome === 'desktop') cy.contains('tr', name).find('button[title="Editar"]').click();
      else cy.contains('[data-slot="card"]:visible', name).contains('button', 'Detalhes').click();
      cy.get('[role="dialog"]').should('be.visible');
    };
    // Sem rolar: o botão precisa estar sempre à vista.
    const clicarSalvar = () =>
      cy.contains('[role="dialog"] button', 'Salvar alterações').click({ scrollBehavior: false });
    const salvar = () => {
      clicarSalvar();
      return cy.wait('@salvar').its('request.body');
    };

    beforeEach(() => {
      cy.viewport(largura, altura);
      cy.intercept('GET', '**/api/admin/professors?*', { data: docentes });
      cy.intercept('PUT', '**/api/admin/professors/*', { data: docentes[0] }).as('salvar');
      entrar();
      cy.visit('/admin/professors');
      // A tela abre em "Permanente"; o filtro também acha quem está sem categoria.
      cy.contains('[role="combobox"]', 'Permanente').click();
      cy.contains('[role="option"]', 'Sem categoria').click();
      cy.contains('Docente Permanente').should('not.exist');
    });

    ['Docente Sem Orcid', 'Docente Com Zeros'].forEach((name) => {
      it(`não mostra nem grava zeros como ORCID (${name})`, () => {
        abrir(name);
        cy.get('#orcid').should('have.value', '');
        salvar().should((body) => {
          expect(body.orcid).to.eq('');
          expect(body).not.to.have.property('category');
        });
      });
    });

    it('mantém o ORCID gravado e permite apagar', () => {
      abrir('Docente Com Orcid');
      cy.get('#orcid').should('have.value', '0000-0002-1825-0097');
      salvar().its('orcid').should('eq', '0000-0002-1825-0097');
      abrir('Docente Com Orcid');
      cy.get('#orcid').clear();
      salvar().its('orcid').should('eq', '');
    });

    it('salva docente sem e-mail e sem SIAPE', () => {
      abrir('Docente Sem Contato');
      salvar().should((body) => {
        expect(body).not.to.have.property('email');
        expect(body).not.to.have.property('siape');
      });
    });

    it('mostra o erro no campo e não finge que apagou o e-mail', () => {
      abrir('Docente Sem Orcid');
      cy.get('#email').clear();
      cy.get('#is_external').scrollIntoView();
      clicarSalvar();
      cy.focused().should('have.id', 'email');
      cy.contains('[role="alert"]', 'O e-mail não pode ficar vazio').should('be.visible');
    });
  });
});
