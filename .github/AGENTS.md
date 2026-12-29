# CI and release

Rules for workflows, release automation and Dependabot. They add to the repository's root `AGENTS.md`.

- Workflow: `.github/workflows/CI.yml`.
- PR CI runs the locked PHP 8.4/8.5 graph, with at most two test workers, using
  `composer test:offline`.
  This mode clears live account tokens, prevents unfaked Saloon requests and
  rejects missing fixtures instead of recording them. It covers existing unit,
  mocked-auth, architecture and endpoint-coverage contracts; it does not qualify
  live API behavior or PHP/Laravel combinations outside the current locked graph.
- PR jobs inherit a read-only token. Live tests retain their main-push path;
  only the main-push Release job receives the existing write permissions.
- Pushes to `main`:
  - `Test` job runs on PHP 8.4.
  - Runs `php vendor/bin/pest --colors=always -v --parallel --processes=6 --display-skipped`.
    The log lists every skipped live test with its reason, so give each skip a
    reason without account data.
  - Exposes same secret as `BEXIO_ACCESS_TOKEN` and `TEST_API_KEY`.
- Release automation installs `release-please@17.3.0` and runs
  `.github/scripts/release-please.js` with manifest config in
  `release-please-config.json` and `.release-please-manifest.json`.
  The wrapper patches only Release Please's merge-commit GraphQL query because
  the stock query that requests PR bodies/files fails for this repo. Keep
  commit-file backfilling through REST unless the exact release-please query is
  re-verified against GitHub.
  The config intentionally makes common conventional commit sections visible,
  including `docs` and `ci`, so release PR notes include all repo-maintenance
  commits made between releases.
  So a commit of any listed type, even `ci` or `chore` alone, opens or updates a
  release PR. Nothing is released until that PR is merged.
- Test job skipped for release commits containing `chore(main): release`.
- Dependabot updates Composer and GitHub Actions weekly via `.github/dependabot.yml`.
