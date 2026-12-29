# Migrating from the Pimcore Data Importer

`catlyn:data-import:migrate-from-data-importer` turns Pimcore Data Importer configurations into templates of the
same name. What has an equivalent is converted. What hasn't is listed in the output and kept in the template's notes,
which the editor shows at the top of the template until someone dismisses them. Nothing is guessed silently.

## Run it

After the database was migrated from Pimcore to Catlyn, the configurations are still in the settings store:

```bash
bin/console catlyn:data-import:migrate-from-data-importer --dry-run   # show what would happen
bin/console catlyn:data-import:migrate-from-data-importer             # create the templates
```

From files instead (DataHub's JSON export of a configuration, or the YAML files of `var/config/data_hub`):

```bash
bin/console catlyn:data-import:migrate-from-data-importer -f export/products.json -f var/config/data_hub/example.yaml
```

Only some configurations: name them. Templates that already exist are skipped unless you pass `--overwrite`.

```bash
bin/console catlyn:data-import:migrate-from-data-importer supplier_acme supplier_ortho --overwrite
```

The output, for each configuration:

```
supplier_acme
-------------

  Class Product, 8 mapping(s), match by field
  ! Source: Upload the file again (uploaded files are not migrated).
  ! Resolver: Loading strategy "supplierSku" (dataSourceIndex: '0', supplierCode: 'acme') has no equivalent: choose how rows find their object.
  ! Mapping "Brand": Operator "brandByName" (websiteCode: 'shop') has no equivalent and was left out.
  - Resolver: set "Column" of "By a field value".
  Saved anyway: fix the template in the editor before running it.
  Created template 12.
```

Lines with `!` are notes. Lines with `-` are what the template still needs before it can import.

Afterwards, open each template, upload a file, and check it with **Preview first 20 rows** and a dry run before the
first real import.

## What is converted

Columns keep their positions: Pimcore's `dataSourceIndex` 0 is the first column, so existing files import as before.
The template's Excel sheet puts each mapping's label at its column's position.

| Pimcore | Template |
|---|---|
| **Loader** upload | uploaded file (upload it again) |
| http | web address |
| asset, sftp, others | uploaded file, with a note |
| **Interpreter** xlsx (sheet, skip first row) | Excel, sheet name, header row 1 or none |
| csv (delimiter, enclosure, skip first row) | CSV |
| json | JSON (columns by key) |
| xml | not supported, noted |
| **Loading strategy** id | by object id |
| path | by path or key |
| attribute (field, language) | by a field value |
| notLoad | noted: choose a column to find existing objects |
| **Create location** staticPath | always the same folder |
| findParent by path | below `/`, folder from the column |
| findParent by id or attribute | the fallback path, with a note |
| doNotCreate | *Create new objects* off |
| **Location update** other than noChange | noted: existing objects stay in their folder |
| **Publishing** alwaysPublish | always publish |
| noChangePublishNew | publish new ones, keep existing ones |
| noChangeUnpublishNew, noChange | new ones unpublished, keep existing ones |
| attributeBased, others | new ones unpublished, with a note |
| **Mapping** to the field `key` | Resolver: object key from that column |
| to the field `published` | noted: publishing follows the template's rule |
| **Operators** trim, explode, combine, safeKey | the same |
| staticText (replace) | fixed value; append and prepend are noted |
| numeric | Number (strict) without a lower limit, as in Pimcore |
| boolean, date (format) | Yes / No, Date |
| quantityValue, inputQuantityValue | Quantity with unit: static unit, or unit from the second column |
| loadDataObject (id, path, attribute) | Find object |
| htmlDecode | HTML to text |
| importAsset, loadAsset + gallery or image | target *Assets from URLs* |
| asArray, flattenArray, reduceArrayKeyValuePairs, gallery, imageAdvanced | not needed, left out |
| others (conditionalConversion, asCountry, ...) | left out, noted |
| **Targets** direct, manyToManyRelation | Field; *write if source is empty* becomes *empty cell clears* |
| classificationstore (key `groupId-keyId`) | Classification Store key |
| classificationstoreBatch, others | mapping left out, noted |
| **Processing** sequential, parallelized | sequential, parallel |
| delta check | skip unchanged rows |
| cleanup | noted: templates don't delete or unpublish missing objects |
| **Execution** cron definition | schedule |
| single job at a date | noted |
| **Permissions** users, roles | the same names |

Classification Store keys are referenced by id. A database migrated from Pimcore keeps the ids, so they still match.
On a new system, set group and key by name in the editor.

## Your own types

Projects often added their own loading strategies, operators or targets to the Data Importer. Write their template
equivalents as described in [Extending the bundle](extending.md), then tell the migration how to convert the old
configuration with a `PimcoreConverterInterface` service. Converters are asked first, so they can also change how a
built-in type is converted.

```php
namespace App\DataImport;

use Catlyn\DataImportBundle\Migration\ConversionContext;
use Catlyn\DataImportBundle\Migration\PimcoreConverterInterface;

final class SupplierImportConverter implements PimcoreConverterInterface
{
    public function convert(string $kind, array $item, ConversionContext $context): ?array
    {
        $type = $item['type'] ?? '';
        $settings = $item['settings'] ?? [];

        return match ([$kind, $type]) {
            // Loading strategy → match strategy ({type, settings})
            [self::LOADING_STRATEGY, 'supplierSku'] => ['type' => 'supplierSku', 'settings' => [
                'column' => $context->column($settings['dataSourceIndex'] ?? 0),
                'supplier' => $settings['supplierCode'] ?? '',
            ]],
            // Operator → a list of operators ([] drops it)
            [self::OPERATOR, 'categoryPath'] => [['type' => 'categoryPath', 'settings' => [
                'website' => $settings['websiteCode'] ?? '',
                'createMissing' => !empty($settings['createMissing']),
            ]]],
            [self::OPERATOR, 'brandByName'] => [['type' => 'lookup', 'settings' => ['by' => 'field', 'class' => 'Brand', 'field' => 'name']]],
            // Target → target ({type, settings}); it accepts the list the explode before it makes
            [self::TARGET, 'productImagesAsync'] => ['type' => 'assetUrl', 'settings' => ['field' => 'images', 'folder' => '/Products/{template}']],
            [self::TARGET, 'classificationstoreKeep'] => self::keyTarget($settings),
            default => null, // not mine: the built-in rules apply
        };
    }

    private static function keyTarget(array $settings): array
    {
        [$group, $key] = explode('-', (string) ($settings['keyId'] ?? '-'), 2); // "groupId-keyId"

        return ['type' => 'classificationStore', 'settings' => [
            'field' => $settings['fieldName'] ?? '', 'group' => $group, 'key' => $key, 'emptyCell' => 'keep',
        ]];
    }
}
```

`$context` has the whole Pimcore configuration (`$context->pimcore`), the class name, `column()` to turn a
`dataSourceIndex` into a column reference, and `note()` to report something to the person running the migration.

Run the migration with `--overwrite` again after adding converters; it replaces the templates it created before.
