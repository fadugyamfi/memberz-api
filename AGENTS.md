# Memberz API

Laravel 11 REST API backing the `memberz-angular` admin portal and public
registration pages. Multi-tenant: every organisation's data is isolated by an
`organisation_id` column plus a tenant-scoping package, activated per-request
via a header.

## Commands

```bash
php artisan serve            # local dev server
php artisan migrate          # run migrations
php artisan test             # PHPUnit (phpunit.xml)
composer install
```

## Key packages (composer.json)

- **laravel/framework ^11.0**
- **fadugyamfi/laravel-api-base** — base Model/Controller/Resource/Request
  classes (`ApiModelBehavior`, `ApiControllerBehavior`, `ApiResource`,
  `ApiRequest`) that nearly every resource in this app is built on. Read
  `vendor/fadugyamfi/laravel-api-base/src/` directly when unsure what a base
  method does — it's small and worth opening rather than guessing.
- **nunomazer/laravel-samehouse** — multi-tenancy (`BelongsToTenants` trait,
  `Landlord` facade).
- **spatie/laravel-tags** — polymorphic tagging, already wired up (see Tags
  section below).
- **spatie/laravel-permission**, **spatie/laravel-activitylog**,
  **staudenmeir/laravel-adjacency-list** (hierarchical categories).

## Multi-tenancy

`App\Http\Middleware\MultiTenant` requires an `X-Tenant-Id` header (the
organisation's `uuid`) on every authenticated request, resolves it to an
`Organisation`, checks the current user belongs to it, then calls
`Landlord::addTenant($organisation)`. Any model using `BelongsToTenants` gets
its `organisation_id` auto-scoped on queries and auto-filled on create —
**don't manually pass `organisation_id` from the frontend if you can avoid
it**, but existing FormRequests (e.g. `TagRequest`) do validate it as
`required` for historical consistency, so follow that pattern rather than
"fixing" it unless asked.

## Standard resource pattern (follow exactly — ~60 resources already do this)

**Model** (`app/Models/Xyz.php`):
```php
class Xyz extends ApiModel
{
    use BelongsToTenants, SoftDeletesWithActiveFlag, HasCakephpTimestamps, LogModelActivity, HasFactory;

    protected $fillable = [...];   // also drives search/filter whitelisting
    protected $casts = [...];

    public function organisation() { return $this->belongsTo(Organisation::class); }
    // ...other relationships

    public function getActivitylogOptions(): LogOptions { ... } // optional but common
}
```
- `SoftDeletesWithActiveFlag` — soft delete via an `active` boolean, not a
  `deleted_at` timestamp.
- `HasCakephpTimestamps` — uses `created`/`modified` columns instead of
  Laravel's default `created_at`/`updated_at` (set `protected $dates`
  accordingly).
- `HasRecursiveRelationships` (staudenmeir) — only for hierarchical models
  like `OrganisationMemberCategory` (`parent_id`, `lft`/`rght`).

**Controller** (`app/Http/Controllers/XyzController.php`):
```php
class XyzController extends Controller
{
    use ApiControllerBehavior {
        store as apiStore;
        update as apiUpdate;
    }

    public function __construct(Xyz $xyz) {
        $this->setApiModel($xyz);
        $this->setApiResource(XyzResource::class); // optional, defaults to ApiResource
    }

    public function store(XyzRequest $request) { return $this->apiStore($request); }
    public function update(XyzRequest $request, $id) { return $this->apiUpdate($request, $id); }
}
```
`ApiControllerBehavior` gives `index`/`show`/`store`/`update`/`destroy`/
`search` for free — only override `store`/`update` when you need a
`FormRequest` for validation or need to persist a nested payload (see
`OrganisationMemberCategoryController::update` for the "save related records
from the request" pattern).

**FormRequest** (`app/Http/Requests/XyzRequest.php`) extends
`LaravelApiBase\Http\Requests\ApiRequest`, `authorize()` returns `true`
(authorization is via route middleware/policies, not here), `rules()` is
plain Laravel validation. It is instantiated and validated manually inside
`ApiControllerBehavior::store`, not via Laravel's automatic FormRequest
resolution — this is why `store`/`update` are aliased and re-wrapped rather
than type-hinted directly on the trait method.

**Resource** (`app/Http/Resources/XyzResource.php`) extends
`LaravelApiBase\Http\Resources\ApiResource`; only override `toArray()` when
you need to merge in extra computed/related data, e.g.:
```php
class XyzResource extends ApiResource {
    public function toArray($request) {
        return array_merge(parent::toArray($request), [
            'settings' => SettingResource::collection($this->settings),
        ]);
    }
}
```

**Routes** (`routes/api.php`) inside the tenant-scoped group:
```php
Route::get('/xyz/some-custom-action', [XyzController::class, 'someCustomAction']); // before apiResource
Route::apiResource('/xyz', XyzController::class);
```
Put custom non-CRUD routes for a resource *above* its `apiResource()` line so
they aren't shadowed by `/xyz/{xyz}`.

## Search & filtering (`ApiModelBehavior`)

`search()`/`getAll()` build a query via `buildSearchParams()`, then
`applyFilters()`, `includeContains()`, `includeCounts()`, `applySorts()`.
Only columns in `$fillable` (`searcheableFields()`) are filterable. Query
param suffixes map to operators automatically — no controller code needed:

| suffix | meaning |
|---|---|
| `_eq` / plain field | `=` |
| `_not` | `!=` |
| `_gt` / `_lt` / `_gte` / `_lte` | comparison |
| `_like` / `_has` | `LIKE %x%` |
| `_sw` / `_ew` | `LIKE x%` / `LIKE %x` |
| `_in` / `_notIn` | comma-separated `whereIn`/`whereNotIn` |
| `_isNull` / `_isNotNull` | null checks |

`?contain=relation1,relation2` (or `?include=`) eager-loads relationships by
method name (camelCase or snake_case both resolve). `?count=relation` or
`?with_count=relation` adds `withCount()`.

To add custom search logic (joins, term search across multiple columns,
cross-field filters), override `buildSearchParams(Request $request, $builder)`
in the model, call `parent::buildSearchParams($request, $builder)` first, then
layer on custom `when()`/`where()` clauses — see
`OrganisationMember::buildSearchParams()` and `::advancedSearch()` for the
canonical example (join to `members`, fuzzy `term` search, age/gender/day-of-
week filters).

## Tags feature (already implemented)

Tagging is generic and polymorphic via `spatie/laravel-tags`, not a bespoke
per-model pivot:

- `App\Models\Tag` extends `Spatie\Tags\Tag`, adds `BelongsToTenants` so tags
  are scoped per-organisation, and `type` for grouping (e.g. "membership",
  "event"). Migration: `tags` + `taggables` (polymorphic `taggable_type` /
  `taggable_id`).
- `TagController` — standard CRUD via `ApiControllerBehavior`, plus
  `getTypes()` (`Tag::getTypes()` from the Spatie package, returns distinct
  types) exposed at `GET /tags/types`.
- To make **any** model taggable, add Spatie's `HasTags` trait to it — this
  gives `->tags()`, `->attachTag()`, `->syncTagsWithType()`,
  `scopeWithAllTags()`/`scopeWithAnyTags()`. `OrganisationMember` does **not**
  have this trait yet; add it there (plus a `tags` entry in its Resource, and
  a `tag_ids`/`tags` clause in `buildSearchParams()`/`advancedSearch()` using
  `scopeWithAnyTags()`) to support tagging membership profiles.
- `TagRequest` validates `type` against `Tag::where('organisation_id', ...)->getTypes()->keys()` — i.e. types are freeform strings, not a separate lookup table; new types just show up once a tag using them is created.

## Base classes

- `App\Http\Controllers\Controller` — thin, just the three standard Laravel
  controller traits.
- `App\Models\ApiModel` — thin wrapper around
  `LaravelApiBase\Models\ApiModel`.
- No custom Policy classes are used for authorization; permission checks
  happen via `spatie/laravel-permission` gates/middleware on routes, checked
  in the Angular app via `adminHasPermission` directive strings like
  `settings:categories:manage` — when adding a new resource, invent a
  matching permission slug (`settings:<resource>:view` /
  `:manage` / `:delete`) and keep it consistent between the two repos even
  though enforcement details live in `spatie/laravel-permission` seed data.
