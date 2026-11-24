# STATUS – WSC Sulu Schaufenster Bundle

> Beschreibt immer nur den **aktuellen Moment**. Geschichte steht in Git und in den Issues.
> Hintergrund: `Projekt.md`, Pipeline: `CICD-Actions.md`.

## Aktueller Stand — 2026-11-24

**Aktives Issue:** noch keines (Repo gerade angelegt). Aufgaben des Gesamtprojekts: `Komplett-Projekte/SuluProjekt_Schaufenster`, Milestones 3, 5 und 6.
**Erledigt diese Sitzung:** Forgejo-Repo angelegt (privat), Grundgerüst mit CI, Lizenz, Konfiguration und leerer Bundle-Klasse lokal erstellt. Im Container `php:8.4-cli` geprüft: PHP-CS-Fixer, PHPStan Level 8 und PHPUnit grün. Noch nicht committet.
**Nächster Schritt:** Erster Commit auf `main` nach Rückfrage und Push, dann GitHub-Mirror (siehe `git.md`), danach CI-Lauf auf dem Forgejo-Runner prüfen und das Gerüst einmal im DDEV einbinden (`docs/setup.md`).
**Blocker / Offene Fragen:** Mirror-Token und GitHub-Repo stehen aus.
**Stolperfallen:** CI-Dateien stammen aus `wsc_sulubundle_walkeros`. Prüfsummen und Versionen dort und hier gemeinsam aktualisieren.

## Streng beachten (prüft kein Test)

- Quellcode nie im DDEV bearbeiten, nur per `rsync` spiegeln.
- Migrationen nie ohne ausdrückliche Bestätigung ausführen.
- Jede neue Quelldatei bekommt den AGPL-Header (PHP-CS-Fixer erzwingt ihn für PHP, Twig/JS/YAML prüft niemand).
