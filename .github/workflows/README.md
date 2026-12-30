# GitHub Actions Deployment

| Workflow | Runs | Purpose |
|---|---|---|
| `ci.yml` | Pull requests, or manually | Build, lint, type-check and tests |
| `deploy.yml` | Pushes to `main` or manual dispatch | Deploy this site to production |
| `mariadb.yml` | Called by the two above | Run the PHP tests on MariaDB |
| `deploy-event.yml` | Manually | Deploy the separate Event gallery (see the main [README](../../README.md#deploying-the-event-gallery)) |

The rest of this page covers `deploy.yml`.

## Setup

This workflow uses a GitHub Environment named `prod`, and deploys only when the `DEPLOY_ENABLED` variable is `true`. You will need to create this environment in your repository settings (`Settings > Environments > New environment`).

Once the `prod` environment is created, you need to configure the following secrets as **Environment secrets** within that environment:

1.  `SSH_HOST`: The hostname or IP address of the deployment server.
    -   Example: `your.server.com`

2.  `SSH_USERNAME`: The username for SSH login.
    -   Example: `your_user`

3.  `SSH_PRIVATE_KEY`: The private half of a dedicated Ed25519 deploy key.
    -   Generate: `ssh-keygen -t ed25519 -C "deploy@your-repo" -f deploy_key`
    -   Add the public key (`deploy_key.pub`) to `~/.ssh/authorized_keys` on the server.
    -   Paste the private key (`deploy_key`) as this secret.

4.  `SSH_KNOWN_HOSTS`: The pinned host key entry for the deployment host, in `~/.ssh/known_hosts` format. This enables `StrictHostKeyChecking=yes` so the deploy fails closed instead of trusting whatever host answers (MITM protection).
    -   Generate from a trusted machine: `ssh-keyscan -H your.server.com`
    -   The hostname in this output must exactly match `SSH_HOST`.

## Deployment Target

The workflow deploys the application to the `~/kath-laravel/` directory on the remote server. Make sure this directory exists and the specified SSH user has write permissions to it.

## Release an existing installation

JetBackup continuously protects the database and uploads on the host. It runs independently of CI. Actions does not check recovery points, use JetBackup credentials or create additional copies. If backup coverage is interrupted, turn off `DEPLOY_ENABLED` until recovery points are confirmed.

On a push to `main`, the production workflow tests that revision and compares its migration filenames with the live ledger before entering maintenance. Only the pending subset of reviewed files can run. If no migrations are pending, deployment skips the migration command. If the host is missing an unapproved migration or any pinned file changed, the release stops before maintenance.

1. Review every new migration for existing content and compatibility with the deployed schema. Add the checksum to the same PR using `sha256sum database/migrations/<filename>.php >> scripts/deploy/reviewed.sha256`. These are checksums of repository files. Never commit a production ledger, backup or server configuration.
2. Monitor **Deploy to Production** after merge. Releases are serialized. A stale revision, an existing maintenance state or a plan mismatch stops deployment. Review the reported names against the intended changes. The transferred files and ledger are checked again before any migration.
3. For a manual release or a reviewed exception, choose **Deploy to Production** on **main**. Enter the exact pending migration filenames in ascending order, separated by commas, without spaces or `.php` extensions. Use `none` for no migrations. This is a real release.
4. The workflow checks the homepage, blog and sitemap after reopening. If this last step fails, check public responses before trying another deployment. The application may already be live.

The release keeps runtime storage out of synchronization. It checks the transferred migration files against the selected revision, applies only approved files, rebuilds configuration, verifies the ledger and checks current address claims and a live historical redirect when one exists. It tests rendering without creating or renaming any real pages. It never reconfigures the webroot or other sites.

## Recover a failed release

- Check the last completed step, the private `storage/logs/deployment.log` and the maintenance state. A dropped connection can hide a successful operation. Keep logs and configuration private.
- Before maintenance, fix the reported precondition and start a fresh run. If the site was already paused, leave that pause in place until its owner has resolved the underlying work.
- After a partial transfer, keep the site paused. Restore a complete, schema-compatible code and dependency set from the recorded recovery point, or finish transferring the exact tested release. Preserve the environment, uploads, runtime storage, maintenance markers and webroot. Check the PHP handler and asset manifest.
- After a migration error, compare the ledger with the actual tables, columns and indexes. Some database engines commit individual schema changes before the migration is recorded. Reconcile partial changes with a reviewed forward repair or an authorized coordinated restore. Never automatically roll back migrations, blindly retry partial DDL or mark a migration complete to clear an error.
- Once the files and schema agree, use the configured server runtime to clear stale views and configuration, rebuild configuration and run `artisan release:verify`. Confirm the maintenance files are still present. Only reopen with `artisan up` after these checks pass, then check public responses. A new dispatch deliberately refuses to take over an existing pause.
