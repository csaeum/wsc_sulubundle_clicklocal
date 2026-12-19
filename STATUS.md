# STATUS – WSC Sulu Schaufenster Bundle

> Beschreibt immer nur den **aktuellen Moment**. Geschichte steht in Git und in den Issues.
> Hintergrund: `Projekt.md`, Pipeline: `CICD-Actions.md`.

## Aktueller Stand — 2026-12-19

**Umbenennung (beschlossen 2026-12-19, Projekt-Issue #87):** Das Bundle heißt künftig `wsc_sulubundle_clicklocal`, das Projekt ClickLocal. Der Zeitpunkt steht noch nicht fest. Bis dahin sagen neue Texte (Doku, Mails, Admin-Texte) ClickLocal, Code, Namespace `WSC\SuluSchaufenster`, Paketname, Tabellen `wsc_schaufenster_*`, Security-Kontexte und Befehle bleiben unverändert. Nicht einzeln umbenennen.
**Stand auf der Stage (2026-12-19):** Release `v2026-12-4` registriert die Admin-Seiten „Einstellungen“ und „Meine Anfragen“ (vorher Spinner ohne Ende, Test `AdminResourcesTest` sichert das). Mitglied anlegen, Einladungsmail und Slides auf dem Monitor sind dort geprüft. Offen: Cron per URL für die Befehle (#86, KAS ruft nur URLs auf), Mail-Texte im Admin (#84), Unterordner der Mitglieder (#85). Die Parameter `members_parent_page_uuid` und `mail_sender` sind Pflicht, siehe `docs/einrichtung-projekt.md` Abschnitt 1.
**Monitor-Status (#39):** Spalte „Status“ in der Monitor-Liste (`Service/MonitorStatus`: online, offline seit X nach 35 Min. ohne Abruf, noch nie gemeldet, pausiert), im Projekt-Admin geprüft. Nach dem Einbinden neben `bin/console` auch `bin/adminconsole cache:clear` ausführen, sonst zeigt die Spalte Übersetzungsschlüssel.
**Mail bei Monitor-Ausfall (#39, Haken 3):** Branch `feature/monitor-ausfall-mail`, Befehl `schaufenster:monitore:ausfall-melden` (Cron alle 15 Minuten), neue Migration `Version20261215120000` (nur im DDEV ausgeführt, live nicht bestätigt). Siehe `docs/einrichtung-projekt.md` Abschnitt 24.
**Lange Playlists (#75):** Die Slideshow merkt sich vor dem Neuladen die nächste Slide im `localStorage` und macht dort weiter, damit auch bei Durchläufen über 30 Minuten alle Slides laufen (`docs/einrichtung-projekt.md` Abschnitt 16). Im Projekt-DDEV mit 400 Slides (im Zeitraffer) und mit gesperrtem Speicher geprüft, nicht auf einem echten Raspberry Pi.
**Umzug (2026-12-14):** Das Repo liegt jetzt auf der neuen Forgejo-Instanz (`Sulu-Bundles/wsc_sulubundle_schaufenster`) mit frischer
Historie. Am 2026-12-15 wurde die alte Historie samt 19 Tags (`v2026-11-1` bis `v2026-11-20`) per Merge (`--allow-unrelated-histories`) wieder angeschlossen, alte PRs und Issues bleiben auf der alten Instanz. Push-Mirror nach GitHub und Dependabot alerts richtet Christian ein. Dieses Repo hatte keine eigenen
Issues: Die Issues (#9, #10, #11, #20, #24, #25, #34, #39 bis #42 und weitere) gehören zum Projekt-Repo `Komplett-Projekte/SuluProjekt_Schaufenster`
und sind **Nummern der alten Instanz**; das Projekt-Repo ist noch nicht umgezogen.
**Stand des Codes auf `main`:** alle Branches des alten Standes sind gemergt: Entity `Mitglied` mit Admin, „Meine Organisation“ und „Meine Seite“,
`MitgliedProvisioner` (Befehl `schaufenster:mitglied:provision`), Admin-Formular „Mitglied anlegen“, Kontaktformular je Mitglied, „Meine Anfragen“,
Monitor, Slide/SlideMonitor, Kontingente, Playlist und Bildformate, Slide-Verwaltung für Mitglieder, Slideshow samt Heartbeat, Vorschau, Upload-Bedingungen,
Admin-Slides, Zeitsteuerung, Zähler offener Prüfungen und Sammel-Mail. Einzelheiten: `docs/`, `Projekt.md`.
**Nächster Schritt:** Erst Christians Tests, dann der erste Release-Tag nur auf ausdrückliche Anforderung (Format `vJJJJ-MM-X`, letzter Tag `v2026-11-20`). Danach weiter am Projekt-Repo (Milestone 6, Freigabe) und dessen Umzug.
**Blocker / Offene Fragen:** Absenderadresse der Einladungsmail (Projekt-Issue #34, SPF/DKIM), Domain und Elternseite je Installation. Die Oberfläche
„Meine Anfragen“ ist noch nicht als Mitglied im Browser gesehen. Im Projekt muss die Slideshow-Route eingebunden werden (siehe Abschnitt 16 der Einrichtung).
**Stolperfallen:** Autowiring von Sulu-Diensten (Sammlungs-Manager, Benutzer-Manager, Zugriffs-Manager, Route-Repository, Token-Generator) klappt im Projekt nicht, sie sind in `services.yaml` explizit eingetragen. Das Anlegen einer Seite (`CreatePageMessage`) braucht eine vorhandene Elternseite. Listen-Spalten brauchen `<transformer type="number|bool|translation"/>` statt `type` an der Property, Feldtyp für Organisationen ist `single_account_selection`. Die Rolle eines Admins bekommt neue Security-Contexts erst, wenn sie im Admin ergänzt werden. Berechtigungen gelten je Sprache des Benutzers (API mit `locale=en`, wenn die Rolle `en` hat). Resource-Key der Medien-Sammlungs-ACL ist `media`, nicht `collections`. Routing des Bundles muss im Projekt unter `/admin/api` importiert werden (`config/routes/wsc_schaufenster.yaml`).

## Streng beachten (prüft kein Test)

- Quellcode nie im DDEV bearbeiten, nur per `rsync` spiegeln.
- Migrationen nie ohne ausdrückliche Bestätigung ausführen.
- Jede neue Quelldatei bekommt den AGPL-Header (PHP-CS-Fixer erzwingt ihn für PHP, Twig/JS/YAML prüft niemand).
