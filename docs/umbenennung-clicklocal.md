# Umstellung von „Schaufenster“ auf „ClickLocal“

Das Projekt heißt seit 2026-12 **ClickLocal**. Dieses Bundle wurde mit umbenannt. Wer eine Installation mit
dem alten Namen betreibt (Stage, DDEV, spätere Live-Installation), führt die Schritte unten **einmal** und
**in dieser Reihenfolge** aus. Frische Installationen brauchen sie nicht.

## Was sich ändert

| Alt | Neu |
|---|---|
| Paket `wsc/sulu-schaufenster-bundle` | `wsc/sulu-clicklocal-bundle` |
| Namespace `WSC\SuluSchaufenster` | `WSC\SuluClickLocal` |
| Umgebungsvariablen `WSC_SCHAUFENSTER_*` | `WSC_CLICKLOCAL_*` (`MAIL_SENDER`, `MEMBERS_PARENT_PAGE`, `TERMS_URL`) |
| Parameter `wsc_sulu_schaufenster.*` | `wsc_sulu_clicklocal.*` |
| Tabellen `wsc_schaufenster_*` (6) | `wsc_clicklocal_*` |
| Security-Kontexte `wsc.schaufenster.*` | `wsc.clicklocal.*` |
| Rollen-Schlüssel `schaufenster_mitglied_<id>` | `clicklocal_mitglied_<id>` |
| Seiten-Templates `schaufenster_mitglied_a`, `_b`, `schaufenster_mitglieder_uebersicht` | `clicklocal_…` |
| Befehle `schaufenster:*` | `clicklocal:*` |
| Cron-Adresse `/cron/schaufenster/<CRON_TOKEN>` | `/cron/clicklocal/<CRON_TOKEN>` |
| Admin-Adressen `/admin/…/schaufenster-…` | `/admin/…/clicklocal-…` (alte Lesezeichen gehen nicht mehr) |

Das **Monitor-Adressschema** `https://<domain>/monitor/<kennung>` und der Pfad `/cron/task-run/<CRON_TOKEN>` bleiben
unverändert. Die Monitore laufen also ohne Eingriff weiter.

## Schritte

1. **Datenbank sichern** (Dump der Stage bzw. des Servers). Ohne Sicherung nicht fortfahren.
2. **Code einspielen:** neues Paket im Projekt (siehe Projekt-Doku), `deploy.sh build` und `upload`.
3. **Umgebungsvariablen** in der `.env.local` des Servers umbenennen: `WSC_SCHAUFENSTER_MAIL_SENDER` →
   `WSC_CLICKLOCAL_MAIL_SENDER`, entsprechend `…_MEMBERS_PARENT_PAGE` und `…_TERMS_URL`. Die Werte bleiben gleich.
4. **Namespace der Migrationen anpassen.** Doctrine speichert in `doctrine_migration_versions` den vollen
   Klassennamen. Ohne diesen Schritt hielte es alle neun alten Migrationen für neu und scheiterte beim Anlegen
   der schon vorhandenen Tabellen:
   ```sql
   UPDATE doctrine_migration_versions
   SET version = REPLACE(version, 'WSC\\SuluSchaufenster\\Migrations', 'WSC\\SuluClickLocal\\Migrations');
   ```
5. **Migration ausführen** (nur nach Bestätigung): `php bin/console doctrine:migrations:migrate`.
   Sie benennt in einem Zug um:
   - die sechs Tabellen samt Fremdschlüsseln und Indexnamen,
   - die gespeicherten Rechte (`se_permissions`), Rollen-Schlüssel (`se_roles`), Seiten-Templates
     (`pa_page_dimension_contents`) und gemerkten Listen-Filter (`se_user_settings`),
   - den Betreff des Kontaktformulars („Anfrage über Ihre Seite bei ClickLocal“), sofern er noch dem Standardtext entspricht.

   Sie lässt sich mit `doctrine:migrations:execute --down WSC\\SuluClickLocal\\Migrations\\Version20261220120000`
   rückgängig machen. Der Namespace-Schritt oben bleibt dann bestehen (nur den Namespace zurücksetzen, falls das
   alte Bundle wieder eingespielt wird).
6. **Caches leeren:** `bin/console`, `bin/adminconsole` und `bin/websiteconsole` je `cache:clear`, dazu
   `bin/websiteconsole fos:httpcache:clear` und `bin/adminconsole assets:install public`.
7. **Cronjob im KAS ändern:** die URL `/cron/schaufenster/<CRON_TOKEN>` auf `/cron/clicklocal/<CRON_TOKEN>` umstellen.
   Bis dahin antwortet die alte Adresse mit 404, die Mails „Zu prüfen“, „Slide abgelaufen“ und „Monitor offline“
   bleiben aus.
8. **Prüfen:** Anmeldung, „Meine Seite“ eines Mitglieds, Mitglieder-Übersicht, Monitor-Adresse, Kontaktformular,
   Cron-Adresse (`OK`).

## Rechte nach der Umstellung

Die Rechte der Rollen bleiben erhalten, denn die Migration schreibt nur die Kontextnamen um. Prüfe trotzdem einmal
unter Einstellungen → Benutzerrollen, dass die Admin-Rolle im Block **ClickLocal** alle Haken hat.

## Innerhalb des Projekts

Der Projekt-Teil der Umstellung (Konfigurationsdateien, Seiten-Templates im XML, Theme, DDEV) steht in der
Projekt-Doku (`docs/umbenennung-clicklocal.md` im Projekt).
