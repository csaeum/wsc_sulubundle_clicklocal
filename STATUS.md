# STATUS – WSC Sulu Schaufenster Bundle

> Beschreibt immer nur den **aktuellen Moment**. Geschichte steht in Git und in den Issues.
> Hintergrund: `Projekt.md`, Pipeline: `CICD-Actions.md`.

## Aktueller Stand — 2026-11-25

**Aktives Issue:** #10 und #11 (Projekt `SuluProjekt_Schaufenster`): automatisches Anlegen eines Mitglieds, Branch `feature/provisioner`.
**Erledigt:** Entity `Mitglied` mit Admin (#9), „Meine Organisation“ mit Rechte-Absicherung für Medien und Kategorien (PR #3, gemerged), `MitgliedProvisioner` (Ordner, Rolle, Rechte, Seite, Kontakt, Benutzer, Einladung in einer Transaktion) mit Befehl `schaufenster:mitglied:provision`. PR #4 gemerged. „Meine Seite“ (`MeineSeiteAdmin`: nur Inhalt, SEO und Excerpt der eigenen Seite; `MemberPageGuardListener`: URL, Template und Titel bleiben fest, kein Anlegen, Löschen oder Depublizieren), im Browser geprüft. Die Seiten-API liefert für Mitglieder `_member`, die Templates sperren damit Titel und URL im Formular. CS, PHPStan und 80 Tests grün, Ablauf im Projekt-DDEV geprüft (siehe `docs/entwurf-mitglieder.md`, Abschnitt 5). Admin-Formular „Mitglied anlegen“ mit Kontaktperson: legt Seite, Ordner, Rolle, Benutzer an und sendet die Einladung. Bei einem Fehler vor dem Anlegen wird der Datensatz wieder entfernt (Controller im DDEV geprüft, Klick im Admin noch offen). „Einladung erneut senden“ (Knopf im Mitglieder-Formular, an Benutzer ohne Login, neuer Link). Einrichtung in `docs/einrichtung-projekt.md`. CSV-Import (`schaufenster:mitglieder:import`, Trockenlauf mit Bericht, optional ohne Einladungen) und gesammelter Einladungsversand (`schaufenster:mitglieder:einladungen-senden`), im DDEV mit 3 Zeilen und 5 absichtlich fehlerhaften geprüft.
**Nächster Schritt:** PR „CSV-Import“ prüfen und mergen (Freigabe), dann Titel der Seite aus „Meine Organisation“ nachziehen, Entwurf statt Veröffentlichen bei Prüfpflicht, Teardown beim Löschen (#12), Kontaktformular je Mitglied (Milestone 4).
**Blocker / Offene Fragen:** Absenderadresse der Einladungsmail (Issue #34, SPF/DKIM), Domain und Elternseite je Installation.
**Stolperfallen:** Autowiring von Sulu-Diensten (Sammlungs-Manager, Benutzer-Manager, Zugriffs-Manager, Route-Repository, Token-Generator) klappt im Projekt nicht, sie sind in `services.yaml` explizit eingetragen. Das Anlegen einer Seite (`CreatePageMessage`) braucht eine vorhandene Elternseite. Listen-Spalten brauchen `<transformer type="number|bool|translation"/>` statt `type` an der Property, Feldtyp für Organisationen ist `single_account_selection`. Die Rolle eines Admins bekommt neue Security-Contexts erst, wenn sie im Admin ergänzt werden. Berechtigungen gelten je Sprache des Benutzers (API mit `locale=en`, wenn die Rolle `en` hat). Resource-Key der Medien-Sammlungs-ACL ist `media`, nicht `collections`. Routing des Bundles muss im Projekt unter `/admin/api` importiert werden (`config/routes/wsc_schaufenster.yaml`).

## Streng beachten (prüft kein Test)

- Quellcode nie im DDEV bearbeiten, nur per `rsync` spiegeln.
- Migrationen nie ohne ausdrückliche Bestätigung ausführen.
- Jede neue Quelldatei bekommt den AGPL-Header (PHP-CS-Fixer erzwingt ihn für PHP, Twig/JS/YAML prüft niemand).
