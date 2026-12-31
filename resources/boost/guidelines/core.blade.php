## Preference 包（wsmallnews/preference）

命名空间根 `Wsmallnews\Preference`，Blade 视图前缀 `sn-preference`，配置 `config/sn/preference.php`。

### 定位与边界

状态型互动记录：like（喜欢）、follow（关注）、view（浏览足迹）。一条记录描述「某身份 × 某主体 × 某关系」当前是否成立，**不是行为流水**。频次、停留时长、漏斗等行为分析由未来的独立扩展包在调用处自行埋点；本包不提供事件表、不预留钩子、不做匿名身份归并。

一个 `(租户, 类型, 身份, 主体)` 永远只有一行：取消 = 软删同一行，再次操作 = `restore()` 复用同一行。关注因此一直保留到用户主动取消。scope 不参与身份，`dedupe_key` 也不含 scope。

跨动作、跨对象的「用户动态」不在本包实现：这张表每个关系只记当前状态和最近一次时间，撑不起动态流（重复浏览只有一行，取消的互动不出现）。需要时在新的独立扩展里做，不要给三个列表组件开「不传对象类型」的口子。

### 数据空间跟随宿主

记录上的 `site` / `partition` 是**主体（被互动对象）写入时所在数据空间**的快照，不是身份的一部分。

- **写入**：`InteractionRecorder` 读取主体自身的 `site` / `partition`（没有这两列的主体取当前站点 + `main`），原样落到记录上，不自行推导。
- **主体锚定的读取**（`$post->likeRecords()`、`$post->isLikedBy()`、`:preferenceable="$post"`）：主体关系 + `tenant()`，**不加 site/partition 条件**。记录上的 `site` / `partition` 就是写入时主体的快照，能点名这个主体的记录必然在它的数据空间里。
- **身份锚定的读取**（`$user->likes()`、`:preferencer="$user"`）：身份没有自己的分区，要不要按分区筛由调用处决定。模型 API 一律 `tenant()`，要筛时显式 `forSite($pair)`；前台列表默认取页面分区，传 `all-partitions` 时只在**当前站点内**跨所有分区（一个面板绑定一个站点。「关于人」的列表属于这种情况）。
- **没有分区的主体**（用户、会员等）：没有 `site` 列时取当前 `SiteContext` 的站点 + `main`；没有站点上下文直接抛 `InvalidSiteException`，本包不替它回落。
- **已知限制**：筛选读的是快照，主体换分区后旧记录仍留在原分区名下。

### 依赖的接口（来自 support 包）

- 身份实现 `Wsmallnews\Support\Contracts\HasSnIdentifiable`（`getSnId` / `getSnName` / `getSnAvatarUrl` / `getSnEmail`）；User 可直接 use `UserIdentifiable`。
- 主体实现 `Wsmallnews\Support\Contracts\HasSnSubject`（`getSnSubjectId` / `getSnSubjectTitle` / `getSnSubjectDescription` / `getSnSubjectCoverUrl`）。身份兼作主体时用 support 的 `IdentifiableSubject`；其 `getSnSubjectDescription()` 返回 `null`，**不暴露邮箱**。
- 查询隔离：租户轴一律 `tenant()`，分区筛选一律显式 `forSite($pair)`。模型代码不使用 `siteContext()`；只有列表组件按页面分区读取身份锚定的记录。
- 站点身份统一 `SiteContext::getAuthUser()`，本包不解析身份。

### hasLink 机制

两个匿名组件 `sn-preference::components.preferenceable` / `preferencer` 接受 `hasLink`（默认 false，`isLink` 已废弃）与 `href`（`string|Closure|null`）：

- `hasLink=true` 且解析出 URL → 渲染 `<a>`；`href` 闭包接收当前实体模型（`HasSnSubject` 或 `HasSnIdentifiable`）。
- `hasLink=true` 但 URL 为空 → 渲染 `<div>` 并分发 Livewire 事件，由父组件处理（事件：`sn-preference-preferencer-click` / `sn-preference-preferenceable-click`，payload 为 `preference` 记录 id）；两个组件显式接收 `click-event` / `click-payload`，也兼容传入 `preference` 自动派生上述事件与 payload。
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

细粒度 trait 仍可单独使用：主体侧 `Likeable` / `Followable` / `Viewable`，身份侧 `Liker` / `Follower` / `Viewer`。`HasFullPreferences` 把两侧同时挂在一个模型上；两侧没有同名方法，不需要冲突消解。主体模型需要 JSON `counter` 列（配合 `CounterCast`）；身份模型一旦用到 `follow()` 也需要该列，`follow_num` 记在身份上。写记录前会校验模型已持久化且 `counter` 列存在，缺失时抛 `PreferenceException`。

**删除联动**：主体或身份模型**普通软删**时本包不做任何清理，偏好记录保留、列表仍可见（关联模型用 `SupportUtils::withTrashedRelations()` 读取并标“已删除”），已有互动仍可取消并扣减软删模型计数（`InteractionRecorder::adjustCounter()` 更新时移除 `SoftDeletingScope`）；禁止在软删主体上新增喜欢/关注/浏览，入口抛 `PreferenceException`。只有**物理删除**（无 `SoftDeletes` 模型 `delete()` 或 `SoftDeletes` 模型 `forceDelete()`）成功（`deleted` 事件）且配置开启时才本包物理清理涉及它的记录：优先读当前 preferred frontend 的 `options.cascade_delete.preference.{morphAlias}`，未配置回落 `config('sn.preference.cascade_delete')`（默认 `true`）。清理只回滚存活对端的计数：删主体回滚各身份的 `follow_num`；删身份回滚各主体的 `like_num` / `followed_num`。被删侧自己的计数随模型一起消失，不再更新。模型恢复不会带回这些记录。清理在钩子事务内执行，外层已有事务时直接参与。若物理删除时未清理 preference（事件被跳过或配置关闭），列表与足迹仍保留这些行：关联模型加载为 `null`，视图渲染“已删除”占位（无名称/标题/链接）；`removeRecords()` 软删记录时只回滚仍存在对端的计数。

两侧都挂的模型是「可以被关注、点赞、浏览的身份」，还要满足主体契约：support 的 `IdentifiableSubject` 把身份自己的值转给 `HasSnSubject`。身份没有 `site` 列，记录落在首次写入时绑定的站点 + `main` 分区。`App\Models\User` 与自定义 `App\Models\Member`（继承基础 Member 并挂 `HasFullPreferences`）两者都要满足主体契约，所以会员可以关注另一个会员。

### 身份侧 API（Preferencer）

@verbatim
```php
$user->like($post);                  // 幂等；入口事务包裹记录与计数（死锁重试 3 次）
$user->unlike($post);                // 软删同一行并减计数
$user->toggleLike($post);            // 返回切换后是否处于「已喜欢」状态（bool）
$user->hasLiked($post);
$user->attachLikeStatus($posts);     // 只查当前页 id
$user->attachStatus('like', $posts); // 泛型入口

$user->follow($other);               // 互关时在双方记录的 options.followed_at 写入互关时间
$user->unfollow($other);             // 取消关注时清除对端记录的互关时间
$user->toggleFollow($other);         // 返回切换后是否处于「已关注」状态（bool）
$user->isFollowing($other);
$user->isMutualFollowed($other);
$user->attachFollowStatus($users);

$user->view($post);
$user->hasViewed($post);
$user->deleteView($post);
$user->footprints(Post::class)->paginate(20); // 按 last_occurred_at 倒序，跨分区
$user->footprints(Post::class, ['site' => 'admin', 'partition' => 'group']); // 只看一个分区
$user->attachViewStatus($posts);
$user->clearAllViews(Post::class);            // 当前租户下全部分区
$user->clearDataSpaceViews(['site' => 'admin', 'partition' => 'group'], Post::class);

$user->likes();   // MorphMany：我发出的记录
$user->follows();
$user->views();

$user->likedFor(Post::class);       // MorphToMany：我喜欢的文章（主体需实现 HasSnSubject）
$user->followedFor(Post::class);
$user->viewedFor(Post::class);
$user->subjectsFor(Post::class, 'like'); // 泛型入口：任意 HasSnSubject + 类型
```
@endverbatim

`attachStatus()` 支持 Model / Collection / LazyCollection / 各类 Paginator / array，写入 `has_liked` / `has_followed` / `has_viewed`；查询按当前页 `whereIn('preferenceable_id', ...)` + `tenant()`，记录只按主体 `(type, id)` 匹配（scope 快照可能过期），不再全表拉取。互关时间在 `options.followed_at`，互关成立时双方记录都写入同一时间，走 Eloquent 读写，不用 `DB::raw`。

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

$post->likersFor(User::class); // MorphToMany：任意 HasSnIdentifiable
$post->followersFor(User::class);
$post->viewersFor(User::class);
$post->actorsFor(User::class, 'like'); // 泛型入口：任意 HasSnIdentifiable + 类型
```
@endverbatim

主体侧记录关联一律 `*Records()`，身份侧保留 `likes()` / `follows()` / `views()`，避免同一模型同时用两侧时 PHP trait 方法冲突。**不再内置 `user*` / `member*` 快捷关系**：不再依赖具体身份包，也不再有 `actor_models` 配置与 `ActorRegistry`，由调用处按泛型方法传入类名。

### 数据模型与唯一写入口

`sn_preferences` 关键列：`type`（like/follow/view）、`dedupe_key`（SHA-256(租户+类型+身份+主体)，唯一索引）、`last_occurred_at`、`options`、`deleted_at`、`team_id`、`site`、`partition`、双 morph。`Preference` 模型 scope：`withType()` / `withPreferencer()` / `withPreferenceable()` / `withPreferenceType()` / `latestOccurred()`。列表与足迹查询只用 `with(SupportUtils::withTrashedRelations([...]))` 预加载对端，不按对端是否存在过滤：软删对端显示名称/标题并标“已删除”，物理缺失对端加载为 `null` 并渲染“已删除”占位；行仍可取消/删除。

所有写操作走 `Wsmallnews\Preference\Features\State\InteractionRecorder`：

- `record($target, $actor, $type): Preference` —— 要求主体未软删（否则抛 `PreferenceException`），`withTrashed()` + `lockForUpdate()` + `restore()`，重复键冲突（仅 1062 / 23505 / SQLite UNIQUE）自动重放；其他数据库异常原样抛出
- `recordAnonymousView($target): void` —— 同样拒绝软删主体
- `remove($target, $actor, $type): bool` —— 允许软删主体，用于取消已有互动
- `removeRecords(iterable $records): int` —— 前端批量 Action 收口（通过 `SupportUtils::withTrashedRelations()` 预加载关联，含软删对端；物理缺失侧为 `null` 时仍回滚存活对端计数，如身份侧 `follow_num`）
- `purgeForSubject(Model $subject): int` / `purgeForActor(Model $actor): int` —— 仅物理删除时清理并只回滚存活对端计数

模型的 `saving` 钩子会给任何直接创建的记录补 `dedupe_key`，所以测试工厂或第三方写入也受唯一约束保护。自定义模型**必须继承 `Preference`**，由 `Utils::getPreferenceModel()` fail-fast 校验。

Recorder 不自行开启事务：模型入口方法（`like` / `unlike` / `follow` / `unfollow` / `view` / `deleteView` / `markViewed`）与模型删除钩子用 `DB::transaction(..., 3)` 包住记录与计数，前端删除 Action 用 `->databaseTransaction()`。Recorder 内只做数据库写，不做网络 I/O；调用处若包了更大的事务，把 Recorder 调用放在末段以缩短 `lockForUpdate()` 持锁时间，内层走 savepoint。

**领域事件**（实现 `ShouldDispatchAfterCommit`，事务提交后派发）：`Wsmallnews\Preference\Events\PreferenceRecorded`（每次 `record()` 写入/恢复/刷新后）与 `PreferenceRemoved`（`remove()` / `removeRecords()` / 删除清理时），payload 为 `public Preference $preference`。

### 计数分为两类

| 计数 | 语义 | 可否重算 |
| --- | --- | --- |
| `counter->like_num` | 活跃 like 行数 | 可 |
| `counter->follow_num` / `counter->followed_num` | 活跃 follow 行数 | 可 |
| `counter->view_num` | 含匿名的累计浏览次数 | **不可** |

`php artisan sn-preference:rebuild-counters` 只重算前三者；清空足迹不减 `view_num`。命令按活跃记录聚合出期望值后，分块扫描相关模型表逐行校正（含活跃行数为 0 的行，更新时移除 `SoftDeletingScope` 以兼容软删模型）。计数增减统一走 `InteractionRecorder::adjustCounter()` 的 `incrementJson()` 带符号增量（`decrementJson()` 含 MySQL 专有 `GREATEST`，SQLite 测试环境不支持）。

### 组件与视图

| 位置 | 类 | 数据空间 |
| --- | --- | --- |
| 前台 | `Livewire\Components\{Likes,Follows,Views}` | `ManagesPreferenceList`：主体锚定跟主体；身份列表用组件所在分区，`allPartitions` 本站点跨分区 |
| 面板 | `Filament\Pages\Preference\Components\{Likes,Follows,Views}` | `ManagesPanelPreferenceList`：主体锚定跟主体；身份列表按 `partition` 收窄，不传则本站点跨分区 |
| Widget | `Filament\Pages\Preference\Widgets\{Likes,Follows,Views}` | 继承 support `Filament\Widgets\Base`，`widgetType` 已 `#[Locked]` |
| 按钮 | `Livewire\Components\{LikeButton,FollowButton}` | 前台点赞 / 关注切换按钮，`snToggle()` 走 `toggleLike` / `toggleFollow` |

两侧共用 `ShowsPreferenceRecords` 的上下文逻辑（租户规则、分区筛选、按 id 定位），只差分区来源：

| 锚点 | 前台 | 面板 |
| --- | --- | --- |
| 主体 `:preferenceable="$post"` | 数据空间就是主体本身，页面分区不生效 | 数据空间就是主体本身 |
| 身份 `:preferencer="$user"` | 默认取组件所在分区；传 `all-partitions` 在当前站点内跨分区 | 默认不筛分区（当前站点内跨分区）；传 `partition` 收窄 |

**锚点必填**：`preferencer` 与 `preferenceable` 至少传一个，都不传挂载即抛异常——没有锚点的列表等于把别人的记录列出来。两个都传不做处理，按 `preferenceable` 走。没有「列出某分区全部记录」这种列表。

**两种形态的数据空间不同**：有 `preferenceable` 时是主体自己的，身份列表默认是页面分区的（身份没有自己的分区，由页面决定看哪个）。**关于人的列表要显式跨分区**（`all-partitions`）：一个面板绑定一个站点，跨分区即本站点内全部分区；记录留在首次关注的站点，按页面分区筛会漏掉在别的分区建立的关系。

**每一行展示什么由锚点决定**：`preferencer` 列表的行是对象（文章、会员、评论都可能出现），`preferenceable` 列表的行是身份。行是对象的列表**必须**传 `subjectType` 限定对象类型，前后台一致，挂载即校验——传**模型类名**（`Post::class`），组件经 morph 映射解析别名后再比较，不接别名（别名会变，类名写错会直接报错）。`preferenceable` 列表不需要，传了也不生效，也不用按身份类型筛。

**`subjectType` 与 `customRoutes` 无关**：能不能跳转详情是另一回事。`customRoutes` 可选，不传的列表就没有链接；行是身份的列表同样可以配它，例如把文章的浏览者链到各自主页。面板 Widget 用 `widgetType = preferencer` 展示某人的记录时，同样要传 `subjectType`。

**前端组件不接受完整数据空间**：分区由组件声明的 partition 决定，站点由 `SiteContext` 提供。行内 / 批量动作按 id 定位时限定在列表锚点内；`manageable` 已 `#[Locked]`，且只有列表的 `preferencer` 就是当前登录身份时才生效（别把别人的可管理列表挂出来）。

前台与面板组件共享 `ShowsPreferenceRecords`（查询、空态文案、`snHeading()`），装配属性带 `#[Locked]`。六个列表组件不拆类，六个入口视图各自拥有页面结构（前台 `livewire/components/{likes,follows,views}.blade.php`，面板 `filament/pages/preference/components/{likes,follows,views}.blade.php`），只组合小组件：`preference-list.header` / `preference-list.row` / `preference-list.manage-footer`（前台）、`preference-item`（按锚点选择 `preferencer` / `preferenceable`）、`preference-meta`（行时间标签）、`entity-row`（共享链接、已删除禁用、chevron、布局）、`preferencer`（纯 `HasSnIdentifiable` 展示）与 `preferenceable`（纯 `HasSnSubject` 展示）。入口视图显式调用各自的 `unlikeAction()` / `unfollowAction()` / `deleteViewAction()` 与批量 Action，不再通过 `labelKey` / `itemAction` / `batchAction` / `showMutualBadge` 配置共享模板。列表每次渲染用 `snPaginate()` 重新读前「页码 × 每页」条，不跨请求保存记录集合；前台的「全选」只覆盖当前已加载的行（`CanManage::$loadedIds`，渲染时写入）。空态放在分页组件的 empty slot（前台 `x-sn-support::empty`，面板 `x-filament::empty-state`）。列表统一按 `last_occurred_at` 倒序、时间相同的按 `id` 倒序（每次渲染重取前 N 条，排序必须是全序，否则同秒的记录翻页会重复或漏行）；删除 Action 走 `removeRecords()`，不再直接 `delete()`（会漏减计数）。行时间标签展示 `last_occurred_at ?? created_at`；互关标记只在关注页渲染一次（badge + 格式化后的相对时间）。视图输出一律使用转义插值语法（双花括号），禁止原样输出 HTML。

**按钮组件**（前台）：

```blade
<livewire:sn-preference::components.like-button :preferenceable="$post" />
<livewire:sn-preference::components.follow-button :preferenceable="$member" />
```

`show-count` 控制是否显示计数；未登录点击会发 warning Notification；关注按钮在目标是自己时不渲染。图标一律用 `Heroicon::Outlined*` 枚举。按钮与列表的 Manage / Done 统一用 `<x-sn-support::button variant="..." size="sm" :icon="...">`（底层 `.sn-btn` 类，供前台使用；面板内部按钮仍用 `x-filament::button`，需要确认/弹窗的交互用 Filament Action）。

**依赖事件（组件通信）**：`sn-preference-preferencer-click` / `sn-preference-preferenceable-click`，由两个实体组件在 `hasLink=true` 且无 URL 时派发，payload `{ preference }` 为记录 id。

面板同样有 `SiteContext`（由 panel 派生 site）：身份列表要收窄到某个分区时，给面板组件传 `partition`，三个 widget（`Likes` / `Follows` / `Views`）都把宿主传入的 `partition` 透传给列表；不传则本站点跨分区。

### 配置

@verbatim
```php
'models' => ['preference' => \Wsmallnews\Preference\Models\Preference::class],
```
@endverbatim

`Utils` 静态方法：`getConfig()` / `getModel()` / `getPreferenceModel()`。软删辅助方法 `isTrashed()` / `withTrashedRelations()` 已提升到 support 包的 `Utils`（跨包统一使用 `SupportUtils`）。未绑定的 `Preference` Facade 与空的 `Wsmallnews\Preference\Preference` 类已删除。本包不绑定具体身份包，也不再有 `ActorRegistry` / `actor_models`。

### 标识约定（供未来分析包埋点对齐）

埋点 payload 应与本包取值一致：`preferencer_type` / `preferencer_id` 用 `getMorphClass()` + `getKey()`，`preferenceable_type` / `preferenceable_id` 同理，另带 `team_id`、`site`、`partition`。本包不消费也不存储埋点数据。

### 命名空间速查

| 类别 | 命名空间 |
| --- | --- |
| 模型 | `Wsmallnews\Preference\Models\Preference` |
| 聚合 trait | `Wsmallnews\Preference\Models\Concerns\{HasPreferences,ActsOnPreferences,HasFullPreferences}` |
| 身份侧 trait | `Wsmallnews\Preference\Models\Concerns\Preferencer\` |
| 主体侧 trait | `Wsmallnews\Preference\Models\Concerns\Preferenceable\` |
| 写入口 | `Wsmallnews\Preference\Features\State\InteractionRecorder` |
| 事件 | `Wsmallnews\Preference\Events\{PreferenceRecorded,PreferenceRemoved}` |
| Utils / 异常 | `Wsmallnews\Preference\Support\Utils` / `Wsmallnews\Preference\Exceptions\` |

### 常见错误

- 主体侧仍写 `$post->likes()` / `$post->view($user)` —— 1.1.0 已改名为 `likeRecords()` / `markViewed()`。
- 还在调 `userLikers()` / `memberFollowers()` / `ActorRegistry` —— 2.0 已移除快捷关系与身份注册表，改用 `likersFor(User::class)` / `subjectsFor(Post::class, 'like')` 等泛型入口。
- 查询里写 `siteContext()` —— 取到的是页面 / 组件所在分区，与主体分区错位。主体锚定一律主体关系 + `tenant()`，分区筛选显式 `forSite($pair)`。
- 给前端组件传 `site` —— 站点由 `SiteContext` 提供，组件只声明 partition。
- 人际列表不传 `all-partitions` —— 「我关注的」按身份锚定、默认取页面分区，会漏掉在别的分区首次建立的关注；粉丝列表有 `preferenceable` 锚定，不受影响。
- 列表既不传 `preferencer` 也不传 `preferenceable` —— 挂载即抛异常。个人中心的页面用 `$this->getAuthUser()` 作 `preferencer`。
- 「我浏览过的」列表不传 `subjectType` —— 挂载即抛异常，和有没有 `customRoutes` 无关：不限定类型，文章、会员、评论会混进同一个列表。传模型类名（`Post::class`），不要传别名。
- 给没有 `site` 列的主体（用户 / 会员）写记录 —— 记录落在写入时绑定的站点 + `main` 分区；没有站点上下文会抛 `InvalidSiteException`，本包不会替它推导别的分区。
- 直接 `Preference::create()` 后手工猜 `dedupe_key` —— 交给模型 `saving` 钩子。
- 事务里先发通知 / 调 HTTP 再调 Recorder —— 行锁被外层事务拉长。
- 用 `view_num` 反推活跃浏览记录数 —— 它是含匿名的累计数，与记录行数无关。
- preferencer / preferenceable 未实现对应接口 —— 匿名组件渲染会失败。
- 主体模型未 use 对应的主体侧 trait —— 身份侧操作抛 `InvalidArgumentException`；`Follower::follow()` 不允许关注自己。
- `CanPagination` 已包含 `WithPagination`，不要重复 use。
- 分区筛选用 `forSite($pair)`（同时套用租户规则），不要裸 `where('site', ...)`。