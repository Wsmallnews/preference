# Changelog

All notable changes to `preference` will be documented in this file.

## 1.1.0 - 2026-11-24

State-record refactor. The package now stores current interaction state only; behavioural analytics (frequency, dwell time, funnels) is intentionally out of scope and left to a separate package that instruments call sites.

### Added

- `dedupe_key` unique index and `last_occurred_at` column on `sn_preferences`; the model generates the key on every creation path.
- `InteractionRecorder` as the single transactional write path (idempotent, `withTrashed()` + `restore()`, unique-key race replay).
- `sn-preference:rebuild-counters` command for the derived `like_num` / `follow_num` / `followed_num` counters.
- `ActorRegistry` with runtime registration, config fallback and site-auth fallback; generic `*For()` relations accept any `HasSnIdentifiable` model.
- One-line aggregate traits: `HasPreferences`, `ActsOnPreferences`, `HasFullPreferences`.
- `footprints()` builder ordered by `last_occurred_at`, shared list traits for frontend/panel components, and two shared list views replacing six near-duplicates.
- `allPartitions` on the frontend list components: an anchored list spans every partition of the tenant instead of the page partition, for lists about people such as the members an actor follows.
- `subjectType` on the list components: every list whose rows are subjects, frontend and panel, must name one model class or it throws at mount. The class is resolved through the morph map, so an alias never appears at a call site. `customRoutes` is independent of it and stays optional; a list whose rows are actors needs no `subjectType` and may still link.
- Feature tests covering idempotency, row reuse, anonymous views, footprint ordering, batch status attachment and model validation.

### Changed

- `Utils::getPreferenceModel()` fails fast unless the configured model extends `Preference`; all traits resolve the configured model.
- `attach*Status()` now queries only the current page ids with tenant isolation; shared implementation behind `attachStatus()`. Records are matched by subject only.
- Record scope follows the host: `scope_type/scope_id` are read from the subject's `getScopeable()` at write time. A subject's records no longer depend on the partition of the page they are shown on; `siteContext()` and `panelContext()` are no longer used. On the model API, partition filtering is an explicit pair (`forScopeable()`, `footprints(..., $pair)`).
- `dedupe_key` is `sha256(tenant | type | actor | subject)`.
- On the frontend, a list anchored on an actor lives in the partition of the page (`scopeSuffix`, else the site base) and a list anchored on a subject follows the subject; `allPartitions` lets an anchored list span every partition. In the panel an anchored list works without a `scopeable` prop.
- Identities can be subjects too: a model using `HasFullPreferences` can be followed, liked and viewed, so a member can follow another member. Support's `IdentifiableSubject` provides the subject contract and `SiteBaseScope` the data space (the site base).
- All panel actions now go through `InteractionRecorder::removeRecords()` so counters stay in sync.
- `clearAllViews()` clears the footprints of every partition in the tenant; `clearScopeableViews()` narrows that to one partition and `footprints()` takes an optional partition. `followed_at` uses Eloquent `options` instead of raw SQL.
- Lists sort by `last_occurred_at`; `view_num` is documented as a cumulative, non-rebuildable counter.
- composer `suggest`s (does not require) `wsmallnews/user` and `wsmallnews/member`; direct references to their `Utils` classes were removed.
- Code comments are in English; README and Boost guidelines were rewritten to match the implementation.

### Fixed

- Frontend and panel lists crashed on an empty result: the empty-state labels were resolved inside the empty-state component, where `$component` is that component.
- `Viewer::footprints()` returned the relation instead of a builder.
- `Follower::follow()`, `unfollow()` and `isMutualFollowed()` called `isFollowing()` on targets that are not actors, such as posts.
- Row and batch actions stay inside the list's anchors and only run while `manageable` is on; `manageable` is locked against client updates.

### Breaking changes

- Subject-side record relations renamed: `likes()` → `likeRecords()`, `follows()` → `followRecords()`, `views()` → `viewRecords()`, `view($user)` → `markViewed($user)`. Actor-side names are unchanged.
- `config('sn-preference.scopeable')` removed; record scope follows the host subject. `hrefRoute` replaced by `HasCustomRoutes` earlier in this cycle.
- `dedupe_key` no longer contains the scope pair: recreate the table so that every row carries a key in the new format.
- The list components no longer carry a `listType` property, which held the anchor shape and clashed with the `listType()` method. The anchor is derived from `preferencer` / `preferenceable` and read through `anchor()`; `listType()` keeps meaning the interaction type.
- A list now requires `preferencer` or `preferenceable` and throws without either; the unanchored list that showed every record of a partition is gone. With both anchors the subject wins. In the panel `scopeable` is left optional and only narrows an actor's list.
- `sn_preferences` gained two non-null columns. Old data is not migrated; recreate the table (e.g. `migrate:fresh` on a clean database).
- The unbound `Preference` facade alias and the empty `Wsmallnews\Preference\Preference` class were removed.
- The `Preferenceable` / `Preferencer` base traits and the untyped `preferences()` / `madePreferences()` relations were removed; `HasFullPreferences` now combines both sides without conflict resolution. Actors need a JSON `counter` column once `follow()` is used.
- `Viewer::clearAllViews()` / `clearScopeableViews()` now return the number of deleted rows instead of the raw query result.

## 1.0.0 - 2026-04-15

- initial release
