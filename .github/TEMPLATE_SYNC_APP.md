# Template synchronization with GitHub App

Alternatively, you can configure a GitHub App to handle workflow permissions. This method offers a more integrated and secure approach compared to using a Personal Access Token (PAT).

For a detailed guide on how to set up a GitHub App and configure the necessary permissions, refer to the **[Autorelease action documentation](https://github.com/VilnaCRM-Org/php-service-template/blob/main/.github/AUTORELEASE.md)**.

## Overview

By configuring a GitHub App, you can automate repository synchronization while ensuring secure handling of repository permissions without manual token management.

### Steps Overview

1. **GitHub App Configuration**:

   - Create and configure the GitHub App with the required permissions (`Administration`, `Contents`, `Issues`, `Metadata`, `Pull Requests`, and `Workflows`).

2. **Environment Secrets**:

   - Create the environment `org-deploy-app`, limited to the `main` branch, and configure the secrets for the private key and App ID there. Never store them as repository or organisation secrets.

3. **Branch Protection Rules**:
   - Set branch protection rules to allow force pushing by the GitHub App.

### GitHub Action Configuration

Below is an example of a GitHub action using the GitHub App for repository synchronization:

```yaml
name: Template Sync

on:
  schedule:
    - cron: '0 9 * * MON'
  workflow_dispatch:

jobs:
  repo-sync:
    runs-on: ubuntu-latest
    environment: org-deploy-app # holds the App secrets, main branch only

    steps:
      - name: Generate token to read from source repo
        id: generate_token
        uses: actions/create-github-app-token@1b10c78c7865c340bc4f6099eb2f838309f1e8c3 # v3.1.1
        with:
          app-id: ${{ secrets.<GITHUB_APP_ID> }}
          private-key: ${{ secrets.<GITHUB_APP_PRIVATE_KEY> }}
          # Only what a sync needs: the branch, its pull request with a label, and changed workflow files.
          permission-contents: write
          permission-issues: write
          permission-pull-requests: write
          permission-workflows: write

      - name: Checkout
        uses: actions/checkout@v4
        with:
          token: ${{ steps.generate_token.outputs.token }}
          persist-credentials: false

      - name: actions-template-sync
        uses: AndreasAugustin/actions-template-sync@v2
        with:
          # The push and the pull request use the token of the target, which defaults to the token of the job.
          source_gh_token: ${{ steps.generate_token.outputs.token }}
          target_gh_token: ${{ steps.generate_token.outputs.token }}
          source_repo_path: <owner/repo>
          upstream_branch: <target_branch> # defaults to main
          pr_labels: <label1>,<label2>[,...] # optional, no default
```
