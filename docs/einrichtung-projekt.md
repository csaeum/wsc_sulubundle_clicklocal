# Einrichtung in einem Projekt

Was nach dem Einbinden des Bundles in einer neuen Installation einmalig zu tun ist.

## 1. Parameter

| Parameter | Bedeutung | Pflicht |
|---|---|---|
| `wsc_sulu_clicklocal.members_parent_page_uuid` | Seite, unter der die Mitglieder-Seiten angelegt werden (z. B. „Mitglieder“) | ja, sonst bricht das Anlegen eines Mitglieds mit einer Meldung ab |
| `wsc_sulu_clicklocal.notify_address` | Zusätzliche Sammeladresse für die Hinweise „Zu prüfen“ (optional, die Admins bekommen sie ohnehin) | nein |
| `wsc_sulu_clicklocal.mail_sender` | Absenderadresse der Einladungs-Mail (alternativ `sulu_security.reset_password.mail.sender`) | ja, sonst wird nichts angelegt. SPF und DKIM müssen zur Domain passen |
| `wsc_sulu_clicklocal.members_collection_key` | Schlüssel des Medien-Ordners, der die Mitglieder-Ordner enthält (Standard `mitgliederdaten`) | nein |
| `wsc_sulu_clicklocal.member_page_template` | Template der neuen Mitglieder-Seiten | nein |
| `wsc_sulu_clicklocal.invitation_validity` | Gültigkeit des Einladungslinks (Standard `P14D`) | nein |

**Elternseite der Mitglieder und ihre UUID ermitteln** (nötig auf jeder neuen Installation, auch auf einer Stage, sonst scheitert „Mitglied anlegen“):

1. Im Admin unter **Webspaces → Website** eine Seite `Mitglieder` anlegen, Vorlage **Mitglieder-Übersicht** (`clicklocal_mitglieder_uebersicht`), und **veröffentlichen** (nicht nur als Entwurf speichern).
2. Die UUID steht in der Adresszeile des Browsers: Öffnest du die Seite zum Bearbeiten, ist es der letzte Teil der Adresse (`…/#/webspaces/website/pages/de/<uuid>`). Klickst du die Seite nur im Seitenbaum an, steht sie hinter `?active=`. Die UUID hat das Muster `01a28dcb-5f0a-7995-b96f-68e78fd5120e` und ist kein Geheimnis.
3. Im Projekt trägst du sie als Umgebungsvariable ein, im ClickLocal-Projekt in der `.env.local` auf dem Server (lokal im DDEV ebenso): `WSC_CLICKLOCAL_MEMBERS_PARENT_PAGE="<uuid>"`. Dazu gehört `WSC_CLICKLOCAL_MAIL_SENDER="<absender>"`, die Absenderadresse der Einladungs-Mail. Sie muss beim Hoster als Absender erlaubt sein (bei All-Inkl das Sende-Postfach).
4. Danach beide Caches leeren: `bin/console cache:clear` und `bin/adminconsole cache:clear` (auf dem Server mit `php84`).

Die UUID gehört zu **einer** Installation. Wird die Seite gelöscht oder liegt die Datenbank neu, ändert sie sich und die Variable muss angepasst werden.

## 2. Rechte der Admin-Rolle

Neue Sicherheitskontexte vergibt Sulu nicht automatisch. Ohne diesen Schritt fehlt der Menüpunkt „Mitglieder“:

1. Admin → **Einstellungen → Benutzerrollen**, die Admin-Rolle (in Sulu standard „User“) öffnen.
2. Im Block **„ClickLocal“** bei **Mitglieder** Ansehen, Hinzufügen, Bearbeiten und Löschen setzen, speichern.
3. Neu laden oder ab- und wieder anmelden.

**Meine Organisation** und **Meine Seite** bekommt nur die Mitglieder-Rolle. Der Provisioner setzt sie beim Anlegen eines Mitglieds selbst.

**Hinweis für Admins:** „Meine Organisation“, „Meine Seite“, „Meine Slides“ und „Meine Anfragen“ gehören zum Mitglied des angemeldeten Benutzers. Ein Admin ohne Mitglied bekommt dort „Keine Berechtigung“ (403, „Zu diesem Benutzer gehört keine aktive Organisation“), auch wenn die Admin-Rolle das Recht hat. Das ist kein Rechtefehler. Organisationen legen Admins unter **Kontakte → Organisationen** an (Projekt-Issues #89 und #90).

## 3. Mitglied anlegen und Einladung

- **Vorher:** Die Organisation legt der Admin unter **Kontakte → Organisationen → Hinzufügen** an, nicht über „Meine Organisation“ (das ist nur für Mitglieder).
- **Mitglieder → Neu:** Diese Organisation und die Kontaktperson angeben. Beim Speichern entstehen Seite, Ordner, Rolle, Benutzer und die Einladungs-Mail.
- **Einladung erneut senden:** im Formular des Mitglieds, Knopf in der Werkzeugleiste. Sie geht an alle Benutzer des Mitglieds, die sich noch nie angemeldet haben, mit einem neuen Link (der alte wird ungültig). Wer sich schon angemeldet hat und das Passwort vergisst, nutzt „Passwort vergessen“.
- Schlägt nur die Mail fehl, bleibt das Mitglied bestehen und die Meldung sagt das. Dann „Einladung erneut senden“.

## 4. Mitglieder aus einer CSV-Datei anlegen

Für den Start mit vielen Mitgliedern. Es gibt zwei Befehle, beide zeigen ohne `--apply` nur einen Bericht und ändern nichts.

**Datei:** UTF-8 (in Excel „CSV UTF-8“), Trennzeichen `;` oder `,` wird erkannt, erste Zeile ist die Kopfzeile.

| Spalte | Pflicht | Inhalt |
|---|---|---|
| `name` | ja | Name der Organisation, auch Titel der Seite (höchstens 190 Zeichen) |
| `email` | ja | E-Mail der Kontaktperson, zugleich Benutzername und E-Mail der Organisation |
| `vorname`, `nachname` | ja | Kontaktperson, die den Zugang bekommt |
| `branche` | nein | Name einer Branche aus den Kategorien unter dem Schlüssel `branchen`. Mehrere mit `|` trennen |

Eine Spalte `Firmenname`, `Firma` oder `Organisation` zählt als `name`, `E-Mail` und `Mail` als `email`. Gibt es eine solche Firmenspalte, ist eine Spalte `Name` der Nachname (so ist die Liste aus Küps aufgebaut: `Firmenname;Name;Vorname;E-Mail`). Höchstens 2000 Zeilen pro Datei. Enthält ein Text das Trennzeichen, gehört er in Anführungszeichen.

```bash
# 1. Bericht: was würde angelegt, welche Zeilen sind fehlerhaft (ändert nichts)
bin/adminconsole clicklocal:mitglieder:import mitglieder.csv

# 2. Anlegen, Einladungen zurückhalten
bin/adminconsole clicklocal:mitglieder:import mitglieder.csv --apply --no-mail

# 3. Später alle Einladungen gemeinsam senden (erst Liste, dann mit --apply)
bin/adminconsole clicklocal:mitglieder:einladungen-senden
bin/adminconsole clicklocal:mitglieder:einladungen-senden --apply
```

- Geprüft wird: Pflichtfelder, gültige E-Mail, doppelte E-Mail oder doppelter Name in der Datei, Organisation mit demselben Namen oder Benutzer mit derselben E-Mail gibt es schon, Branche unbekannt oder mehrdeutig. Eine unbekannte Branche wird **nicht** angelegt, das ist Sache des Admins unter Kategorien.
- Mit `--apply` wird nichts angelegt, solange Zeilen fehlerhaft sind. Mit `--skip-errors` werden nur die richtigen Zeilen angelegt.
- Ein technischer Fehler stoppt den Lauf bei der Zeile, die Meldung nennt sie. Was davor angelegt wurde, bleibt. Die Datei kann nach dem Korrigieren erneut laufen, bereits angelegte Zeilen werden dann als „gibt es schon“ gemeldet und übersprungen, sobald `--skip-errors` gesetzt ist.
- **Einladungen gesammelt senden** erreicht alle Benutzer, die sich noch nie angemeldet haben, auch solche, die früher schon eine Mail bekamen. Jede Person bekommt einen neuen Link, der alte wird ungültig. Ein Merkmal „Einladung schon gesendet“ gibt es noch nicht.
- Die Branchen landen sowohl bei der Organisation („Meine Organisation“) als auch im Reiter „Excerpt“ der Seite.
- **Branche pflegen (#92):** Das Mitglied ändert die Branche nur bei „Meine Organisation“. Beim Speichern überträgt das Bundle sie in den Reiter „Auszug & Taxonomien“ der Seite (nur Kategorien unter der Wurzel `branchen`, andere Kategorien der Seite bleiben). Der Filter der Mitglieder-Übersicht liest die Seite. Admins, die im Reiter der Seite eine Branche ändern, werden beim nächsten Speichern des Mitglieds überschrieben. **Seit Issue #135** gilt das auch beim Speichern der Seite durch das Mitglied selbst: Der Seiten-Guard setzt die Branchen im Reiter „Auszug“ immer auf die der Organisation zurück (andere Kategorien bleiben). Admins sind frei, ihre Änderung bleibt bis zum nächsten Speichern der Organisation. Damit die Auswahl nicht irreführt, hat der Reiter „Auszug“ in „Meine Seite“ für Mitglieder ein eigenes Formular (`wsc_clicklocal_meine_seite_excerpt`, gesetzt in `MeineSeiteAdmin`): die Branchen sind dort gesperrt (`disabledCondition="_member"`), alle anderen Felder wie bei Sulu. **Pflege:** Das Formular ist eine Kopie von `content_excerpt_metadata` und `content_excerpt_taxonomies` (ohne Tag `sulu_content.content_excerpt_form`). Ändert Sulu diese Formulare oder kommen getaggte Teilformulare dazu, müssen sie hier von Hand nachgezogen werden. Admins sehen weiter Sulus eigenes Formular.
- **Hinweis „Formular wird benutzt von …“ (#93):** Die Formular-ID von „Meine Organisation“ enthält die Benutzer-ID (`mein-<id>`), damit Mitglieder einander nicht sehen. Bei „Meine Seite“ (Seiten-UUID je Mitglied) bleibt der Hinweis, wenn zum Beispiel ein Admin dieselbe Seite offen hat.

## 5. Mitglied löschen

Im Admin: Mitglied öffnen oder in der Liste markieren, „Löschen“. Sulus Bestätigungsfenster listet vorher auf, was mitgelöscht wird (Seite, Benutzer, Rolle, Medien-Ordner samt Unterordnern mit Anzahl der Dateien, Organisation, Kontaktpersonen). Erst nach der Bestätigung wird gelöscht. Das kann nicht rückgängig gemacht werden.

Auf der Konsole: `bin/adminconsole clicklocal:mitglied:loeschen <ID>` zeigt nur die Liste, mit `--apply` wird gelöscht.

Gelöscht wird alles, auch das, was Sulu sonst aufhebt: Sulus Papierkorb (die Originaldateien wandern dort sonst in einen Ordner) und das Aktivitäts-Protokoll mit Namen und Titeln des Mitglieds. Stoppt das Löschen zwischendurch, bleibt das Mitglied in der Liste und kann erneut gelöscht werden.

**Backups:** Gelöschte Daten stehen weiter in älteren Sicherungen von Datenbank und Dateien. Die Aufbewahrungsfrist der Sicherungen muss deshalb festgelegt und in der Datenschutzerklärung genannt werden (Issue „Backups“). Wird eine Sicherung zurückgespielt, müssen bereits gelöschte Mitglieder erneut gelöscht werden.

Andere Funktionen, die Daten je Mitglied speichern (Kontaktformular, Slides), tragen sich über das Interface `MemberDataRemoverInterface` ein: Der Dienst bekommt das Tag automatisch und wird beim Löschen mit aufgelistet und ausgeführt.

## 6. Name, Seitentitel und Adresse

Der Titel der Mitglieder-Seite ist der Name der Organisation. Ändert das Mitglied den Namen unter „Meine Organisation“, ändern sich Titel **und Adresse** der Seite (`/mitglieder/<name>`, bei Doppelungen mit Zähler), und die Seite wird neu veröffentlicht (bei pausiertem Mitglied nur der Entwurf). Die alte Adresse leitet Sulu automatisch mit 301 auf die neue weiter (im DDEV geprüft). Bleibt der Name gleich, bleibt die Adresse. Hinweis: Dabei werden auch ungespeicherte Entwurfsänderungen des Mitglieds an der Seite veröffentlicht.

## 7. Prüfung erforderlich (Entwurf statt Veröffentlichen)

Ist beim Mitglied „Prüfung erforderlich“ gesetzt, darf es die eigene Seite nur als Entwurf speichern. Dafür wird der Rolle des Mitglieds das Sulu-Recht „live“ auf der eigenen Seite entzogen (der Knopf „Veröffentlichen“ verschwindet), und der Server lehnt „Veröffentlichen“ zusätzlich ab. Admins sehen den Entwurf an der Seite und veröffentlichen ihn. Das Recht wird beim Umschalten des Hakens im Mitglieder-Formular sofort nachgezogen. Ein Namenswechsel ändert bei Prüfpflicht nur den Entwurf.

**Benachrichtigung:** Speichert ein Mitglied mit Prüfpflicht einen Entwurf, geht eine E-Mail „Zu prüfen“ mit Link zur Seite an alle aktiven Benutzer, deren Rolle die Mitglieder sehen darf (Recht „ClickLocal → Mitglieder“), plus optional an `notify_address`. Je Art (Seiten, Slides) höchstens eine Mail alle 15 Minuten, der Rest kommt als Sammel-Mail (Abschnitt 23). Ein Mailfehler bricht das Speichern nicht ab, er steht im Log.

**Hinweis im Admin:** In der Mitglieder-Liste zeigt die Spalte „Zu prüfen“ bei jedem aktiven Mitglied mit Prüfpflicht, dessen Entwurf von der Live-Seite abweicht, den Text „Zu prüfen“. Er wird bei jedem Laden der Liste aus dem Vergleich Entwurf gegen Live berechnet (nichts wird gespeichert, keine Migration nötig), verschwindet also, sobald ein Admin die Seite veröffentlicht, auch über den Seitenbaum. Bereits veröffentlichte Inhalte bleiben sichtbar, bis ein Admin etwas anderes veröffentlicht.

## 8. Mitglied pausieren

Im Mitglieder-Formular den Status auf „pausiert“ stellen und speichern. Dann geht die Seite offline (404, fällt aus der Sitemap), und die Benutzer des Mitglieds werden gesperrt. Nichts wird gelöscht. Beim Zurückstellen auf „aktiv“ werden die Benutzer wieder freigegeben, und die Seite geht wieder online, wenn sie vor der Pause online war (eine reine Entwurfsseite bleibt Entwurf). Hatte ein Mitglied mit Prüfpflicht beim Pausieren Änderungen im Entwurf, die noch kein Admin freigegeben hat, geht die Seite beim Fortsetzen nicht von selbst online: Sulu leert beim Offline-Nehmen die Live-Fassung, ein Wiederveröffentlichen würde die ungeprüften Änderungen mit veröffentlichen. Der Admin prüft den Entwurf und veröffentlicht ihn. Ohne offene Änderungen kommt die Seite wie vorher zurück. Beim Anlegen eines neuen Mitglieds ist der Status immer „aktiv“.

Offen: Slides werden mit den Monitoren (Milestone 5) aus der Anzeige genommen. Ob eine schon laufende Anmeldung sofort endet, ist nicht geprüft; neue Anmeldungen und „Passwort vergessen“ sind gesperrt.

## 9. Kontaktformular je Mitglied

Beim Anlegen eines Mitglieds (Admin und CSV-Import) legt das Bundle ein eigenes Formular des Sulu-Form-Bundles an (`sulu/form-bundle`, jetzt Abhängigkeit des Bundles). Die Formular-Nummer steht am Mitglied (Spalte `form_id`, schon in der ersten Migration, **keine neue Migration nötig**).

- **Felder (fest):** Name, E-Mail-Adresse, Nachricht und eine Einwilligungs-Checkbox, alle Pflicht. Das Mitglied baut das Formular nicht selbst und wählt es nicht aus.
- **Empfänger:** die E-Mail-Adresse der Organisation („Meine Organisation“), sonst die Login-Adresse des Mitglieds. Ändert das Mitglied Adresse oder Namen, zieht das Formular mit.
- **Mail an das Mitglied:** Antwort geht direkt an den Besucher (Reply-To). Absender ist `wsc_sulu_clicklocal.mail_sender`. Betreff beider Mails: „Anfrage über das Kontaktformular von <Organisation>“.
- **Bestätigung an den Besucher:** Der Besucher bekommt eine Mail mit dem Hinweis, dass seine Nachricht angekommen ist, und eine **Kopie seiner Angaben** (Name, E-Mail, Nachricht; ohne Einwilligung und Spam-Schutz). Die Vorlagen liegen im Bundle (`mail/form_confirmation.html.twig` und `.txt.twig`) und werden über `sulu_form.mail.templates.customer` eingebunden. Die Mail enthält nur, was der Besucher selbst eingegeben hat, Eingaben werden maskiert. Weil ein Fremder damit den Server eine Adresse anschreiben lassen könnte, stehen davor Altcha, Honeypot (Strategie `no_email`: keine Mail an Bots), Zeitsperre und die Pflicht-Einwilligung. Abschaltbar mit `wsc_sulu_clicklocal.form_confirmation: false`.
- **Datenschutz-Link:** Der Parameter `wsc_sulu_clicklocal.privacy_url` (im Projekt die Umgebungsvariable `WSC_CLICKLOCAL_PRIVACY_URL`, Standard leer) nimmt die **vollständige Adresse** der Datenschutzerklärung auf. Ist sie gesetzt (nur `http` oder `https`), steht in der Einwilligung der Link „Datenschutzerklärung“. Leer = Text ohne Link.
- **Bestehende Formulare:** `bin/console clicklocal:formulare:bestaetigung-ergaenzen` zeigt, wie viele Formulare abweichen (Bestätigungsmail, Betreff, Einwilligungstext). Erst mit `--apply` ändert er sie. Speichert ein Mitglied „Meine Organisation“, zieht sein Formular ebenfalls nach.
- **Spam-Schutz:** Honeypot des Form-Bundles. Kein reCAPTCHA (Google).
- **Einträge:** werden im Form-Bundle gespeichert (Sulu-Admin → Formulare) und zusammen mit dem Mitglied gelöscht (Formular, Einträge, Papierkorb, Protokoll). Die Löschbestätigung nennt „Kontaktformular mit n Einträgen“.
- **Seite:** Die Twig-Funktion `wsc_clicklocal_contact_form_id(resource.uuid)` liefert die Nummer für die Vorlage der Mitglieder-Seite. Wichtig: Als Typ gilt `pages` (so heißt der Titel-Anbieter des Form-Bundles), nicht `page`.

**Meine Anfragen (Mitglieder):** Im reduzierten Admin gibt es den Punkt „Meine Anfragen“ mit den Einträgen des eigenen Formulars (Eingegangen, Name, E-Mail, Nachricht, neueste zuerst; lange Nachrichten sind gekürzt, der volle Text steht in der Mail). Das Mitglied kann Einträge **löschen**, sonst nichts. Das Form-Bundle kennt nur ein globales Recht und würde einem Mitglied alle Formulare zeigen, deshalb liefert eine eigene Schnittstelle (`/admin/api/clicklocal/meine-anfragen`) ausschließlich das Formular, das am angemeldeten Benutzer hängt. Es gibt keine Formular-Nummer in der Anfrage, ein fremder Eintrag lässt sich nicht löschen (404). Das Recht `wsc.clicklocal.meine_anfragen` (Ansehen, Löschen) bekommt die Rolle jedes **neu** angelegten Mitglieds. **Rollen bestehender Mitglieder** (vor diesem Release angelegt) müssen es einmal von Hand bekommen: Einstellungen → Benutzerrollen → Rolle des Mitglieds → „ClickLocal“ → „Meine Anfragen“ (Ansehen, Löschen). Admins lesen alle Einträge unter „Formulare“.

**Löschfrist:** Der Parameter `wsc_sulu_clicklocal.entry_retention_days` (Standard `0` = nie) legt fest, nach wie vielen Tagen Einträge der Mitglieder-Formulare gelöscht werden. Gelöscht wird mit `bin/adminconsole clicklocal:anfragen:aufraeumen --apply`, als Cron-Job beim Hoster täglich einzutragen. Ohne `--apply` zeigt der Befehl nur die Anzahl, mit `--tage=N` gilt eine andere Frist für diesen Lauf. Angefasst werden nur Formulare, die das Bundle für Mitglieder angelegt hat, nie Formulare, die ein Admin selbst gebaut hat. Die Frist lässt sich auch im Admin unter Einstellungen → ClickLocal eintragen, sie geht dem Parameter vor. Die Frist sollte zur Datenschutzerklärung passen (Empfehlung: so kurz wie möglich, die Nachricht steht ohnehin im Postfach des Mitglieds). Sie gilt für alle Mitglieder gleich.

**Zeitprüfung gegen Spam** (Mindestzeit auch unter Einstellungen → ClickLocal, `0` schaltet aus): Jedes Formular trägt beim Aufbau einen signierten Zeitstempel (verstecktes Feld). Ein Absenden früher als `wsc_sulu_clicklocal.form_min_seconds` (Standard 3, `0` = aus) nach dem Aufbau, ohne Stempel oder mit gefälschtem Stempel wird abgewiesen und **nicht gespeichert**; der Besucher sieht den Hinweis „Bitte versuchen Sie es in einigen Sekunden noch einmal“. Das gilt für alle Formulare des Form-Bundles, nicht nur für die der Mitglieder. Es gibt keinen Google-Dienst und keine Cookies. Die Prüfung ergänzt den Honigtopf des Themes, ersetzt ihn nicht. **Grenze:** Wird die Seite aus dem HTTP-Cache ausgeliefert, trägt sie den Stempel vom Zeitpunkt der Cache-Füllung und wirkt „alt“. Dann fängt die Prüfung nur Bots, die ohne Seitenaufruf direkt absenden (der häufige Fall), nicht schnelle Bots mit Seitenaufruf. Pausierte Mitglieder: die Seite ist offline, damit auch das Formular.

## 10. Einstellungen „Allgemein“ (Kontingente, Löschfrist, Mindestzeit)

Unter **Einstellungen → ClickLocal** pflegt der Admin die Werte, die für die ganze Installation gelten:

| Wert | Leer bedeutet |
|---|---|
| Slides gesamt (X) | fester Standard 100 |
| Slides pro Monitor (Y) | fester Standard 5 |
| Löschfrist der Formular-Einträge (Tage) | Parameter `entry_retention_days` (Standard: nie) |
| Mindestzeit bis zum Absenden (Sekunden) | Parameter `form_min_seconds` (Standard 3) |

**Reihenfolge bei X und Y:** Der eigene Wert beim Mitglied gilt, wenn er eingetragen ist. Ist er leer, gilt der allgemeine Wert. Ist auch der leer, gilt der feste Standard. Ändert der Admin den allgemeinen Wert, gilt er sofort für alle Mitglieder ohne eigenen Wert, die eigenen Werte bleiben unberührt. Ein eigener Wert `0` ist ein Wert (keine Slides erlaubt), nicht „leer“. Die Prüfung steht in Abschnitt 13.

**Beim Einspielen beachten**
- **Migration:** `Version20261126170000` legt die Tabelle `wsc_clicklocal_einstellungen` an (eine Zeile, entsteht beim ersten Speichern). Wie jede Migration wird sie bewusst von Hand ausgeführt. Bis dahin laufen Seite und Formulare mit den Standards, das Speichern zeigt den Hinweis, die Migration fehle.
- **Recht:** Das neue Recht „ClickLocal → Einstellungen“ bekommt keine bestehende Rolle von selbst (so arbeitet Sulu). Admin-Rolle einmal unter Einstellungen → Benutzerrollen ergänzen (Ansehen, Bearbeiten). Mitglieder bekommen es nie.

## 11. Monitore (Issue #16)

Unter **ClickLocal → Monitore** legt der Admin die Bildschirme an (nur Admins, Recht „ClickLocal → Monitore“, wie das neue Recht in Abschnitt 10 der Admin-Rolle einmal zuweisen). Beliebig viele.

| Feld | Bedeutung |
|---|---|
| Name | Anzeigename in der Liste |
| Kennung | wird zur Adresse des Monitors (`<kennung>.ihre-domain.de`), Kleinbuchstaben, Ziffern, Bindestriche, eindeutig; `www`, `admin`, `mail`, `ftp`, `api`, `cdn`, `static` sind gesperrt |
| Ausrichtung, Breite, Höhe | Quer- oder Hochformat und Auflösung. Querformat verlangt Breite ≥ Höhe, Hochformat Höhe ≥ Breite |
| Wechsel nach | Sekunden pro Slide, 1 bis 300, Standard 5 |
| Slides pro Mitglied (Y) | optional, nur für diesen Monitor |
| Aktiv | ein inaktiver Monitor zeigt nichts |
| Zuletzt gesehen | wird vom Heartbeat gesetzt (Issue #39), im Formular nicht änderbar |

**Bildvorgaben** leiten sich aus der Auflösung ab: empfohlen ist die Auflösung selbst, das Minimum ist die Hälfte je Seite (aufgerundet). Die Slides prüfen das später (Issues #19, #40).

**Reihenfolge für Y:** eigener Wert beim Mitglied → Wert des Monitors → allgemeiner Wert (Einstellungen → ClickLocal) → fester Standard 5. Ein Mitglied mit mehr Platz behält ihn also auf jedem Monitor, ein kleiner Monitor begrenzt alle anderen (`GeneralSettings::maxSlidesPerMonitor($mitglied, $monitor)`).

**Migration:** `Version20261127230000` legt `wsc_clicklocal_monitore` an. Wie immer von Hand ausführen. Löschen eines Monitors entfernt auch dessen Zuordnungen (siehe Abschnitt 12).


## 12. Slides (Issue #17)

Die Tabellen `wsc_clicklocal_slides` und `wsc_clicklocal_slide_monitor` und die Klassen `Slide`, `SlideMonitor`, `SlideStatus` sind da. Eine Oberfläche gibt es noch nicht (Mitglieder: #18, Admin: #42), die Kontingente werden in Abschnitt 13 geprüft.

| Feld | Bedeutung |
|---|---|
| Mitglied | Besitzer. **Leer = Slide der Gemeinschaft:** ohne X und Y, ohne Freigabe, ohne Bestätigungen |
| Bild | Id der Datei in den Sulu-Medien. Mitglieder liegen im Ordner `mitglied-<id>` (Sammlung `mitgliederdaten`), am besten im Unterordner `Slides` (`mitglied-<id>-slides`) oder in eigenen Unterordnern. Für Slides der Gemeinschaft kommt ein eigener Ordner mit dem Schlüssel `admin-slides` (wird mit der Oberfläche angelegt) |
| Titel | bis 150 Zeichen |
| Status | `entwurf`, `zur_pruefung`, `freigegeben`, `abgelehnt`. Nur `freigegeben` läuft |
| Ablehnungsgrund, geprüft von/am | Pflicht beim Ablehnen oder Sperren, wird dem Mitglied gezeigt |
| Aktiv, gültig von/bis | Schalter und Zeitraum. Die zeitgesteuerte Umschaltung über die Automation kommt in Milestone 6 |
| Rechte, Personen, Einwilligung | Mitglieder müssen die Bildrechte bestätigen und, wenn Personen zu sehen sind, deren Einwilligung. Ohne Personen wird die Einwilligung nicht gespeichert |

`SlideMonitor` ordnet eine Slide einem Monitor zu (`position` = Reihenfolge, eine Slide je Monitor nur einmal). Löscht man ein Mitglied, einen Monitor oder eine Slide, gehen die Zuordnungen per Fremdschlüssel mit (`ON DELETE CASCADE`). Die Bilddateien löscht weiterhin der Abbau des Mitglieds über seinen Medien-Ordner.

**Ablauf in der Klasse:** `submit()` (Entwurf oder abgelehnt → zur Prüfung), `approve()` (auch automatisch, dann ohne Benutzer), `reject()` (Grund Pflicht, gilt auch zum Sperren einer laufenden Slide). `apply(..., review: true)` setzt eine freigegebene Slide zurück auf „zur Prüfung“, wenn Bild oder Titel geändert wurden. Schalter und Zeitraum allein lösen das nicht aus. `isRunning($jetzt)` prüft Status, Aktiv und Zeitraum. Ob der Monitor aktiv ist und ob das Mitglied pausiert ist, prüft der Aufrufer (Slideshow, #20).

Das Protokoll der Freigaben und Sperren (wer, wann) kommt als eigene Tabelle mit dem Workflow (Milestone 6). Bis dahin steht nur die letzte Prüfung an der Slide.

**Migration:** `Version20261128220000` legt beide Tabellen an. Wie immer von Hand ausführen.

## 13. Kontingente und Bildvorgaben (Issue #19)

Die Prüfung läuft auf dem Server, die Oberflächen (#18, #42) rufen sie nur auf und zeigen die Meldung an.

| Dienst | Aufgabe |
|---|---|
| `SlideQuota::assertCanUpload($mitglied)` | Quote X: wirft `QuotaExceededException`, wenn das Mitglied schon so viele Slides hat wie erlaubt. Gezählt werden alle Slides in jedem Status |
| `SlideQuota::assertCanShow($slide, $monitor)` | Quote Y: vor dem Zuordnen zu einem Monitor und vor dem Einschalten oder Einreichen einer Slide, die schon auf Monitoren liegt |
| `SlideQuota::remainingUploads()` / `remainingOnMonitor()` | „Noch X frei“ für die Anzeige beim Mitglied |
| `SlideImageCheck::check($mime, $bytes, $breite, $höhe, $monitore)` | Liste von Problemen, leer = Bild in Ordnung |

**Was bei Y zählt:** Slides des Mitglieds auf diesem Monitor, die eingereicht (`zur_pruefung`) oder freigegeben und eingeschaltet sind. Entwürfe und abgelehnte Slides brauchen keinen Platz. Zählt man eingereichte mit, kann eine Freigabe die Grenze nicht mehr überschreiten. Die Slide, die gerade geändert wird, zählt nicht gegen sich selbst.

**Grenzen:** wie in Abschnitt 10 und 11 (Mitglied, Monitor, Allgemein, Standard). Ein eigener Wert `0` heißt „keine Slides“ und hat eine eigene Meldung. Slides der Gemeinschaft haben weder X noch Y.

**Bildvorgaben:** erlaubt sind JPEG, PNG und WebP. Die größte Dateigröße steht im Parameter `wsc_sulu_clicklocal.slide_max_file_size_mb` (Standard 5, 0 = keine Grenze). Für jeden gewählten Monitor muss das Bild mindestens die halbe Auflösung haben (Abschnitt 11), die Meldung nennt Minimum und Empfehlung.

Die Meldungen sind für Mitglieder geschrieben und werden unverändert gezeigt.

## 14. Playlist, Laufzeit und Bildgröße für die Monitore

Am Monitor hängt ein Raspberry Pi 3 (1 GB Arbeitsspeicher) mit einem Browser. Er soll nur anzeigen und nicht rechnen müssen.

### Reihenfolge und Laufzeit (`Playlist`)

- **Pro Mitglied hintereinander:** Die Slides eines Mitglieds laufen nacheinander, dann kommt das nächste Mitglied. Die Slides der Gemeinschaft zählen als eine weitere Gruppe. Die Gruppen stehen in der Reihenfolge ihres ersten Platzes auf dem Monitor, die Slides eines Mitglieds in ihrer eigenen Reihenfolge (`SlideMonitor::position`).
- **Was in der Liste steht:** nur, was jetzt läuft: freigegeben, eingeschaltet, im Zeitraum, Mitglied nicht pausiert, Monitor aktiv (`PlaylistBuilder::build($monitor)`).
- **Ein Durchlauf** dauert Anzahl der Slides × Wechselzeit des Monitors (Standard 5 Sekunden): `Playlist::cycleSeconds()`.
- **Neu laden:** Die Slideshow lädt die Seite nach einem Durchlauf neu (`Playlist::reloadAfterSeconds()`). So erscheint ein getauschter oder entfernter Slide spätestens nach einem Durchlauf. Die Pause liegt zwischen 60 Sekunden und 30 Minuten: kürzere Durchläufe würden dauernd neu laden, längere alte Slides zu lange zeigen. Das Neuladen gibt auch den Speicher des Browsers frei.
- **Größtmögliche Laufzeit:** `Playlist::worstCaseCycleSeconds($mitglieder, $slidesProMitglied, $sekunden)`. Beispiel: 40 Mitglieder × 5 Slides × 5 Sekunden = 1000 Sekunden, also sieht jedes Mitglied seine Slides alle gut 16 Minuten. Der Admin soll das beim Monitor angezeigt bekommen (#42).

### Bildgröße

Mitglieder laden Bilder mit 3 bis 5 MB hoch. Der Monitor bekommt nie das Original, sondern eine verkleinerte Kopie aus Sulus Bildformaten (`Resources/config/image-formats.xml`, vom Bundle eingebunden):

| Format | Größe | Zweck |
|---|---|---|
| `wsc_monitor_quer` | höchstens 1920 × 1080 | Monitore im Querformat |
| `wsc_monitor_hoch` | höchstens 1080 × 1920 | Monitore im Hochformat |
| `wsc_monitor_vorschau` | höchstens 480 × 480 | Listen und Übersicht beim Mitglied |

Die Kopie wird so verkleinert, dass das ganze Bild hineinpasst (nichts wird abgeschnitten), und mit Qualität 80 gespeichert. Sulu legt sie beim ersten Abruf an und liefert sie danach aus dem Cache. Geprüft im DDEV mit einem absichtlich ungünstigen Rauschbild (4000 × 3000, 8,6 MB): als `wsc_monitor_quer` kam es mit 1440 × 1080 und 129 KB (JPEG) bzw. 73 KB (WebP) an. Echte Fotos werden größer ausfallen, das ist nicht gemessen.

**Für den Raspberry Pi** gilt für die Slideshow (#20): die Bilder aus diesen Formaten verwenden, nie das Original. Höchstens das aktuelle und das nächste Bild im Speicher halten. Keine aufwendigen Übergänge (höchstens Ein- und Ausblenden), kein Video. JPEG oder WebP, kein AVIF (das Entpacken ist auf dem Pi langsam).

Monitore mit anderer Auflösung als Full HD bekommen trotzdem diese Kopien. Ein Monitor mit weniger Pixeln skaliert sie selbst herunter. Für größere Auflösungen (4K) müsste ein weiteres Format ergänzt werden.

## 15. Meine Slides (Issue #18)

Im reduzierten Admin des Mitglieds gibt es den Punkt **Meine Slides** (Recht `wsc.clicklocal.meine_slides`: ansehen, anlegen, ändern, löschen). Neue Mitglieder bekommen das Recht mit ihrer Rolle. **Bestehende Mitglieder-Rollen** bekommen es nicht von selbst: unter Einstellungen → Benutzerrollen von Hand ergänzen (wie bei „Meine Anfragen“).

**Liste:** Titel, Stand (Entwurf, In Prüfung, Freigegeben, Abgelehnt), Monitore, eingeschaltet, Zeitraum. Ein Mitglied sieht nur die eigenen Slides, eine fremde Slide wird wie eine nicht vorhandene beantwortet (404).

**Formular:**

| Feld | Bedeutung |
|---|---|
| Titel | bis 150 Zeichen |
| Bild | Auswahl aus den Sulu-Medien. Es muss im **eigenen Medien-Ordner** des Mitglieds oder in dessen Unterordnern liegen, ein Bild aus einem anderen Ordner wird abgelehnt (der Server prüft das, nicht nur die Auswahl) |
| Monitore | Liste der aktiven Monitore mit Bildgröße. Mindestens einer, außer bei einem Entwurf |
| Läuft ab / bis | Zeitraum, optional |
| Eingeschaltet | aus = läuft nicht, bleibt gespeichert |
| Nur als Entwurf speichern | Entwurf läuft nicht und braucht keinen Platz auf dem Monitor |
| Bildrechte, Personen, Einwilligung | Pflicht, siehe Abschnitt 12 |
| Kontingent, Stand, Ablehnungsgrund | nur Anzeige, beim Bearbeiten (z. B. „3 von 100 Slides hochgeladen. Rathaus: 2 von 5 Plätzen belegt.“) |

**Prüfungen beim Speichern** (Meldungen im Klartext): Bild vorhanden und im eigenen Ordner, Dateityp und Größe, Mindestauflösung für jeden gewählten Monitor, Kontingent X (nur neue Slides) und Y (je gewähltem Monitor, nur wenn die Slide nicht Entwurf und eingeschaltet ist), Bildrechte bestätigt.

**Stand beim Speichern:**

- Neue Slide ohne Prüfpflicht: sofort **freigegeben**. Mit Prüfpflicht: **in Prüfung**.
- Entwurf: bleibt Entwurf, bis er ohne den Entwurfs-Schalter gespeichert wird (dann wie eine neue Slide).
- Freigegebene Slide: bei geändertem Bild oder Titel und Prüfpflicht zurück auf „in Prüfung“. Nur Ein- und Ausschalten oder der Zeitraum ändern den Stand nicht.
- Abgelehnte oder gesperrte Slide: nach dem Speichern immer „in Prüfung“, nie automatisch freigegeben. Ein Mitglied kann eine Sperre des Admins nicht durch erneutes Speichern aufheben.
- Löschen entfernt die Slide und ihre Zuordnungen. Die Bilddatei bleibt im Medien-Ordner des Mitglieds.

**Prüfpflicht:** Einstellungen → ClickLocal → Slides → „Alle Slides vor dem Anzeigen prüfen“ (neue Spalte `slide_review_required`, Migration `Version20261129210000`). Sie gilt zusätzlich zum Schalter „Prüfung erforderlich“ beim Mitglied: ist **einer von beiden** an, wird geprüft. Ein Mitglied kann also nicht von einer allgemeinen Prüfpflicht ausgenommen werden.

**Noch nicht da:** die Freigabe und das Sperren durch den Admin samt Benachrichtigung (Milestone 6, #42). Bis dahin bleiben Slides bei Prüfpflicht „in Prüfung“. Die Vorschau vor dem Veröffentlichen (#40) und die Anzeige des Kontingents schon beim Anlegen (die Maske hat dort noch keine Daten, die Zahlen stehen beim Bearbeiten und in jeder Fehlermeldung) fehlen ebenfalls.

**Im DDEV geprüft (2026-11-29):** Anlegen, Ändern, Entwurf, Prüfpflicht, Kontingent X und Y, zu kleines und zu großes Bild, Bild aus fremdem Ordner, fehlende Bildrechte und Löschen als Mitglied über die Admin-API. Die Maske (Felder, Monitor-Liste, Schalter) im Browser als Admin angesehen. Das Mitglied selbst wurde nicht im Browser angemeldet, damit die Admin-Sitzung bestehen bleibt.

## 16. Slideshow der Monitore (Issues #20, #39)

**Adressen:** Ein Monitor ruft eine feste Adresse auf. Es gibt zwei Wege, beide zeigen dieselbe Seite:

| Adresse | Voraussetzung |
|---|---|
| `https://domain.de/monitor/<kennung>` | keine, funktioniert immer (zum Ausprobieren und wenn es keine Subdomains gibt) |
| `https://<kennung>.domain.de/` | die Subdomain zeigt auf denselben Webspace (KAS), siehe „Einrichtung im Projekt“ unten |

Bei der Subdomain nimmt das Bundle den ersten Teil des Hostnamens als Kennung des Monitors. `www.domain.de` und `domain.de` sind nie ein Monitor. Ein inaktiver oder unbekannter Monitor antwortet mit 404. Die Kennungen aktiver Monitore stehen eine Minute im Cache: ein neuer Monitor ist nach höchstens einer Minute über seine Subdomain erreichbar, die normale Website zahlt nur einen Cache-Zugriff pro Aufruf der Startseite. Ohne die Monitor-Tabelle (Migration nicht ausgeführt) gibt es keine Monitore und nichts bricht.

**Warum ein Listener und keine Route:** Sulu lehnt jeden Host ab, der nicht zu den URLs des Webspaces gehört, und tut das vor dem Routing. Der `MonitorHostListener` läuft davor (`kernel.request`, Priorität 512) und beantwortet nur `GET`/`HEAD` auf `/` eines Monitor-Hosts. Alles andere läuft unverändert durch Sulu.

**Einrichtung im Projekt:**

1. In `config/routes/wsc_clicklocal.yaml` die Website-Routen einbinden:

```yaml
wsc_clicklocal_website:
    resource: '@WSCSuluClickLocalBundle/Resources/config/routing_website.yaml'
```

2. Subdomains im KAS anlegen (Wildcard `*.domain.de` oder je Monitor eine), Ziel ist derselbe Webspace. Das ist je Hoster zu prüfen (offener Punkt). Danach muss das TLS-Zertifikat auch die Subdomains abdecken (bei All-Inkl Let's Encrypt je Subdomain oder Wildcard).
3. Im DDEV gilt: `ddev-router` kennt nur die eingetragenen Hostnamen. Die Subdomain-Variante lässt sich dort nur mit `additional_hostnames` oder im Container mit `curl -H 'Host: …'` prüfen. Der Weg über `/monitor/<kennung>` geht ohne alles.

**Die Seite** (`Resources/views/slideshow.html.twig`): reines HTML und ein kleines Skript, kein Framework, Vollbild auf Schwarz, kein Mauszeiger, `noindex` (Meta-Tag und Header `X-Robots-Tag`), `Cache-Control: no-store` (jeder Aufruf zeigt den aktuellen Stand).

- **Reihenfolge und Laufzeit:** die Playlist aus Abschnitt 14. Die Seite bekommt Bilder, Wechselzeit und die Zeit bis zum Neuladen vom Server.
- **Schonend für den Raspberry Pi:** zwei Bildelemente, das nächste Bild wird geladen, während das aktuelle läuft. Nur die verkleinerten JPEG-Kopien (`wsc_monitor_quer`/`_hoch`), nie das Original. Übergang nur als Überblenden der Deckkraft.
- **Neuladen:** nach einem Durchlauf (Slides × Wechselzeit, mindestens 60 Sekunden, höchstens 30 Minuten) lädt die Seite neu, damit getauschte Slides erscheinen und der Browser Speicher freigibt. Vorher fragt sie den Server per `HEAD`: antwortet er nicht (Netzausfall, Wartung), läuft die Show mit den schon geladenen Bildern weiter und fragt nach 30 Sekunden wieder.
- **Lange Playlists (#75):** Dauert ein Durchlauf länger als die 30 Minuten bis zum Neuladen, würden die hinteren Slides nie laufen. Deshalb merkt sich die Seite vor dem Neuladen die ID der nächsten Slide im `localStorage` des Browsers (Schlüssel `wsc-clicklocal-resume:<Host><Pfad>`, Wert: ID und Index) und macht nach dem Laden dort weiter. Fehlt diese Slide in der neuen Playlist (gelöscht, gesperrt, abgelaufen), geht es beim gleichen Index weiter, ohne Eintrag oder ohne Speicher (gesperrt, privater Modus) bei Slide 1. Der Rhythmus bleibt bei höchstens 30 Minuten, der Heartbeat und die 35 Minuten für „offline“ (#39) ändern sich nicht. Der Speicher wird nur beim Neuladen geschrieben (höchstens alle 30 Minuten), nicht bei jedem Wechsel, das schont die SD-Karte des Raspberry Pi.
- **Fehlerhafte Bilder:** ein Bild, das nicht lädt, wird sofort übersprungen. Laden alle nicht, wird nach 30 Sekunden neu versucht.
- **Nichts zu zeigen:** eine schwarze Seite mit dem Namen des Monitors, die jede Minute neu fragt.
- **Eine einzige Slide:** wird nur angezeigt, ohne Wechsel.
- **Hinweis:** die verkleinerte Kopie legt Sulu beim ersten Abruf an. Das erste Laden einer neuen Slide dauert deshalb einen Moment länger, ab dem zweiten Mal kommt sie aus dem Cache.

**Heartbeat (#39):** Jeder Aufruf der Seite setzt „Zuletzt gesehen“ des Monitors (höchstens alle 30 Sekunden ein Schreibzugriff). Es steht in der Monitor-Liste und im Monitor-Formular. Ein Monitor meldet sich also mindestens einmal pro Neuladen, also spätestens alle 30 Minuten.

**Logo, Fortschrittsbalken und Durchklicken (#137):**

- **Logo der Seite:** In ClickLocal → Einstellungen → Tab „Details“ → „Slideshow der Monitore“ wählt der Admin ein Bild aus der Medienverwaltung. Es steht in der Spalte `site_logo_id` der Tabelle `wsc_clicklocal_einstellungen` (Migration `Version20261228120000`, die Spalte darf leer sein) und erscheint auf jedem Slide, standardmäßig oben rechts, auf einer hellen Platte, damit es auf dunklen und hellen Bildern lesbar bleibt. Es ist das Logo der Installation, nicht das des Mitglieds, und unabhängig vom Mail-Logo. Das Recht dafür ist das normale Einstellungs-Recht (`wsc.clicklocal.einstellungen`), nicht das der Mail-Texte.
- **Position pro Monitor:** Im Monitor-Formular wählt der Admin, wo das Logo steht: oben, Mitte oder unten, jeweils links, Mitte oder rechts (acht Positionen, außer der Bildmitte). Standard ist oben rechts. Die Spalte `logo_position` der Tabelle `wsc_clicklocal_monitore` (Migration `Version20261228130000`, vorhandene Monitore bekommen `oben_rechts`) enthält den Wert, der zugleich die CSS-Klasse am Logo ist (Enum `LogoPosition`). Untere Positionen liegen über dem Balken. Bei `?nav` liegen die Pfeile über einem Logo in der Mitte links oder rechts. Die Vorschau im Slide-Formular nimmt die Position des ersten gewählten Monitors.
- **Bildformat:** `wsc_slideshow_logo` (`image-formats.xml`, 480 × 240 inset). Der Service `SlideshowLogo` nimmt die PNG-Kopie, sonst die JPG-Kopie, und gibt eine **relative** Adresse zurück. Gibt es kein Logo, kein Bild, keine Kopie oder einen Fehler, ist die Adresse leer: Die Show läuft ohne Logo weiter, ein kaputtes Logo hält nie einen Monitor an. Adressen mit Host, `//`, Anführungszeichen, `<`, `>` oder Leerzeichen werden verworfen.
- **Vorschau im Slide-Formular:** Das Logo steht im Rahmen der Vorschau, damit das Mitglied sieht, was es vom Bild verdeckt. Die Vorschau hat weder Balken noch Pfeile noch Skript.
- **Fortschrittsbalken:** Eine dünne Leiste am unteren Rand läuft bei jedem Slide in der Wechselzeit des Monitors von leer bis voll. Sie ist ein `transform: scaleX` (kein `width`, damit der Raspberry Pi nicht bei jedem Schritt neu layoutet) und wird in `show()` neu gestartet. Bei nur einer Slide und bei leerer Liste gibt es keinen Balken, ein übersprungenes Fehlerbild startet ihn nicht.
- **Durchklicken mit `?nav`:** `https://domain.de/monitor/<kennung>?nav` zeigt links und rechts einen Pfeil und den Mauszeiger, die Tasten ← und → gehen auch. Ein Schritt von Hand stoppt den Timer, zeigt das Bild sofort und startet Timer und Balken neu, danach läuft die Show weiter. Das geht auch bei der Subdomain-Variante, weil das Skript die Adresse im Browser liest. Ohne `?nav` ist die Seite wie vorher: keine Schaltflächen, kein Zeiger. Das Neuladen behält `?nav`, Heartbeat und Neuladezeit ändern sich nicht.
- **Im Browser geprüft (2026-12-27, DDEV, Chrome):** Testmonitor mit drei Slides. Logo oben rechts, Balken läuft über 5 Sekunden, mit `?nav` weiter, zurück und beide Tasten mit Umlauf über das Ende, der Balken beginnt nach jedem Schritt neu, keine Konsolenfehler. Die Pfeile haben einen hellen Rand, weil ein dunkler Kreis auf den schwarzen Rändern eines Bildes nicht zu sehen war. **Nicht geprüft:** ein echter Raspberry Pi 3, das Layout auf einem echten Hochformat-Monitor, mehrere Neuladungen mit `?nav`.

**Im DDEV geprüft (2026-11-29):** Testmonitor mit drei Slides eines Mitglieds (zwei Full-HD-Bilder, ein 4000 × 3000-Bild): `/monitor/<kennung>` zeigt sie nacheinander in der Reihenfolge der Plätze mit Überblenden, Bilder je 38 bis 53 KB, die Seite lädt nach 60 Sekunden neu, „Zuletzt gesehen“ wird gesetzt, unbekannte Kennung gibt 404, Header stimmen. Die Subdomain-Variante im Container mit `Host`-Header (200, gleiche Seite), `www` und die Startseite bleiben unberührt. **Nicht geprüft:** ein echter Raspberry Pi 3 (Speicher, Entpackzeit, Dauerbetrieb), Verhalten bei echtem Netzausfall, eine echte Subdomain bei All-Inkl.

**Im Browser geprüft (2026-12-17, #75):** Testseite mit dem Skript der Slideshow, 60 Slides, 1 Sekunde Wechselzeit, Neuladen nach 10 Sekunden (headless Chrome, 86 Wechsel über sechs Neuladungen): die Reihenfolge läuft lückenlos durch (alle 60 Slides, dann wieder von vorn), keine Slide doppelt oder übersprungen. Mit geänderten IDs (gemerkte Slide fehlt) geht es beim gemerkten Index weiter. **Im Projekt-DDEV geprüft (2026-12-18, #75):** Testmonitor mit 400 freigegebenen Slides von 9 Mitgliedern, Wechselzeit 5 Sekunden (Durchlauf 2000 Sekunden, also über den 30 Minuten bis zum Neuladen). Die echte Seite liefert alle 400 Slides mit eindeutiger ID, `data-reload` = 1800. Zeitraffer mit genau dieser Seite (Wechsel 1 Sekunde, Neuladen nach 20 Sekunden, headless Chrome, 961 Wechsel): alle 400 Slides kamen vor, in lückenloser Reihenfolge, ohne Doppelte und ohne Sprung, auch über das Ende der Liste hinaus. Mit einem `localStorage`, der beim Zugriff einen Fehler wirft, läuft die Show ohne Absturz und beginnt bei jedem Neuladen wieder bei Slide 1 (altes Verhalten). **Nicht geprüft:** ein echter Raspberry Pi 3 und ein echter Lauf über 30 Minuten ohne Zeitraffer.

## 17. Vorschau der Slide im Formular (Issue #40)

Im Formular „Meine Slides“ (Bearbeiten) gibt es das Vorschau-Feld von Sulu. Es zeigt die Slide mit **derselben Twig-Seite wie die Slideshow** (`slideshow.html.twig`, Block `content`), im Seitenverhältnis des ersten gewählten Monitors (Hochformat oder Querformat, Auflösung steht in der Überschrift) und mit der verkleinerten Kopie, die der Monitor wirklich lädt. Die Vorschau folgt den Eingaben im Formular, auch ungespeicherten (Titel, Bild, Monitore).

**Hinweise** stehen als roter Balken unten: Bild zu klein oder zu groß, falsches Format (je gewähltem Monitor), kein Monitor gewählt, kein Bild, Bild nicht aus dem eigenen Medien-Ordner. Es sind dieselben Regeln, die beim Speichern gelten.

**Sicherheit:** Sulus Vorschau-Schnittstelle prüft nur, dass jemand eingeloggt ist. Der `SlidePreviewProvider` prüft deshalb selbst das Recht „Meine Slides“ und dass die Slide dem eingeloggten Mitglied gehört (sonst 403). Das Mitglied kommt aus dem Login und wird aus den Formulardaten nie übernommen. Ein Bild aus einem fremden Ordner wird nicht angezeigt.

**Grenzen:** Die Vorschau gibt es nur für gespeicherte Slides (beim Anlegen erst als Entwurf speichern). Sie zeigt ein Standbild, keine Überblendung und keinen Ablauf der Playlist. Das Admin-Konto ohne Mitglied bekommt keine Vorschau.

**Geprüft (DDEV, 2026-11-30):** Schnittstelle `/admin/preview/start|render|update` als Mitglied: Hochformat-Monitor, Titel und Bildwechsel per Update, Hinweise bei 400 × 300 für zwei Monitore, fremdes Bild wird abgelehnt, fremde Slide gibt 403. **Nicht geprüft:** die Darstellung des Vorschau-Feldes im Browser als eingeloggtes Mitglied (kein zweiter Browser verfügbar, der Admin-Browser blieb eingeloggt).

## 18. Upload-Bedingungen (Issue #41)

- **Bestätigung:** Im Slide-Formular bestätigt das Mitglied die Rechte am Bild und, falls Personen zu sehen sind, deren Einwilligung. Ohne Bestätigung speichert der Server nicht (Admin-Slides sind ausgenommen).
- **Zeitpunkt:** `termsConfirmedAt` an der Slide (Migration `Version20261130100000`) wird bei jedem Speichern durch das Mitglied neu gesetzt. Vorhandene bestätigte Slides bekommen ihren letzten Änderungszeitpunkt.
- **Erneut bestätigen:** Das Formular zeigt die Bestätigungen beim Öffnen immer **ungesetzt**. Damit ist jedes Speichern, auch ein Bildwechsel, eine neue Bestätigung. Nachteil: Auch eine reine Änderung des Zeitraums verlangt das Häkchen erneut. Die gespeicherte Antwort und ihr Zeitpunkt bleiben an der Slide.
- **Text der Nutzungsbedingungen:** liegt nicht im Bundle. Das Projekt legt eine normale Seite an (Beispieltext als Entwurf: Wiki-Seite `rechtliches/nutzungsbedingungen-slides` unter doku.clicklocal.de) und lässt den Text juristisch prüfen.
- **Adresse im Formular:** Der Parameter `wsc_sulu_clicklocal.terms_url` (im Projekt die Umgebungsvariable `WSC_CLICKLOCAL_TERMS_URL`) nimmt die **vollständige Adresse** der Seite auf, z. B. `https://example.org/nutzungsbedingungen-slides`. Ist sie gesetzt, zeigt das Slide-Formular des Mitglieds über den Bestätigungen ein Feld „Nutzungsbedingungen“ mit dieser Adresse. **Grenze:** Das Sulu-Formular kann nur Text zeigen, keinen anklickbaren Link (dafür bräuchte das Bundle ein eigenes Admin-JS). Das Mitglied kopiert die Adresse in den Browser. Leer = kein Hinweis.

## 19. Admin-Slides (Issue #42)

Slides der Gemeinschaft (Weihnachtsmarkt, Sponsoren, Eigenwerbung) gehören keinem Mitglied. Menüpunkt **Admin-Slides**.

- **Recht:** neues Recht „ClickLocal → Admin-Slides“ (`wsc.clicklocal.admin_slides`). Bestehende Rollen bekommen es nicht von selbst: Admin-Rolle von Hand ergänzen (Einstellungen → Benutzerrollen). Mitglieder bekommen es nie.
- **Regeln:** weder X (Uploads) noch Y (Plätze pro Monitor) gelten, keine Freigabe (Status ist sofort „freigegeben“), kein Entwurf. Bild-Prüfung gegen die Monitore wie bei Mitgliedern (Format, Größe, Mindestmaße). Das Bild darf aus jedem Medien-Ordner kommen. Keine Rechte-Bestätigung.
- **Sichtbarkeit:** Die Admin-Ansicht zeigt nur Slides ohne Mitglied, eine Mitglieder-Slide ist dort „nicht gefunden“. Mitglieder-Abfragen filtern immer nach dem eigenen Mitglied, Mitglieder sehen die Admin-Slides also nie. Das Löschen eines Mitglieds berührt sie nicht.
- **Zeitsteuerung und Monitore:** wie bei Mitglieder-Slides (von–bis, Auswahl der Monitore). Die Monitor-Auswahl nutzt dieselbe Schnittstelle wie „Meine Slides“, die auch mit dem Recht „Admin-Slides“ erreichbar ist.
- **Reihenfolge und Anteil:** In der Playlist zählt die Gemeinschaft als **eine weitere Gruppe** wie ein Mitglied. Ihre Slides laufen hintereinander, die Gruppe steht an der Stelle ihrer ersten Slide auf dem Monitor. Eine Obergrenze gibt es bewusst nicht (das Ziel der Gemeinschaft ist Sache des Admins). Mitglieder werden dadurch nicht verdrängt, ihre Plätze (Y) bleiben, nur der Durchlauf wird länger (Anzahl Slides × Intervall).
- **Tests:** `CommunitySlidesTest` (Kontingent ignoriert Admin-Slides, Mitglieder-Slide nicht gefunden, immer freigegeben, Bildprüfung).

**Geprüft (DDEV, 2026-11-30):** Schnittstelle (anlegen, lesen, ändern, Monitor fehlt, Bild zu klein), Liste und Formular im Admin-Browser, Slide erscheint auf der Monitor-Seite. Testdaten danach gelöscht. **Nicht geprüft:** Anlegen und Speichern über das Formular im Browser (nur Laden), Löschen über die Liste, Verhalten für eine Rolle ohne Recht „Meine Slides“ im Browser.

## 20. Slides prüfen und Protokoll (Issues #22, #23, #43, Teil von #24)

- **Rechte (neu, bestehende Rollen bekommen sie nicht von selbst):** „ClickLocal → Slides prüfen“ (`wsc.clicklocal.slides_pruefen`, Ansehen und Bearbeiten) und „ClickLocal → Protokoll“ (`wsc.clicklocal.protokoll`, nur Ansehen). Bei der Admin-Rolle von Hand setzen. Wer „Slides prüfen“ hat, bekommt auch die Mail bei neuen Slides.
- **Menü „Slides prüfen“:** Liste der Slides aller Mitglieder (ohne Entwürfe und ohne Admin-Slides), die in Prüfung zuerst. Das Formular zeigt Mitglied, Stand, Titel, Bild (Vorschau), Monitore und eine Entscheidung mit Begründung:
  - **Freigeben:** bei Slides in Prüfung und bei abgelehnten oder gesperrten (Sperre aufheben).
  - **Ablehnen:** nur bei Slides in Prüfung, Begründung Pflicht.
  - **Sperren:** bei laufenden Slides und bei Slides in Prüfung, Begründung Pflicht. Technisch ist die Slide danach „abgelehnt“, das Mitglied kann sie ändern und erneut abgeben (sie geht dann wieder in die Prüfung, nie von selbst auf freigegeben).
- **Mail an das Mitglied** mit dem Ergebnis (und der Begründung) an alle Logins des Mitglieds. Eine Mail, die nicht rausgeht, macht die Entscheidung nicht rückgängig, sie wird nur geloggt.
- **Mail an die Admins:** wenn ein Mitglied mit Prüfpflicht eine Slide abgibt oder ändert (Status „zur Prüfung“). Empfänger sind alle aktiven Benutzer, deren Rolle „Slides prüfen“ ansehen darf, plus die optionale Sammeladresse (`notify_address`). Höchstens eine Mail alle 15 Minuten, der Rest kommt als Sammel-Mail (Abschnitt 23). Die Zahl der offenen Slides steht im Menü (Abschnitt 23), die Liste zeigt die offenen oben.
- **Protokoll (Migration `Version20261130180000`):** Jede Freigabe, Ablehnung und Sperre wird mit Slide (Titel als Kopie), Entscheidung, Benutzer, Zeitpunkt und Begründung festgehalten. Das Protokoll überlebt das Löschen einer Slide, wird aber mit dem Mitglied gelöscht (Fremdschlüssel mit `ON DELETE CASCADE`, im DDEV mit „Mitglied löschen“ geprüft). Es gibt keine Bearbeitung und kein Löschen im Admin.
- **Nicht dabei:** Zähler im Admin, Zeitsteuerung (#25).

**Geprüft (DDEV, 2026-11-30):** Liste, Formular und Protokoll im Admin-Browser, Entscheidungen per API (ohne Begründung abgelehnt, Ablehnen einer laufenden Slide abgelehnt, Entwurf nicht gefunden, nichts protokolliert bei Fehlern), Ergebnis-Mails im Mailpit, Löschen des Mitglieds entfernt Slides und Protokoll. **Nicht geprüft:** die Mail an die Admins beim Abgeben einer Slide als eingeloggtes Mitglied (nur im Test), Entscheiden über das Formular im Browser (Speichern-Knopf).

## 21. Seiten prüfen (Issue #38)

Gilt für Mitglieder mit gesetztem Haken „Prüfung erforderlich“. Dass diese nur Entwürfe speichern können, regelt seit Milestone 3 der Entzug des Rechts „live“ auf der eigenen Seite (siehe Abschnitt 9). **Machbarkeit geklärt:** Sulu blendet ohne „live“ den Knopf „Veröffentlichen“ aus, der Server lehnt das Veröffentlichen zusätzlich ab, und der Entzug gilt je Seite, nicht für die ganze Rolle.

- **Neuer Menüpunkt „Seiten prüfen“** (Recht `wsc.clicklocal.seiten_pruefen`, Ansehen und Bearbeiten): Liste der Mitglieder, deren Entwurf von der Live-Seite abweicht, offene zuerst. Das Formular zeigt Mitglied, Status und die Adresse des Entwurfs im Seiten-Editor.
- **Entscheidung:** „Veröffentlichen“ führt Sulus Übergang „publish“ aus. „Ablehnen“ verlangt eine Begründung, der Entwurf bleibt erhalten (die Arbeit des Mitglieds geht nicht verloren). Er steht in der Liste als „Abgelehnt, wartet auf Änderung“, bis das Mitglied erneut speichert, dann ist er wieder „Zu prüfen“.
- **Mitglied informiert:** Mail mit Ergebnis und Begründung an die Benutzer des Mitglieds. Schlägt der Versand fehl, wird nur geloggt.
- **Protokoll:** Jede Entscheidung steht im Protokoll (Objekt „Seite“), ohne neue Migration.
- **Mail an die Admins** bei neuem Entwurf gab es schon (Abschnitt 9, höchstens eine alle 15 Minuten, siehe Abschnitt 23). Der Zähler im Admin gehört zu #24.
- **Recht von Hand vergeben:** Wie die anderen neuen Rechte bekommt es keine bestehende Rolle automatisch.

**Geprüft (DDEV, 2026-11-30):** Liste, Detail, Ablehnen ohne Begründung (400), Ablehnen, Veröffentlichen (Entwurf wird live, Eintrag verschwindet aus der Liste), zweites Veröffentlichen abgelehnt, Mitglied ohne Prüfpflicht nicht gefunden, Mails in Mailpit, Protokolleinträge. **Nicht im Browser geprüft:** Klick im Formular „Seiten prüfen“ und die Ansicht als Mitglied mit Prüfpflicht.

## 22. Zeitsteuerung der Slides (Issue #25)

**Entscheidung: Abfrage zur Laufzeit, kein Cron für das Ein- und Ausschalten.** Die Playlist fragt bei jedem Abruf nach „Läuft ab“ und „Läuft bis“ (Felder „Gültig von/bis“ am Slide, Datum und Uhrzeit). Eine Slide beginnt und endet damit auf die Minute genau, ohne dass ein Job laufen muss. Das Sulu-Automation-Bundle wird dafür nicht gebraucht (auf dem Shared Hosting gäbe es dafür ohnehin nur einen Cron). Ein Ausfall des Crons kann so keine Slide zu lange laufen lassen.

- **Zeitzone:** Die Eingabe des Browsers wird in die **PHP-Zeitzone des Servers** umgerechnet, gespeichert und verglichen wird in dieser. Sie muss deshalb auf **Europe/Berlin** stehen (`date.timezone` bzw. im KAS die PHP-Einstellung). DDEV steht darauf.
- **Anzeige für das Mitglied:** In der Liste und im Formular steht bei einer freigegebenen Slide „Freigegeben, abgelaufen“ bzw. „Freigegeben, startet am …“.
- **Hinweis bei Ablauf (Migration `Version20261204100000`):** Der Befehl `clicklocal:slides:ablauf-melden` schickt dem Mitglied **einmal** eine Mail, wenn eine freigegebene, eingeschaltete Slide abgelaufen ist (nur aktive Mitglieder). Mit `--trockenlauf` listet er nur. Ein neues Enddatum macht den Hinweis wieder möglich. Schlägt eine Mail fehl, wird geloggt und beim nächsten Lauf erneut versucht. Bei Slides, die schon vor dem Release abgelaufen waren, setzt die Migration den Hinweis als erledigt.
- **Cron im KAS:** z. B. stündlich `php bin/adminconsole clicklocal:slides:ablauf-melden` (Pfad und PHP-Aufruf wie bei `clicklocal:anfragen:aufraeumen`). Ohne Cron läuft alles, nur die Hinweis-Mail bleibt aus.
- **Nicht gebaut:** Wiederholung (z. B. jeden Samstag). Das Issue führt sie als offen, sie braucht eine eigene Entscheidung (Wochentage und Uhrzeiten je Slide, andere Abfrage).

**Geprüft (DDEV, 2026-12-04):** Migration, Trockenlauf, Versand (eine Mail, Slide markiert), zweiter Lauf meldet nichts, Mail in Mailpit. Per Unit-Test: Zeitzonen-Umrechnung, abgelaufen/geplant, erneute Meldung nach neuem Enddatum, Mailfehler, Mitglied ohne Adresse, fehlender Absender. **Nicht geprüft:** Anzeige des Status-Texts im Browser als Mitglied, Cron auf All-Inkl.

## 23. Zähler im Admin und Benachrichtigung (Issue #24)

- **Zähler:** Die Menüpunkte „Slides prüfen“ und „Seiten prüfen“ zeigen die Zahl offener Fälle, z. B. „Slides prüfen (3)“. Gezählt werden Slides im Status `zur_pruefung` (Admin-Slides nicht) und aktive Mitglieder mit Prüfpflicht und offenem Seiten-Entwurf. Ist nichts offen, steht nur der Name. Die Zahl wird beim Laden des Admins gelesen, nach neuen Meldungen also erst nach einem Neuladen der Seite (kein Live-Update, dafür bräuchte es ein eigenes JS im Admin).
- **Mail:** An alle aktiven Benutzer, deren Rolle „Slides prüfen“ bzw. „Mitglieder“ sehen darf, plus die optionale Sammeladresse (`wsc_sulu_clicklocal.notify_address`). Admins ohne gültige Adresse werden übersprungen und mit Warnung geloggt.
- **Kein Mail-Sturm:** Je Art (Seiten, Slides) geht höchstens alle 15 Minuten eine Mail raus, die erste sofort mit Name des Mitglieds. Was in den 15 Minuten danach eingeht, merkt sich das Bundle mit dem Namen des Mitglieds (je Mitglied einmal) und schickt es in **einer Sammel-Mail** („Slides von 3 Mitgliedern“). Die Sammel-Mail verschickt der Befehl `clicklocal:pruefungen:melden`: im KAS als Cronjob z. B. alle 15 Minuten, `php bin/adminconsole clicklocal:pruefungen:melden`. Läuft der Befehl in der Wartezeit, sendet er nichts und merkt sich alles weiter. **Ohne Cronjob** kommt nur die erste Mail, der Rest nur über die Zahl im Menü.
- **Ablage:** Die Wartezeit und die gemerkten Namen liegen im Symfony-Cache (`cache.app`). Wird der Cache geleert, geht eine noch nicht gesendete Sammel-Mail verloren (die Zahl im Menü bleibt richtig).

**Geprüft (DDEV, 2026-12-05):** Zähler im Browser (Admin-Menü zeigt „Slides prüfen (1)“ und „Seiten prüfen (1)“ mit echtem Entwurf), Sammel-Mail per Befehl (eine Mail „Slides von 2 Mitgliedern“ in Mailpit, zweiter Lauf sendet nichts). Per Unit-Test: erste Mail sofort, Rest gesammelt, Mitglied nur einmal in der Liste, Wartezeit. **Nicht geprüft:** der echte Auslöser (Mitglied reicht Slide ein) zusammen mit der Wartezeit, Cronjob auf All-Inkl.

## 24. Monitor-Status und Mail bei Ausfall (Issue #39)

- **Status in der Liste:** Die Monitor-Liste hat die Spalte „Status“: Online, „Offline seit …“, „Noch nie gemeldet“, „Pausiert“. Ein Monitor lädt seine Seite spätestens alle 30 Minuten neu und gilt nach 35 Minuten ohne Abruf als offline (`MonitorStatus`). Nach dem Einbinden neben `bin/console` auch `bin/adminconsole cache:clear` ausführen, sonst zeigt die Spalte Übersetzungsschlüssel.
- **Mail bei Ausfall (Migration `Version20261215120000`):** Der Befehl `clicklocal:monitore:ausfall-melden` schickt **eine Sammel-Mail** an alle aktiven Benutzer, deren Rolle „Monitore“ sehen darf (plus die optionale Sammeladresse `wsc_sulu_clicklocal.notify_address`), mit allen Monitoren, die als offline gelten. Ein Ausfall wird **einmal** gemeldet; sobald sich der Monitor wieder meldet, wird die Markierung gelöscht und der nächste Ausfall wieder gemeldet. Eine Mail bei Rückkehr gibt es nicht. Mit `--trockenlauf` listet der Befehl nur.
- **Nicht gemeldet werden:** pausierte (ausgeschaltete) Monitore und Monitore, die sich noch nie gemeldet haben. Monitore, die beim Einspielen der Migration schon offline sind, gelten als gemeldet.
- **Fehler:** Schlägt die Mail fehl, wird geloggt, der Befehl endet mit Fehlercode, nichts wird markiert und der nächste Lauf versucht es erneut. Fehlen Absender oder Empfänger, wird nichts gesendet und nichts markiert.
- **Cron im KAS:** z. B. alle 15 Minuten `php bin/adminconsole clicklocal:monitore:ausfall-melden` (Pfad und PHP-Aufruf wie bei den anderen Befehlen). Die Mail kommt dann spätestens rund 50 Minuten nach dem letzten Abruf. Ohne Cron bleibt nur die Mail aus.

**Geprüft (DDEV, 2026-12-15):** Spalte im Browser mit vier Zuständen. Mail-Befehl mit fünf Testmonitoren (online, offline, 10 Minuten still, nie gemeldet, pausiert): Trockenlauf nennt nur „offline“, ein Lauf sendet genau eine Mail (in Mailpit gelesen), der zweite Lauf meldet nichts, nach einem Abruf von `/monitor/<kennung>` ist die Markierung weg; Migration hoch und wieder runter. Per Unit-Test: Auswahl, Sammel-Mail, Betreff bei einem oder mehreren, Mailfehler, fehlender Absender oder Empfänger. **Nicht geprüft:** Cron auf All-Inkl, Zustellung an echte Adressen, Verhalten bei vielen Monitoren gleichzeitig.

## Admin-Menü „ClickLocal“

Alle Verwaltungspunkte des Bundles stehen im Admin unter dem Hauptpunkt **ClickLocal**: Mitglieder, Monitore, Admin-Slides, Slides prüfen, Seiten prüfen, Protokoll und Einstellungen. Der Hauptpunkt erscheint nur, wenn der Benutzer mindestens eines dieser Rechte hat, ein Mitglied sieht ihn nicht. Die Rechte selbst haben sich nicht geändert. „Einstellungen“ steht nicht mehr unter dem Sulu-Bereich „Einstellungen“. Die Punkte hängen über `Admin\ClickLocalNavigation::add()` am Hauptpunkt, neue Punkte des Bundles gehören ebenfalls dorthin. Nach dem Einspielen `bin/adminconsole cache:clear` ausführen.

## Pin-Titel der Karte und Branchen nur auf der untersten Ebene

- **Pin-Titel (Projekt-Issue #95):** Das Sulu-Feld „Standort“ speichert im Titel den Text der Adresssuche, die Karte zeigt ihn im Pin. Beim Speichern der eigenen Seite setzt `MemberPageGuardListener` den Titel des Standorts auf den Namen des Mitglieds, bei einer Umbenennung in „Meine Organisation“ folgt `MemberPageTitleSync`. Ein von Hand gesetzter Titel eines Admins bleibt dort erhalten (Regel in `Service/LocationTitle`). Vorhandene Seiten werden beim nächsten Speichern korrigiert, nicht automatisch.
- **Branchen (Projekt-Issue #96):** Mitglieder wählen nur Kategorien ohne Unterkategorien. Eine Gruppe wird beim Speichern von „Meine Organisation“ mit einer Meldung abgelehnt, der CSV-Import kennt nur noch die unterste Ebene. Im Formular sind die Gruppen ausgegraut (`item_disabled_condition`, Issue #135), geprüft wird weiter auf dem Server.
- **Bestehende Mitglieder angleichen (#135):** `bin/console clicklocal:branchen:abgleichen` zeigt je Mitglied, wo Seite und Organisation abweichen, und ändert nichts. Mit `--apply` werden die Seiten angeglichen (Branchen der Organisation, andere Kategorien bleiben). Ist in der Organisation eine Gruppe gewählt, wird das gemeldet und nichts geändert.

## Organisation nach Sulu-Standard, eine Quelle für die Seite (Issue #134)

„Meine Organisation“ ist das Standardformular von Sulu für Organisationen (Logo, Name, Kontaktdaten, Adressen, Bankkonten), mit unserem Feld „Branchen“ statt Kategorien und Tags. **Weggelassen** sind Dachgesellschaft, Gesellschaft, UID, Notiz, Hauptkontakt (er würde die Personen anderer Mitglieder auflisten und brauchte `sulu.contact.people`) und Tags. Das Mitglied braucht keine zusätzlichen Rechte: Adressarten, Länder und Kontaktarten kommen aus `/admin/config`.

- **Kontaktdaten** (`contactDetails`: E-Mails, Telefone, Faxe, Webseiten, Social Media) prüft `ContactDetailsData` streng (Format, Länge, höchstens 5 je Art, Art Pflicht, leere Einträge entfallen) und reicht sie danach an Sulus `AccountManager` weiter (`process*`). Der Abgleich läuft dort über die Id, nur eigene Einträge; eine fremde Id wird zu einer Meldung (400). Sulu löst dabei nur die Verknüpfung, die Zeilen der Kontaktdaten bleiben bis zum Löschen des Mitglieds (dann entfernt sie `MemberOrganisationDetailsRemover`).
- **Adressen** (`addresses`) und **Bankkonten** (`bankAccounts`) gleicht `OrganisationProfile` selbst per Id ab (`AddressData`, `BankAccountData`, `Iban`): fremde Ids werden abgelehnt, fehlende Karten werden samt Datenzeile gelöscht (Sulu ließe die IBAN in der Tabelle stehen), `BankAccount.public` ist immer `false` (Sulu wertet es nie aus). Genau eine Adresse ist die **Hauptadresse** (`AccountAddress.main`): die markierte, sonst die erste.
- **Schlüssel fehlt im Payload** (`null`) = nichts ändern, **leere Liste** = alles entfernen.
- **Eine Quelle für die Seite:** Beim Speichern der Organisation überträgt `MemberPageTitleSync::pageFields()` Logo, Hauptadresse (Straße + Nr., PLZ, Ort), erste Telefonnummer und erste Webseite auf die Seite, zusammen mit Titel und Branchen. Leere Werte leeren das Seitenfeld. Templates und Mitglieder-Übersicht lesen weiter die Seitenfelder. Im Projekt sind diese Felder in `config/templates/fragments/clicklocal-mitglied-felder.xml` mit `disabledCondition="_member"` für Mitglieder gesperrt, serverseitig setzt `MemberPageGuardListener` sie beim Speichern der Seite auf den aktuellen Stand zurück. Admins dürfen sie weiter ändern; eine Änderung des Admins gilt bis zum nächsten Speichern der Organisation.
- **Bestehende Mitglieder** (Seiten, die vor #134 allein gepflegt wurden): `clicklocal:organisation:abgleichen` (Trockenlauf, `--apply`) übernimmt Logo, Telefon, Webseite und Adresse der Seite in die Organisation, **nur wo die Organisation leer ist**, und füllt danach die Seite aus der Organisation. Vorher einen Datenbank-Dump machen.
- **Kontaktformular:** Empfänger ist die erste E-Mail-Adresse der Organisation (`getMainEmail()` von Sulu).
- **Nie öffentlich:** `NoPublicBillingDataTest` prüft, dass kein Twig-Template des Bundles `bankAccounts`, `iban` oder Adressen eines Kontos liest. Wer im Projekt eine Kontoauswahl (`account_selection`) auf eine Seite legt, gibt damit alle Daten des Kontos an das Template: nicht tun.
- **Grenzen:** Sulus Karten zeigen alle Felder (Titel, Art, Bundesland, Postfach, Koordinaten, Notiz) und kennen keinen Kontoinhaber. Die Seite zeigt nur die erste Telefonnummer und die erste Webseite. Keine Migration.

## Ausgehende Links der Mitglieder-Seiten mit UTM-Parametern (Issue #138)

Der Link zur eigenen Website eines Mitglieds bekommt `utm_source`, `utm_medium` und `utm_campaign`. Das Mitglied sieht so in seiner Statistik (Matomo, Analytics), wer von der ClickLocal-Seite kommt. Es sind reine URL-Parameter: Auf dieser Seite wird nichts erfasst, es gibt keinen Cookie und keinen Consent. Die Datenschutzerklärung sollte den Satz enthalten, dass Links zu Websites der Mitglieder zur Herkunftsangabe Parameter tragen.

- **Immer an**, nicht abschaltbar. Gekennzeichnet wird nur die Website des Mitglieds. Der Routenlink (OpenStreetMap), `tel:`-Links, Anker, die JSON-LD-Angabe `sameAs` und Links aus Texteditor und Theme-Blöcken bleiben unverändert.
- **Twig-Funktion** `wsc_clicklocal_outbound(url)` (`OutboundLinkExtension`, Logik in `OutboundLinks`). Das Projekt setzt in `partials/_mitglied_head.html.twig` und `clicklocal_mitglied.html.twig` `website_link` und gibt ihn in den Kopf-Partials aus. Der angezeigte Text bleibt die reine Adresse.
- **Regeln:** Nur `http(s)`-Links zu einem anderen Host als die eigene Domain (ohne `www.`). Eine andere Subdomain der eigenen Domain gilt als fremd. Vorhandene Parameter bleiben, ein schon gesetztes `utm_*` wird weder überschrieben noch doppelt angehängt, ein `#…` bleibt am Ende. Bei einem Fehler kommt die URL unverändert zurück.
- **Werte** unter ClickLocal → Einstellungen, Abschnitt „Links der Mitglieder-Seiten“. Erlaubt sind Buchstaben ohne Umlaute, Ziffern und `. _ ~ -` (höchstens 100 Zeichen). Leer heißt Standard:

| Parameter | Standard |
|---|---|
| `utm_source` | Host der Anfrage ohne `www.` (zum Beispiel `clicklocal.einkaufen-kueps.de`). Wer eine feste Quelle will, trägt sie ein. |
| `utm_medium` | `referral` |
| `utm_campaign` | Name der Gemeinschaft (Marke aus den Mail-Einstellungen) in Kleinbuchstaben mit Bindestrich, Umlaute umgeschrieben, zum Beispiel `werbegemeinschaft-kueps` |

- **Migration:** `Version20261229100000` fügt der Tabelle `wsc_clicklocal_einstellungen` die Spalten `utm_source`, `utm_medium`, `utm_campaign` hinzu (alle leer = Standard). Vor der Migration speichert das Formular nicht, die Seiten laufen mit den Standards weiter.

## Cron per URL (Issue #86)

Bei Hostings, deren Cronjobs nur eine URL aufrufen können (All-Inkl KAS), gibt es statt der vier Cron-Befehle eine Adresse: `https://<domain>/cron/clicklocal/<CRON_TOKEN>`. Sie braucht dieselbe Variable `CRON_TOKEN` wie die Task-URL des Projekts (`/cron/task-run/<CRON_TOKEN>`), ohne die Variable und bei falschem Token antwortet sie mit 404.

- **Ein Cronjob alle 15 Minuten reicht.** Jeder Job meldet nur einmal oder drosselt sich selbst, ein häufiger Aufruf schadet nicht. Es gibt dafür keine eigene Tabelle.
- **Was läuft** (`Service/CronJobs`): Hinweis „Slide ist abgelaufen“ an die Mitglieder (wie `clicklocal:slides:ablauf-melden`), Sammel-Mail „Zu prüfen“ (`clicklocal:pruefungen:melden`), Mail bei Monitor-Ausfall (`clicklocal:monitore:ausfall-melden`) und das Löschen alter Formular-Einträge (`clicklocal:anfragen:aufraeumen --apply`, nur wenn unter Einstellungen eine Löschfrist steht, sonst wird nie gelöscht).
- **Antwort:** `OK` (200) oder `ERROR` (500). Ein Fehler in einem Job stoppt die anderen nicht, die Einzelheiten stehen im Log (`Cron job … failed`). Die Antwort ist `no-store` und `noindex`.
- **Einbinden:** Die Route steht in `routing_website.yaml` und kommt mit dem Import von `config/routes/wsc_clicklocal.yaml`, im Projekt ist nichts weiter zu tun. Die Befehle bleiben für Hostings mit echtem Cron und zum Testen von Hand.

## Medien-Ordner und Unterordner der Mitglieder

Jedes Mitglied hat einen Ordner `mitglied-<id>` unter `mitgliederdaten` und darin den Standardordner `Slides` (`mitglied-<id>-slides`). Beides legt der Provisioner beim Anlegen des Mitglieds an.

- Das Mitglied darf im eigenen Ordner **Unterordner anlegen, umbenennen, verschieben und löschen**, auch unterhalb von `Slides`. Den Hauptordner und `Slides` selbst kann es nicht umbenennen, verschieben oder löschen.
- Sulu gibt Rechte nicht an Unterordner weiter und legt für neue Ordner keine Rechte an. Der `MemberMediaRootListener` prüft deshalb jede Ordner-Änderung (Anlegen unter `parent`, Ändern und Löschen über die Id, Verschieben über `destination`): sie muss im eigenen Ordnerbaum liegen, sonst 403. Bei Änderungen entfernt er `parent` und `type` aus der Anfrage. Nach dem Anlegen setzt er die Rechte (Ansehen, Hinzufügen, Bearbeiten, Löschen) nur für die Rolle des Mitglieds. Schlägt das fehl, wird der neue Ordner wieder entfernt.
- Der Hauptordner des Mitglieds wird über den Rollen-Schlüssel `clicklocal_mitglied_<id>` und den Ordner-Schlüssel `mitglied-<id>` gefunden, nicht mehr über die Zahl der Ordner mit Schreibrecht.
- Bilder für Slides und das Logo dürfen aus dem ganzen eigenen Baum kommen, nicht aus einem anderen Baum.
- Beim Löschen eines Mitglieds gehen alle Unterordner mit samt Dateien, Vorschaubildern, Papierkorb- und Protokollzeilen.
- Bestehende Mitglieder bekommen `Slides` mit dem Befehl `clicklocal:ordner:slides-ergaenzen` (Trockenlauf zeigt die Zahl, `--apply` legt an, `--locale` setzt die Sprache des Titels, Standard `de`). Vorhandene Bilder werden nicht verschoben.
- Rechte von Ordnern, die ein Mitglied gelöscht hat, bleiben als Zeilen in `se_access_controls` stehen (Sulu räumt sie nicht auf). Sie sind ohne Wirkung und verschwinden beim Löschen der Rolle.

## Menüpunkt „Meine Medien“ für Mitglieder (Issue #129)

Mitglieder sehen im Admin den Punkt **Meine Medien**. Sie sehen dort nur den eigenen Ordnerbaum und können Bilder hochladen und beschreiben (Titel, Beschreibung, Alt-Text) sowie Unterordner anlegen.

- **Kein allgemeines Medien-Recht.** Sulu zeigt das Menü „Medien“ nur Benutzern mit dem Recht `sulu.media.collections`. Die Rolle eines Mitglieds bekommt es **nicht**: Ordner ohne eigene Rechte-Einträge fallen auf dieses Recht zurück, ein Mitglied käme sonst an die Medien der Admins. Stattdessen registriert `MeineMedienAdmin` Sulus Medien-Ansichten unter Sulus eigenen Ansichtsnamen (die Übersicht hat sie fest einprogrammiert) für Benutzer, die das Recht `wsc.clicklocal.meine_medien` haben, aber kein allgemeines Medien-Recht. Admins sehen weiter Sulus eigenes Menü.
- **Welche Ordner und Dateien erreichbar sind**, entscheiden weiter die Rechte der Ordner und der `MemberMediaRootListener`. Im DDEV geprüft: fremde Medien und Ordner liefern 403 (lesen, ändern, löschen, verschieben, hochladen), auch mit `collection` im Body oder als `ids`/Suche. Wurzel und `Slides` bleiben geschützt.
- **Rechte der Rolle:** `wsc.clicklocal.meine_medien` (Ansehen, Hinzufügen, Bearbeiten, Löschen) und `sulu.settings.tags` (nur Ansehen, sonst zeigt das Tag-Feld im Medien-Formular einen Fehler). Neue Mitglieder bekommen beides vom Provisioner (`MeineMedienAdmin::MEMBER_RIGHTS`).
- **Bestehende Mitglieder:** `clicklocal:rollen:medien-ergaenzen` (Trockenlauf zeigt die Zahl, `--apply` ergänzt). Er ergänzt nur fehlende Rechte dieser beiden Einträge.

## HTML-Mails (MJML)

Alle Mails des Bundles haben dasselbe Layout: Header (Name, optional Logo, Markenfarbe), je Mail ein eigener Body, Footer (Hinweis „automatisch versendet“, Links zu Website und Datenschutzerklärung). Jede Mail besteht aus HTML und der Textfassung (`*.txt.twig`, mit `_footer.txt.twig`).

- **Marke** (Parameter, in der Projekt-`services.yaml` überschreibbar; was ein Admin unter Einstellungen → ClickLocal → „Mails“ einträgt, geht vor): `wsc_sulu_clicklocal.mail_brand_name` (Standard „ClickLocal“), `mail_brand_logo_url` (vollständige http(s)-Adresse, leer = nur Name), `mail_brand_color` (`#rrggbb`, Standard `#1a56db`), `mail_website_url` (leer = kein Link). Der Datenschutz-Link kommt aus `wsc_sulu_clicklocal.privacy_url`. Ungültige Werte fallen auf den Standard zurück.
- **Quelle:** `mail-src/layout/` (Head, Header, Footer) und `mail-src/bodies/` (je Mail eine Datei). Die HTML-Dateien in `src/Resources/views/mail/*.html.twig` sind **erzeugt**, nicht von Hand ändern.
- **Neu bauen** (nur in der Entwicklung, der Server braucht kein Node), im Bundle-Ordner:
  `docker run --rm --user "$(id -u):$(id -g)" -e HOME=/tmp -v "$PWD:/app" -w /app node:22 sh -c 'npm ci --ignore-scripts && npm run build:mails'`
  Das Ergebnis wird committet. Die CI baut neu und schlägt fehl, wenn es vom Repo abweicht.
- Versand immer über `WSC\SuluClickLocal\Mail\MailFactory::fill($email, $schlüssel, $variablen, $platzhalter)`. Der Schlüssel steht in `MailTexts::CATALOG` (bei mehreren Fällen mit Punkt, zum Beispiel `slide_result.abgelehnt`), Betreff und Haupttext setzt die Factory. Der Mail-Teil liegt bewusst getrennt (Namespace `Mail\`, `mail-src/layout/`), damit er später in ein eigenes Bundle ausgelagert werden kann.
- `mjml` ist nur ein Build-Werkzeug (devDependency, nicht im Release-ZIP). `npm audit` meldet dort Befunde in `domutils` und `parse5`; sie betreffen nur den Build mit eigenen Quelldateien.

### Texte und Marke im Admin (Issue #84)

Unter **Einstellungen → ClickLocal → Mails** pflegen Admins mit dem Recht `wsc.clicklocal.mail_texte`:

- **Aussehen:** Name der Gemeinschaft, Logo (Bild aus der Medienverwaltung, wird als kleine Kopie `wsc_mail_logo` mit vollständiger Adresse in die Mails gesetzt), Farbe (`#rrggbb`), Website. Leer = Parameter der Installation, sonst Standard. Der Name steht immer auch als Text im Kopf, falls das Mailprogramm Bilder nicht lädt.
- **Betreff und Haupttext je Mail** (Einladung, Slide freigegeben/abgelehnt/gesperrt, Seite veröffentlicht/nicht veröffentlicht, Slide abgelaufen, Prüfung nötig einzeln und als Sammel-Mail, Monitor offline einzeln und mehrere). Leer = Standardtext aus `MailTexts::CATALOG`. Absätze trennt eine Leerzeile.
- **Platzhalter** in geschweiften Klammern, je Mail festgelegt (zum Beispiel `{organisation}`, `{titel}`, `{ablauf}`). Beim Speichern werden unbekannte Platzhalter abgelehnt. Die Werte setzt PHP als Text ein, der Haupttext wird nie als Twig ausgeführt und beim Ausgeben maskiert (HTML und Text).
- **Fest im Template bleiben:** Anrede, Begründung, Listen (Monitore, Mitglieder), Button und Link, Fußzeile. Der Link kann also nicht versehentlich fehlen.
- **Testmail:** Mail wählen und speichern, dann geht sie mit Beispielwerten an die E-Mail-Adresse des angemeldeten Admin-Benutzers (Betreff mit „[Test]“). Die Auswahl wird nicht gespeichert.
- **Recht für bestehende Rollen:** neue Rechte bekommen bestehende Rollen nicht von selbst. `clicklocal:rollen:mail-texte-ergaenzen` (erst ohne, dann mit `--apply`) gibt jeder Rolle mit dem Recht für die Einstellungen auch das Recht für die Mail-Texte.
- **Migration:** `Version20261227120000` fügt der Tabelle `wsc_clicklocal_einstellungen` fünf Spalten hinzu. Bis sie läuft, gelten die Standards und die Mails gehen weiter raus.
- **Nicht enthalten:** die Bestätigung des Kontaktformulars (Texte kommen vom Form-Bundle).

#### „Passwort vergessen“ (Mail von Sulu)

Sulu sendet diese Mail selbst (`Sulu\Bundle\SecurityBundle\Controller\ResettingController`, Service `sulu_security.resetting_controller`). Das Bundle tauscht per Compiler-Pass (`ResettingControllerPass`) nur die Klasse gegen `WSC\SuluClickLocal\Security\ResettingController`. Sie ersetzt die zwei protected Methoden `getSubject()` und `getMessage()`: Betreff und Haupttext kommen aus `MailTexts` (Schlüssel `password_reset`, im Tab „Mails“ editierbar, keine Platzhalter), der HTML-Körper aus dem Mail-Layout. Token, Link, Gültigkeit (24 Stunden), Versandgrenze (`sulu_security.reset_password.mail.token_send_limit`) und Absender (`sulu_security.reset_password.mail.sender`) bleiben Sulus.

- **Nur HTML:** Sulu setzt nur `->html()`, einen Textteil gibt es nicht (wie vorher). `password_reset.txt.twig` ist nur für den Template-Test und die Testmail da.
- **Betreff nur deutsch:** Sulu übersetzt ihn sonst je Sprache des Admin-Benutzers.
- **Rückfall:** Schlägt das Rendern fehl, geht Sulus eigene Mail raus, das Zurücksetzen bricht nie.
- **Sulu-Updates:** Ändern sich die Signaturen von `getSubject()` oder `getMessage()` im Sulu-`ResettingController`, bricht der Test `tests/Security/ResettingControllerTest.php`.
- **Keine Projekt-Konfiguration nötig** (`sulu_security.reset_password.mail.template` wird nicht mehr benutzt).
