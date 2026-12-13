# Pre-publication audit

- Date: 2026-12-13
- Commit: `e385bca` (`e385bcafca0e82192f4d0edb95e0be07ee4cdbe0`)
- Working tree: clean
- Tracked files: 153

The goal was to check that publishing this checkout does not disclose secrets, environment
files or personal data. Commands are listed with their real output.

## Environment files

```text
$ git ls-files | grep -E '(^|/)\.env'
.env.example
$ git log --all --oneline -- .env | wc -l
0
$ git check-ignore -v .env
.gitignore:21:/.env	.env
```

Only `.env.example` is tracked. It contains placeholders (`replace-with-a-random-string`,
`local-dev-key`) and no real provider key. `.env` is ignored and was never committed.

## Secret scan

```text
$ git grep -nIE 'gho_[A-Za-z0-9]{20,}|ghp_[A-Za-z0-9]{20,}|github_pat_[A-Za-z0-9_]{20,}|sk-[A-Za-z0-9]{20,}|AKIA[0-9A-Z]{16}|BEGIN [A-Z ]*PRIVATE KEY'
(no output)
$ git log -p --all | grep -nE '<same pattern>' | head -20
(no output)
```

No token, API key or private key is in the tracked files or in any commit. Values that look like
credentials in the history are explicit CI placeholders (`ci-not-a-secret`, `ci-api-key`,
`local-dev-key`, the `app` database password for the local Compose service).

## Personal data in the tracked tree

```text
$ git grep -nIe '/home/' -e '/Users/' -e 'C:\Users'
(no output)
$ git grep -nIE '\+216|\b[0-9]{2}[ .-][0-9]{3}[ .-][0-9]{3}[ .-][0-9]{2}\b' -- . ':!composer.lock' ':!vendor'
(no output)
$ git grep -nIE '[A-Za-z0-9._%+-]+@[A-Za-z0-9.-]+\.[A-Za-z]{2,}' -- . ':!composer.lock' ':!vendor'
(no output)
```

The evidence files name the Linux kernel, Docker, PHP, Symfony and PostgreSQL versions, the CPU
model and the model digest. Those describe the measurement machine, not a person. The owner's
name appears in this README, the PRD and the license, where it is intended.

Four evidence files originally contained the absolute checkout path. They now use `<project>`,
with a note in each file, and the Ollama setup file no longer prints the result of a sudo
authentication check. No measured value was changed.

The remaining `sudo` lines in the README and the Ollama evidence are setup instructions for the
reader (writing a systemd override for Ollama); they contain no password and no credential.

## Author identity

```text
$ git log --format='%an <%ae>' | sort -u
Achraf-Rejouan <Achraf-Rejouan@users.noreply.github.com>
$ git log --format='%cn <%ce>' | sort -u
Achraf-Rejouan <Achraf-Rejouan@users.noreply.github.com>
```

Every commit uses the GitHub noreply address, for both author and committer.

## Repository history note

Earlier commits contain the pre-sanitization versions of the evidence files: the absolute
checkout path (19 lines) and the `sudo -n true` / `sudo_exit=0` pair (2 lines). No credential,
key, password, personal email, phone number or `.env` was ever committed. The history was left
intact because 44 commits are cited by hash as measurement provenance in `docs/evidence/`;
rewriting them would invalidate those references. The residual strings reveal the local account
name, which matches the public GitHub handle, and that the local machine allowed passwordless
sudo; neither grants access to anything in the repository.

## Branch

The default branch was renamed from `master` to `main` before the first push:

```text
$ git branch -M main
$ git branch --show-current
main
```

## Outcome

No unresolved secret or personal-data disclosure was found in the tracked tree, so the repository
was created public. The first GitHub Actions run is recorded in
[`ci-first-run.md`](ci-first-run.md).
