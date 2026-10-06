# PharmaSync – Project Instructions for Claude Code

## 1. What this project is
PharmaSync is a web-based pharmacy management system for a UCSC group project
(SCS2202 / IS2102, CS Group 46). The code is graded at a code check and viva,
so **every line must be simple enough for a student to explain.**

Before any module work, read SPEC.md. It lists what to build.
Do not build features that are not in SPEC.md.

Roles: Admin, Pharmacist, Inventory Manager, Customer, Delivery Partner.
There is NO Sales Representative role.

## 2. Hard rules (never break)
- Allowed: plain PHP, MySQL (PDO), HTML, CSS, basic vanilla JavaScript.
- NOT allowed: frameworks and any other external library
  (no Laravel, React, Node, Chart.js, FPDF, TCPDF, etc.).
- Approved exceptions (permission obtained from the supervisors):
  PayHere sandbox (test mode) for online payment, PHPMailer
  (`lib/PHPMailer`, used by `app/core/Mailer.php`), and the Lucide icon
  file in `public/assets/js/`. Do not add any other library.
- Beginner-friendly code: simple names, short functions, comments that
  explain WHY. No clever one-liners, no advanced patterns.
- Prepared statements (PDO) for every query that takes input.
  Passwords: `password_hash()` / `password_verify()`.
- Never use hardcoded or session "sample data" in views. Every screen
  reads real data from the database.
- Never leave fake fallbacks (e.g. a hardcoded order shown when a query
  fails). Show a proper error message instead.

## 3. Architecture: MVC (the team's agreed pattern)
Request flow: `public/index.php` (front controller) -> `app/core/Router.php`
-> a controller method -> a model -> a view.

- Routes: `config/routes/<module>.php`, one file per module.
- Controllers: `app/controllers/`, extend `app/core/Controller.php`.
  Keep them THIN: check role, validate input, call the model, load the view.
  Every controller action starts with `requireRole(...)`.
  No SQL in controllers.
- Models: `app/models/`, extend `app/core/Model.php`.
  ALL SQL lives here (PDO prepared statements). One database connection
  method for everybody: `Database` singleton through the base Model.
  Do not add per-model connection tricks, traits or on/off switches.
- Views: `app/views/<module>/`. Display only: loop and print.
  Always escape output with `e()`. Every form includes `csrf_field()`.
  No SQL and no business rules in views.
- Helpers: `config/helpers.php` (`url()`, `e()`, `csrf_field()`, ...).
- Session: `Session::id()`, `Session::role()`, `Session::name()`.
  The logged-in user is `$_SESSION['user']`. Do not rename these keys.
- Role values (exact): `Customer`, `Pharmacist`, `Admin`,
  `Inventory_Manager`, `Delivery_Partner`.
  URL slugs: `customer`, `pharmacist`, `admin`, `InventoryManager`,
  `deliveryPartner`.
- Use the name "Delivery Partner" everywhere (code, UI, docs).
- Prescription files are stored in `storage/prescriptions/` (outside
  `public/`) and are served through a controller that checks the role.
  Do not use `public/uploads/`.

## 4. Naming and structure rules
- Model/class names must be unique across the whole project (the
  autoloader is flat). Module-specific models are prefixed, e.g.
  `InventoryMedicine`, `CustomerMedicine`, `PharmacistPrescription`.
  A model used by several modules gets a plain domain name.
- Navigation uses `<a>` tags, not `<button>`.
- Never delete `<main class="main-content">`: its `margin-left` keeps
  content clear of the fixed sidebar.
- Layout partials: `$page_title`, `$active_page`, `$page_css`.
- CSS: Inventory Manager keeps `component/variables.css`, `sidebar.css`,
  `topbar.css` plus ONE CSS file per screen. Do not restructure other
  modules' CSS unless the task says so. Remove stale CSS when you swap
  partials.
- Design: primary `#17E9E1`, secondary `#008B8B`, background `#F5F5F5`,
  Inter font (H1 28px, H2 18px, body 14px, small 12px), white sidebar.
- Never delete rows that other tables reference. Use soft delete
  (status Inactive) for medicines and user accounts.

## 5. Database
- Database name: `pharmasync` (MySQL, XAMPP).
- The schema is: `001_schema.sql`, `002_add_cart_tables.sql`, and
  migrations `003` onward. The live database is the truth. After Step 1A
  the full description is in `docs/SCHEMA.md`. Read it before writing
  any query.
- Use the exact table and column names from the schema. Do not invent
  keys (the old customer session data used `id`, `price`, `stock`;
  the schema uses `medicine_id`, `unit_price`, ...).
- Orders are two tables: `online_orders` and `physical_orders`.
  `payments` is one table with two nullable foreign keys.
  The user role is `users.role`.
- Never edit an old migration. Schema changes go in a NEW migration file.
  Tell the user before changing the schema.
- Status values come from the schema ENUMs. Use shared constants, not
  strings typed in many places.

## 6. Reports
- No libraries. SQL (SUM, COUNT, GROUP BY, date filters) -> HTML table.
- PDF: a "Print / Save as PDF" button using `window.print()` plus an
  `@media print` CSS block.
- CSV: PHP `fputcsv()` with `Content-Type: text/csv` and
  `Content-Disposition: attachment` headers.
- Charts, if needed: simple CSS bars, no chart library.

## 7. Build order (finish each fully before the next)
1A. Schema additions, `docs/SCHEMA.md`, complete seed data
1B. Code foundation: one DB access method, status constants,
    audit log helper, remove dropped screens
2. Inventory Manager
3. Admin
4. Customer
5. Pharmacist
6. Delivery Partner
7. Reports, dashboard numbers, polish

After each module, run a golden path test by hand
(e.g. customer orders -> pharmacist prepares -> stock drops ->
delivery partner delivers) before moving on.

## 8. How to work with the user
- ONE task at a time. Wait for the user to confirm before the next step.
- Do not offer several architecture options; pick the simplest that
  fits these rules.
- Keep explanations short and concrete. Explain what each new file does
  in 2-3 lines so the user can defend it at the viva.
- Only change files that belong to the current task. Do not refactor
  other modules.
- Do not run git commit or git push unless the user asks. Teammates
  push their own modules.
- Never run destructive database commands without making a backup first
  and telling the user.
- When finished, write a summary under a line saying
  `===== REPORT =====` listing: files created/changed, what to test,
  and anything left unfinished.