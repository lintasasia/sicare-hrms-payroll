## Description

Please include a summary of the changes made in this PR and provide any context necessary for the change.
Fixes # (issues)

## Affected Workspace Projects

- [ ] `packages/php-core` (`sicare/core`)
- [ ] `packages/shared-config`
- [ ] `apps/sicare` (`sicare/app` — Main Web Portal)
- [ ] `apps/api` (`sicare/api` — M2M API & Finance ERP Webhook Gateway)
- [ ] `apps/cli` (`sicare/cli` — CLI Console Runner)
- [ ] `infra/*` / `docker/*` / `.github/*`

## Type of change

Please tick any that are relevant to this PR and remove any that aren't.

- [ ] Bugfix (non-breaking change which resolves an issue)
- [ ] Feature (non-breaking change which adds functionality)
- [ ] Breaking Change (a change which would cause existing functionality to not work as expected)
- [ ] Refactor / Chore / Build / CI (non-functional structural or tooling update)
- [ ] Documentation (a change to documentation)

## Submission checklist

- [ ] I have performed a self-review of my changes
- [ ] I follow Conventional Commits (`feat`, `fix`, `chore`, `refactor`, `docs`, `test`, `build`, `ci`)
- [ ] I have updated the documentation where relevant
- [ ] My changes pass formatting, linting, and all PHPUnit suites (`pnpm format:check`, `pnpm exec oxlint --deny-warnings .`, `test:core`, `test:api`, `test:cli`, `test:sicare`)
