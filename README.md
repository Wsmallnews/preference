# Preference

[![Latest Version on Packagist](https://img.shields.io/packagist/v/wsmallnews/preference.svg?style=flat-square)](https://packagist.org/packages/wsmallnews/preference)
[![Total Downloads](https://img.shields.io/packagist/dt/wsmallnews/preference.svg?style=flat-square)](https://packagist.org/packages/wsmallnews/preference)

State-oriented interaction records for Laravel + Filament: likes, follows and browsing footprints.

One row per `(tenant, type, actor, subject)`. Soft deletion marks the relation inactive and a later interaction restores the same row, so a like or a follow is kept for as long as the user keeps it. The package deliberately does **not** collect behavioural signals such as view frequency, dwell time or funnels — those belong to a separate analytics package that instruments the call sites itself.

## Installation

```bash
composer require wsmallnews/preference:^1.0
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

    // Identifiable actor classes backing the convenience relations.
    // Optional: a missing class only throws when that relation is used.
    'actor_models' => [
        'user' => \App\Models\User::class,
        'member' => null,
    ],

    'file_directory' => 'sn/preference/',
];
```

`actor_models` can also be supplied at runtime with `ActorRegistry::register('store', Store::class)`, or resolved from the current site auth user when the key matches `auth.user_type`. The package `suggest`s (but never `require`s) `wsmallnews/user` and `wsmallnews/member`; any `HasSnIdentifiable` model works.

## Identity and isolation contract

Every record carries `preferencer_type/id`, `preferenceable_type/id`, `team_id` and the `scope_type/scope_id` pair. Actors implement `HasSnIdentifiable`, subjects implement `HasSnSubject`. A future analytics package should emit the same identifiers in its own payload so the two datasets can be joined.

## Scope follows the host

- **Identity** is `(tenant, type, actor, subject)`. The scope pair is not part of it: it is the subject's data space at write time, read from the subject's `getScopeable()` and kept as a snapshot.
- **The tenant is the hard isolation axis.** Every read applies `scopeTenant()`, which follows the context: site mode, panel tenancy, or platform rows in console.
- **A subject anchors its own records, which already means "the same scopeable".** The scope pair on a record is a snapshot of the subject's scopeable at write time, so every record that names the subject was, when it was written, in the subject's data space. Matching on the subject (`$post->likeRecords()`, `$post->isLikedBy()`, `:preferenceable="$post"`) is therefore at least as narrow as matching on its scopeable. That is why a list anchored on a subject applies only the tenant rule: no scope condition, and no partition from the page. Adding `forScopeable($post->getScopeable())` would change nothing while the subject stays put, and would hide its older records once it moves to another partition, since those keep the snapshot of the old one.
- **An actor's records are filtered by partition only on request.** Server-side code passes the pair: `Preference::forScopeable($pair)`, `$user->footprints(Post::class, $pair)`, `$user->clearScopeableViews($pair, Post::class)`. `scope_type` is matched exactly, so `sn-cms` and `sn-cms::group` are two different partitions. Without a pair nothing is filtered.

A partition filter reads the snapshot, so it reflects where the subject was when the record was written. A subject that moves to another partition keeps its records under the old one.

A subject without a partition of its own, such as a user or a member, lives in the site base. It declares that itself with support's `SiteBaseScope`, whose `getScopeable()` answers the base pair of the bound site and fails closed without one. This package still reads the pair from the subject and never falls back to a base partition on its own. The pair is the one of the site bound at write time: a relation first made on one site keeps that site's base, whatever site it is read from later.

The package never uses `siteContext()` or `panelContext()`: both take the partition of the page instead of the subject's.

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

A model on both sides is an identity that can be followed, liked or viewed, so it also needs the subject contract. Support's `IdentifiableSubject` maps the identity's own values onto `HasSnSubject`, and `SiteBaseScope` gives it its data space. `App\Models\User` and `Wsmallnews\Member\Models\Member` use both, so a member can follow another member.

Subjects need a JSON `counter` column. So do actors as soon as `follow()` is used: `follow_num` is counted on the actor.

```php
$table->json('counter')->nullable();
```

## Actor side API

```php
$user->like($post);                  // idempotent; counters updated in the same transaction
$user->unlike($post);                // soft deletes the same row, decrements counters
$user->toggleLike($post);
$user->hasLiked($post);
$user->attachLikeStatus($posts);     // one query for the current page only
$user->attachStatus('like', $posts); // generic form

$user->follow($other);               // kept until unfollow()
$user->unfollow($other);
$user->isFollowing($other);
$user->isMutualFollowed($other);
$user->attachFollowStatus($users);

$user->view($post);                  // records one row + increments view_num
$user->hasViewed($post);
$user->deleteView($post);
$user->footprints(Post::class)       // builder ordered by last_occurred_at desc, every partition
    ->paginate(20);
$user->footprints(Post::class, ['scope_type' => 'sn-cms::group', 'scope_id' => 0]); // one partition
$user->attachViewStatus($posts);
$user->clearAllViews(Post::class);   // the actor's footprints of every partition in this tenant
$user->clearScopeableViews(['scope_type' => 'sn-cms::group', 'scope_id' => 0], Post::class); // one partition

$user->likes();                      // MorphMany of made like records
$user->follows();
$user->views();
$user->likedFor(OtherActor::class);  // MorphToMany, arbitrary identifiable model
```

`attachStatus()` attaches `has_liked` / `has_followed` / `has_viewed` to a model, collection, paginator or array, and only queries the ids on the current page. A record is matched by its subject alone, so a stale scope snapshot never hides a flag.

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

$post->likersFor(Actor::class);      // MorphToMany, arbitrary identifiable model
$post->userLikers();                 // convenience wrappers (user / member)
$post->memberFollowers();
$post->userViewers();
$post->userFollowerCount();
$post->memberFollowerCount();
```

Generic relations (`likersFor`, `followersFor`, `viewersFor`, `likedFor`, `followedFor`, `viewedFor`) accept any `HasSnIdentifiable` class. The `user*` / `member*` shortcuts resolve through `ActorRegistry` and throw `PreferenceException` if the class is missing, prompting you to install the package, set `actor_models`, or call `ActorRegistry::register()`.

## Data model

| Column | Meaning |
| --- | --- |
| `type` | `like`, `follow` or `view` |
| `dedupe_key` | SHA-256 of tenant + type + actor + subject; unique index |
| `last_occurred_at` | last interaction time; drives footprint ordering |
| `deleted_at` | non-null means the relation is currently inactive |
| `options` | state metadata, e.g. `followed_at` for mutual follows |
| `team_id` | tenant isolation |
| `scope_type` / `scope_id` | partition snapshot of the subject at write time; a filter dimension only |

All writes go through `InteractionRecorder` inside `DB::transaction()` (Laravel uses savepoints when the caller already opened a transaction). It uses `withTrashed()` + `restore()` to reuse a row, and catches unique-key races to replay. Keep all network I/O and event dispatching outside the transaction; if a caller wraps the recorder in a larger transaction, call it near the end so `lockForUpdate()` is held briefly.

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
- **Partition of an actor's list**: an actor has no partition of its own, so by default the page says which one to show. On the frontend that is the page partition: `scope-suffix="group"`, else the site base. In the panel it is the `scopeable` prop the host page passes (`static::getScopeable()`, see support's `HasPanelScopeable`); without one the list spans every partition of the tenant.
- **A list about people**, such as the members an actor follows, spans every partition instead: people have none, and a follow keeps the base of the site it was first made on. Pass `all-partitions` on the frontend and the list shows the same records on every site.

`custom-routes` is independent of `subject-type`. Rows link only when the page names a route for them; a list without routes is fine. A list whose rows are actors may link too, for example a subject's viewers to each viewer's own page.

Frontend components never accept a full pair. Row and batch actions only reach records inside the list's anchors, and only while `manageable` is on.

```blade
{{-- who viewed this post: the list follows the subject, rows are viewers --}}
<livewire:sn-preference::components.views :preferenceable="$post" />

{{-- the same viewers, linked to each viewer's profile --}}
<livewire:sn-preference::components.views :preferenceable="$post" :custom-routes="['detail' => 'profile']" />

{{-- my footprints, posts only, with no link at all --}}
<livewire:sn-preference::components.views :preferencer="$user" :manageable="true" :subject-type="\Wsmallnews\Cms\Models\Post::class" />

{{-- the same footprints, linked to the post --}}
<livewire:sn-preference::components.views :preferencer="$user" :manageable="true" :subject-type="\Wsmallnews\Cms\Models\Post::class" :custom-routes="['detail' => 'posts.show']" />

{{-- the same list on a page of the `group` sub-scope --}}
<livewire:sn-preference::components.views :preferencer="$user" :manageable="true" scope-suffix="group" :subject-type="\Wsmallnews\Cms\Models\Post::class" />

{{-- the members I follow: people are not partitioned, so the list spans them all --}}
<livewire:sn-preference::components.follows :preferencer="$member" :subject-type="\Wsmallnews\Member\Models\Member::class" all-partitions />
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

Record scope now follows the host and `dedupe_key` no longer contains the scope pair. A subject's records no longer depend on the partition of the page, `siteContext()` / `panelContext()` are no longer used, and partition filtering on the model API is an explicit pair. On the frontend a list anchored on an actor lives in the partition of the page and a list anchored on a subject follows the subject; in the panel an anchored list works without a `scopeable` prop, and a list must name a `preferencer` or a `preferenceable`.

The unbound `Preference` facade and the empty `Wsmallnews\Preference\Preference` class were removed.

## Testing

The package suite lives in `tests/` and boots its own Orchestra Testbench case via `tests/Pest.php`. Run `composer install` inside the package directory first, then `vendor/bin/pest`. Those files must not be run through a host application's root Pest configuration, which only binds the host TestCase to its own `tests/Feature` directory.

## Changelog

See [CHANGELOG](CHANGELOG.md).

## License

The MIT License (MIT). Please see [License File](LICENSE.md) for more information.
