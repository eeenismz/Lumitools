# Memory

## Decisions
- 2026-12-04 Public repo, so personal game data stays out of git: the tracked character name comes from `CHARACTER_NAME` on the backend, mock data uses a fictional character, and a gitignored `.personal-denylist` makes the pre-commit hook block any staged line containing listed personal terms (gitleaks only finds secrets, not names).
- 2026-12-04 CI secret scan downloads the pinned gitleaks binary instead of using `gitleaks-action`, so no third-party action or license key is needed.

## Rejected Approaches

## Gotchas
- 2026-12-04 gitleaks ignores fake secrets that contain `EXAMPLE` or have low entropy (e.g. `abcd...0123`). To test the hook, use random high-entropy fakes or it looks like the scanner is broken.
