# Preference

[![Latest Version on Packagist](https://img.shields.io/packagist/v/wsmallnews/preference.svg?style=flat-square)](https://packagist.org/packages/wsmallnews/preference)
[![Total Downloads](https://img.shields.io/packagist/dt/wsmallnews/preference.svg?style=flat-square)](https://packagist.org/packages/wsmallnews/preference)

State-oriented interaction records for Laravel + Filament: likes, follows and browsing footprints.

One row per `(tenant, type, actor, subject)`. User actions (unlike / unfollow / deleteView) soft delete the row to mark the relation inactive, and a later interaction restores the same row, so a like or a follow is kept for as long as the user keeps it. Soft-deleting a subject or an actor keeps its preference rows: they stay visible in lists (the related model is read with `withTrashed()`, labelled deleted and not linked) and existing interactions can still be cancelled. New likes/follows/views on a soft-deleted subject are rejected. Only physically deleting a subject or actor purges its preference rows after the deletion succeeds, rolling back only the surviving side's counters. The package deliberately does **not** collect behavioural signals such as view frequency, dwell time or funnels — those belong to a separate analytics package that instruments the call sites itself.

## Installation

```bash
composer require wsmallnews/preference:^2.0
php artisan sn-preference:install
```

Individual publish tags: `sn-preference-config`, `sn-preference-migrations`, `sn-preference-translations`, `sn-preference-views`.

## Configuration

```php
return [
    // A replacement model must extend Wsmallnews\Preference\Models\Preference.
    'models' => [
        'preference' => \Wsmallnews\Preference\Models\Preference::class,
    ],
];
```

The package has no hard dependency on any identity package: every relation takes the actor or subject class as an argument.

## Identity and isolation contract

Every record carries `preferencer_type/id`, `preferenceable_type/id`, `team_id` and the `site` + `partition` pair. Actors implement `HasSnIdentifiable`, subjects implement `HasSnSubject`. A future analytics package should emit the same identifiers in its own payload so the two datasets can be joined.

## The data space follows the host

- **Identity** is `(tenant, type, actor, subject)`. The `site` + `partition` pair is not part of it: it is the subject's data space at write time, read from the subject's `site` / `partition` attributes (otherwise the site bound at write time + `main`) and kept as a snapshot.
- **The tenant is the hard isolation axis.** Every read applies `scopeTenant()`, which follows the context: site mode, panel tenancy, or fail closed in console. The convenience relations (`likes()`, `follows()`, `views()`, `likeRecords()`, `followRecords()`, `viewRecords()`) carry it, and the pivot relations (`likersFor()`, `likedFor()`, …) apply it to the joined records.
- **A subject anchors its own records, which already means "the same data space".** The pair on a record is a snapshot of the subject's site/partition at write time, so every record that names the subject was, when it was written, in the subject's data space. Matching on the subject (`$post->likeRecords()`, `$post->isLikedBy()`, `:preferenceable="$post"`) is therefore at least as narrow as matching on its data space. That is why a list anchored on a subject applies only the tenant rule: no site condition, no partition from the page. Adding `forSite($post->getSiteKey())` would change nothing while the subject stays put, and would hide its older records once it moves, since those keep the snapshot of the old one.
- **An actor's records are filtered by data space only on request.** Server-side code passes the pair: `Preference::forSite($pair)`, `$user->footprints(Post::class, $pair)`, `$user->clearDataSpaceViews($pair, Post::class)`. The site key is matched exactly and the partition is matched when given, so `['site' => 'admin', 'partition' => 'group']` and `['site' => 'admin']` are different queries. Without a pair nothing is filtered beyond the tenant.
- **A subject without a site column** (a user, a member) is written into the site bound at write time, base partition `main`, and fails with an `InvalidSiteException` when there is no site context. This package never falls back to a base partition on its own: the pair is the one of the site bound at write time, so a relation first made on one site keeps that site's pair, whatever site it is read from later.
- **Model code never uses `siteContext()`** for records: it takes the partition of the page, not the subject's. The list components are the one place that does — that is exactly their job (see below).

## Adding the traits

Three one-line entry points replace the old lists of traits:

```php
use Wsmallnews\Preference\Models\Concerns\HasPreferences;
use Wsmallnews\Preference\Models\Concerns\ActsOnPreferences;
use Wsmallnews\Preference\Models\Concerns\HasFullPreferences;

class Post extends Model { use HasPreferences; }        // like / follow / view records received
class Actor extends Model { use ActsOnPreferences; }   // like / follow / view records made
class Profile extends Model { use HasFullPreferences; } // both sides
```

The granular traits (`Likeable`, `Followable`, `Viewable`, `Liker`, `Follower`, `Viewer`) remain available on their own. `HasFullPreferences` puts both sides on one model; the actor side and the subject side share no method names, so there is nothing to resolve.

A model on both sides is an identity that can be followed, liked or viewed, so it also needs the subject contract. Support's `IdentifiableSubject` maps the identity's own values onto `HasSnSubject` (its description is `null`: the email is never exposed), and the identity has no site column of its own, so its records land in the site bound at write time. `App\Models\User` and a custom `App\Models\Member` extending the base member model use both, so a member can follow another member.

Subjects need a JSON `counter` column. So do actors as soon as `follow()` is used: `follow_num` is counted on the actor. The recorder validates that both models are persisted and that the required `counter` column exists before touching the database.

When a subject or an actor is **physically** deleted (`deleted` event, after the model deletion succeeds), its preference rows are physically purged and only the surviving side's counters are rolled back: deleting a subject rolls back each actor's `follow_num`; deleting an actor rolls back each subject's `like_num` / `followed_num`. Ordinary soft deletes skip this hook; soft-deleted models keep their rows and counters (updates bypass `SoftDeletingScope`). The cleanup runs in the hook's transaction (or joins an existing outer transaction).

Purge is controlled per model by the current site plugin's `cascade_delete.preference.{morphAlias}` frontend option; when it is absent, `config('sn.preference.cascade_delete')` (default `true`) applies. With it disabled, the model is still deleted normally while preference rows stay in lists and footprints.

```php
$table->json('counter')->nullable();
```

## Actor side API

```php
$user->like($post);                  // idempotent; counters updated in the same transaction
$user->unlike($post);                // soft deletes the same row, decrements counters
$user->toggleLike($post);            // returns whether the like is active afterwards
$user->hasLiked($post);
$user->attachLikeStatus($posts);     // one query for the current page only
$user->attachStatus('like', $posts); // generic form

$user->follow($other);               // kept until unfollow(); mutual follows stamp followed_at on both rows
$user->unfollow($other);             // clears the other row's followed_at
$user->toggleFollow($other);         // returns whether the follow is active afterwards
$user->isFollowing($other);
$user->isMutualFollowed($other);
$user->attachFollowStatus($users);

$user->view($post);                  // records one row + increments view_num
$user->hasViewed($post);
$user->deleteView($post);
$user->footprints(Post::class)       // builder ordered by last_occurred_at desc, every partition
    ->paginate(20);
$user->footprints(Post::class, ['site' => 'admin', 'partition' => 'group']); // one partition
$user->attachViewStatus($posts);
$user->clearAllViews(Post::class);   // the actor's footprints of every partition in this tenant
$user->clearDataSpaceViews(['site' => 'admin', 'partition' => 'group'], Post::class); // one partition

$user->likes();                      // MorphMany of made like records
$user->follows();
$user->views();
$user->likedFor(Post::class);        // MorphToMany of subjects the actor liked
$user->subjectsFor(Post::class, 'like'); // generic form: any HasSnSubject class + type
```

`attachStatus()` attaches `has_liked` / `has_followed` / `has_viewed` to a model, collection, paginator or array, and only queries the ids on the current page. A record is matched by its subject alone, so a stale data-space snapshot never hides a flag.

## Subject side API

```php
$post->markViewed($user);            // logged-in: one row, refresh last_occurred_at
$post->markViewed();                 // anonymous: view_num +1 only, no row
$post->isLikedBy($user);
$post->isFollowedBy($user);
$post->isMutualFollowedWith($user);
$post->isViewedBy($user);

$post->likeRecords();                // MorphMany of received records
$post->followRecords();
$post->viewRecords();

$post->likersFor(User::class);       // MorphToMany, arbitrary identifiable model
$post->followersFor(User::class);
$post->viewersFor(User::class);
$post->actorsFor(User::class, 'like'); // generic form: any HasSnIdentifiable class + type
```

Generic relations (`likersFor`, `followersFor`, `viewersFor`, `actorsFor` for actor rows; `likedFor`, `followedFor`, `viewedFor`, `subjectsFor` for subject rows) accept any model implementing the matching contract (`HasSnIdentifiable` / `HasSnSubject`). There are no `user*` / `member*` shortcuts and no `ActorRegistry` anymore: the caller passes the class.

## Data model

| Column | Meaning |
| --- | --- |
| `type` | `like`, `follow` or `view` |
| `dedupe_key` | SHA-256 of tenant + type + actor + subject; unique index |
| `last_occurred_at` | last interaction time; drives footprint ordering |
| `deleted_at` | non-null means the relation is currently inactive |
| `options` | state metadata, e.g. `followed_at` for mutual follows |
| `team_id` | tenant isolation |
| `site` / `partition` | data space snapshot of the subject at write time; a filter dimension only |

All writes go through `InteractionRecorder` inside `DB::transaction()` (Laravel uses savepoints when the caller already opened a transaction). It uses `withTrashed()` + `restore()` to reuse a row, and catches unique-key races to replay. Keep all network I/O outside the transaction; events are dispatched through `ShouldDispatchAfterCommit` so listeners only see committed writes.

`PreferenceRecorded` is dispatched for every `record()` write (new, restored or refreshed) and `PreferenceRemoved` whenever a row becomes inactive or is purged with its model. Both carry the `Preference` model as `$preference`.

A repeated view refreshes `last_occurred_at` but never inserts a second row, so a subject viewed yesterday and again today appears once, at the top of the footprint list.

## Counters

| Counter | Source | Rebuildable |
| --- | --- | --- |
| `counter->like_num` | active like rows | yes |
| `counter->follow_num` / `counter->followed_num` | active follow rows | yes |
| `counter->view_num` | cumulative views including anonymous ones | **no** |

```bash
php artisan sn-preference:rebuild-counters
```

The command recomputes only the three derived counters and deliberately leaves `view_num` untouched.

## Components

Three list components exist on both sides: `sn-preference::components.{likes,follows,views}` on the frontend and `Filament\Pages\Preference\Components\{Likes,Follows,Views}` (plus matching widgets) in the panel.

**What a row shows follows the anchor.** `:preferencer="$user"` lists what the actor interacted with, so the rows are subjects. `:preferenceable="$post"` lists who interacted with the subject, so the rows are actors. One of the two is required: a list with neither throws, since without an anchor it would show other people's records. With both, the subject wins and the actor is ignored.

- **Rows are subjects** (`:preferencer`): the list must say which kind of subject with `subject-type`, or it throws. Pass a model class, never a morph alias: the component resolves the alias itself, so an alias change never touches the call site. Without it a footprints list would mix posts, members and comments.
- **Rows are actors** (`:preferenceable`): `subject-type` is not needed and is ignored when passed. The subject is the data space, so the list needs no partition input and ignores the partition of the page.
- **Partition of an actor's list**: an actor has no partition of its own, so by default the page says which one to show. On the frontend that is the page partition: `partition="group"`, else the site's `main`. In the panel it is the `partition` the host page or widget passes; without one the list spans every partition of the site.
- **A list about people**, such as the members an actor follows, spans every partition of the same site instead: people have no partition of their own, and a follow keeps the partition it was first made in. Pass `all-partitions` on the frontend; the list still stays inside the current site.

`custom-routes` is independent of `subject-type`. Rows link only when the page names a route for them; a list without routes is fine. A list whose rows are actors may link too, for example a subject's viewers to each viewer's own page.

Frontend components never accept a full pair. Row and batch actions only reach records inside the list's anchors, only while `manageable` is on, and only when the list's `preferencer` is the currently authenticated identity.

**Deleted rows.** Soft-deleting a subject or an actor keeps its preference records; the list renders the existing name/title with a deleted badge, disables the link, and keeps cancel/delete actions working. A record whose related model was physically removed is not filtered out either: the row renders a deleted placeholder with no name/title and no link, and can still be removed. `removeRecords()` then rolls back only the counters of whichever side still exists.

Each of the six entry views owns its page structure and composes small anonymous components (`preference-list.header` / `preference-list.row` / `preference-list.manage-footer` on the frontend, `preference-item` / `preference-meta` / `entity-row` shared). `preferencer` and `preferenceable` only display their respective entity contracts.

Two frontend buttons toggle a single interaction:

```blade
<livewire:sn-preference::components.like-button :preferenceable="$post" />
<livewire:sn-preference::components.follow-button :preferenceable="$member" />
```

`show-count` controls the counter next to the label; clicking while signed out raises a warning notification, and the follow button renders nothing when the target is the current identity. Frontend buttons use `<x-sn-support::button>` (the shared `.sn-btn` wrapper); panel buttons stay on `x-filament::button`.

```blade
{{-- who viewed this post: the list follows the subject, rows are viewers --}}
<livewire:sn-preference::components.views :preferenceable="$post" />

{{-- the same viewers, linked to each viewer's profile --}}
<livewire:sn-preference::components.views :preferenceable="$post" :custom-routes="['detail' => 'profile']" />

{{-- my footprints, posts only, with no link at all --}}
<livewire:sn-preference::components.views :preferencer="$user" :manageable="true" :subject-type="\Wsmallnews\Cms\Models\Post::class" />

{{-- the same footprints, linked to the post --}}
<livewire:sn-preference::components.views :preferencer="$user" :manageable="true" :subject-type="\Wsmallnews\Cms\Models\Post::class" :custom-routes="['detail' => 'posts.show']" />

{{-- the same list on a page of the `group` partition --}}
<livewire:sn-preference::components.views :preferencer="$user" :manageable="true" partition="group" :subject-type="\Wsmallnews\Cms\Models\Post::class" />

{{-- the members I follow: people are not partitioned, so the list spans them all --}}
<livewire:sn-preference::components.follows :preferencer="$member" :subject-type="\App\Models\Member::class" all-partitions />
```

In a view, import the class in its `@php` block and pass `Post::class` instead of the fully qualified name.

## Breaking changes in 1.1.0

Subject-side record relations were renamed to avoid collisions with actor-side methods on models that use both sides:

| Before | After |
| --- | --- |
| `$post->likes()` | `$post->likeRecords()` |
| `$post->follows()` | `$post->followRecords()` |
| `$post->views()` | `$post->viewRecords()` |
| `$post->view($user)` | `$post->markViewed($user)` |

`likersFor()` / `likedFor()`-style generic relations replace the hard dependency on user/member utilities. `getPreferenceModel()` now validates that a custom model extends `Preference`. `clearAllViews()` clears the actor's footprints of every partition in the tenant; `clearScopeableViews()` narrows that to one partition. The `sn_preferences` table gained `dedupe_key` and `last_occurred_at`; the old data is not migrated, recreate the table.

The unbound `Preference` facade and the empty `Wsmallnews\Preference\Preference` class were removed.

## Breaking changes in 1.2.0

The record data space moved from `scope_type` / `scope_id` to `site` / `partition`:

| Before | After |
| --- | --- |
| `$post->getScopeable()` | `$post->getSiteKey()` / `$post->getPartition()` |
| `Preference::forScopeable($pair)` | `Preference::forSite($pair)` |
| `$user->footprints($type, $pair)` with `scope_type` keys | `$user->footprints($type, ['site' => ..., 'partition' => ...])` |
| `$user->clearScopeableViews($pair, $type)` | `$user->clearDataSpaceViews($dataSpace, $type)` |
| `scope-suffix="group"` | `partition="group"` |
| `SiteBaseScope` on identity models | nothing: the record lands in the site bound at write time, `main` partition |

A list anchored on a subject now applies only the tenant rule — it no longer filters by the site of the page — so a subject that moved site keeps showing its own records. A list anchored on an identity reads the page partition, which is what `all-partitions` opts out of.

## Breaking changes in 2.0.0

- The `user*` / `member*` convenience relations, the `actor_models` config and `ActorRegistry` are gone. Use `likersFor(User::class)`, `followersFor(User::class)`, `viewersFor(User::class)`, `likedFor(Post::class)`, `followedFor(Post::class)`, `viewedFor(Post::class)`, or the generic `actorsFor()` / `subjectsFor()`.
- `toggleLike()` and `toggleFollow()` return `bool` (whether the interaction is active afterwards) instead of the record or the removal result.
- Identity emails are no longer rendered by the list views, and `IdentifiableSubject::getSnSubjectDescription()` returns `null`.
- `Preference::scopeWhereRelatedExists()` is removed; lists and footprints keep rows even when the related model is physically missing, and views render a deleted placeholder instead of hiding them.
- Requires Filament 5, Livewire 4 and `wsmallnews/support` v2.

## Testing

The package suite lives in `tests/` and boots its own Orchestra Testbench case via `tests/Pest.php`. Run `composer install` inside the package directory first, then `vendor/bin/pest`. Those files must not be run through a host application's root Pest configuration, which only binds the host TestCase to its own `tests/Feature` directory.

## Changelog

See [CHANGELOG](CHANGELOG.md).

## License

The MIT License (MIT). Please see [License File](LICENSE.md) for more information.
