# Setup: DDEV-Testprojekt

Getestet wird im DDEV-Projekt `~/Entwicklungsumgebung/ddev/sulu-bundles/` (PHP 8.4, MariaDB, Sulu 3). Der Quellcode liegt in
`~/Entwicklungsumgebung/Forgejo/Sulu-Bundles/wsc_sulubundle_schaufenster/` und wird **nie** im DDEV bearbeitet, sondern per `rsync` gespiegelt:

```bash
rsync -a --delete \
  --exclude=.git --exclude=.idea --exclude=vendor --exclude=composer.lock \
  ~/Entwicklungsumgebung/Forgejo/Sulu-Bundles/wsc_sulubundle_schaufenster/ \
  ~/Entwicklungsumgebung/ddev/sulu-bundles/packages/wsc_sulubundle_schaufenster/
```

Einbinden als Composer-Path-Repository:

```bash
cd ~/Entwicklungsumgebung/ddev/sulu-bundles
ddev composer config repositories.wsc-schaufenster \
  '{"type":"path","url":"./packages/wsc_sulubundle_schaufenster","options":{"symlink":true}}'
ddev composer require wsc/sulu-schaufenster-bundle:@dev
```

Prüfungen im Bundle-Verzeichnis im DDEV:

```bash
ddev exec "cd packages/wsc_sulubundle_schaufenster && composer update && composer cs-check && composer phpstan && composer test"
```

Migrationen nie ohne ausdrückliche Bestätigung ausführen.
