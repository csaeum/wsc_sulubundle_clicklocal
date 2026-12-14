# WSC Sulu Schaufenster Bundle

Sulu-3-Bundle für Vereine, Werbegemeinschaften und Institutionen: Mitglieder, Monitore und Slideshow mit Freigabe-Workflow.

> **Stand:** Grundgerüst. Entities, Admin und Slideshow werden Schritt für Schritt aufgebaut, siehe `Projekt.md`.

## Installation

```bash
composer require wsc/sulu-schaufenster-bundle
```

Die Bundle-Klasse in `config/bundles.php` eintragen, falls Symfony Flex es nicht tut:

```php
WSC\SuluSchaufenster\WSCSuluSchaufensterBundle::class => ['all' => true],
```

## Voraussetzungen

- PHP >= 8.4
- Sulu ^3.0

## Entwicklung

```bash
composer update
composer cs-check
composer phpstan
composer test
```

Getestet wird im DDEV, siehe `docs/setup.md`.

## Lizenz

AGPL-3.0-or-later, siehe `LICENSE`.
