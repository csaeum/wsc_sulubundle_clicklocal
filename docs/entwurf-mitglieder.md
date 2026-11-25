# Entwurf: Mitglieder, Rechte und „Meine Organisation“ (Milestone 3)

Status: **Entwurf, Entscheidungen freigegeben (Abschnitt 8)**, noch nichts gebaut. Entscheidung vom 2026-11-25: Weg 1 (eigenes Formular, Rechteprüfung im eigenen Controller).

## 1. Grundidee (Hybridmodell)

Ein **Mitglied** ist eine Sulu-**Organisation** (`Account`) mit 1–2 Sulu-**Benutzern** (über `Contact`). Die Seite trägt Inhalt und Öffnungszeiten. Das Bundle ergänzt nur, was Sulu nicht hat: Status, Kontingente, Prüf-Flag und die Verknüpfungen.

```
Mitglied (Bundle) ──1:1── Account (Sulu)   Stammdaten: Adresse, Telefon, Web, Social, Kategorien, Logo
        ├──1:1── Page (Sulu)               Inhalt, Öffnungszeiten, Karten-Standort
        ├──1:n── User (Sulu, max. 2)       Login über Contact, Rolle "Mitglied-<id>"
        ├──1:1── Formular (form-bundle)    Kontaktformular (Milestone 4)
        └──1:n── Slide (Milestone 5)
```

## 2. Entity `Mitglied`

| Feld | Typ | Hinweis |
|---|---|---|
| id | int | |
| account | ManyToOne/OneToOne `Account` | Pflicht, eindeutig. Löschen des Mitglieds löscht den Account mit |
| pageUuid | string(36) | Sulu 3 Seiten sind keine Doctrine-Relation, daher UUID als Referenz |
| formId | int, null | ab Milestone 4 |
| roleId | int, null | Sulu-Rolle dieses Mitglieds |
| status | enum `aktiv`/`pausiert` | |
| maxSlides (X) | int, null | null = globaler Standard (100) |
| maxSlidesProMonitor (Y) | int, null | null = Standard (5), pro Monitor überschreibbar (Milestone 5) |
| pruefungErforderlich | bool | |
| sichtbarkeitVorPause | bool, null | merkt, ob die Seite vor der Pause veröffentlicht war |
| createdAt / updatedAt | datetime | |

Benutzer-Zuordnung über Sulu: `User → Contact → AccountContact → Account`. Das Bundle braucht dafür keine eigene Tabelle. Max. 2 Benutzer wird im Service geprüft, nicht in der Datenbank.

Einstellungen (Standardwerte X, Y, globales Prüf-Flag, Zusatz-Mailadresse) kommen aus `config` des Bundles, später ggf. Admin-Einstellungsseite.

## 3. Rechte

Getestet im DDEV (2026-11-25): Sulu-ACL pro Objekt trennt **Seiten** und **Medien-Sammlungen** sauber (fremde Objekte 403, auch per direkter API). Für **Organisationen** gibt es keine Objekt-ACL, deshalb eigener Weg.

| Ressource | Mechanismus |
|---|---|
| Seite | Rolle `Mitglied-<id>` ohne Webspace-Rechte, ACL `view`+`edit` (+`live`, wenn `pruefungErforderlich` false) nur auf die eigene Seite. Kein `add`/`delete`/`security` |
| Medien | eigene Sammlung je Mitglied, ACL (Resource-Key `media`) |
| Organisation | **eigener Controller** `/admin/api/schaufenster/meine-organisation`, lädt/speichert nur den Account des angemeldeten Benutzers (Ermittlung über Contact, nie über eine ID aus dem Request) |
| Formular-Einträge | eigener Controller/Filter nach `formId` (Milestone 4) |
| Slides | Voter/Filter nach Mitglied (Milestone 5) |

Offen, vor dem Bau im Admin zu prüfen: (a) Medienauswahl zeigt bei ACL nur auf eine Sammlung evtl. nichts, weil die Sammlungs-Liste 403 liefert; (b) Menü des reduzierten Admins (bei leeren Rechten bleibt nur „Suche“, die Einträge für „Meine Organisation“, Slides, Einträge muss das Bundle über eigene Admin-Klasse mit eigenem Security-Context liefern); (c) Verhalten von `live` ohne Recht (Entwurf speichern, Admins benachrichtigen).

## 4. „Meine Organisation“

- Eigene Admin-View (Form-Overlay über `sulu_admin` ViewBuilder) mit einem **festen Feldsatz**: Name, Adresse(n), Telefon, E-Mail, Webseite, Social Media, Logo, Branche(n).
- **Branchen:** Kategorie-Auswahl begrenzt auf einen Teilbaum (Wurzelkategorie per Config). Server-seitig prüft der Controller beim Speichern, dass alle IDs im Teilbaum liegen. Ob das Feld `rootKey` selbst anbietet, ist zu prüfen, die Serverprüfung bleibt in jedem Fall.
- **Validierung:** E-Mail-Format, Webseite nur `http(s)://`, Längen, kein HTML.
- **Sync zur Seite:** Beim Speichern übernimmt ein Service Adresse, Telefon, Web, Kategorien in die Seite (`street`, `postal_code`, `city`, `phone`, `website`, `excerpt.categories`) und geokodiert nicht automatisch (Standort wählt das Mitglied selbst auf der Karte). So bleibt eine Quelle der Wahrheit: der Account. Die Felder auf der Seite werden für Mitglieder schreibgeschützt (Template-Hinweis „über Meine Organisation ändern“).
- Auswirkung: Die festen Felder in `schaufenster-mitglied-felder.xml` (Adresse, Telefon, Web) wandern in diesem Zuge aus dem Formular, die Seite liest sie aus dem Account. Das ist eine Änderung an den Templates aus Milestone 2 und wird im Issue #9/#10 abgestimmt.

## 5. Automatisches Anlegen (Issue #10)

Ein Service `MitgliedProvisioner`, aufgerufen vom Admin-Controller **und** vom CSV-Import (#37), also ein Weg:

1. Account anlegen (Name, E-Mail, Branche), `Mitglied` mit Status aktiv.
2. Seite unter `/mitglieder/<slug>` aus Template A anlegen, Branche setzen, veröffentlichen (oder Entwurf, wenn Prüfung erforderlich).
3. Medien-Sammlung anlegen.
4. Rolle `Mitglied-<id>` anlegen, ACLs auf Seite und Sammlung setzen.
5. Contact + User (Rolle gesetzt, Passwort zufällig, nie ausgegeben).
6. Kontaktformular (Milestone 4, bis dahin Platzhalter-Schritt).
7. Einladungs-Mail mit Link zum Passwort-Setzen (Sulus Reset-Token, `ResettingController`). Beim Import optional zurückgehalten.

Alles in **einer Transaktion** für die Datenbank. Die Seiten-API von Sulu committet selbst, deshalb Rollback per Gegenoperation (aufräumen bei Fehler, statt halbe Mitglieder zu hinterlassen). Der Event-Subscriber aus der Projektbeschreibung wird zu: Subscriber auf „Mitglied persistiert“ ruft den Provisioner. Idempotent, damit ein Wiederholen nach Fehler möglich ist.

## 6. Deaktivieren und Löschen (#36, #12)

- **Pausieren:** Status `pausiert`, Seite unveröffentlicht (Vorzustand merken), User gesperrt (`enabled=false`), Slides raus aus Monitoren, Formular nimmt nichts an. Reaktivieren stellt den Vorzustand her. Nichts wird gelöscht.
- **Löschen:** Bestätigungsdialog listet, was entfernt wird (Seite, Rolle, User(s), Account, Formular samt Einträgen, Slides, Bilddateien samt Thumbnails, Sammlung). Dann Reihenfolge von außen nach innen, Dateien zuletzt. Test: danach keine Datensätze und keine Dateien übrig.

## 7. Reihenfolge der Umsetzung

1. Issue #9: Entity, Migration (nur als Datei, **nicht ausführen ohne Freigabe**), Admin-Liste/-Formular für Admins.
2. Admin-Prüfungen aus Abschnitt 3 (Menü, Medienauswahl, `live`).
3. Issue #11: Rolle/ACL-Service mit Tests (Muster aus dem DDEV-Test).
4. „Meine Organisation“ (Controller, View, Sync, Tests gegen fremde Accounts).
5. Issue #10: Provisioner, Einladungs-Mail, Reset.
6. Issues #36, #12: Pausieren, Löschen mit Kaskade.
7. Issue #37: CSV-Import auf dem Provisioner.

## 8. Entschieden (2026-11-25)

- **Account als Quelle der Wahrheit** für Adresse, Telefon und Webseite. Mitglieder pflegen sie nur in „Meine Organisation“. Die Templates aus Milestone 2 werden dafür beim Bau von #9/#10 angepasst.
- **Slug der Seite:** aus dem Namen, bei Dublette Zähler anhängen. Das Mitglied ändert die URL **nicht** selbst (nur Admin).
- **Zweiter Benutzer:** legt nur der Admin an, höchstens 2 je Mitglied.
