## Preference 包（wsmallnews/preference）

命名空间根 `Wsmallnews\Preference`，Blade 视图前缀 `sn-preference`，配置 `config/sn-preference.php`。

### 定位与边界

状态型互动记录：like（喜欢）、follow（关注）、view（浏览足迹）。一条记录描述「某身份 × 某主体 × 某关系」当前是否成立，**不是行为流水**。频次、停留时长、漏斗等行为分析由未来的独立扩展包在调用处自行埋点；本包不提供事件表、不预留钩子、不做匿名身份归并。

一个 `(租户, 类型, 身份, 主体)` 永远只有一行：取消 = 软删同一行，再次操作 = `restore()` 复用同一行。关注因此一直保留到用户主动取消。scope 不参与身份，`dedupe_key` 也不含 scope。

跨动作、跨对象的「用户动态」不在本包实现：这张表每个关系只记当前状态和最近一次时间，撑不起动态流（重复浏览只有一行，取消的互动不出现）。需要时在新的独立扩展里做，不要给三个列表组件开「不传对象类型」的口子。

### scope 跟随宿主

记录上的 `scope_type` / `scope_id` 是**主体（被互动对象）写入时所在数据空间**的快照，取自主体的 `getScopeable()`，不是身份的一部分。

- **写入**：`InteractionRecorder` 把 `$target->getScopeable()` 原样落到记录上，不自行推导，也不回落。
- **主体锚定的读取**（`$post->likeRecords()`、`$post->isLikedBy()`、`:preferenceable="$post"`）：主体关系 + `scopeTenant()`，**不加 scope 条件**，页面的 `scopeSuffix` 也不生效。这是约定，不是遗漏：记录上的 `scope_*` 就是写入时主体的 scopeable 快照，能点名这个主体的记录，写入时必然在它的数据空间里，所以按主体匹配已经蕴含「同一个 scopeable」，再加 scope 条件在主体没换过分区时完全多余。两者唯一的差别出现在主体换分区之后：旧记录仍带着旧分区的快照，此时加上 `forScopeable($post->getScopeable())` 会把这些旧记录滤掉。
- **身份锚定的读取**（`$user->likes()`、`:preferencer="$user"`）：身份没有自己的分区，要不要按分区筛由调用处决定。模型 API 一律 `scopeTenant()`，不带 scope 条件，要筛时显式 `forScopeable($pair)`；前台列表默认取页面分区，「关于人」的列表（关注 / 粉丝）传 `all-partitions` 跨分区，只有已锚定的列表可以跨分区。
- **没有分区的主体**（用户、会员等）：由主体自己声明属于站点 base——use support 的 `SiteBaseScope`，它的 `getScopeable()` 返回绑定站点的 base，没有站点上下文时直接抛异常。本包不替它回落；同一段关系只有一行，记的是**首次写入时所在站点**的 base，取关再关注只是恢复同一行、不会改写。
- **已知限制**：筛选读的是快照，主体换分区后旧记录仍留在原分区名下。

### 依赖的接口（来自 support 包）

- 身份实现 `Wsmallnews\Support\Contracts\HasSnIdentifiable`（`getSnId` / `getSnName` / `getSnAvatarUrl` / `getSnEmail`）；User 可直接 use `UserIdentifiable`。
- 主体实现 `Wsmallnews\Support\Contracts\HasSnSubject`（`getSnSubjectId` / `getSnSubjectTitle` / `getSnSubjectDescription` / `getSnSubjectCoverUrl`）。
- 查询隔离：租户轴一律 `scopeTenant()`，分区筛选一律显式 `forScopeable($pair)`。本包不使用 `siteContext()` / `panelContext()`——它们取的是页面或组件注册所在的分区，不是宿主对象的分区。
- 站点身份统一 `SiteContext::getAuthUser()`，本包不解析身份。

### hasLink 机制

三个匿名组件 `sn-preference::components.preference` / `preferenceable` / `preferencer` 接受 `hasLink`（默认 false，`isLink` 已废弃）与 `href`（`string|Closure|null`）：

- `hasLink=true` 且解析出 URL → 渲染 `<a>`；`preference` 的闭包优先接收 preferenceable，缺失时接收 preferencer。
- `hasLink=true` 但 URL 为空 → 渲染 `<div>` 并分发 Livewire 事件，由父组件处理。
- panel 语境且未传 `href` → 自动兜底 `FilamentModelHelper::getUrl()`。
- 链接一律由调用方注入，接口契约不含链接方法。

前台列表组件用 `HasCustomRoutes`：调用方注入 `:custom-routes="['detail' => '...']"`，组件经 `routeUrl('detail', $record)` 生成链接；旧的 `hrefRoute` 单值 prop 已废弃。

### 一行引入 trait

@verbatim
```php
use Wsmallnews\Preference\Models\Concerns\HasPreferences;
use Wsmallnews\Preference\Models\Concerns\ActsOnPreferences;
use Wsmallnews\Preference\Models\Concerns\HasFullPreferences;

class Post extends Model { use HasPreferences; }        // 主体侧：收到的记录
class Actor extends Model { use ActsOnPreferences; }   // 身份侧：主动产生的记录
class Profile extends Model { use HasFullPreferences; } // 两侧都要
```
@endverbatim

细粒度 trait 仍可单独使用：主体侧 `Likeable` / `Followable` / `Viewable`，身份侧 `Liker` / `Follower` / `Viewer`。`HasFullPreferences` 把两侧同时挂在一个模型上；两侧没有同名方法，不需要冲突消解。主体模型需要 JSON `counter` 列（配合 `CounterCast`）；身份模型一旦用到 `follow()` 也需要该列，`follow_num` 记在身份上。

两侧都挂的模型是「可以被关注、点赞、浏览的身份」，还要满足主体契约：support 的 `IdentifiableSubject` 把身份自己的值转给 `HasSnSubject`，`SiteBaseScope` 给它数据空间。`App\Models\User` 与 `Wsmallnews\Member\Models\Member` 两者都用了，所以会员可以关注另一个会员。

### 身份侧 API（Preferencer）

@verbatim
```php
$user->like($post);                  // 幂等；记录与计数在同一事务
$user->unlike($post);                // 软删同一行并减计数
$user->toggleLike($post);
$user->hasLiked($post);
$user->attachLikeStatus($posts);     // 只查当前页 id
$user->attachStatus('like', $posts); // 泛型入口

$user->follow($other);
$user->unfollow($other);
$user->toggleFollow($other);
$user->isFollowing($other);
$user->isMutualFollowed($other);
$user->attachFollowStatus($users);

$user->view($post);
$user->hasViewed($post);
$user->deleteView($post);
$user->footprints(Post::class)->paginate(20); // 按 last_occurred_at 倒序，跨分区
$user->footprints(Post::class, ['scope_type' => 'sn-cms::group', 'scope_id' => 0]); // 只看一个分区
$user->attachViewStatus($posts);
$user->clearAllViews(Post::class);            // 当前租户下全部分区
$user->clearScopeableViews(['scope_type' => 'sn-cms::group', 'scope_id' => 0], Post::class);

$user->likes();   // MorphMany：我发出的记录
$user->follows();
$user->views();

$user->likedFor(Actor::class);   // 泛型 MorphToMany，任意 HasSnIdentifiable
$user->followingUsers();         // 快捷方式，经 ActorRegistry 解析
$user->followingMemberCount();
```
@endverbatim

`attachStatus()` 支持 Model / Collection / LazyCollection / 各类 Paginator / array，写入 `has_liked` / `has_followed` / `has_viewed`；查询按当前页 `whereIn('preferenceable_id', ...)` + `scopeTenant()`，记录只按主体 `(type, id)` 匹配（scope 快照可能过期），不再全表拉取。互关时间在 `options.followed_at`，走 Eloquent 读写，不用 `DB::raw`。

### 主体侧 API（Preferenceable）

@verbatim
```php
$post->markViewed($user);  // 登录：写一行并刷新 last_occurred_at
$post->markViewed();       // 匿名：只 +view_num，不写记录
$post->isLikedBy($user);
$post->isFollowedBy($user);
$post->isMutualFollowedWith($user);
$post->isViewedBy($user);

$post->likeRecords();      // MorphMany：收到的记录
$post->followRecords();
$post->viewRecords();

$post->likersFor(Actor::class); // 泛型 MorphToMany
$post->userLikers();
$post->memberFollowers();
$post->userViewers();
$post->userFollowerCount();
```
@endverbatim

主体侧记录关联一律 `*Records()`，身份侧保留 `likes()` / `follows()` / `views()`，避免同一模型同时用两侧时 PHP trait 方法冲突。泛型入口：`likersFor` / `followersFor` / `viewersFor` / `likedFor` / `followedFor` / `viewedFor`。

### 数据模型与唯一写入口

`sn_preferences` 关键列：`type`（like/follow/view）、`dedupe_key`（SHA-256(租户+类型+身份+主体)，不含 scope，唯一索引）、`last_occurred_at`、`options`、`deleted_at`、`team_id`、`scope_type/scope_id`、双 morph。`Preference` 模型 scope：`withType()` / `withPreferencer()` / `withPreferenceable()` / `withPreferenceType()` / `latestOccurred()`。

所有写操作走 `Wsmallnews\Preference\Features\State\InteractionRecorder`：

- `record($target, $actor, $type): Preference` —— 事务 + `withTrashed()` + `lockForUpdate()` + `restore()`，重复键冲突自动重放
- `recordAnonymousView($target): void`
- `remove($target, $actor, $type): bool`
- `removeRecords(iterable $records): int` —— 面板 Action 收口

模型的 `saving` 钩子会给任何直接创建的记录补 `dedupe_key`，所以测试工厂或第三方写入也受唯一约束保护。自定义模型**必须继承 `Preference`**，由 `Utils::getPreferenceModel()` fail-fast 校验。

事务嵌套安全：Laravel 内层走 savepoint。Recorder 内只做数据库写，不做网络 I/O / 事件派发；调用处若包了更大的事务，把 Recorder 调用放在末段以缩短 `lockForUpdate()` 持锁时间。

### 计数分为两类

| 计数 | 语义 | 可否重算 |
| --- | --- | --- |
| `counter->like_num` | 活跃 like 行数 | 可 |
| `counter->follow_num` / `counter->followed_num` | 活跃 follow 行数 | 可 |
| `counter->view_num` | 含匿名的累计浏览次数 | **不可** |

`php artisan sn-preference:rebuild-counters` 只重算前三者；清空足迹不减 `view_num`。计数增减统一走 `incrementJson()` 带符号增量（`decrementJson()` 含 MySQL 专有 `GREATEST`，SQLite 测试环境不支持）。

### 组件与视图

| 位置 | 类 | 数据空间 |
| --- | --- | --- |
| 前台 | `Livewire\Components\{Likes,Follows,Views}` | `ManagesPreferenceList`：主体锚定跟主体；身份列表用页面分区（`scopeSuffix`，否则站点 base） |
| 面板 | `Filament\Pages\Preference\Components\{Likes,Follows,Views}` | `ManagesPanelPreferenceList`：主体锚定跟主体；`scopeable` 可选，只收窄身份列表 |
| Widget | `Filament\Pages\Preference\Widgets\{Likes,Follows,Views}` | 继承 support `Filament\Widgets\Base` + `HasPanelScopeable` |

两侧共用 `ShowsPreferenceRecords` 的上下文逻辑（租户规则、分区筛选、分页指纹、按 id 定位），只差分区来源：

| 锚点 | 前台 | 面板 |
| --- | --- | --- |
| 主体 `:preferenceable="$post"` | 数据空间就是主体本身，页面分区不生效 | 数据空间就是主体本身，`scopeable` 传了也不生效 |
| 身份 `:preferencer="$user"` | 默认页面分区（`scope-suffix="group"` = 该子分区，不传 = 站点 base）；传 `all-partitions` 跨分区 | 默认跨分区；传 `scopeable` 即收窄 |

**锚点必填**：`preferencer` 与 `preferenceable` 至少传一个，都不传挂载即抛异常——没有锚点的列表等于把别人的记录列出来。两个都传不做处理，按 `preferenceable` 走。没有「列出某分区全部记录」这种列表。

**两种形态的数据空间不同**：有 `preferenceable` 时是主体自己的，身份列表默认是页面分区的（身份没有自己的分区，由页面决定看哪个）。**关于人的列表要显式跨分区**（`all-partitions`）：记录留在首次关注的站点，按页面分区筛会漏掉在别的站点建立的关系。

**每一行展示什么由锚点决定**：`preferencer` 列表的行是对象（文章、会员、评论都可能出现），`preferenceable` 列表的行是身份。行是对象的列表**必须**传 `subjectType` 限定对象类型，前后台一致，挂载即校验——传**模型类名**（`Post::class`），组件经 morph 映射解析别名后再比较，不接别名（别名会变，类名写错会直接报错）。`preferenceable` 列表不需要，传了也不生效，也不用按身份类型筛。

**`subjectType` 与 `customRoutes` 无关**：能不能跳转详情是另一回事。`customRoutes` 可选，不传的列表就没有链接；行是身份的列表同样可以配它，例如把文章的浏览者链到各自主页。面板 Widget 用 `widgetType = preferencer` 展示某人的记录时，同样要传 `subjectType`。

**前端组件不接受完整 scope pair**：分区只能经 `scopeSuffix` 由站点解析，pair 只属于面板（`HasPanelScopeable`）。行内 / 批量动作按 id 定位时限定在列表锚点内，且仅 `manageable` 开启时生效；`manageable` 已 `#[Locked]`。

前台与面板组件共享 `ShowsPreferenceRecords`（列表状态、查询、空态文案、分页指纹），装配属性带 `#[Locked]`。六个列表入口视图只是一行 `@include`，实际渲染在 `livewire/components/list.blade.php` 与 `filament/pages/preference/components/list.blade.php`；差异通过 `labelKey` / `icon` / `itemAction` / `batchAction` / `showMutualBadge` 传入。列表统一按 `last_occurred_at` 倒序；删除 Action 走 `removeRecords()`，不再直接 `delete()`（会漏减计数）。视图输出一律使用转义插值语法（双花括号），禁止原样输出 HTML。

面板没有 `SiteContext`：身份列表要收窄到某个分区时，由宿主页面显式传 `:scopeable="$pageOrResource::getScopeable()"`。

### 配置与身份解析

@verbatim
```php
'models' => ['preference' => \Wsmallnews\Preference\Models\Preference::class],
'actor_models' => ['user' => \App\Models\User::class, 'member' => null],
'file_directory' => 'sn/preference/',
```
@endverbatim

`Wsmallnews\Preference\Support\ActorRegistry` 解析顺序：运行时 `register()` → `actor_models` 配置 → 当前站点身份（key 等于 `auth.user_type` 时）。都拿不到抛 `PreferenceException`，提示安装包 / 配 config / 调 `register()`。**不用这些快捷方法不会报错**；composer 只 `suggest` user/member，不做 require。`config('scopeable')` 静态作用域配置已废弃；scope 一律取自宿主主体的 `getScopeable()`，不由站点派生。

`Utils` 静态方法：`getConfig()` / `getModel()` / `getPreferenceModel()` / `getFileDirectory()`。未绑定的 `Preference` Facade 与空的 `Wsmallnews\Preference\Preference` 类已删除。

### 标识约定（供未来分析包埋点对齐）

埋点 payload 应与本包取值一致：`preferencer_type` / `preferencer_id` 用 `getMorphClass()` + `getKey()`，`preferenceable_type` / `preferenceable_id` 同理，另带 `team_id`、`scope_type` / `scope_id`。本包不消费也不存储埋点数据。

### 命名空间速查

| 类别 | 命名空间 |
| --- | --- |
| 模型 | `Wsmallnews\Preference\Models\Preference` |
| 聚合 trait | `Wsmallnews\Preference\Models\Concerns\{HasPreferences,ActsOnPreferences,HasFullPreferences}` |
| 身份侧 trait | `Wsmallnews\Preference\Models\Concerns\Preferencer\` |
| 主体侧 trait | `Wsmallnews\Preference\Models\Concerns\Preferenceable\` |
| 写入口 | `Wsmallnews\Preference\Features\State\InteractionRecorder` |
| 身份注册 | `Wsmallnews\Preference\Support\ActorRegistry` |
| Utils / 异常 | `Wsmallnews\Preference\Support\Utils` / `Wsmallnews\Preference\Exceptions\` |

### 常见错误

- 主体侧仍写 `$post->likes()` / `$post->view($user)` —— 1.1.0 已改名为 `likeRecords()` / `markViewed()`。
- 查询里写 `siteContext()` / `panelContext()` —— 取到的是页面 / 组件注册所在分区，与主体分区错位。主体锚定一律主体关系 + `scopeTenant()`，分区筛选显式 `forScopeable($pair)`。
- 给前端组件传完整 scope pair —— 前端只接 `scopeSuffix`，pair 只属于面板。
- 人际列表不传 `all-partitions` —— 「我关注的」按身份锚定、默认取页面分区，会漏掉在别的站点首次建立的关注；粉丝列表有 `preferenceable` 锚定，不受影响。
- 列表既不传 `preferencer` 也不传 `preferenceable` —— 挂载即抛异常。个人中心的页面用 `$this->getAuthUser()` 作 `preferencer`。
- 「我浏览过的」列表不传 `subjectType` —— 挂载即抛异常，和有没有 `customRoutes` 无关：不限定类型，文章、会员、评论会混进同一个列表。传模型类名（`Post::class`），不要传别名。
- 给没有分区的模型（用户 / 会员）写记录 —— 模型必须先 use support 的 `SiteBaseScope` 声明属于站点 base，否则写入时报错；本包不会替它回落。
- 直接 `Preference::create()` 后手工猜 `dedupe_key` —— 交给模型 `saving` 钩子。
- 事务里先发通知 / 调 HTTP 再调 Recorder —— 行锁被外层事务拉长。
- 用 `view_num` 反推活跃浏览记录数 —— 它是含匿名的累计数，与记录行数无关。
- preferencer / preferenceable 未实现对应接口 —— 匿名组件渲染会失败。
- 主体模型未 use 对应的主体侧 trait —— 身份侧操作抛 `InvalidArgumentException`；`Follower::follow()` 不允许关注自己。
- `CanPagination` 已包含 `WithPagination`，不要重复 use。
- 分区筛选用 `forScopeable($pair)`（同时套用租户规则），不要裸 `where('scope_type', ...)`，更不要前缀 LIKE——`sn-cms` 与 `sn-cms::group` 是两个分区。
