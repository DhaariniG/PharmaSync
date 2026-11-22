# Medicine product images

## How a medicine gets its picture

The picture comes from the **`medicines.image`** column (a file name, e.g.
`paracetamol.jpeg`). `medicine_image()` in `config/helpers.php` turns it into
the URL `assets/images/medicines/<file name>`. When the column is empty
(NULL or `''`) it returns `_placeholder.svg` instead. The customer pages
(catalog card, product page, cart row) also fall back to the placeholder if
the file named in the column is missing.

The file name in this folder alone does nothing: a photo shows only when a
medicine row names it. No screen sets `medicines.image` (the Inventory
Manager medicine form has no image field), so it can only be set in SQL,
e.g. in a new migration.

## Current state (seed data after migrations 001-022)

All 9 seeded medicines have **no image set** (`image` is NULL), so every
medicine shows `_placeholder.svg`:

| medicine_id | Medicine | `image` |
|---|---|---|
| 1 | Paracetamol 500mg | NULL |
| 2 | Ibuprofen 400mg | NULL |
| 3 | Amoxicillin 500mg | NULL |
| 4 | Azithromycin 250mg | NULL |
| 5 | Cetirizine 10mg | NULL |
| 6 | Metformin 500mg | NULL |
| 7 | Salbutamol Inhaler 100mcg | NULL |
| 8 | Vitamin C 1000mg | NULL |
| 21 | Loratadine 10mg | NULL |

## Files in this folder

| File | Used? |
|---|---|
| `_placeholder.svg` | **yes** - shown for every medicine without an image |
| `paracetamol-500mg.jpg` | no - no medicine row names it |
| `paracetamol.jpeg` | no - no medicine row names it |
| `ibuprofen.webp` | no - no medicine row names it |
| `amoxilin.jpeg` | no - no medicine row names it (note the spelling) |
| `README.md` | this file |

The folder name is lowercase `medicines`. Keep file names lowercase too and
type them in `medicines.image` letter for letter: Linux servers treat
`Paracetamol.jpeg` and `paracetamol.jpeg` as different files.
