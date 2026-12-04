# Security

This is a public repository. No secret or personal data may ever be committed.

## Setting up secrets locally

1. Copy the template: `cp .env.example .env`
2. Fill in real values in `.env`. It is gitignored and stays on your machine / server.
3. Secrets are read by the **backend only**. The PWA (browser code) never contains a token,
   API key or private key. If the frontend needs a value, the backend serves only what is safe.
4. On the server, set the same variables by hand (never upload `.env` from the repo).

| Variable | Used for |
|---|---|
| `DATA_PROVIDER` | `mock` until the real sync is decided |
| `CHARACTER_NAME` | The tracked character (kept out of code) |
| `APP_ACCESS_TOKEN` | Single-user auth between PWA and backend |
| `SYNC_INGEST_TOKEN` | Scheduled sync job uploads |
| `VAPID_PUBLIC_KEY` / `VAPID_PRIVATE_KEY` / `VAPID_SUBJECT` | Web Push (private key server-side only) |
| `ANTHROPIC_API_KEY` | Digest summaries (later phase) |

## Secret scanning

- **Pre-commit (local):** install gitleaks (`brew install gitleaks`), then once per clone:
  `git config core.hooksPath .githooks`
  The hook blocks a commit if gitleaks finds a secret in staged changes.
- **Personal data (local):** create `.personal-denylist` (gitignored), one term per line
  (character name, account IDs, etc.). The hook blocks any staged line that contains one.
- **CI:** `.github/workflows/secret-scan.yml` runs gitleaks on every push and pull request.

## If a secret is committed

Deleting the file is **not enough**: it stays in git history and in any fork or clone.

1. Rotate it immediately (new token / key, revoke the old one).
2. Then remove it from history if needed.

## Reporting

Open a private security advisory on GitHub, or contact the repository owner directly.
