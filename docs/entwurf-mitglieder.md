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
| Medien | eigene Sammlung je Mitglied, **ein** ACL-Eintrag für die Rolle des Mitglieds (Resource-Key `media`), die Rolle hat kein Recht auf alle Medien. Siehe Abschnitt 3a |
| Organisation | **eigener Controller** `/admin/api/schaufenster/meine-organisation`, lädt/speichert nur den Account des angemeldeten Benutzers (Ermittlung über Contact, nie über eine ID aus dem Request) |
| Formular-Einträge | eigener Controller/Filter nach `formId` (Milestone 4) |
| Slides | Voter/Filter nach Mitglied (Milestone 5) |

Offen, vor dem Bau im Admin zu prüfen: (a) Medienauswahl zeigt bei ACL nur auf eine Sammlung evtl. nichts, weil die Sammlungs-Liste 403 liefert; (b) Menü des reduzierten Admins (bei leeren Rechten bleibt nur „Suche“, die Einträge für „Meine Organisation“, Slides, Einträge muss das Bundle über eigene Admin-Klasse mit eigenem Security-Context liefern); (c) Verhalten von `live` ohne Recht (Entwurf speichern, Admins benachrichtigen).

## 3a. Medien: Ergebnis des Tests (2026-11-25)

Verbots-Einträge je Mitglied-Rolle (wachsen quadratisch, bei 60 Mitgliedern rund 3.500) und eine gemeinsame Sammlung (Mitglieder könnten fremde Bilder löschen) sind verworfen. Stattdessen:

- Die Rolle des Mitglieds hat **kein** Recht auf alle Medien, nur einen ACL-Eintrag auf die eigene Sammlung. Das sind N Einträge bei N Mitgliedern.
- Sulus erste Prüfung (Ordner-Liste, Medien-Liste, Medium per ID) kennt keinen Ordner in der Anfrage und fragt deshalb das Recht auf alle Medien ab. Der Listener `MemberMediaRootListener` ergänzt für Benutzer, die genau auf **einen** Ordner ein ACL-Recht haben, diesen Ordner in der Anfrage (bei Medium per ID den Ordner, in dem das Medium wirklich liegt). Er gewährt nichts selbst, Sulus Prüfung läuft danach gegen die ACL des Ordners.
- **Ordnerstruktur:** `Mitgliederdaten/Mitglied_<id oder Name>`. Der Oberordner `Mitgliederdaten` bekommt für jede Mitglied-Rolle nur den Eintrag „view“, der Unterordner des Mitglieds „view, add, edit, delete“ (nur diese Rolle). Der Listener wählt den Ordner mit Schreibrecht (`add`). Die Rechte werden **nicht** vom Oberordner vererbt (beim Setzen ohne Vererbung, sonst sähen alle alles).
- Mitglieder dürfen Ordner nicht anlegen, umbenennen, verschieben oder löschen (Listener, 403). Die Ordner legt der Provisioner an.
- Ordner mit ACL-Einträgen anderer Rollen blenden Sulus Ordner-Baum und die Medienauswahl für das Mitglied aus. Ordner ganz ohne ACL-Eintrag sind für alle sichtbar, deshalb bekommt jede Mitglieder-Sammlung beim Anlegen ihren Eintrag.

Per API getestet (Benutzer ohne Medien-Recht, ACL nur auf Ordner A, Ordner B gehört einer anderen Rolle):

| Aktion | Eigen (A) | Fremd (B) |
|---|---|---|
| Ordner im Baum der Medienauswahl | sichtbar | nicht sichtbar |
| Medien-Liste, Medium lesen, ändern, löschen, hochladen | 200/204 | 403 |
| Fremdes Medium mit gefälschtem `collection=A` | | 403 (Sulus zweite Prüfung am Medium greift) |
| Ordner anlegen, umbenennen, löschen | | 403 (Listener) |
| In `Mitgliederdaten` selbst hochladen oder Ordner anlegen | | 403 |

Offen: Die flache Ordner-Liste (`flat=true`) nennt auch fremde Ordner (nur Namen). Medienauswahl im Browser als Mitglied noch nicht gesehen. Das Menü „Medien“ fehlt dem Mitglied ohnehin (reduzierter Admin, #11).

## 4. „Meine Organisation“

- Eigene Admin-View (Form-Overlay über `sulu_admin` ViewBuilder) mit einem **festen Feldsatz**: Name, Adresse(n), Telefon, E-Mail, Webseite, Social Media, Logo, Branche(n).
- **Branchen:** Kategorie-Auswahl begrenzt auf einen Teilbaum (Wurzelkategorie per Config). Server-seitig prüft der Controller beim Speichern, dass alle IDs im Teilbaum liegen. Ob das Feld `rootKey` selbst anbietet, ist zu prüfen, die Serverprüfung bleibt in jedem Fall.
- **Validierung:** E-Mail-Format, Webseite nur `http(s)://`, Längen, kein HTML.
- **Sync zur Seite:** Beim Speichern übernimmt ein Service Adresse, Telefon, Web, Kategorien in die Seite (`street`, `postal_code`, `city`, `phone`, `website`, `excerpt.categories`) und geokodiert nicht automatisch (Standort wählt das Mitglied selbst auf der Karte). So bleibt eine Quelle der Wahrheit: der Account. Die Felder auf der Seite werden für Mitglieder schreibgeschützt (Template-Hinweis „über Meine Organisation ändern“).
- Auswirkung: Die festen Felder in `schaufenster-mitglied-felder.xml` (Adresse, Telefon, Web) wandern in diesem Zuge aus dem Formular, die Seite liest sie aus dem Account. Das ist eine Änderung an den Templates aus Milestone 2 und wird im Issue #9/#10 abgestimmt.

### Umsetzung (Stand 2026-11-25)

- Gebaut: Name, E-Mail, Telefon, Webseite, Adresse, Logo, Branchen. Social Media und der Sync zur Seite fehlen noch.
- Die Organisation kommt immer aus dem angemeldeten Benutzer (Benutzer → Kontakt → Organisation → Mitglied), nie aus der Anfrage. Die ID in der URL ist ein fester Platzhalter.
- Das Logo muss im eigenen Medienordner liegen. Branchen müssen unterhalb der Wurzelkategorie liegen (`wsc_sulu_schaufenster.category_root_key`, Standard `branchen`), serverseitig geprüft.
- **Kategorien:** Sulu kennt nur ein Recht für alle Kategorien. Mitglieder bekommen Lesen auf `sulu.settings.categories`, `MemberCategoryScopeListener` beschränkt alle ihre Anfragen auf die Branchen und sperrt Änderungen. News-Kategorien bleiben unsichtbar.
- **Medien:** `MemberMediaRootListener` leitet Anfragen ohne Ordner auf den eigenen Ordner, reicht `parentId` an Sulus Rechteprüfung weiter und filtert die flache Ordnerliste (die Sulu nicht nach Rechten filtert) auf den Pfad zum eigenen Ordner. Ohne diesen Filter sieht das Mitglied fremde Ordner und landet nach dem Klick in einer Sackgasse (403, kein Weg zurück).
- Bekannt: Die Schaltfläche „Add collection“ erscheint im eigenen Ordner, der Server lehnt das Anlegen aber ab.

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

### Umsetzung (Stand 2026-11-25)

`MitgliedProvisioner::provision(Mitglied, NewMember, bool $sendInvitation)` legt für ein bestehendes `Mitglied` in **einer Transaktion** an: Medienordner (`Mitgliederdaten/<Name>`), Rolle, Rechte, Seite (veröffentlicht), Kontakt, Benutzer. Danach wird die Einladung verschickt. Bricht ein Schritt ab, bleibt nichts halb angelegt zurück (getestet). Doppeltes Anlegen, vergebene E-Mail und fehlende Absenderadresse werden vorher abgewiesen.

- **Rechte:** je Mitglied ein Eintrag auf den eigenen Ordner (Ansehen, Hinzufügen, Bearbeiten, Löschen), Ansehen auf `Mitgliederdaten` (um zum eigenen Ordner zu kommen) und auf die eigene Seite (Ansehen, Bearbeiten, Veröffentlichen). Rolle: `wsc.schaufenster.meine_organisation` (Ansehen, Bearbeiten) und Lesen auf `sulu.settings.categories`. Am Objekt anderer Mitglieder wird nichts eingetragen.
- **Seitenadresse:** `/mitglieder/<name>` aus dem Namen, bei Dublette mit Zähler (`-2`). Das Mitglied kann sie nicht ändern.
- **Benutzer:** Benutzername ist die E-Mail-Adresse, Passwort zufällig und nie ausgegeben.
- **Einladung:** Link zum Passwort-Setzen mit Sulus eigenem Mechanismus (gleiches Token-Hashing, `/admin/security/reset`), aber **14 Tage** gültig statt 24 Stunden. Der Token ist einmalig. Als Text-Mail, Vorlage `Resources/views/mail/invitation.txt.twig`.
- **Befehl zum Testen:** `bin/adminconsole schaufenster:mitglied:provision <id> <email> <vorname> <nachname> [--no-mail]`.
- **Einstellungen** (Parameter, je Installation überschreibbar): `wsc_sulu_schaufenster.webspace_key`, `members_parent_page_uuid` (Pflicht, Seite unter der die Mitglieder-Seiten liegen), `members_url_prefix`, `member_page_template`, `members_collection_key`, `invitation_validity`, `mail_sender`. Ohne gültige Absenderadresse wird keine Mail verschickt.
- **Noch offen:** Anbindung an das Admin-Formular (Kontaktperson erfassen) und an den CSV-Import, Kontaktformular (Milestone 4), Veröffentlichung nur als Entwurf bei Prüfpflicht, Admin-Ansicht der eigenen Seite für Mitglieder (die Seiten-Bearbeitung braucht eine eigene reduzierte Ansicht, das Recht auf die Seite allein öffnet sie noch nicht), Wiederholen der Einladung, Rückbau bei Löschen (#36/#12).
- **Beim Einbinden ins Projekt:** `config/routes/wsc_schaufenster.yaml` mit `routing_admin_api.yaml` (Präfix `/admin/api`) und den Parameter `members_parent_page_uuid` setzen.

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
