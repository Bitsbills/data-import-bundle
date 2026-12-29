# Console commands

## catlyn:data-import:run

Imports a file with a template, in the console, and prints the log.

```bash
bin/console catlyn:data-import:run "ACME products" --file=var/import/acme.xlsx
bin/console catlyn:data-import:run 12 --dry-run --limit=100     # check the first 100 rows, save nothing
bin/console catlyn:data-import:run 12 --queue                    # hand it to the Messenger workers
```

| Option | |
|---|---|
| `template` | name or id |
| `--file`, `-f` | the file; default: the template's source (uploaded file, path or URL) |
| `--dry-run` | check every row and show what would change, without saving |
| `--limit`, `-l` | only the first N rows |
| `--queue` | start a background run instead of importing here |
| `--show` | how many log lines to print (default 50) |

The exit code is 1 when the run failed (for example, the file can't be read). Refused rows don't fail the run: they
are in the log.

## catlyn:data-import:list

Lists the templates with their group, class, whether they are active, their schedule and their last run.

## catlyn:data-import:export

Writes templates as JSON files, one per template, to keep them in git or move them to another system. Everything but
the uploaded file is exported.

```bash
bin/console catlyn:data-import:export config/data-import                  # all templates
bin/console catlyn:data-import:export config/data-import "ACME products"   # some, by name or id
```

## catlyn:data-import:import-template

Creates templates from those JSON files.

```bash
bin/console catlyn:data-import:import-template config/data-import          # every .json file in the folder
bin/console catlyn:data-import:import-template acme.json --overwrite       # replace the template of the same name
```

Without `--overwrite`, a template whose name exists is imported under a new name ("ACME products (copy)").

## catlyn:data-import:migrate-from-data-importer

Creates templates from Pimcore Data Importer configurations. See
[Migrating from the Pimcore Data Importer](migrating-from-pimcore.md).

## Messenger

```bash
bin/console messenger:consume catlyn_data_import
bin/console messenger:stats catlyn_data_import
bin/console messenger:failed:show
```
