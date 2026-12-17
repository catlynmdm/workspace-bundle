# Product Workspace for Catlyn

`CatlynWorkspaceBundle` adds a modern product workspace next to the classic admin, with its own
login, served at a base path you choose (`/` by default): a configurable product grid with filters and saved views, detail, edit and create pages,
bulk edit and export jobs, completeness per channel and language, and a dashboard.

It works from the class definitions, not from a fixed class. Every class you build in the
classic admin shows up, and every data type is handled through a small field type registry
that you can extend. That registry covers bricks, field collections, blocks and classification
stores too.

- [Requirements](#requirements)
- [Installation](#installation)
- [Configuration](#configuration)
- [Permissions](#permissions)
- [Adding a field type](#adding-a-field-type)
- [Adding a filter widget](#adding-a-filter-widget)
- [Filtering inside your own container type](#filtering-inside-your-own-container-type)
- [Adding a dashboard widget](#adding-a-dashboard-widget)
- [Other extension points](#other-extension-points)
- [API](#api)
- [Development and tests](#development-and-tests)

## Requirements

- Catlyn 1.x with the classic admin bundle (`catlyn/admin-ui-classic-bundle`); the workspace
  uses the same login and user permissions.
- PHP 8.4 or newer, MySQL 8 or MariaDB 10.11.
- A Messenger worker for bulk edit and export jobs (or set `jobs_transport: null` to run them
  during the request, which is fine for small installs).
- Node 20 or newer, but only if you change the frontend. The built files ship in `public/build`.

## Installation

1. **Require the package.**

   ```bash
   composer require catlyn/workspace-bundle
   ```

2. **Enable it** in `config/bundles.php`, unless your project loads Catlyn bundles from
   `extra.catlyn.bundles`:

   ```php
   Vezo\CatlynWorkspaceBundle\CatlynWorkspaceBundle::class => ['all' => true],
   ```

3. **Add the firewall** in `config/packages/security.yaml`, after the admin one. Symfony
   wants every firewall in one file. The workspace uses the same users and roles as the admin,
   but has its own login page, session token and logout:

   ```yaml
   security:
       firewalls:
           catlyn_admin: '%catlyn_admin_bundle.firewall_settings%'
           catlyn_workspace: '%catlyn_workspace.firewall_settings%'
   ```

   Pick where the workspace lives. The default `/` suits a PIM-only install. With Catlyn's CMS,
   give it its own path so it never clashes with website pages:

   ```yaml
   # config/config.yaml
   parameters:
       catlyn_workspace.base_path: '/app'
   ```

4. **Install** the bundle. This creates the tables and the permissions:

   ```bash
   bin/console catlyn:bundle:install CatlynWorkspaceBundle
   bin/console doctrine:migrations:migrate --prefix='Vezo\CatlynWorkspaceBundle\Migrations' -n
   bin/console assets:install public
   bin/console cache:clear
   ```

   The second command applies migrations added after your first install. It is safe to run on
   every deploy.

5. **Give users access.** Under *Settings → Users / Roles*, tick *Product Workspace* (see
   [Permissions](#permissions)). Admins have everything. The install also adds *Classic admin
   (/admin)*; every user and role that exists at that moment gets it, so nobody loses the admin.
   Take it away from people who should only use the workspace.

6. **Run a worker** for jobs, if you don't already consume `catlyn_core`:

   ```bash
   bin/console messenger:consume catlyn_core
   ```

7. Open the base path (`/` or e.g. `/app`) and sign in. For password reset mails, set the main
   domain under *Settings → System settings*; the link is built from it, never from the request.

To try it out on an empty install, create the demo classes and data:

```bash
bin/console catlyn:workspace:demo              # Category and Product, 1,000 products
bin/console catlyn:workspace:demo:devices      # Device: bricks, collections, classification store, block
```

## Upgrading from vezo/pim-workspace-bundle

The bundle used to be `vezo/pim-workspace-bundle` (`VezoPimWorkspaceBundle`). Your data stays
where it is; only the names change.

1. Swap the package: `composer remove vezo/pim-workspace-bundle && composer require catlyn/workspace-bundle`.
2. In `config/bundles.php`, replace `Vezo\PimWorkspaceBundle\VezoPimWorkspaceBundle` with
   `Vezo\CatlynWorkspaceBundle\CatlynWorkspaceBundle`.
3. In `security.yaml`, the firewall is now
   `catlyn_workspace: '%catlyn_workspace.firewall_settings%'`.
4. If you had a `vezo_pim_workspace:` config key, rename it to `catlyn_workspace:`. The old
   `route_prefix` parameter (default `/pim`) is now `catlyn_workspace.base_path` (default `/`);
   set it to `/pim` to keep the old URLs. Users now sign in on the workspace's own login page.
5. Run the migrations:

   ```bash
   bin/console doctrine:migrations:migrate --prefix='Vezo\CatlynWorkspaceBundle\Migrations' -n
   ```

   This renames the `vezo_pim_*` tables to `catlyn_workspace_*`, moves the permission keys on
   users and roles (`vezo_pim_workspace` becomes `catlyn_workspace_access`, and so on), and
   marks the bundle as installed under its new name. Running
   `catlyn:bundle:install CatlynWorkspaceBundle` does the same.

## Configuration

All keys are optional. `config/packages/catlyn_workspace.yaml`:

```yaml
catlyn_workspace:
    title: 'Catlyn PIM'              # shown in the header and the browser tab
    default_page_size: 50            # 10–500
    grid_thumbnail: catlyn_workspace_grid    # thumbnail config used in the grid
    upload_folder: '/Workspace uploads'
    max_upload_mb: 20
    upload_job_mb: 100               # larger uploads are stored by a background job
    jobs_transport: catlyn_core      # null runs jobs during the request
    export_dir: '%kernel.project_dir%/var/catlyn-workspace-exports'
    frontend_extensions: []          # see "Other extension points"
    session_timeout: 60              # idle minutes before signing in again; 0 = off
    reset_token_ttl: 60              # minutes a password reset link works
    password_policy:                 # for reset and change password in the workspace
        min_length: 10
        uppercase: true
        lowercase: true
        digit: true
        symbol: false
    global_search:                   # Ctrl+K; objects use each class's search fields
        assets: true                 # asset file names
        documents: true              # document keys and page titles
        per_group: 5
    theme:                           # look of the workspace; also editable under Settings → Appearance
        action: '#1d4ed8'            # buttons, links, active menu item; keep 4.5:1 against white text
        accent: '#00d4ff'            # thin highlights, e.g. the header line
        logo: ~                      # /path or https:// URL; ~ keeps the built-in one
        logo_inverse: ~              # logo on the dark login panel
        logo_mark: ~                 # square mark for the collapsed sidebar
        favicon: ~
    demo_login:                      # public demo only: shows this account on the login page
        { username: demo, password: demo }
    sso_buttons:                     # extra buttons on the login page, e.g. from an SSO bundle
        - { label: 'Sign in with Microsoft', url: '/sso/entra/start', icon: '/bundles/mysso/entra.svg' }
    object_actions:                  # "Send to …" buttons on the object page
        - id: shopify
          target: Shopify            # shown as "Send to Shopify", in the user's language
          icon: 'brand:shopify'      # brand:<name>, iconoir:<name> or an image URL
          classes: [Product]         # empty: every class
          url: '/my-connector/shopify/send'   # gets a POST {"className", "id"}, answers {"message"}
    demo:                            # public demo only
        restricted_apps: [sso]       # shown, but only offer "Request a demo"
        restricted_actions: [shopify]   # object_actions that only say they are off in the demo
        lock_language: true          # no language switcher; the workspace follows the browser
        contact_url: 'https://example.com/demo'
    dashboard:                       # default for users who haven't arranged their own
        widgets:
            - { type: totals, class: Product, size: 3 }
            - { type: quality, class: Product, range: 30d, size: 1, options: { threshold: 80 } }

parameters:
    catlyn_workspace.base_path: '/app'   # default '/'; the API is at {base}/api/v1
```

### Runtime settings

The title, page size, session timeout, reset link lifetime, password rules, upload folder and
size, the global search and the theme (colours and logos) can also be changed in the workspace, under *Settings* (needs
`catlyn_workspace_manage_settings`). The YAML above gives the defaults; a change made in the
workspace is stored in the settings store and wins over the file. Each setting shows its default
and can go back to it. The base path stays in the config, because routes are built from it.
Bundle code reads the effective value from the `catlyn_workspace.settings` service:
`$settings->get('default_page_size')`.

### Account

Each user has an *Account* page (user menu → Account) to change their name, email and language,
change their password, set up two-factor sign-in with an authenticator app (QR code or key, then
a code to confirm), and choose whether signing in opens the last page or the dashboard. Turning
two-factor sign-in off needs the password; when an admin requires it for the user, it can't be
turned off.

The workspace speaks English, German, French and Italian. Each user picks the language with the
flag picker in the top bar (it sets the data language too, where the data has that language) or
on the Account page; the login page has the same choice and
otherwise follows the browser. API messages come back in
the same language (catalogs in `translations/catlyn_workspace.*.yaml`). Marketplace apps can
give their name, description and tags per language under `translations` in their app entry. With
`demo.lock_language` the switcher is hidden and everyone sees the browser's language.

Names from the data model (class names and groups, field, section and layout titles, option
labels, yes/no labels, list column and filter labels, channel names) are shown in the same
language through the admin translations (Settings → Translations → Admin in the classic admin),
with the English text as the key; a name without a translation stays as it is. Country and
language names come from the Unicode data in each language. The class editor always shows the
names as saved.

Sign-in security: five wrong passwords per user and IP lock the login for 15 minutes; the
login and reset forms carry CSRF tokens; errors never say whether a user exists. Users who
turned on two-factor login in the admin are asked for their TOTP code here too, with the same
secret. "Remember me" keeps a user signed in for two weeks on that device.

Per class, the grid columns, filters, search fields and detail sections are set up in the
workspace itself (*Settings → Classes*, needs the configure permission). The settings are
stored in the database. To move them between environments, download them as YAML under
*Settings → Import & export*, or use `bin/console catlyn:workspace:config:export` and
`catlyn:workspace:config:import [--dry-run]`. The file holds the runtime settings, the channels,
and per class (by name) the grid, filter and detail setup and the completeness rules. An import
shows its changes first and saves the whole file or, when any part is invalid, nothing. Settings
managers move only the runtime settings; the rest also needs the configure permission.

A column can show a second, smaller field under its value (`sub`, e.g. the EAN under the SKU).
Besides the class fields, every class has system columns: `@id`, `@key`, `@path`, `@published`,
`@creationDate`, `@modificationDate`, `@userModification`, `@owner`, `@completeness`, and
`@workflow` (the place in the class's first workflow) when a workflow supports the class.
Simple fields (text, number, select, yes/no) can be changed in the grid by double-clicking a
cell. A class can be left out of the sidebar or of the Ctrl+K search under *Search*.

The detail page follows the class layout: each panel is a section with its own Edit, and the
config can rename, hide, reorder or switch a section to one column. `display: tabs` shows a
section's fields as tabs, one per field, which suits relation lists such as related products,
up-sell and accessories. In `detail.header`, `badges` puts up to three fields as badges next to
the title (e.g. a source field) and `meta` up to four under it (e.g. EAN and categories).
Related objects link to their own page and show their identifier and published state.

Completeness rules and channels live under *Settings → Completeness*. After bulk changes made
outside the workspace, rebuild the scores with `bin/console catlyn:workspace:completeness`.

## Permissions

| Permission | Allows |
|---|---|
| `catlyn_workspace_access` | Using the workspace at all |
| `catlyn_workspace_configure_classes` | Grid, filter, detail and completeness settings; channels |
| `catlyn_workspace_manage_shared_views` | Sharing saved views with roles, class default views |
| `catlyn_workspace_bulk_edit` | Bulk edit, publish and workflow jobs |
| `catlyn_workspace_export` | CSV and Excel exports |
| `catlyn_workspace_reports` | Opening reports |
| `catlyn_workspace_manage_reports` | Creating and changing reports |
| `catlyn_workspace_manage_settings` | The workspace settings (title, security, uploads, search) |
| `catlyn_classic_admin_access` | Opening the classic admin at `/admin`. Everyone else gets a 403 page that links to the workspace |

On top of these, the usual Catlyn rights apply:

- **Object workspaces.** List, view, save, publish, create, versions and layouts work as in the
  classic admin, and grids only list objects the user may view.
- **Language permissions.** `lView` and `lEdit` control which languages a user can read and edit.
- **Custom layouts.** These decide which fields show and which can be edited.

### Adding a permission

A bundle adds its own permission in three steps:

1. Register the key with a migration, so it shows up under the user's and role's permissions in
   the workspace and the admin:

   ```php
   $this->connection->executeStatement(
       'INSERT IGNORE INTO users_permission_definitions (`key`, `category`) VALUES (?, ?)',
       ['shopify_sync', 'Shopify']
   );
   ```

2. Check it on the server, in every controller that needs it:
   `if (!$user->isAllowed('shopify_sync')) { throw new AccessDeniedHttpException(); }`.
   Admins have every permission.
3. Hide what the user can't use: a `MenuItem` takes `permission: 'shopify_sync'`, and a job type
   returns it from `permission()`. The server check is what counts; hiding is for the user.

## Adding a field type

A field type maps one or more Catlyn data types to the workspace. Each one has two halves:

- **PHP:** describes the field, reads and writes values, and builds the grid columns and filters.
- **TypeScript:** draws the grid cell, the read-only view and the editor.

Types without a PHP half are shown as read-only "not supported" fields with a link to the
classic admin.

### PHP

Extend `AbstractFieldType` and implement what differs from plain text. Any service
implementing `FieldTypeInterface` is picked up automatically. The class below adds a
`colorPicker` data type that stores `#rrggbb` strings:

```php
namespace App\Workspace;

use Catlyn\Model\DataObject\ClassDefinition\Data;
use Catlyn\Model\DataObject\Concrete;
use Vezo\CatlynWorkspaceBundle\FieldType\AbstractFieldType;
use Vezo\CatlynWorkspaceBundle\Query\FilterContext;
use Vezo\CatlynWorkspaceBundle\Query\Filters;

class ColorPickerType extends AbstractFieldType
{
    public function getTypes(): array
    {
        return ['colorPicker'];             // Catlyn's fieldtype name(s)
    }

    // Anything the frontend needs, sent with the schema as field.config
    public function describe(Data $definition): array
    {
        return ['palette' => ['#000000', '#ffffff', '#e30613']];
    }

    // Columns in the class query table; defaults to [fieldName]
    public function getQueryColumns(Data $definition): array
    {
        return [$definition->getName()];
    }

    // Widget names from Filters::WIDGETS (or your own), the default first
    public function getFilterWidgets(Data $definition): array
    {
        return ['multiselect', 'presence'];
    }

    // SQL for the filter. Use $ctx->column() and $ctx->param() so nothing is inlined.
    // Return null when the filter value is empty.
    public function buildFilter(FilterContext $ctx, Data $definition, string $widget, array $filter): ?string
    {
        return $widget === 'presence'
            ? Filters::presence($ctx, $definition->getName(), $filter)
            : Filters::in($ctx, $definition->getName(), $filter);
    }

    public function setDetailValue(Concrete $object, Data $definition, mixed $value, ?string $locale): void
    {
        if ($value !== null && !preg_match('/^#[0-9a-f]{6}$/i', (string) $value)) {
            throw new \InvalidArgumentException('Use a colour like #1a2b3c.');   // shown on the field
        }
        $this->write($object, $definition, $value, $locale);
    }
}
```

Use `$this->read()` and `$this->write()`, not `$object->get()` and `->set()`. That way the
type also works inside bricks, field collections, blocks and classification stores, where the
value lives on an item rather than on the object.

The other methods you may want:

- `getCapabilities()`: grid, sortable, filterable, editable, bulkEditable.
- `toGridValue()`: turn query columns into one grid value.
- `getDetailValue()`: shape the value for the detail page.
- `getSearchColumns()`: columns the quick search looks in.
- `getReferences()` / `resolveReferences()`: batch-load related objects and assets.

To **replace a built-in type**, register yours for the same name. The type registered last
wins. Give your service a negative priority so it comes after the built-ins:

```php
#[AsTaggedItem(priority: -10)]
class MyInputType extends TextType { /* ... */ }
```

### TypeScript

The frontend registers cells, views and editors under the same type name. Put this in an ES
module and list its URL under `frontend_extensions`:

```js
// public/workspace/color-picker.js
const { React, registerFieldType } = window.CatlynWorkspace;
const h = React.createElement;

registerFieldType('colorPicker', {
  cell: ({ value }) => value ? h('span', { className: 'chip', style: { background: value } }, value) : null,
  view: ({ value }) => h('code', null, value ?? '—'),
  editor: ({ id, value, onChange, field }) =>
    h('input', { id, type: 'color', value: value ?? '#000000', onChange: (e) => onChange(e.target.value) }),
});
```

```yaml
catlyn_workspace:
    frontend_extensions: ['/workspace/color-picker.js']
```

Extensions use the workspace's own React from `window.CatlynWorkspace`, so don't bundle your
own copy. Registering a name again merges over the existing entry, so you can replace just the
`cell` of a built-in type and keep its editor.

## Adding a filter widget

The built-in widgets are `text`, `range`, `select`, `multiselect`, `boolean`, `daterange`,
`relation`, `presence` and `user`. A new widget needs both halves too:

- **PHP:** return its name from `getFilterWidgets()`, then handle it in `buildFilter()`.
- **Frontend:** register an editor and a summary for the filter button. An optional `Inline`
  component edits the value right in the filter row; without one the row shows a button that
  opens the editor:

```js
const { React, registerFilterWidget } = window.CatlynWorkspace;
const h = React.createElement;

registerFilterWidget('hue', {
  Editor: ({ value, onChange, onApply }) =>
    h('input', { type: 'range', min: 0, max: 360, value: value.min ?? 0,
      onChange: (e) => onChange({ min: e.target.value }), onPointerUp: () => onApply() }),
  Summary: ({ value }) => `≥ ${value.min}°`,
});
```

The filter value is sent as JSON to the server, one object per field. See `FilterValue` in
[docs/openapi.yaml](docs/openapi.yaml).

## Filtering inside your own container type

Fields inside bricks, field collections and classification stores show up in the schema's
`filterFields` under a path like `specs.Battery.capacity` or `attributes.12`. They can be
filtered and used in saved views, but they are not grid columns.

A custom container type opts in by implementing `NestedFilterInterface`:

- `filterFields()` describes the inner fields.
- `buildNestedFilter()` wraps the inner type's own condition in an `EXISTS` subquery.

If your storage keeps values in a column with a different name, map the columns with
`FilterContext::withColumns()`. `ClassificationstoreType` shows how.

## Adding a dashboard widget

**PHP.** Every service implementing `WidgetInterface` is picked up. `AbstractWidget` gives you:

- the database connection;
- `objects($ctx)`: a query over the widget's class;
- `requireClass($ctx)`.

```php
namespace App\Workspace;

use Vezo\CatlynWorkspaceBundle\Dashboard\AbstractWidget;
use Vezo\CatlynWorkspaceBundle\Dashboard\WidgetContext;

class MissingPriceWidget extends AbstractWidget
{
    public function name(): string
    {
        return 'missing_price';
    }

    public function describe(): array
    {
        // size: 1–3 grid columns; class: needs a class; options: defaults, editable in settings
        return ['size' => 1, 'class' => true, 'options' => ['limit' => 5]];
    }

    public function data(WidgetContext $context): array
    {
        $this->requireClass($context);
        $rows = $this->objects($context, true)        // true: only objects created in the range
            ->select('o.id', 'o.`key`')
            ->andWhere('o.price IS NULL')
            ->setMaxResults((int) $context->option('limit', 5))
            ->fetchAllAssociative();

        return ['items' => $rows];
    }
}
```

**Frontend.** Register a component under the same name:

```js
const { React, registerDashboardWidget, useI18n } = window.CatlynWorkspace;
const h = React.createElement;

function MissingPrice({ widget, locale }) {
  const [data, setData] = React.useState(null);
  React.useEffect(() => {
    window.CatlynWorkspace.api(`/dashboard/widgets/missing_price`, {
      query: { class: widget.class, range: widget.range, from: widget.from, to: widget.to, locale,
               options: JSON.stringify(widget.options) },
    }).then(setData);
  }, [widget, locale]);
  if (!data) return null;
  return h('ul', null, data.items.map((i) => h('li', { key: i.id }, i.key)));
}

registerDashboardWidget('missing_price', { component: MissingPrice, title: () => 'Missing prices' });
```

The widget then appears in *Add widget*. Users can set its class, date range, size and the
options from `describe()`. Numbers get a number input. Options named `categoryField` or
`imageField` get a field picker.

## Adding a menu item

The sidebar is built from services that implement `MenuProviderInterface`; autoconfigure tags
them. Items the user lacks the permission for are left out.

```php
use Catlyn\Model\User;
use Vezo\CatlynWorkspaceBundle\Menu\MenuItem;
use Vezo\CatlynWorkspaceBundle\Menu\MenuProviderInterface;

final class ShopifyMenu implements MenuProviderInterface
{
    public function items(User $user): iterable
    {
        yield new MenuItem('shopify', 'integrations', 'Shopify',
            path: '/integrations/shopify',     // inside the workspace; or href: for any URL
            icon: '/bundles/shopify/icon.svg', // a built-in icon name or an image URL
            permission: 'shopify_sync',
            count: 12);
    }
}
```

Sections are `overview`, `products`, `integrations`, `administration` and `configuration`; a new
id makes a new section after those. Labels are UI message keys or plain text.

## Other extension points

- **Detail page panels and buttons.** Use
  `registerDetailExtension(name, { slot: 'header' | 'panel', component, classes? })` in the
  frontend. On the PHP side, listen to `DetailPayloadEvent` and add data under
  `payload['extensions']`.
- **Grid renderers.** `registerRenderer(name, ui)` adds a presentation a column can pick in the
  grid settings, for example a badge.
- **Job types.** Implement `JobTypeInterface` (or extend `AbstractObjectJob`) for new bulk
  actions that run in the background with progress and cancel. Jobs on objects start through
  `POST /classes/{class}/jobs`; jobs on other ids (the asset ZIP download is one) start with
  `JobService::startOnIds()`. A job that writes a file sets `['file' => $name]` as its result in
  the export directory, and the jobs menu offers it for download.
- **Search.** Replace `ProductSearchInterface` to read grids from another backend, such as a
  search index.

## API

All endpoints are described in [docs/openapi.yaml](docs/openapi.yaml) (OpenAPI 3.1). Load it
in Swagger UI, Redoc or your HTTP client. The API uses the admin session and needs the
`x-catlyn-csrf-token` header on writes. A test fails when a route is added without being
documented.

## Performance

Measured in the prod environment on MariaDB 11.4 with 100,000 Products (the demo products copied
by SQL, with completeness rows for 3 languages), 600 images in one folder, and a user limited to
one object folder, so the workspace check runs. Times are server times, warm, on a laptop:

| Call | Time | Queries |
|---|---|---|
| Grid, 50 rows, 3 filters | 40–90 ms | 51, the same for 10 or 100 rows |
| Grid, 50 rows, no filter / sorted, page 200 | 185 / 200 ms | |
| Quick search over 100k | 250–400 ms | |
| Detail payload | 10–15 ms | 76, the same for 5 or 9 relations |
| Asset folder, 200 files per page | 13 ms | 43, the same for 20 or 200 files |
| Sidebar with per-class counts | 45 ms | |

Assets and related elements are read from the cache in one round trip per page, not one per
item (`Element\Service::warmRuntimeCache`). Path workspaces become one `CASE` in the query, so
a user limited to some folders costs no lookup per row. The first view after a cache clear
still loads each element once.

## Development and tests

Work on the bundle in the [monorepo](https://github.com/catlynmdm/catlyn): `git clone`, then
`bin/dev-setup` starts the stack on port 80 with an admin user and sample products.

Frontend, in `assets/`:

```bash
npm install
npm run dev         # rebuild into public/build on change
npm run build       # type check and production build
npm test            # Vitest: field type registry, filter widgets, filter bar
npm run e2e         # Playwright smoke test against a running install (see below)
```

The Playwright smoke test logs in, filters the grid, opens an object, edits a section, saves,
and then restores the old value. It also checks keyboard focus. `e2e/a11y.spec.ts` runs axe
(WCAG 2.1 A/AA) on the dashboard, grid, an open filter, the detail page in edit mode,
container fields and the settings. `e2e/auth.spec.ts` covers the login, logout, the sidebar
(collapse, persistence, phone drawer) and opens every class in the menu.

- `PIM_BASE_URL` (default `http://127.0.0.1`), `PIM_BASE_PATH` (default `/app`),
  `PIM_USER` and `PIM_PASSWORD` (default admin/admin) select the install.
- `PIM_CLASS` (default `Product`) and `PIM_FIELD` (default `Brand`) pick a class and one of
  its text fields.
- It uses the installed Chrome. To use Playwright's own browser, run
  `npx playwright install chromium` and then `PW_CHANNEL= npm run e2e`.

PHP, from the project root:

```bash
vendor/bin/phpunit -c vendor/catlyn/workspace-bundle/phpunit.xml.dist --testsuite unit
CATLYN_TEST_DB_DSN='mysql://user:pass@host:3306/catlyn' \
  vendor/bin/phpunit -c vendor/catlyn/workspace-bundle/phpunit.xml.dist --testsuite integration
```

The **unit** suite needs no database:

- every filter widget's SQL, run against SQLite;
- each built-in field type's filter;
- the field type registry;
- the OpenAPI route check.

The **integration** suite boots the kernel against a database with the demo data, and wraps
each test in a transaction that is rolled back. It covers:

- every filter type through the real search on two classes, including localized fields, brick,
  field collection and classification store fields;
- completeness scoring;
- permission enforcement, through real requests as restricted users.

Don't point it at production. Without `CATLYN_TEST_DB_DSN` the integration tests are skipped.
