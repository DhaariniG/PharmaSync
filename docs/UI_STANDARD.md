# PharmaSync UI Standard

**Status: the shared foundation is in place (Step U2, see "UI foundation" below).
Screens move to the `ui-` classes one module at a time.** Sections 1 to 5 are the
standard from the Step U1 audit, updated where U2 settled a detail.

Plain CSS only: no framework, no CSS library, no preprocessor (CLAUDE.md
section 2). The evidence is in the appendices: the CSS inventory (A), the
measured comparison (B) and today's status colours (C).

Screenshots: `backups/ui-audit/<role>/<page>-<width>.png` (git-ignored, 226
files, 113 pages at 1366 px and 390 px).

---

## UI foundation (Step U2)

### What the shared files are
| File | What it does |
|---|---|
| `public/assets/css/shared/tokens.css` | Every colour, font size, space, radius and shadow as a `--ui-` variable. The only CSS file allowed to contain a colour value |
| `public/assets/css/shared/components.css` | Every `ui-` class, plus the phone shell (the block at the end, for 768 px and below) |
| `public/assets/js/ui-shell.js` | Opens and closes the sidebar from the hamburger, and closes it on the scrim or a link |
| `app/views/partials/shared_head.php` | Loads Inter, the two CSS files and the script. The one place to change any of them |
| `app/views/partials/brand.php` | The one logo and "PharmaSync" block. Set `$brand_sub` for the role line, `$brand_dark` on a dark panel |
| `app/views/partials/sidebar_toggle.php` | The hamburger button for a topbar. Hidden above 768 px |
| `status_badge()` in `config/helpers.php` | A status word as a coloured badge |

### How to link them
Put this in the `<head>` of a layout, BEFORE the module's own CSS, so module CSS still
wins on a screen that has not moved yet:

```php
<?php require APP_PATH . '/views/partials/shared_head.php'; ?>
```

Inter comes from Google Fonts, as it did on the Inventory Manager pages, so it needs
internet. Offline, the browser falls back to the next font in `--ui-font`.

### How to use the ui- classes
A view writes the class names and never a colour:

```html
<div class="ui-page-head"><h1 class="ui-page-title">Orders</h1></div>
<div class="ui-card">
    <div class="ui-table-wrap">
        <table class="ui-table">...</table>
    </div>
</div>
<a class="ui-btn ui-btn-primary" href="...">New order</a>
```

A sidebar needs `data-ui-sidebar`, with `<div class="ui-scrim" data-ui-scrim></div>`
next to it, and its topbar requires `partials/sidebar_toggle.php`. Delivery Partner and
Customer keep the drawers they already had (`delivery-partner.js` and the Customer
footer script), so those pages do not use these markers; they carry `data-ui-own-drawer`
and `data-ui-own-scrim`, which only make a link click close the drawer. A wide table on a phone goes
in a `.ui-table-wrap`, or it pushes the page sideways.

### How to use status_badge()
```php
<?= status_badge($order['status']) ?>                 // "Ready for pickup", progress colour
<?= status_badge($order['status'], 'On the way') ?>   // same colour, friendlier word
```

It returns escaped HTML, so do not wrap it in `e()`. A new status constant must be added
to `status_badge_tone()`, or it shows as neutral.

### Viva questions
1. **Why does shared CSS load before each module's CSS?** The browser uses the later
   rule when two rules are equally specific. Module CSS loading last means a screen
   that has not moved to `ui-` classes looks the same as before.
2. **Then how can the phone rules beat the module CSS if they load first?** They are
   written as `body .sidebar`, which is more specific than `.sidebar`, and they sit
   inside `@media screen and (max-width: 768px)`. So they win only on small screens,
   and desktop and printed pages never read them.
3. **How does the table stop the page scrolling sideways?** The table sits in a
   `.ui-table-wrap` with `overflow-x: auto`. When the table is wider than the screen,
   the scrollbar appears on that box, and the page keeps the width of the screen.
4. **Why have status_badge() instead of writing the colour in each view?** The mapping
   from status to colour lives in one function, so "Pending" is the same colour on
   every screen, and changing a colour takes one edit. It also escapes the text with
   `e()`, so a view cannot forget.
5. **What does ui-shell.js do, and what if JavaScript is off?** It adds the class
   `is-open` to the sidebar and scrim when the hamburger is clicked, and removes it on
   the scrim or a link. The CSS does the sliding. On desktop the sidebar is always
   visible and needs no script. On a phone with JavaScript off the menu stays closed,
   and the page content still works.

---

## 1. Design tokens

### Best visual reference: Admin, with Inventory Manager's values

No single module is right on its own, so each one gives what it does best:

| Take from | What | Why |
|---|---|---|
| **Admin** | Component look and structure (the main reference) | The cleanest screens. One small shared CSS (755 lines), and the same measured values on all 32 pages: title, table header, badge shape, card radius and shadow. Rounded cards, pill badges, clear focus ring |
| **Inventory Manager** | Colours, font and sizes | The only module on the CLAUDE.md design rules: `#008B8B`, `#F5F5F5`, a white sidebar, 28/18/14/12 sizes, and the only one that really loads Inter |
| **Customer and Delivery Partner** | Phone behaviour | The only logged-in modules with no sideways scroll at 390 px. The sidebar becomes a slide-in drawer |

Admin's own colours are not kept: `#0D9488` and `#F5F7F8` are not the agreed
design colours, and it names Inter without loading it.

### Tokens (`public/assets/css/shared/tokens.css`)

Every token starts with `--ui-`, because `--color-bg`, `--color-border` and
`--shadow-card` already exist in several modules with different values.

```css
:root {
  /* Brand (CLAUDE.md section 4) */
  --ui-primary: #17E9E1;          /* accent: focus ring, the one hero action */
  --ui-secondary: #008B8B;        /* main colour: buttons, active sidebar item */
  --ui-secondary-dark: #006D6D;   /* hover, and teal TEXT on white */
  --ui-secondary-light: #E0F5F5;  /* soft teal backgrounds */

  /* Surfaces and text */
  --ui-bg: #F5F5F5;
  --ui-surface: #FFFFFF;
  --ui-border: #E2E8F0;
  --ui-border-strong: #CBD5E1;    /* inputs */
  --ui-text: #111827;
  --ui-text-muted: #5B6472;
  --ui-on-primary: #0F172A;       /* text on --ui-primary */
  --ui-on-secondary: #FFFFFF;     /* text on --ui-secondary */

  /* Status: each tone is one background and one text colour */
  --ui-success-bg: #DCFCE7;  --ui-success-text: #166534;
  --ui-warning-bg: #FEF3C7;  --ui-warning-text: #92400E;
  --ui-danger-bg:  #FEE2E2;  --ui-danger-text:  #991B1B;
  --ui-info-bg:    #DBEAFE;  --ui-info-text:    #1D4ED8;
  --ui-progress-bg:#E0F5F5;  --ui-progress-text:#006D6D;
  --ui-neutral-bg: #F1F5F9;  --ui-neutral-text: #475569;
  --ui-danger: #DC2626;      /* solid danger button */

  /* Font: only these four sizes */
  --ui-font: 'Inter', -apple-system, BlinkMacSystemFont, 'Segoe UI', sans-serif;
  --ui-text-h1: 28px;
  --ui-text-h2: 18px;
  --ui-text-body: 14px;
  --ui-text-small: 12px;

  /* Spacing */
  --ui-space-1: 4px;   --ui-space-2: 8px;   --ui-space-3: 12px;
  --ui-space-4: 16px;  --ui-space-5: 24px;  --ui-space-6: 32px;

  /* Radius */
  --ui-radius-sm: 6px;     /* badges in tables, small controls */
  --ui-radius-md: 8px;     /* buttons, inputs, flash messages */
  --ui-radius-lg: 12px;    /* cards */
  --ui-radius-pill: 999px; /* status badges */

  /* Shadow */
  --ui-shadow-card: 0 1px 2px rgba(16, 24, 40, .04), 0 1px 3px rgba(16, 24, 40, .06);
  --ui-shadow-pop:  0 4px 12px rgba(0, 0, 0, .10);   /* dropdowns */
  --ui-shadow-modal: 0 24px 60px rgba(15, 23, 42, .22);

  /* Layout */
  --ui-sidebar-width: 260px;
  --ui-topbar-height: 64px;
}
```

Contrast was calculated for these pairs: every status tone is at least 5.4:1,
above the 4.5:1 reading guideline. Today's Inventory Manager green badge is
2.3:1 and its amber is 1.9:1.

### Decisions the group must make

| # | Decision | Recommendation |
|---|---|---|
| D1 | **Inter font.** Only Inventory Manager loads it, from Google Fonts, which needs internet. | Put the Inter font files in `public/assets/fonts/` so the viva works offline. A font is not a code library, but CLAUDE.md lists what is allowed, so **ask the supervisors first**. If not allowed, keep the Google Fonts link in the shared layout |
| D2 | **Button colour.** White on `#008B8B` is 4.15:1, a little under the 4.5:1 guideline. | Keep `#008B8B`: it is the agreed design colour and the button text is semibold. If the supervisors want the guideline met, change one token to `#006D6D` (6.16:1) |
| D3 | **Customer base size.** The shop uses 16 px, the design rule is 14 px. | Follow the rule (14 px) on the logged-in shop. Leave the public landing page as a marketing exception |

---

## 2. Component rules

All shared classes start with `ui-`. No class in the project uses that prefix
today (checked: 0 in views, 0 in CSS). That matters: `.btn-primary`, `.badge`,
`.card`, `.page-title`, `.data-table` and `.main-content` are already defined
differently in up to 33 files. A new prefix lets one screen move at a time, and
old rules cannot leak into it.

### Page shell
| Class | Spec |
|---|---|
| `.ui-shell` | Grid: sidebar + main |
| `.ui-sidebar` | 260 px, white, right border `--ui-border`, sticky full height. At 768 px and below a slide-in drawer |
| `.ui-sidebar-brand` | Logo icon + "PharmaSync" (always this spelling) 18 px bold teal, role name 12 px muted under it |
| `.ui-nav-link` | Flex, gap 12 px, padding 8 px 12 px, radius 8 px, 14 px, muted text, Lucide icon 18 px |
| `.ui-nav-link.is-active` | Background `--ui-secondary`, white text, weight 600 |
| `.ui-nav-count` | Pill at the right for unread or pending counts, 12 px |
| `.ui-topbar` | 64 px, white, bottom border. Left: menu button (phone only). Right: bell, then user block linking to the profile. No page title here |
| `.ui-bell` / `.ui-bell-count` | Lucide bell 20 px; red count pill, shown only above 0 |
| `.ui-user` | Avatar circle 34 px + name 14 px + role 12 px muted. Text hidden below 576 px |
| `.ui-main` | Padding 24 px; 16 px on a phone |
| `.ui-scrim` | Dark layer behind the open drawer |

### Page header
`.ui-page-head` (flex, wraps, space between, 24 px below it) holds
`.ui-page-title` (the page's one `<h1>`, 28 px, weight 700),
`.ui-page-sub` (14 px muted) and `.ui-page-actions` (right side; below the
title on a phone). The title appears once, never repeated in the top bar.

### Buttons
Base `.ui-btn`: inline-flex, gap 8 px, padding 8 px 16 px, radius 8 px, 14 px,
weight 600, 1 px border, icon 16 px, cursor pointer, never underlined.
Focus: 2 px `--ui-primary` outline, offset 2 px.

| Class | Fill | Text | Border | Hover |
|---|---|---|---|---|
| `.ui-btn-primary` (main action) | `--ui-secondary` | white | same | `--ui-secondary-dark` |
| `.ui-btn-secondary` | white | `--ui-text` | `--ui-border-strong` | `--ui-neutral-bg` |
| `.ui-btn-danger` | white | `--ui-danger-text` | `--ui-danger-text` | `--ui-danger-bg` |
| `.ui-btn-danger-solid` (confirm dialog) | `--ui-danger` | white | same | darker |
| `.ui-btn-accent` (at most one per screen: Log In, Complete Sale) | `--ui-primary` | `--ui-on-primary` | same | darker |
| `.ui-btn-sm` (size, added to any of them) | | 12 px, padding 4 px 12 px | | |
| `.ui-btn-icon` (table row actions) | white | muted | `--ui-border` | `--ui-neutral-bg`, 32 px square |

Links are `<a>` with these classes (CLAUDE.md: navigation uses `<a>`).

### Tables
`.ui-table-wrap` (`overflow-x: auto`, so a wide table scrolls inside it and never
moves the page) holds `table.ui-table`. It only scrolls, with no card look, so wrapping
an old table changes nothing on desktop. For the white card, put it inside a `.ui-card`.

- Header `th`: 12 px, weight 600, uppercase, muted, padding 12 px 16 px, bottom
  border `--ui-border`, no background.
- Cell `td`: 14 px, padding 12 px 16 px, bottom border `--ui-neutral-bg`.
- Row hover: `--ui-bg`. No zebra stripes.
- `.ui-table-num`: right-aligned numbers. `.ui-link`: teal order references.

### Badges
`.ui-badge`: inline-flex, pill, padding 4px 8px, 12 px, weight 600, sentence case
(never uppercase), no underscores in the words. Tone classes:
`.ui-badge-success`, `-warning`, `-danger`, `-info`, `-progress`, `-neutral`.

**Colour rule:** the colour says what the state means, so the same word is the
same colour everywhere.

| Tone | Meaning |
|---|---|
| warning | Someone must act |
| info | Decided, not started |
| progress | Moving through the flow |
| success | Finished well, or healthy |
| danger | Failed or refused |
| neutral | Stopped, or out of use |

**Every status constant in `app/core/Status.php`:**

| Group | warning | info | progress | success | danger | neutral |
|---|---|---|---|---|---|---|
| **Online order** `ORDER_*` | `PENDING_REVIEW` | `APPROVED` | `PREPARING`, `READY_FOR_DISPATCH`, `READY_FOR_PICKUP`, `DISPATCHED` | `DELIVERED`, `COMPLETED` | `REJECTED` | `CANCELLED` |
| **Delivery** `DELIVERY_*` | `PENDING` | `ASSIGNED`, `ACCEPTED` | `IN_TRANSIT` | `DELIVERED` | `FAILED` | |
| **Payment** `PAYMENT_*` | `PENDING` | | | `SUCCESSFUL` | `FAILED` | `REFUNDED` |
| **Prescription** `RX_*` | `PENDING` | `APPROVED` | `PREPARED` | | `REJECTED` | |
| **Prescription item** `RX_ITEM_*` | `PENDING`, `AWAITING_RESTOCK` | `SUBSTITUTE_SUGGESTED`, `SUBSTITUTE_APPROVED` | | `AVAILABLE` | | |
| **Substitute** `SUBSTITUTE_*` | `PENDING`, `WAIT_FOR_RESTOCK` | `APPROVED` | | | | |
| **Purchase order** `PO_*` | `PENDING` | `APPROVED` | | `RECEIVED` | `REJECTED` | `CANCELLED` |
| **Batch** `BATCH_*` | | | | `AVAILABLE` | `EXPIRED` | `DEPLETED` |
| **Medicine** `MEDICINE_*` | | | | `ACTIVE` | | `INACTIVE`, `DISCONTINUED` |
| **User** `USER_*` | | | | `ACTIVE` | `SUSPENDED` | `INACTIVE` |
| **Supplier** `SUPPLIER_*` | | | | `ACTIVE` | | `INACTIVE` |
| **Stock request** `REQUEST_*` | `PENDING` | | | `RESOLVED` | | |
| **Feedback** `FEEDBACK_*` | `PENDING` | | | `RESOLVED` | | |
| **Interaction** `SEVERITY_*` | `MODERATE` | | | | `HIGH`, `CRITICAL` | `LOW` |
| **POS sale label** `PhysicalSale::LABEL_*` | | | | `COMPLETED` | | `CANCELLED`, `REFUNDED` |

These are labels, not states, so all use `neutral`: `CHANGE_*` (a stock movement's
type; its +/- quantity keeps green/red), `RETURN_*`, `ISSUE_*`, `METHOD_*`, `PAY_*`,
`FEEDBACK_TYPE_*`, `REF_*`, `ROLE_*`.

The customer may keep friendlier words ("On the way" for `DISPATCHED`) but gets
the same colour: `status_badge($order['status'], 'On the way')`. The helper in
`config/helpers.php` holds this table once, so no view picks a colour. It takes the
status word alone, because each word has one colour in this table. A label word
such as a stock movement type is not a status, so it comes out neutral, as listed above.

### Forms
| Class | Spec |
|---|---|
| `.ui-field` | Label above input, gap 4 px |
| `.ui-label` | 12 px, weight 600, `--ui-text`, not uppercase |
| `.ui-input` (also for `select`, `textarea`) | Height 40 px, padding 8 px 12 px, 14 px, radius 8 px, border `--ui-border-strong`, white |
| `.ui-input:focus` | Border `--ui-secondary`, ring `0 0 0 3px` of `--ui-secondary-light` |
| `.ui-field-error` | 12 px, `--ui-danger-text`, under the input; `.ui-input.is-invalid` has a danger border |
| `.ui-hint` | 12 px muted |
| `.ui-form-grid` | 2 columns, gap 16 px; 1 column on a phone |
| `.ui-form-actions` | Right aligned, gap 8 px; full-width buttons on a phone |

### Cards and stat tiles
- `.ui-card`: white, border `--ui-border`, radius 12 px, `--ui-shadow-card`.
- `.ui-card-head`: padding 16 px 24 px, bottom border, title 18 px + optional link.
- `.ui-card-body`: padding 24 px.
- `.ui-stats`: grid, `repeat(auto-fit, minmax(200px, 1fr))`, gap 16 px.
- `.ui-stat` (an `<a>` when it opens a list): `.ui-card` + padding 16 px;
  `.ui-stat-label` 12 px muted, `.ui-stat-value` 28 px bold, optional icon
  top right. `.ui-stat-warning` and `.ui-stat-danger` add a 3 px left border.

### Alerts and flash messages
`.ui-alert` (padding 12 px 16 px, radius 8 px, 14 px, 1 px border) with
`.ui-alert-success`, `-error`, `-warning`, `-info`, using the status tone colours.
**One flash partial** for every module: `app/views/partials/flash.php`.

### Modals
`.ui-modal` (fixed, dark overlay, centred), `.ui-modal-card` (white, max 420 px,
radius 12 px, `--ui-shadow-modal`), `.ui-modal-title` (18 px), `.ui-modal-actions`
(gap 8 px). Generalised from Admin's logout dialog. **The 15 views that use the
browser's `confirm()` keep it at first**, because it works and is safe. Replacing
them is a later, optional step.

### Empty state
`.ui-empty`: centred, padding 32 px, 14 px muted, one sentence saying what is
missing, plus one button if there is a next step. Inside a table:
`<td colspan="…" class="ui-empty">`.

### Pagination
`.ui-pager` (flex, space between, 12 px muted "Showing 1 to 10 of 42") with
`.ui-page-link` (32 px square, radius 6 px, border) and `.is-active` (teal fill).
**One partial**, based on Admin's `partials/pagination.php`.

### Icons
Lucide only. One way to print them: the existing `icon()` helper, which inlines an
SVG and needs no JavaScript. Sizes: 18 px sidebar, 16 px in buttons, 20 px bell.
The `material-symbols-outlined` class name left on Inventory Manager's SVG icons goes.

### Phone rule (768 px and below)
The sidebar is a drawer, with a menu button in the top bar and a scrim behind it,
generalised from `delivery-partner.js` into `ui-shell.js`. Tables scroll inside `.ui-table-wrap`. The
page itself never scrolls sideways. Every page has a viewport meta tag.

---

## 3. File layout

```
public/assets/css/
  shared/tokens.css        NEW  the variables in section 1, nothing else
  shared/components.css    NEW  every .ui-* class, including the page shell
  Admin/ Customer/ Pharmacist/ InventoryManager/ DeliveryPartner/ Authentication/
                           KEPT one file per screen, only for what is truly unique
                                (Rx picker, POS layout, landing page, receipt, print)
public/assets/js/ui-shell.js  NEW  opens and closes the drawer (from delivery-partner.js)
app/views/partials/flash.php  NEW  one flash message partial
app/views/partials/pagination.php  NEW  one pager partial
config/helpers.php            CHANGED  adds status_badge()
```

Load order in **every** layout, before the module's own CSS:

```html
<link rel="stylesheet" href="<?= asset('assets/css/shared/tokens.css') ?>">
<link rel="stylesheet" href="<?= asset('assets/css/shared/components.css') ?>">
<link rel="stylesheet" href="<?= role_css(...) ?>">  <!-- this screen's own file -->
```

Layouts to change: `admin/partials/layout_top.php`,
`InventoryManager/partials/header.php`, `customer/partials/header.php`,
`deliveryPartner/partials/header.php`, `pharmacist/partials/header.php`, the 3
`authentication/` pages and the standalone pages (`pharmacist/sale/bill.php`,
`completed.php`, `edit.php`, `pharmacist/order/invoice.php`,
`customer/order/receipt.php`).

CLAUDE.md section 4 keeps Inventory Manager's `variables.css`, `sidebar.css` and
`topbar.css` and says not to restructure other modules' CSS unless the task says
so. **The rollout task must say so, and that rule needs updating when it starts.**

---

## 4. Rollout plan

**Step 0, foundation (risk: very low).** Add the shared files, helper and partials,
and link them in every layout. Nothing looks different yet, because no view uses
`ui-` classes. Decide D1, D2 and D3 first.

Then **one module at a time**, in this order. Each step ends with: the same
screenshots again and compared side by side, the module's golden path by hand, and
the stale CSS removed.

| Order | Module | Touch | Risk | Why here |
|---|---|---|---|---|
| 1 | **Admin** | 36 views, 18 CSS (755 lines) | **Low to medium** | The pilot: its classes map almost one to one (`.btn` to `.ui-btn`, `.panel` to `.ui-card`), so it proves the shared files. Teal and font change; phone layout is gained. Main risk: the print CSS in `report_view.css` |
| 2 | **Delivery Partner** | 12 views, 3 CSS (481 lines) | **Low** | Small, already works on a phone. Real icons replace the placeholders. Quick win |
| 3 | **Inventory Manager** | 33 views, 23 CSS (5,610 lines) | **Medium** | Colours already right, so few visual surprises, but the most CSS to remove. Mostly repeated blocks (`.main-content` in 20 files, `.page-title` in 20). Phone fix included. Removes the floating "+" |
| 4 | **Pharmacist** | 24 views, 18 CSS (4,310 lines) + 94 inline styles | **High** | The most drift (85 colours), a blue sidebar, plain-text statuses. POS and the Rx picker are JavaScript-heavy and easy to break, so it goes after the patterns are proven |
| 5 | **Customer** | 32 views, 3 CSS (1,381 lines) | **Medium to high** | Already looks good and works on a phone, so it gains least and has the most to lose. Public-facing, and 14 px changes every page's spacing. Landing page excluded |
| 6 | **Auth pages** | 3 views, 1 CSS (410 lines) | **Low** | Colour and font only. Done last with the standalone pages |

Each module belongs to a teammate (README), so its owner should do or approve it.

**Golden path after every step:** customer orders, pharmacist prepares, stock drops,
delivery partner delivers (CLAUDE.md section 7).

---

## 5. Rules that keep it consistent

1. **No hard-coded colours.** Outside `shared/tokens.css`, no `#hex` or `rgb()`.
   Use `var(--ui-…)`. (Exception: print CSS.)
2. **No new font sizes.** Only the four size tokens. (Exceptions: `.ui-stat-value`
   uses H1 size; the landing page has its own scale.)
3. **No new font-family.** Only `--ui-font`, set once.
4. **Always use the shared class.** If a `ui-` class exists, use it. Never rebuild a
   button, badge, table, card or alert in a screen's CSS.
5. **A screen's CSS holds only layout unique to that screen.** Before adding a rule,
   check `components.css`. Needed on a second screen? Move it to `components.css`.
6. **No inline `style=""`** in views, and no `<style>` blocks. (Exception: a width
   computed by PHP, such as a CSS bar in a report.)
7. **Status colours come only from `status_badge()`.** A new status constant gets a
   row in section 2 in the same change.
8. **Every page uses the shared shell** and has a viewport meta tag. It must not
   scroll sideways at 390 px.
9. **Icons are Lucide, through `icon()`.**
10. **One title per page:** one `<h1 class="ui-page-title">`, not repeated in the
    top bar.

Simple check before each commit (it should print nothing outside the allowed places):

```
grep -rnE "#[0-9a-fA-F]{3,8}\b" public/assets/css --include=*.css --exclude=tokens.css
grep -rn 'style="' app/views
```

---

## Appendix A: CSS inventory (measured)

| Module | Files | Lines | Distinct hex | Where tokens live | Font-family declared | Actually renders |
|---|---|---|---|---|---|---|
| **Admin** | 18 | 755 | 40 | `Admin/tokens.css` (colours, radius, shadow, layout; no font sizes or spacing) | `'Inter', …` (`tokens.css:44`) | **Segoe UI**: Inter is never loaded |
| **Customer** | 3 | 1,381 | 44 (+7 in views) | `Customer/style.css:6` colours and one radius; sizes in rem, hard-coded | System stack (`style.css:27`); `Georgia` and `'Inter'` in `landing.css`, `receipt.css` | Segoe UI |
| **Pharmacist** | 18 | 4,310 | 85 (+21 in views) | **None**: all hard-coded | `'Segoe UI', …` repeated in 14 files | Segoe UI |
| **Inventory Manager** | 23 | 5,610 | 50 (+1 in views) | `component/variables.css`: complete, on the design rules. Still many hex values per screen | `var(--font-body)`, loaded from Google Fonts | **Inter** |
| **Delivery Partner** | 3 | 481 | 25 | `DeliveryPartner/tokens.css` (colours, radius; rem sizes hard-coded) | `'Inter', …` (`tokens.css:29`) | **Segoe UI**: never loaded |
| **Authentication** | 1 | 410 | 25 | None | `'Segoe UI', …` (`login.css:15`) | Segoe UI |
| **Shared** | 0 | 0 | | **Does not exist** | | |
| **Total** | 66 | 12,947 | | | | |

**Files by module**

- **Admin:** accounts 21, audit_logs 13, chrome 81, dashboard 32, deliveries 35, feedback 17, inventory 17, notifications 11, orders 34, pages 152, prescriptions 27, profile 7, purchase_orders 25, report_view 74, reports 29, settings 9, suppliers 13, tokens 158.
- **Customer:** landing 635, receipt 54, style 692.
- **Pharmacist:** alternateMedicine 400, Components/sidebar 94, dashboard 240, deliveryIssues 17, editSale 131, invoice 54, medicineAvailability 449, notification 132, orderDetails 218, orderList 260, physicalSale 674, prescriptionHistory 345, prescriptionQueue 255, prescriptionReview 404, processOrder 186, salesReport 46, settings 224, viewBill 181.
- **Inventory Manager:** batches_add 298, batches_list 258, component/sidebar 118, component/topbar 85, component/variables 153, dashboard 293, expiry_alerts 223, low_stock_alerts 317, medicines_add 271, medicines_list 271, notifications 188, profile 189, purchase_orders_add 439, purchase_orders_list 288, purchase_orders_receive 151, report_view 149, reports 246, stock_movements 310, stock_requests 270, supplier_returns_add 298, supplier_returns_list 255, suppliers_add 265, suppliers_list 275.
- **Delivery Partner:** chrome 139, pages 286, tokens 56.
- **Authentication:** login 410.

**Duplicated rules (number of files defining the same selector):**

| Selector | Files | Where |
|---|---|---|
| `.main-content {` | 33 | 20 Inventory Manager, 13 Pharmacist |
| `.page-title {` | 31 | 20 Inventory Manager, 10 Pharmacist, 1 Delivery Partner |
| `body {` | 21 | 15 Pharmacist, 2 Customer, 4 others |
| `* {` reset | 18 | 14 Pharmacist, 4 others |
| `.card {` | 13 | 10 Pharmacist, 2 Inventory Manager, 1 Delivery Partner |
| `.data-table th` | 13 | 11 Inventory Manager, 1 Admin, 1 Pharmacist |
| `.btn-add` / `.btn-save` | 12 | Inventory Manager |
| `.summary-card {` | 10 | 9 Inventory Manager, 1 Pharmacist |
| `.badge` / `.status-pill` / `.status-tag` | 10 | 6 Inventory Manager, 3 Pharmacist, 1 Admin |

Inline `style="` attributes in views: Pharmacist 94, Customer 16, Inventory Manager 8,
Admin 3, Delivery Partner 0.

---

## Appendix B: Measured comparison

Values were read from the browser's computed styles on all 113 pages, plus the CSS.
IM = Inventory Manager, DP = Delivery Partner.

### Typography and colour
| Element | Admin | Customer | Pharmacist | IM | DP | Verdict | Worst offender |
|---|---|---|---|---|---|---|---|
| Font rendered | Segoe UI | Segoe UI | Segoe UI | **Inter** | Segoe UI | **Inconsistent** | `Admin/tokens.css:44` names Inter, never loads it |
| H1 (page title) | 26 px | none: an `h3`, 22.4 px | 18 px in the top bar, 16 px on POS | 28 px, but an `h2`; the real `h1` is 18 px in the top bar | 28 px greeting + 20 px top bar | **Inconsistent** | `Pharmacist/physicalSale.css:40` |
| H2 | 16 px, 19 px | 24 px | 15–24 px | 18 px | 18 px | **Inconsistent** | Pharmacist: 5 sizes |
| Body | 13.5–14 px | **16 px** | 13 px | 14 px | 13–14 px | **Inconsistent** | `Customer/style.css:28` |
| Small | 11–12.5 px | 11.5–14 px | 10–12 px | 11–12 px | 10–12 px | **Inconsistent** | Pharmacist 10 px labels |
| Primary action colour | `#0D9488` | `#008B8B` | `#00A494`, `#008B8B`, `#00766C`, `#00E5FF` | `#008B8B` | `#006A66` | **Inconsistent** | `Pharmacist/physicalSale.css:597` |
| Accent `#17E9E1` | not used | variable; thin bars | thin bars only | variable, rarely shown | variable, unused | **Inconsistent** | Login uses `#00E5FF` (`login.css:333`) |
| Page background | `#F5F7F8` | `#F7F9FA` | `#F3F7F9` | `#F5F5F5` (rule) | `#F8FAFB` | **Inconsistent** | Only IM follows the rule |
| Text | `#111827` | `#1F2937` | `#333333`, `#0F172A`, `#1E293B` | `#151C27` | `#181C1D` | **Inconsistent** | Pharmacist: 3 |
| Border | `#E5E7EB` | `#E5E7EB` | `#E2E8F0`, `#CBD5E1` | `#E2E8F0`, `#D1D5DB` | `#B9CAC8` (visibly heavier) | **Inconsistent** | `DeliveryPartner/tokens.css` |

### Sidebar and topbar
| Element | Admin | Customer | Pharmacist | IM | DP | Verdict | Worst offender |
|---|---|---|---|---|---|---|---|
| Sidebar width | 260 | 264 | 260 | 240 | 260 | **Inconsistent** | `InventoryManager/component/variables.css` |
| Sidebar background | white | white | white | white | `#F7FAFA` | **Inconsistent** | `DeliveryPartner/chrome.css:5` |
| Active item | Light teal `#D3F5EF`, rounded, teal text | Light teal `#E0F5F5`, rounded, teal left edge | **Light blue `#E0F2FE`, blue `#0284C7` text**, square, right bar | Solid teal, white text, rounded | Faint teal, left bar | **Inconsistent** | `Pharmacist/Components/sidebar.css:54` |
| Icons | Lucide 18 px, grey | Lucide | Lucide 18 px, dark | Lucide, under an old class name | **Hand-drawn placeholders**; Deliveries has none visible | **Inconsistent** | `deliveryPartner/partials/sidebar.php:16` |
| Logo | Text only, dark teal | Pill icon + **"Pharmasync"** | Text only, black | Plus icon + teal text | Text only, teal | **Inconsistent** | `customer/partials/sidebar.php:28` |
| Topbar height | 68 | 59 | 60, inside a floating card | 64 | 64 | **Inconsistent** | Pharmacist |
| Topbar contents | Bell, user | Search, cart, bell, user | Title, bell, user | Title, bell, user | Title, search, bell, user | **Inconsistent** | |
| Bell | Lucide + count | Lucide + small dot, count in sidebar | Lucide + count | Lucide + count | Placeholder + count | **Inconsistent** | DP |
| Profile | User block links to profile; also in sidebar footer | Also in sidebar footer | Text only, no avatar; sidebar link | Avatar block | Avatar; also a sidebar card | **Inconsistent** | Name appears twice in 3 modules |

### Page header
| Element | Admin | Customer | Pharmacist | IM | DP | Verdict | Worst offender |
|---|---|---|---|---|---|---|---|
| Title position | Page, top left | Page, top left | **Top bar only** | **Top bar AND page** | **Top bar AND page**, different words | **Inconsistent** | `InventoryManager/dashboard/index.php` ("Dashboard" and "Inventory Overview") |
| Subtitle | 14 px muted | Yes, 16 px | None | 14 px muted | Yes | **Inconsistent** | Pharmacist |
| Actions | Right | Right | Mixed, in cards | Right, plus a floating "+" | Right | **Inconsistent** | `InventoryManager/dashboard.css:270` |

### Buttons
| Element | Admin | Customer | Pharmacist | IM | DP | Verdict | Worst offender |
|---|---|---|---|---|---|---|---|
| Primary class | `.btn-primary` | `.btn-ps-primary` | `.btn-approve`, `.od-btn-primary`, `.pu-btn`, `.btn-action-review`, `.btn-complete-sale` | `.btn-add`, `.btn-save`, `.btn-filter`, `.btn-primary` | `.btn-primary` | **Inconsistent** | Pharmacist: 5 |
| Radius | 8 | 8 | 6, 8 | 4 | 8 | **Inconsistent** | IM `--radius-lg: 4px` |
| Padding | 10×16 | 8×16 | 9×14 to 12×20 | 8×16 to 16×24 | 10×20 | **Inconsistent** | `InventoryManager/medicines_list.css:49` |
| Hover | Darker colour | Darker colour | Mixed; often none | `brightness(.95)` or `opacity(.9)` | **None on primary** | **Inconsistent** | `DeliveryPartner/pages.css:51` |
| Secondary | `.btn-outline` | `.btn-ps-outline` (teal) | `.od-btn-light` | `.btn-secondary` | `.btn-outline` | **Inconsistent** | |
| Danger | **Solid** red | Outline red | Outline `#EF4444`, `#FCA5A5` | Outline, radius 2 | `.btn-outline.danger` | **Inconsistent** | Same meaning, 2 looks |
| Small | `.btn-sm` 6×11 | `.btn-sm` 5×11 | None | None | None | **Inconsistent** | |
| Underlined button text | No | No | **Yes: "Open"** | No | No | **Inconsistent** | `Pharmacist/orderList.css:225` |

### Tables
| Element | Admin | Customer | Pharmacist | IM | DP | Verdict | Worst offender |
|---|---|---|---|---|---|---|---|
| Header | 11.5 px, 700, caps, no fill | **16 px, 700, no caps** | 11–14 px; caps on 6 of 15; fill `#F8FAFC` or none | 11–12 px, 600–700, caps, red tint on alerts | 12 px, 600, caps | **Inconsistent** | `Customer/style.css:368` |
| Cell | 13.5 px, 14×22 | 16 px, 10×8 | 13 px, 6 paddings | 14 px, 5 paddings | 13 px, 16×24 | **Inconsistent** | |
| Row hover | None | None | Yes, in 3 files | **3 colours**: `#F0F3FF`, `#F7FAFC`, `#FAFCFF` | None | **Inconsistent** | `InventoryManager/reports.css:221` |
| Borders | Row lines | Row lines | Row lines | **Mixed**: rows, alternate tint | **None on rows** | **Inconsistent** | DP |
| Empty state | `.empty-row` | `.ps-empty-state` card | `.queue-empty` | `.empty-row` | `.empty-note` | **Inconsistent** | |
| Pagination | `.pager` + numbers + "Showing" | `.pager` numbers | `.queue-pager` | Shared partial | Own | **Inconsistent** | |

### Badges (see Appendix C)
| Element | Admin | Customer | Pharmacist | IM | DP | Verdict | Worst offender |
|---|---|---|---|---|---|---|---|
| Shape | Pill | Pill; `.tag` radius 6 | Pill on details; **highlighted text in lists**; **plain text on dashboard** | **Radius 2 rectangle**; pill on POs | Pill | **Inconsistent** | `Pharmacist/orderList.css:215` |
| Case | CAPS | Sentence | Sentence | CAPS | CAPS | **Inconsistent** | |
| Size | 11 px | 12 px | 12 px | 11 px | 11 px | **Inconsistent** | |

### Forms
| Element | Admin | Customer | Pharmacist | IM | DP | Verdict | Worst offender |
|---|---|---|---|---|---|---|---|
| Label position | Above | Above | Above | Above | Above | **Consistent** | |
| Label style | 12.5 px, 700, **caps** | 14 px, 400 | 10–13 px | 12–14 px, 400–700 | 12 px, 700, **caps** | **Inconsistent** | |
| Input height | 35–40 | 32–44 | 32–49 | 34–48 | 34–44 | **Inconsistent** | IM and Pharmacist |
| Border | `#E5E7EB`, radius 8 | `#E5E7EB`, radius 8 | `#CBD5E1`, radius 6 | `#E2E8F0`, radius 4 | `#B9CAC8`, radius 8 | **Inconsistent** | |
| Focus | 2 px teal outline | Border only, **outline removed** | **Barely any** (grey border) | Teal border + faint ring | 2 px faint outline | **Inconsistent** | `Pharmacist/settings.css:139` |
| Error message | `.field-error` red | `.field-error` (hidden by default) | Flash only | Under the field | Flash only | **Inconsistent** | |

### Cards, alerts, modals, icons
| Element | Admin | Customer | Pharmacist | IM | DP | Verdict | Worst offender |
|---|---|---|---|---|---|---|---|
| Card radius | 12 | 10 | 8, 10, 12 | **2, 4, 8** | 12 | **Inconsistent** | IM |
| Card shadow | Soft + border | Border, hover shadow | 4 different | Shadow, no border (mostly) | Larger, **no border** | **Inconsistent** | |
| Stat tile | Label over value, accent bar | Icon over value | Icon top right | Icon left, caps label | Caps label, no icon | **Inconsistent** | 5 layouts for one idea |
| Success flash | `#ECFDF5` + border | `#E0F5EC` + border, auto-hide, close button | `#F0FDF4`, **inline styles** | `#DCFCE7`, no border | `#F0FDF4`, no border | **Inconsistent** | `pharmacist/partials/flash.php:7` |
| Error flash | `#FEF2F2` + border | `#FDE8E6` + border | `#FEF2F2`, inline | `#FEE2E2` | `#FEF2F2` | **Inconsistent** | |
| Warning | `.callout-warn` | `.note-warn` | `.od-alert-warn` | None shared | None | **Inconsistent** | |
| Confirm dialogs | Logout modal + `confirm()` | `confirm()` | `confirm()` | `confirm()` | None | **Inconsistent** | Only Admin has a real modal |
| Lucide | `data-lucide` + script | `icon()` | `data-lucide` + script | `icon()` | **Own SVGs, not Lucide** | **Inconsistent** | `deliveryPartner/partials/sidebar.php:16` |

### Phone, 390 px (measured on every page)
| Module | Pages | Sideways scroll | Sidebar | What breaks |
|---|---|---|---|---|
| **Admin** | 32 | **32 of 32** (up to 1319 px) | Stays on screen, takes 2/3 of the width | Text squeezed to one word per line. `Admin/tokens.css` shell has no phone rule |
| **Inventory Manager** | 27 | **27 of 27** (up to 977 px) | Stays on screen | Tables and tiles cut off. `component/sidebar.css` is `position: fixed` with no phone rule |
| **Pharmacist** | 20 | **18 of 20** (up to 1221 px) | Stays on screen | The same. `Components/sidebar.css` has no phone rule |
| **Customer** | 18 + 5 guest | 0 | Drawer | Works |
| **Delivery Partner** | 8 | 0 | Drawer | Works; tables scroll inside their card |
| **Auth** | 3 | 0 | none | Works |

Verdict: **inconsistent**. Worst offenders: `Admin/tokens.css` (`.app-shell`),
`InventoryManager/component/sidebar.css`, `Pharmacist/Components/sidebar.css`.

**Broken things found while measuring** (each is a bug, not just a style difference):
- `pharmacist/sale/completed.php:47`: "Sale Successfully Recorded" shows an **empty
  circle** and buttons with no icons. It uses `data-lucide` but loads no Lucide
  script, and has no `<head>` or viewport tag.
- `Pharmacist/orderList.css:143`: the search icon sits **above** the search box. The
  rule targets `i`, but Lucide replaces `<i>` with `<svg>`.
- `deliveryPartner/partials/sidebar.php:16` and the rest: icons are squares and dots;
  Deliveries' icon is invisible (lines drawn with fill only).
- `customer/partials/sidebar.php:28`: the brand is misspelled **"Pharmasync"**.

---

## Appendix C: Status colours today

"Text" means shown as plain words with no colour.

### Online order
| Status | Admin | Customer | Pharmacist list | Pharmacist details | Pharmacist dashboard |
|---|---|---|---|---|---|
| `Pending_review` | Amber | Amber | Amber | Amber | Text |
| `Approved` | **Cyan** | **Blue** | **Green** | Pale blue | Text |
| `Preparing` | Cyan | Blue | Pale blue | Pale blue | Text |
| `Ready_for_dispatch` | Teal | Blue | Pale blue | Pale blue | Text |
| `Ready_for_pickup` | Teal | Blue | Pale blue | Pale blue | Text |
| `Dispatched` | Teal | Blue ("On the way") | Pale blue | Pale blue | Text |
| `Delivered` | Green | Teal | Green | Green | Text |
| `Completed` | Green | Teal | Green | Green | Text |
| `Rejected` | Red | Red | Red | Red | Text |
| `Cancelled` | Grey | **Red** | Grey | **Red** | Text |

### Other groups
| Group and status | Admin | Customer | Pharmacist | IM | DP |
|---|---|---|---|---|---|
| Delivery `Pending` | Amber | Text | Amber tag | | Amber |
| Delivery `Assigned` | Cyan | Text | Plain tag | | **Amber** |
| Delivery `Accepted` | Cyan | Text | Plain tag | | **Orange** |
| Delivery `In_transit` | Teal | Text | Plain tag | | Teal |
| Delivery `Delivered` | Green | Text | Green tag | | Teal-green |
| Delivery `Failed` | Red | Text | Plain tag | | Red |
| Payment `Pending` | Amber | Text | Text | | Text |
| Payment `Successful` | Green | Text | Text | | Text |
| Payment `Failed` | Red | Text | Text | | Text |
| Payment `Refunded` | Grey | Text | Text | | Text |
| Rx `Pending` | Amber | Amber | Amber | | |
| Rx `Approved` | **Green** | **Teal** | **Green** | | |
| Rx `Prepared` | Teal | **Blue** | Pale blue | | |
| Rx `Rejected` | Red | Red | Red | | |
| PO `Pending` | Amber | | | Amber text on tint | |
| PO `Approved` | **Teal** | | | **Green** | |
| PO `Rejected` | Red | | | Red | |
| PO `Received` | **Green** | | | **Teal** | |
| PO `Cancelled` | Grey | | | Grey | |
| Batch `Available` / `Expired` / `Depleted` | Green / Red / Grey | | | Green / Red / Grey | |
| Medicine `Active` / `Inactive` | Green / Grey | | | Green / Grey | |
| User `Active` / `Inactive` / `Suspended` | Coloured text, no badge | | | | |
| Supplier `Active` / `Inactive` | Green / Grey | | | Green / Grey | |
| Request `Pending` / `Resolved` | | | | Amber / Green | |
| Feedback `Pending` / `Resolved` | Amber / Green | Amber / Teal | | | |
| Severity `Low` to `Critical` | | | Red tag (all alike) | | |

On the Customer dashboard the same word differs on one screen: order "Approved"
is blue and prescription "Approved" is teal, side by side.
