// A launch link opens the form on its own page. On the home page it sat below
// the hero and the demos, so the first launch button a visitor reached was for
// a demo and not for the project they were sent to test.
describe('The page a launch link opens', function () {
  beforeEach(function () {
    cy.intercept('GET', '**/simplytest/projects/autocomplete**', {
      fixture: 'launch_form/autocomplete_pathauto.json',
    });
    cy.intercept('GET', '**/simplytest/project/pathauto/versions', {
      fixture: 'launch_form/project_versions_pathauto.json',
    });
    cy.intercept('GET', '**/simplytest/core/compatible/pathauto/8.x-1.14', {
      fixture: 'launch_form/core_compat_with_prerelease.json',
    });
  });

  [
    { device: 'laptop', width: 1280, height: 720 },
    { device: 'phone', width: 390, height: 664 },
  ].forEach(({ device, width, height }) => {
    it(`shows the launch button without scrolling on a ${device}`, function () {
      cy.viewport(width, height);
      cy.visit('/configure', {
        qs: { project: 'pathauto', version: '8.x-1.14' },
      });

      cy.getByLabel('Module, theme or distribution').should(
        'have.value',
        'Pathauto',
      );
      cy.contains('button', 'Launch sandbox')
        .should('be.enabled')
        .then(([button]) => {
          expect(button.getBoundingClientRect().bottom).to.be.at.most(height);
        });
      cy.contains('button', 'Launch demo').should('not.exist');
    });
  });

  it('is where launch links to the home page end up', function () {
    cy.visit('/', { qs: { project: 'pathauto', version: '8.x-1.14' } });

    cy.location('pathname').should('eq', '/configure');
    cy.getByLabel('Module, theme or distribution').should(
      'have.value',
      'Pathauto',
    );
  });
});
