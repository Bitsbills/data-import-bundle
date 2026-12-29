# Your first template in five minutes

This example imports products from an Excel file into a class `Product` with the fields `sku` (text), `name`
(localized text), `price` (number), `brand` (relation to `Brand` objects) and `images` (image gallery).

The file:

| SKU | Name | Price | Brand | Images |
|---|---|---|---|---|
| A-100 | Folding walker | 89.90 | ACME | https://example.com/a-100.jpg |
| A-200 | Shower chair | 49 | ACME | https://example.com/a-200-1.jpg\|https://example.com/a-200-2.jpg |

## 1. Create the template

Open **Data Import** and click **New template**. Give it a name ("ACME products"), choose the class `Product` and,
optionally, a group. Templates are listed by group.

## 2. Upload the file

On the **Source** tab, drop the file on the upload area. The editor reads the header row and shows the first rows. For
a file with several sheets, write the sheet name under **How to read it**.

The file is stored with the template right away, so it stays even if you leave without saving.

## 3. Map the columns

On the **Mappings** tab, click **Map remaining columns**. You get one mapping per column. Set the target of each:

| Column | Operators | Target |
|---|---|---|
| SKU | Trim spaces | Field `sku` |
| Name | Trim spaces | Field `name`, language `en` |
| Price | Number (strict) | Field `price` |
| Brand | Trim spaces | Relation to objects: field `brand`, find by field `name` of class `Brand` |
| Images | | Assets from URLs: field `images`, separator `\|` |

Set **Required** to *For new objects* on SKU, Name and Price. A new row without them is refused. Existing objects can
still be updated from a file without those columns.

**Preview first 20 rows** on the Mappings tab shows what those rows would create or change, or why a row is refused.

## 4. Say how rows find their object

On the **Resolver** tab:

- **Match:** by a field value, column `SKU`, field `sku`. A row with a SKU that exists updates that product. A
  new SKU creates a product.
- **Where new objects go:** always the same folder, `/Products/ACME`. Missing folders are created.
- **Published:** *Always publish saved objects*, or keep the state of existing objects and publish (or not) only
  new ones.
- **What the import may do:** create new objects, update existing ones, or both.

## 5. Save and preview

Click **Save**. If something is missing, the editor lists what to fix before the template can import.

**Start import…** with *Dry run* ticked checks every row of the file and shows what would be created, updated or refused,
without saving anything.

## 6. Import

**Start import…** queues the run, and a worker processes it in batches. The **Runs and log** tab shows the progress,
then a line per row: created, updated, unchanged or refused, with the reason. **Refused rows (CSV)** downloads the
refused rows with their messages, so they can be fixed and imported again.

![The run log](img/run-log.png)

Run the same file again and every row is *unchanged*: rows whose values did not change since the last import are
skipped.

## 7. Send the Excel sheet

**Excel sheet** downloads an empty workbook for the template: one column per mapping, required columns marked `*`,
a dropdown of brands, number checks on Price, and an **Instructions** sheet. Send it to the people who prepare the
data.

## Next

- [Operators, targets and match strategies](operators-and-targets.md)
- [Classification Store attributes](operators-and-targets.md#classification-store-key)
- [Schedules](installation.md#schedules-and-cleanup) for files on the server or at a URL
