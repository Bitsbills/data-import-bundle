# Extending the bundle

Everything in a template that has a type (match strategies, operators and targets) is a tagged service. Your own
implementations appear in the template editor next to the built-in ones, with a form built from their settings. With
autoconfiguration on (the Symfony default), implementing the interface is enough.

The examples come from a marketplace where suppliers send product files. Each supplier has its own template, products
are matched by the supplier's SKU, categories are given as paths, and a product is refused when its price is below
the supplier's cost.

| Extension point | Interface or event | Example |
|---|---|---|
| How rows find their object | `MatchStrategyInterface` | [match by supplier SKU](#match-strategies) |
| Turn a cell into a value | `OperatorInterface` | [category by path](#operators) |
| Write a value | `TargetInterface` | [price per currency](#targets) |
| Check or change a row before it is saved | `PreSaveRowEvent` | [refuse prices below cost](#events) |
| Dropdowns in the Excel sheet | `ListProviderInterface` | [categories of one website](#excel-sheet-lists) |
| Convert Pimcore Data Importer types | `PimcoreConverterInterface` | [see the migration guide](migrating-from-pimcore.md#your-own-types) |

Settings are described with `SettingsField(name, label, type, default, options, help, required)`. Types: `text`,
`number`, `checkbox`, `select`, `textarea`, `field` (a field of the template's class), `class`, `column` (a column of
the file), `unit`, `language`, `csGroup` and `csKey`.

To refuse a value, throw `ValueRefusedException` with the end of a sentence: the message becomes
`Price "abc" is not a number` in the run log, with the column label and the value in front.

## Match strategies

The same SKU can exist at two suppliers, so a product is found by the supplier's SKU and the supplier code together.

```php
namespace App\DataImport;

use Catlyn\DataImportBundle\Exception\ValueRefusedException;
use Catlyn\DataImportBundle\Import\RowContext;
use Catlyn\DataImportBundle\Mapping\SettingsField;
use Catlyn\DataImportBundle\Resolver\Strategy\AbstractStrategy;
use Catlyn\Model\DataObject\Concrete;
use Catlyn\Model\DataObject\Product;

final class SupplierSkuStrategy extends AbstractStrategy
{
    public static function type(): string
    {
        return 'supplierSku';
    }

    public function label(): string
    {
        return 'By supplier SKU';
    }

    public function settings(): array
    {
        return [
            new SettingsField('column', 'SKU column', 'column', required: true),
            new SettingsField('supplier', 'Supplier code', 'text', required: true),
        ];
    }

    public function identifier(array $settings, RowContext $context): string
    {
        return $this->cell($settings, $context); // refuses empty cells
    }

    public function find(string $identifier, array $settings, RowContext $context): ?Concrete
    {
        $list = new Product\Listing();
        $list->setUnpublished(true);
        $list->setCondition('supplierSku = ? AND supplierCode = ?', [$identifier, $settings['supplier']]);
        $found = $list->load();
        if (\count($found) > 1) {
            throw new ValueRefusedException(\sprintf('matches %d products', \count($found)));
        }

        return $found[0] ?? null;
    }

    public function prepareNew(Concrete $object, string $identifier, array $settings, RowContext $context): void
    {
        // What find() looks for, so the next run finds this product.
        $object->set('supplierSku', $identifier);
        $object->set('supplierCode', $settings['supplier']);
    }

    public function identifierLabel(array $settings): string
    {
        return 'SKU'; // "SKU A-1 not imported: ..."
    }
}
```

## Operators

`Walkers > Folding` becomes the category object at that path below the website's category root. Unknown paths refuse
the row, or create the category when the template says so. The operator also gives the Excel sheet a dropdown.

```php
namespace App\DataImport;

use Catlyn\DataImportBundle\Exception\ValueRefusedException;
use Catlyn\DataImportBundle\Import\RowContext;
use Catlyn\DataImportBundle\Mapping\ColumnHint;
use Catlyn\DataImportBundle\Mapping\Operator\AbstractOperator;
use Catlyn\DataImportBundle\Mapping\SettingsField;
use Catlyn\DataImportBundle\Mapping\SheetHintInterface;
use Catlyn\DataImportBundle\Mapping\Values;
use Catlyn\Model\DataObject\Category;
use Catlyn\Model\DataObject\ClassDefinition;

final class CategoryPathOperator extends AbstractOperator implements SheetHintInterface
{
    public function __construct(private readonly CategoryTree $tree) // your own service
    {
    }

    public static function type(): string
    {
        return 'categoryPath';
    }

    public function label(): string
    {
        return 'Category by path';
    }

    public function settings(): array
    {
        return [
            new SettingsField('website', 'Website code', 'text', required: true),
            new SettingsField('createMissing', 'Create missing categories', 'checkbox', false),
        ];
    }

    public function apply(mixed $value, array $settings, RowContext $context): mixed
    {
        // Values::each() applies the function to a value, or to every value of a list.
        return Values::each($value, function ($path) use ($settings, $context): ?Category {
            if (Values::isEmpty($path)) {
                return null;
            }
            $category = $this->tree->find($settings['website'], (string) $path);
            if ($category === null && self::bool($settings, 'createMissing', false)) {
                // Nothing may be stored in a dry run: the category is created only when the row is saved.
                $category = $context->dryRun ? new Category() : $this->tree->create($settings['website'], (string) $path);
            }

            return $category ?? throw new ValueRefusedException('is not a category of this website');
        });
    }

    public function sheetHint(array $settings, ?ClassDefinition $class, ColumnHint $hint): void
    {
        $hint->list = $this->tree->paths($settings['website']);
        $hint->strict = !self::bool($settings, 'createMissing', false);
        $hint->note('A category path, e.g. Walkers > Folding.');
    }
}
```

Map the column to the relation field `categories` with the built-in *Field* target: it accepts objects.

## Targets

A target gets the final value and writes it to the object. This one writes a price into a field collection with one
entry per currency, so `EUR` and `USD` columns can be imported side by side.

```php
namespace App\DataImport;

use Catlyn\DataImportBundle\Exception\InvalidTemplateException;
use Catlyn\DataImportBundle\Import\RowContext;
use Catlyn\DataImportBundle\Mapping\SettingsField;
use Catlyn\DataImportBundle\Mapping\Target\AbstractTarget;
use Catlyn\DataImportBundle\Mapping\Values;
use Catlyn\Model\DataObject\ClassDefinition;
use Catlyn\Model\DataObject\Concrete;
use Catlyn\Model\DataObject\Fieldcollection;

final class CurrencyPriceTarget extends AbstractTarget
{
    public static function type(): string
    {
        return 'currencyPrice';
    }

    public function label(): string
    {
        return 'Price in a currency';
    }

    public function settings(): array
    {
        return [new SettingsField('currency', 'Currency', 'select', 'EUR', ['EUR' => 'Euro', 'USD' => 'US dollar'], required: true)];
    }

    public function validate(array $settings, ClassDefinition $class): void
    {
        if ($class->getFieldDefinition('prices') === null) {
            throw new InvalidTemplateException(\sprintf('Class %s has no field "prices".', $class->getName()));
        }
    }

    public function assign(Concrete $object, mixed $value, array $settings, RowContext $context): void
    {
        $amount = Values::number($value, 0); // throws ValueRefusedException for "abc" or negative prices
        if ($amount === null) {
            return; // empty cell: keep the stored price
        }
        $prices = $object->get('prices') ?? new Fieldcollection();
        foreach ($prices->getItems() as $item) {
            if ($item->getCurrency() === $settings['currency']) {
                $item->setAmount((string) $amount);
                $object->set('prices', $prices);

                return;
            }
        }
        $item = new Fieldcollection\Data\Price();
        $item->setCurrency($settings['currency']);
        $item->setAmount((string) $amount);
        $prices->add($item);
        $object->set('prices', $prices);
    }
}
```

Work that has to happen after the object is saved (it needs the object's id, or it is slow) goes in
`$context->afterSave(fn (Concrete $saved) => ...)`. It never runs in a dry run.

## Events

| Event | When |
|---|---|
| `PreSaveRowEvent` | the mappings filled the object, before it is saved; also in a dry run |
| `PostSaveRowEvent` | the object was saved (never in a dry run) |
| `RowRefusedEvent` | the row was not saved; `$event->message` is what the log shows |
| `RunFinishedEvent` | a run finished, was cancelled or failed; `$event->run` has the status and counts |

A listener refuses a row by adding problems. All problems of the row are shown together, with the ones the mappings
found.

```php
namespace App\DataImport;

use Catlyn\DataImportBundle\Event\PreSaveRowEvent;
use Catlyn\Model\DataObject\Product;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;

#[AsEventListener]
final class SupplierProductCheck
{
    public function __invoke(PreSaveRowEvent $event): void
    {
        $product = $event->getObject();
        if (!$product instanceof Product || !str_starts_with($event->getTemplateName(), 'supplier_')) {
            return;
        }
        $problems = $event->context->problems;
        if ($product->getPrice() !== null && $product->getCost() !== null && (float) $product->getPrice() < (float) $product->getCost()) {
            $problems->addForColumn('Price', $product->getPrice(), 'is below the cost price');
        }
        if ($event->context->isNew && $product->getCategories() === []) {
            $problems->add('A new product needs a category');
        }
    }
}
```

The run log then shows `SKU A-1 not imported: Price "9.5" is below the cost price`.

`$event->context` also gives the template, the row (`$context->row->get('Column')`), the row number, whether the
object is new, and `$context->attributes`, a free array to pass data between your operators, targets and listeners
within one row.

## Excel sheet lists

Operators and targets describe their own column. A list provider adds to that afterwards, for any mapping. This one
offers the category paths of the supplier's website for every mapping to the `categories` field.

```php
namespace App\DataImport;

use Catlyn\DataImportBundle\Mapping\ColumnHint;
use Catlyn\DataImportBundle\Sheet\ListProviderInterface;
use Catlyn\DataImportBundle\Template\Template;

final class CategorySheetList implements ListProviderInterface
{
    public function __construct(private readonly CategoryTree $tree)
    {
    }

    public function hint(array $mapping, Template $template, ColumnHint $hint): void
    {
        if (($mapping['target']['settings']['field'] ?? '') !== 'categories') {
            return;
        }
        $website = $template->resolver()['match']['settings']['website'] ?? 'default';
        $hint->list = $this->tree->paths($website);
        $hint->strict = true;
        $hint->note('Pick a category from the list.');
    }
}
```

Dropdown values are written to the hidden *Lists* sheet, so long lists (thousands of values) work.

## Templates in code

Templates are stored in the table `catlyn_data_import_template`. To create them from code, for example one per
supplier, use the repository:

```php
use Catlyn\DataImportBundle\Template\Template;
use Catlyn\DataImportBundle\Template\TemplateRepository;

$template = new Template(null, 'supplier_acme', 'Product', [
    'source' => ['format' => 'xlsx', 'sheet' => 'Products'],
    'resolver' => [
        'match' => ['type' => 'supplierSku', 'settings' => ['column' => 'SKU', 'supplier' => 'acme']],
        'folder' => ['type' => 'static', 'path' => '/Products/acme'],
    ],
    'mappings' => [
        ['columns' => 'SKU', 'operators' => [['type' => 'trim']], 'target' => ['type' => 'direct', 'settings' => ['field' => 'supplierSku']], 'required' => 'new'],
        ['columns' => 'Price', 'operators' => [['type' => 'numeric']], 'target' => ['type' => 'direct', 'settings' => ['field' => 'price']], 'required' => 'new'],
        ['columns' => 'Max. weight', 'operators' => [['type' => 'quantityValue', 'settings' => ['unit' => 'kg']]],
         'target' => ['type' => 'classificationStore', 'settings' => ['field' => 'attributes', 'group' => 'Mobility', 'key' => 'maxWeight']]],
    ],
], group: 'Supplier imports');
$repository->save($template); // TemplateRepository, autowired
```

Missing keys get their defaults. `catlyn:data-import:export` writes templates as JSON, which is handy for keeping
them in git and importing them on other systems with `catlyn:data-import:import-template`.
