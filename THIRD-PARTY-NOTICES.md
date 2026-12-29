# Third-party notices

The Catlyn Data Import Bundle is written from scratch for Catlyn. It contains no code of the Pimcore Data Importer
(`pimcore/data-importer`) or of the Pimcore DataHub. The migration command reads the Data Importer's stored
configuration format to convert it; it does not use or include Pimcore code.

The bundle doesn't ship any third-party code. Composer installs these libraries alongside it, each under its own
license:

| Library | Used for | License |
|---|---|---|
| [catlyn/catlyn](https://github.com/catlynmdm/catlyn) and [catlyn/admin-ui-classic-bundle](https://github.com/catlynmdm/admin-ui-classic-bundle) | the platform and the admin | GPL-3.0-only |
| [phpoffice/phpspreadsheet](https://github.com/PHPOffice/PhpSpreadsheet) | reading Excel files and writing the template's Excel sheet | MIT |
| [doctrine/dbal](https://github.com/doctrine/dbal) | templates, runs and logs in the database | MIT |
| [symfony/*](https://github.com/symfony/symfony) (console, messenger, doctrine-messenger, http-client, security-csrf, yaml, ...) | console commands, background runs, downloads, CSRF protection, reading DataHub YAML | MIT |
