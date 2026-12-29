# Operators, targets and match strategies

Each mapping reads one or more columns, passes the value through its operators in order, and writes the result to its
target. A mapping with several columns starts with a list of their values; *Combine into one text* turns that list
into one value.

When an operator or target can't use a value, the row is refused with a message that names the column and the value,
for example `SKU A-1 not imported: Price "12,5x" is not a number; Brand "Acme Inc" not found`. Every problem of a row
is listed, not only the first one. The other rows are still imported.

An empty cell stays empty: operators pass it on, and targets keep the stored value unless the mapping is set to clear
it.

In templates and JSON exports, operators, targets and strategies are stored by their type (the name in brackets).

## Operators

| Operator | Does | Settings |
|---|---|---|
| Trim spaces (`trim`) | removes spaces, including non-breaking spaces | where: both sides, left, right |
| Split into a list (`explode`) | `a\|b\|c` becomes three values | separator (`\n` for a line break) |
| Combine into one text (`combine`) | joins the values of several columns | put between, leave out empty values |
| Fixed value (`static`) | ignores the cell and uses a fixed value | value |
| Default when empty (`default`) | uses a value when the cell is empty | value |
| Number (strict) (`numeric`) | reads `1234.56` and `1,234.56` (or `1.234,56` with the comma as decimal separator); refuses anything else | smallest (default 0), largest, whole numbers only, decimal separator |
| Yes / No (strict) (`boolean`) | reads yes/no, true/false, 1/0, x, on/off, ja/nein, oui/non | extra words for yes and no |
| Date (strict) (`date`) | reads the given formats and Excel dates | PHP date formats, tried in order (default `Y-m-d, d.m.Y`) |
| Quantity with unit (`quantityValue`) | `12.5` with a unit, for quantity value fields and keys | unit comes from: always the same unit, another column, or the cell (`12 kg`); unit (abbreviation or id); smallest; decimal separator |
| Find object (`lookup`) | finds a data object by a field, its path or its id; refuses values that match none or several | find by, class, field, language, leave out values that are not found, dropdown in the Excel sheet |
| Safe object key (`safeKey`) | makes a value usable as an object key | |
| HTML to text (`htmlToText`) | strips tags and decodes entities | |
| Translate values (`valueMap`) | `in stock => yes`, one per line | translations, refuse values that are not listed |

## Targets

### Field (`direct`)

Writes to a field of the class, including localized fields. Field collections, object bricks and blocks are not
supported yet. The value is converted to what the field needs:

- input, textarea, WYSIWYG, email and URL slug fields: as text
- number, slider and quantity value fields: numbers are checked against the field's limits and decimal precision
- checkbox and boolean select: Yes/No
- select, multiselect, country and language: the option's value or its label, case-insensitive; other values are
  refused
- date and date-time: dates
- many-to-one and many-to-many relations: objects from a *Find object* operator, or ids and paths
- image and image gallery: asset ids or paths (use *Assets from URLs* for web addresses)

Settings: field, language (empty: the default language for localized fields), empty cell (keep or clear).

### Classification Store key (`classificationStore`)

Writes one key of a Classification Store field. Choose the field, the group and the key, by name or id. The value is
converted to the key's type, as for fields. An empty cell keeps the stored value unless set to clear it, so a file
can update a few attributes without touching the others.

For quantity value keys, add a *Quantity with unit* operator. For multiselect keys, add *Split into a list*.

Settings: field, group, key, language (empty: the value for all languages), empty cell.

### Relation to objects (`relation`)

Finds related objects itself, so no operator is needed: `ACME|Ortho` sets two brands. Values that match no object, or
several, refuse the row.

Settings: relation field, find by (field, path or id), class and field of the related objects, language, separator,
existing relations (replaced, or kept with the new ones added), empty cell.

### Assets from URLs (`assetUrl`)

Downloads images or files from web addresses into an image, image gallery or relation field. An asset downloaded
before from the same URL is reused, so running a file again doesn't create copies.

By default the downloads run after the import, through Messenger, so a file with thousands of images doesn't make the
import wait (`assets_in_background`). In a dry run nothing is downloaded.

Settings: field, asset folder (`{template}` and `{key}` are replaced), separator, existing assets (replaced, or kept
with the new ones added).

## Match strategies

The match strategy finds the object of a row. A row that finds one updates it; the others create new objects (unless
the template is set not to). A value that matches several objects refuses the row, so nothing is updated by accident.

| Strategy | Finds the object by | Settings |
|---|---|---|
| By a field value (`field`) | the value of a field, e.g. the SKU | column, field, language, name in messages |
| By path or key (`path`) | a full path, or a key in the folder of new objects | column, name in messages |
| By object id (`id`) | the object id; an id of another class or of a folder refuses the row | column, name in messages |

With *By object id*, an id that matches no object creates a new object with a new id. Turn off *Create new objects*
to refuse such rows instead.

The identifier is also the default key of new objects in the tree. On the **Resolver** tab, another column can give
the key instead.

## The Excel sheet

Operators and targets describe their column in the template's Excel sheet:

| Mapping | In the sheet |
|---|---|
| required for new objects, or always | header marked `*` |
| select or multiselect field or key | dropdown of the options (labels) |
| Yes / No | dropdown Yes, No |
| Find object, Relation to objects | dropdown of the objects' values (up to 2,000) |
| Number, Quantity with unit | decimal or whole-number check with the limits |
| Date | a note with an example date |
| Split into a list | a note with the separator; the dropdown accepts other values |

Projects add their own lists, for example the categories of one website, with a
[list provider](extending.md#excel-sheet-lists).
