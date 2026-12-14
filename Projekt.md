# Projekt: WSC Sulu Schaufenster Bundle

**Repository:** `Sulu-Bundles/wsc_sulubundle_schaufenster` (Forgejo)
**Composer-Paket:** `wsc/sulu-schaufenster-bundle`
**Namespace:** `WSC\SuluSchaufenster`, Bundle-Klasse `WSCSuluSchaufensterBundle`
**Autor:** Christian Säum – Christian.Saeum@Web-SEO-Consulting.eu
**Lizenz:** AGPL-3.0-or-later (GNU Affero General Public License v3)
**Gesamtprojekt:** `Komplett-Projekte/SuluProjekt_Schaufenster` (Anforderungen, Milestones und Issues stehen dort)

---

## Zweck

Sulu-3-Bundle für Vereine, Werbegemeinschaften und Institutionen. Es liefert, was das Projekt „Schaufenster“ über das Theme hinaus braucht:

- Entity `Mitglied` mit Admin-Ansicht, automatischem Anlegen von Seite, User, Rolle und Kontaktformular, Deaktivieren und Löschkaskade
- Entities `Monitor`, `Slide`, `SlideMonitor` mit Admin-Ansicht, Kontingenten (X Uploads je Mitglied, Y veröffentlichte Slides je Mitglied und Monitor)
- Admin-Slides ohne Mitglied und ohne X/Y-Grenzen
- Freigabe-Workflow für Slides und Mitglieder-Seiten (`entwurf` → `zur_pruefung` → `freigegeben` / `abgelehnt`), Protokoll
- Benachrichtigung der Admins per E-Mail und im Sulu-Admin
- Monitor-Frontend: Host-Route `monitorX.domain.de`, Vollbild-Slideshow, Offline-Verhalten, Heartbeat
- Zeitsteuerung der Slides über das Automation-Bundle bzw. Cron

Das Bundle bringt **keine Seiten-Templates und kein Theme** mit. Die gehören dem Projekt und dem Theme-Bundle. Zusatz-Blöcke, die allgemein brauchbar sind, kommen nach `wsc_sulubundle_tailwindthemeextrablocks`.

## Entscheidungen

- Eigenes Bundle statt Code im Projekt, weil jeder Verein eine eigene Installation bekommt und der Code gemeinsam gepflegt wird.
- Hosting per SSH auf Shared Hosting (Küps: All-Inkl): keine dauerhaften Prozesse, Messenger bleibt `sync`, kein Varnish.
- Monitor-Adressen über eine Symfony-Route mit Host-Bedingung im Bundle, nicht über die statische Webspace-Konfiguration von Sulu.

## Eckdaten

| Merkmal | Wert |
|---|---|
| PHP | >= 8.4 |
| Sulu | ^3.0 |
| Code-Stil | PHP-CS-Fixer (`@PSR12` und AGPL-Header), PHPStan Level 8, PHPUnit |
| CI | Forgejo-Runner (`.forgejo/workflows/ci.yml`), Release-Prüfung auf GitHub bei Tags `v*` |
| Tags | `vJJJJ-MM-X` (Jahr, Monat, laufende Nummer) |
| composer.lock | wird nicht committet (Bibliothek) |

## Arbeitsweise

Aufgaben stehen als Issues im Projekt-Repo `Komplett-Projekte/SuluProjekt_Schaufenster` (Milestones 1 bis 8). Dieses Repo bekommt eigene Issues, sobald der Bau eines Bausteins beginnt. Verifiziert wird im DDEV (`docs/setup.md`).
