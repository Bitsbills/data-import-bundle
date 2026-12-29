<p align="center">
  <picture>
    <source srcset="./docs/img/catlyn-logo-dark-bg.svg" media="(prefers-color-scheme: dark)" />
    <img src="./docs/img/catlyn-logo-light-bg.svg" alt="Catlyn" width="300" />
  </picture>
</p>

<h1 align="center">Data Import Bundle</h1>

<h3 align="center">Import data objects from Excel, CSV and JSON files with templates that editors build in the Catlyn admin</h3>

<p align="center">
  <a href="https://github.com/catlynmdm/data-import-bundle/actions/workflows/ci.yaml"><img src="https://github.com/catlynmdm/data-import-bundle/actions/workflows/ci.yaml/badge.svg" alt="CI" /></a>
  <a href="https://packagist.org/packages/catlyn/data-import-bundle"><img src="https://img.shields.io/packagist/v/catlyn/data-import-bundle?label=packagist&color=2ea44f" alt="Packagist" /></a>
  <a href="LICENSE.md"><img src="https://img.shields.io/badge/license-GPLv3-2ea44f" alt="GPLv3" /></a>
  <a href="https://github.com/catlynmdm/catlyn"><img src="https://img.shields.io/badge/Catlyn-1.x%20LTS-1d4ed8" alt="Catlyn 1.x LTS" /></a>
  <img src="https://img.shields.io/badge/PHP-8.5%20%7C%208.4-777BB4?logo=php&logoColor=white" alt="PHP 8.5 and 8.4" />
</p>

<p align="center">
  <a href="https://github.com/catlynmdm/catlyn"><b>Catlyn</b></a> ·
  <a href="https://docs.catlyn.io"><b>Documentation</b></a> ·
  <a href="https://catlyn.io"><b>Website</b></a> ·
  <a href="mailto:hello@catlyn.io"><b>hello@catlyn.io</b></a>
</p>

An import template says where a file comes from, how a row finds its object, and which column goes into which field.
Editors build templates in the admin, try them on the first rows of a file, and run them. The import runs in the
background, and every refused row is listed with the reason.

It replaces the Pimcore Data Importer, which needs `pimcore/pimcore` and can't be installed with Catlyn. A console
command converts existing Data Importer configurations into templates.

![The template editor](docs/img/editor.png)

## What you get

- **Templates in the admin:** source, mappings, how rows find their object, folder, publishing, schedule and who may
  run it, on one screen. Templates can be copied, and exported or imported as JSON.
- **Excel, CSV and JSON files:** uploaded, on the server, or downloaded from a URL. Columns are referenced by header or
  by position.
- **Strict values:** numbers, dates, Yes/No, select options and related objects are checked. A row with a bad value is
  refused with a message such as `SKU A-1 not imported: Price "12,5x" is not a number`, and the import goes on.
- **Preview first:** the editor shows what the first rows would create or change, and a dry run checks a whole file
  without saving.
- **Classification Store:** a column per key, units for quantity values, and an empty cell keeps the stored value.
- **Relations and assets:** find related objects by a field, path or id, and download images from URLs into image,
  gallery or relation fields, reusing assets already downloaded from the same URL.
- **Background runs:** Symfony Messenger processes rows in batches, with a progress bar, cancel, run again and a
  CSV of the refused rows. Unchanged rows are skipped.
- **An Excel sheet per template:** the columns of the template, required ones marked `*`, dropdowns for select options
  and related objects, number checks and a note per column. Send it to whoever fills in the data.
- **Schedules:** a cron expression per template, for files on the server or at a URL.
- **Extension points:** your own match strategies, operators, targets, sheet lists and events, as tagged services.

## Requirements

- Catlyn 1.x with the classic admin (`catlyn/admin-ui-classic-bundle`)
- PHP 8.4 or 8.5
- A Messenger worker for background runs (the Doctrine transport works without extra infrastructure)

## Quick start

```bash
composer require catlyn/data-import-bundle
```

```php
// config/bundles.php
Catlyn\DataImportBundle\CatlynDataImportBundle::class => ['all' => true],
```

```bash
bin/console catlyn:bundle:install CatlynDataImportBundle
bin/console assets:install --symlink --relative
bin/console messenger:consume catlyn_data_import   # keep this running, e.g. with supervisord
```

Reload the admin and open **Data Import**. The [installation guide](docs/installation.md) covers permissions,
configuration and the worker.

## Documentation

- [Installation and configuration](docs/installation.md)
- [Your first template in five minutes](docs/first-template.md)
- [Operators, targets and match strategies](docs/operators-and-targets.md)
- [Extending the bundle](docs/extending.md): your own strategies, operators, targets, sheet lists and events
- [Migrating from the Pimcore Data Importer](docs/migrating-from-pimcore.md)
- [Console commands](docs/console.md)

## Contributing

Bug reports and pull requests are welcome. See [CONTRIBUTING.md](CONTRIBUTING.md). Report security issues privately,
as described in [SECURITY.md](SECURITY.md).

## License

GNU General Public License version 3, see [LICENSE.md](LICENSE.md). Third-party components are listed in
[THIRD-PARTY-NOTICES.md](THIRD-PARTY-NOTICES.md).
