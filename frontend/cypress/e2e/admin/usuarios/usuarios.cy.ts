// O login usa a API real; a lista e a gravação são simuladas para conferir o que a tela envia.
const usuario = (id: number, name: string, extra: object) => ({
  id,
  name,
  type: 'professor',
  email: `usuario${id}@ufba.br`,
  secondary_email: null,
  category: null,
  is_admin: false,
  is_approved: true,
  is_external: false,
  registration: null,
  siape: null,
  course_id: null,
  area_id: null,
  lattes_url: null,
  orcid: null,
  pq: false,
  is_senior: false,
  defended_at: null,
  admin_status: null,
  registration_requested_at: null,
  ...extra,
});

const usuarios = [
  usuario(101, 'Docente Sem Categoria', {}),
  usuario(102, 'Docente Colaborador', { category: 'colaborador' }),
  usuario(103, 'Discente Exemplo', { type: 'student' }),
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
  describe(`Edição de usuário (${nome})`, () => {
    const abrirEditor = (name: string) => {
      if (nome === 'desktop') cy.get(`button[title="Editar ${name}"]`).click();
      else cy.contains('[data-slot="card"]:visible', name).contains('button', 'Editar usuário').click();
      cy.get('[role="dialog"]').should('be.visible');
    };
    const escolher = (campo: string, opcao: string) => {
      cy.get(campo).click();
      cy.contains('[role="option"]', opcao).click();
    };
    const salvar = () => {
      // Sem rolar: o botão precisa estar sempre à vista.
      cy.contains('[role="dialog"] button', 'Salvar alterações').click({ scrollBehavior: false });
      return cy.wait('@salvar').its('request.body');
    };

    beforeEach(() => {
      cy.viewport(largura, altura);
      cy.intercept('GET', '**/api/admin/users?*', { data: usuarios, meta: { last_page: 1 } });
      cy.intercept('PUT', '**/api/admin/users/*', { data: usuarios[0] }).as('salvar');
      entrar();
      cy.visit('/admin/users');
    });

    it('mostra "Sem categoria" e não grava permanente sem escolha', () => {
      abrirEditor('Docente Sem Categoria');
      cy.get('#admin-user-category').should('contain.text', 'Sem categoria');
      salvar().should('not.have.property', 'category');
    });

    it('grava a categoria escolhida ao mudar discente para docente', () => {
      abrirEditor('Discente Exemplo');
      escolher('#admin-user-type', 'Docente');
      cy.get('#admin-user-category').should('contain.text', 'Sem categoria');
      escolher('#admin-user-category', 'Visitante');
      salvar().should('include', { type: 'professor', category: 'visitante' });
    });

    it('mantém a categoria gravada', () => {
      abrirEditor('Docente Colaborador');
      cy.get('#admin-user-category').should('contain.text', 'Colaborador');
      salvar().should('include', { category: 'colaborador' });
    });

    it('leva ao campo com erro em vez de falhar fora da tela', () => {
      abrirEditor('Docente Sem Categoria');
      escolher('#admin-user-type', 'Discente');
      cy.get('#admin-user-password').scrollIntoView();
      cy.contains('[role="dialog"] button', 'Salvar alterações').click({ scrollBehavior: false });
      cy.focused().should('have.id', 'admin-user-secondary-email');
      cy.contains('[role="alert"]', 'Informe um email alternativo válido.').should('be.visible');
    });
  });
});
