# Einrichtung in einem Projekt

Was nach dem Einbinden des Bundles in einer neuen Installation einmalig zu tun ist.

## 1. Parameter

| Parameter | Bedeutung | Pflicht |
|---|---|---|
| `wsc_sulu_schaufenster.members_parent_page_uuid` | Seite, unter der die Mitglieder-Seiten angelegt werden (z. B. „Mitglieder“) | ja, sonst bricht das Anlegen eines Mitglieds mit einer Meldung ab |
| `wsc_sulu_schaufenster.mail_sender` | Absenderadresse der Einladungs-Mail (alternativ `sulu_security.reset_password.mail.sender`) | ja, sonst wird nichts angelegt. SPF und DKIM müssen zur Domain passen |
| `wsc_sulu_schaufenster.members_collection_key` | Schlüssel des Medien-Ordners, der die Mitglieder-Ordner enthält (Standard `mitgliederdaten`) | nein |
| `wsc_sulu_schaufenster.member_page_template` | Template der neuen Mitglieder-Seiten | nein |
| `wsc_sulu_schaufenster.invitation_validity` | Gültigkeit des Einladungslinks (Standard `P14D`) | nein |

## 2. Rechte der Admin-Rolle

Neue Sicherheitskontexte vergibt Sulu nicht automatisch. Ohne diesen Schritt fehlt der Menüpunkt „Mitglieder“:

1. Admin → **Einstellungen → Benutzerrollen**, die Admin-Rolle (in Sulu standard „User“) öffnen.
2. Im Block **„Schaufenster“** bei **Mitglieder** Ansehen, Hinzufügen, Bearbeiten und Löschen setzen, speichern.
3. Neu laden oder ab- und wieder anmelden.

**Meine Organisation** und **Meine Seite** bekommt nur die Mitglieder-Rolle. Der Provisioner setzt sie beim Anlegen eines Mitglieds selbst.

## 3. Mitglied anlegen und Einladung

- **Mitglieder → Neu:** Organisation (vorher unter Kontakte angelegt) und Kontaktperson wählen. Beim Speichern entstehen Seite, Ordner, Rolle, Benutzer und die Einladungs-Mail.
- **Einladung erneut senden:** im Formular des Mitglieds, Knopf in der Werkzeugleiste. Sie geht an alle Benutzer des Mitglieds, die sich noch nie angemeldet haben, mit einem neuen Link (der alte wird ungültig). Wer sich schon angemeldet hat und das Passwort vergisst, nutzt „Passwort vergessen“.
- Schlägt nur die Mail fehl, bleibt das Mitglied bestehen und die Meldung sagt das. Dann „Einladung erneut senden“.
