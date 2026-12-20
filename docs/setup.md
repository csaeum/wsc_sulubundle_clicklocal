# Setup: DDEV-Testprojekt

Getestet wird im DDEV-Projekt `~/Entwicklungsumgebung/ddev/sulu-bundles/` (PHP 8.4, MariaDB, Sulu 3). Der Quellcode liegt in
`~/Entwicklungsumgebung/Forgejo/Sulu-Bundles/wsc_sulubundle_clicklocal/` und wird **nie** im DDEV bearbeitet, sondern per `rsync` gespiegelt:

```bash
rsync -a --delete \
  --exclude=.git --exclude=.idea --exclude=vendor --exclude=composer.lock \
  ~/Entwicklungsumgebung/Forgejo/Sulu-Bundles/wsc_sulubundle_clicklocal/ \
  ~/Entwicklungsumgebung/ddev/sulu-bundles/packages/wsc_sulubundle_clicklocal/
```

Einbinden als Composer-Path-Repository:

```bash
cd ~/Entwicklungsumgebung/ddev/sulu-bundles
ddev composer config repositories.wsc-clicklocal \
  '{"type":"path","url":"./packages/wsc_sulubundle_clicklocal","options":{"symlink":true}}'
ddev composer require wsc/sulu-clicklocal-bundle:@dev
```

Prüfungen im Bundle-Verzeichnis im DDEV:

```bash
ddev exec "cd packages/wsc_sulubundle_clicklocal && composer update && composer cs-check && composer phpstan && composer test"
```

Migrationen nie ohne ausdrückliche Bestätigung ausführen.
