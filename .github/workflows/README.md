# GitHub Actions Deployment

| Workflow | Runs | Purpose |
|---|---|---|
| `ci.yml` | Pull requests, or manually | Build, lint, type-check and tests |
| `deploy.yml` | Manually | Deploy this site to production |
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

1. Check the latest restorable hosting backup for both the database and uploads. Record the recovery point privately. The confirmation is an operator check. The workflow does not create a new backup.
2. Review the migration files on the current main branch against the deployed migration ledger. Review the actual schema too if a previous release stopped midway. This workflow requires an installed production application with file-based maintenance, a working PHP 8.5 handler and an existing migration ledger.
3. In Actions, choose **Deploy to Production** on **main**. Confirm the backup. Enter pending migration filenames in ascending order, separated by commas, without spaces or `.php` extensions. Use `none` when there is no schema change. This is a real release even with `none`.
4. Monitor the job. Releases run one at a time. A stale commit, existing maintenance state or different pending list stops the workflow before transfer. On a mismatch, review the reported names against the intended changes before starting again.
5. After the job succeeds, verify the public homepage, blog, sitemap and an existing redirect in a browser. The automated check renders the application on the server before reopening. It cannot verify the public network path.

The release keeps runtime storage out of synchronization. It checks the transferred migration files against the selected revision, applies only approved files, rebuilds configuration, verifies the ledger and checks current address claims and a live historical redirect when one exists. It tests rendering without creating or renaming any real pages. It never reconfigures the webroot or other sites.

## Recover a failed release

- Check the last completed step, the private `storage/logs/deployment.log` and the maintenance state. A dropped connection can hide a successful operation. Keep logs and configuration private.
- Before maintenance, fix the reported precondition and start a fresh run. If the site was already paused, leave that pause in place until its owner has resolved the underlying work.
- After a partial transfer, keep the site paused. Restore a complete, schema-compatible code and dependency set from the recorded recovery point, or finish transferring the exact tested release. Preserve the environment, uploads, runtime storage, maintenance markers and webroot. Check the PHP handler and asset manifest.
- After a migration error, compare the ledger with the actual tables, columns and indexes. Some database engines commit individual schema changes before the migration is recorded. Reconcile partial changes with a reviewed forward repair or an authorized coordinated restore. Never automatically roll back migrations, blindly retry partial DDL or mark a migration complete to clear an error.
- Once the files and schema agree, use the configured server runtime to clear stale views and configuration, rebuild configuration and run `artisan release:verify`. Confirm the maintenance files are still present. Only reopen with `artisan up` after these checks pass, then check public responses. A new dispatch deliberately refuses to take over an existing pause.
