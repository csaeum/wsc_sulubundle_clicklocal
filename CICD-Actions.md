# CI/CD – WSC Sulu Schaufenster Bundle

Zwei Stufen nach `git.md`. Die Dateien stammen aus `wsc_sulubundle_walkeros`; die ausführliche Beschreibung der Werkzeuge, Prüfsummen und Design-Entscheidungen steht dort in `CICD-Actions.md`. Updates der Werkzeug-Versionen in allen eigenen Bundles gemeinsam machen.

| Stufe | Wo | Datei | Wann |
|---|---|---|---|
| 1 | Forgejo (self-hosted Runner) | `.forgejo/workflows/ci.yml` | jeder Push und Tags `v*` |
| 2 | GitHub (Push-Mirror) | `.github/workflows/release.yml` | nur Tags `v*` |

## Stufe 1: Forgejo-Jobs

| Job | Zweck |
|---|---|
| `php` | `composer audit`, PHP-CS-Fixer (`@PSR12` und AGPL-Header), PHPStan Level 8, PHPUnit |
| `sicherheit` | Gitleaks (komplette Historie), Trivy, Semgrep |
| `build-release` | nur bei Tags `v*` und grünen Gates: Paket per `git archive`, Forgejo-Release mit ZIP |

## Regeln

- Feste Werkzeug-Versionen, Binärdateien gegen fest eingetragene SHA256-Prüfsumme geprüft, Versionen mindestens zwei Wochen alt.
- Keine externen Actions in Stufe 1, Checkout per `git`.
- Fehlalarme nur gezielt und mit Begründung ausnehmen (`.trivyignore`, `# nosemgrep: <regel-id>`).
- Nach Änderungen an der Pipeline lokal 1:1 nachstellen und einmal absichtlich rot testen (Wegwerf-Branch).

## Stufe 2: GitHub

CodeQL (Actions und JavaScript) nur bei öffentlichem Repo, sonst übersprungen. Dependabot-Alerts aktiviert Christian einmalig in den Repo-Einstellungen. Dependabot-PRs sind nur Hinweise, Updates werden in Forgejo umgesetzt.

## Stand

Pipeline aus dem WalkerOS-Bundle übernommen, **noch nicht auf dem Runner gelaufen**.
