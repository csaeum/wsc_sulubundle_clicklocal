# STATUS – WSC Sulu Schaufenster Bundle

> Beschreibt immer nur den **aktuellen Moment**. Geschichte steht in Git und in den Issues.
> Hintergrund: `Projekt.md`, Pipeline: `CICD-Actions.md`.

## Aktueller Stand — 2026-11-25

**Aktives Issue:** #9 (Projekt `SuluProjekt_Schaufenster`): Entity `Mitglied` mit Admin-Ansicht, Branch `feature/mitglied-entity`.
**Erledigt diese Sitzung:** Entwurf `docs/entwurf-mitglieder.md` (PR #1). Entity, Status-Enum, Eingabe-Validierung, Doctrine-Mapping, Migration (Datei), Admin-Klasse mit Liste/Formular, REST-Controller, Routing, Übersetzungen, Tests. CS, PHPStan Level 8, PHPUnit (14 Tests) und `doctrine:schema:validate` im DDEV grün. Migration im DDEV ausgeführt, Liste, Anlegen, Bearbeiten und Löschen im Admin im Browser geprüft.
**Nächster Schritt:** PR #2 nach grüner CI mergen (Freigabe), dann Entscheidung zur Medienauswahl und #11 (Rechte).
**Blocker / Offene Fragen:** Medienauswahl für Mitglieder (siehe PR #1, Abschnitt Rechte): Sulu-ACL zeigt fremde Sammlungen nur mit je einem Verbots-Eintrag je Mitglied-Rolle.
**Stolperfallen:** Listen-Spalten brauchen `<transformer type="number|bool|translation"/>` statt `type` an der Property, Feldtyp für Organisationen ist `single_account_selection`. Die Rolle eines Admins bekommt neue Security-Contexts erst, wenn sie im Admin ergänzt werden. Berechtigungen gelten je Sprache des Benutzers (API mit `locale=en`, wenn die Rolle `en` hat). Resource-Key der Medien-Sammlungs-ACL ist `media`, nicht `collections`. Routing des Bundles muss im Projekt unter `/admin/api` importiert werden (`config/routes/wsc_schaufenster.yaml`).

## Streng beachten (prüft kein Test)

- Quellcode nie im DDEV bearbeiten, nur per `rsync` spiegeln.
- Migrationen nie ohne ausdrückliche Bestätigung ausführen.
- Jede neue Quelldatei bekommt den AGPL-Header (PHP-CS-Fixer erzwingt ihn für PHP, Twig/JS/YAML prüft niemand).
