# YsArchives-FireExtinguisher

有兽档案馆灭火器（Y.S.A.F.E.），用于补充、修复 MediaWiki 各项功能。

本扩展是一个“占位符”扩展：它本身不包含任何实际的修复补丁，而是提供一套机制，
用来在不直接修改 MediaWiki 核心、扩展、皮肤源代码的前提下，通过本扩展的补丁代码
修补它们的行为（例如 Parsoid 渲染、标签异常等问题）。

补丁**默认全部启用**：`src/Patch/` 目录下的每个补丁类都会自动加载并应用，
只有在 `$wgYsArchivesFireExtinguisherDisabledPatches` 中列出的补丁才会被跳过。

## 运行环境

- MediaWiki ≥ 1.47.0
- PHP ≥ 8.3

## 安装

将本扩展放置在 MediaWiki 的 `extensions/YsArchives-FireExtinguisher` 目录下，
并在 `LocalSettings.php` 中加载：

```php
wfLoadExtension( 'YsArchives-FireExtinguisher' );
```

加载后，`src/Patch/` 目录下的补丁会自动启用。

## 现有补丁

| 补丁名 | 作用 |
| --- | --- |
| `headertabs-fallbackid-label` | 修正 Header Tabs 把 Parsoid 标题里的空 `mw:FallbackId` 锚点当成标签文字显示的问题 |
| `headertabs-parsoid-section-tags` | 修正 Header Tabs 移除 Parsoid `<section>` 包装时在属性内的 `>` 处截断标签，导致属性内容泄露到标签页中的问题 |

`headertabs-fallbackid-label` 与 `headertabs-parsoid-section-tags` 依赖
[Extension:Header Tabs](https://www.mediawiki.org/wiki/Extension:Header_Tabs)；
未安装该扩展时补丁不会产生任何效果。

## 工作原理

扩展在 `MediaWikiServices` 钩子中运行补丁。此时服务容器尚未完成初始化，
因此补丁只能操作“接线”（wiring），不能直接取用服务实例：

- `defineService()` / `redefineService()` / `addServiceManipulator()`：新增、替换或包装尚未被实例化的服务；
- `HookContainer::register()`：在运行时追加钩子处理函数；
- 通过 `Config` 读取或调整配置。

需要注意的限制：

- 补丁运行前，`MainConfig` 与 `ConfigFactory` 尚未被实例化，因此可以被包装或替换；
- `HookContainer` 在补丁运行时已经实例化，只能使用，不能再替换或包装；
- 补丁中不要调用 `$services->get()` 获取服务实例（`MainConfig`、`ConfigFactory` 除外），
  否则会以不完整的接线提前实例化服务；
- 补丁抛出的异常不会被吞掉，损坏的补丁会直接导致站点报错，而不是被静默忽略。

## 编写补丁

补丁是实现了 `MediaWiki\Extension\YsArchivesFireExtinguisher\Patch` 接口的类。
放在 `src/Patch/` 目录下的类会被自动发现并启用，无需任何配置：

```php
<?php

namespace MediaWiki\Extension\YsArchivesFireExtinguisher\Patch;

use MediaWiki\Extension\YsArchivesFireExtinguisher\Patch;
use MediaWiki\MediaWikiServices;

class MyPatch implements Patch {

	public function getName(): string {
		return 'my-patch';
	}

	public function apply( MediaWikiServices $services ): void {
		// 在此操作服务接线或注册钩子
	}
}
```

`src/` 目录下的类通过 PSR-4 自动加载（命名空间
`MediaWiki\Extension\YsArchivesFireExtinguisher\`），因此上例对应
`src/Patch/MyPatch.php`。

对自动发现的补丁有几点要求：

- 构造函数不能有必填参数；
- 不能依赖除服务容器以外的东西（实例化发生在 MediaWiki 初始化期间）；
- 该目录中未实现 `Patch` 接口的类、以及无法实例化的类会被忽略，
  因此可以在补丁旁边放置辅助类。

补丁也可以放在本扩展的其他位置或任意可被 MediaWiki 自动加载的类中，
再通过 `$wgYsArchivesFireExtinguisherPatches` 显式启用。

## 配置

| 配置项 | 默认值 | 说明 |
| --- | --- | --- |
| `$wgYsArchivesFireExtinguisherEnabled` | `true` | 是否应用本扩展提供的补丁 |
| `$wgYsArchivesFireExtinguisherDisabledPatches` | `[]` | 不应用的补丁 |
| `$wgYsArchivesFireExtinguisherPatches` | `[]` | 在默认启用的补丁之外额外启用的补丁 |

### 禁用补丁

`$wgYsArchivesFireExtinguisherDisabledPatches` 的每一项可以是：

- 补丁名，即 `getName()` 的返回值；
- 补丁的类名。按类名禁用时，该补丁不会被实例化。

```php
$wgYsArchivesFireExtinguisherDisabledPatches = [
	'my-patch',
	'MediaWiki\\Extension\\YsArchivesFireExtinguisher\\Patch\\AnotherPatch',
];
```

### 额外启用补丁

`$wgYsArchivesFireExtinguisherPatches` 的每一项可以是：

- 实现了 `Patch` 接口的类名（该类的构造函数不能有必填参数）；
- 一个已经构造好的 `Patch` 实例。

```php
$wgYsArchivesFireExtinguisherPatches = [
	'MediaWiki\\Extension\\YsArchivesFireExtinguisher\\MyPatch',
];
```

已通过该配置启用的类若同时出现在禁用列表中，同样会被跳过。

补丁按“已手动注册的补丁 → 自动发现的补丁（按类名排序）→ 配置的补丁（按配置顺序）”
依次应用。补丁名称必须唯一，重复的名称会抛出 `InvalidArgumentException`。

## 特殊页面

`Special:Patches`（中文别名 `Special:补丁`）可供所有用户只读查看，展示本扩展提供的补丁状态：

- **已启用的补丁**：已成功应用的补丁名称；
- **未启用的补丁**：因配置被禁用而跳过的补丁名称或类名。

当 `$wgYsArchivesFireExtinguisherEnabled` 为 `false` 时，页面会提示补丁已全局停用，
并将所有已发现和配置的补丁列为未启用。

## 调试

补丁注册表是一个服务，可用于查看补丁状态：

```php
$registry = MediaWikiServices::getInstance()
	->get( \MediaWiki\Extension\YsArchivesFireExtinguisher\PatchRegistry::SERVICE_NAME );

$registry->isEnabled();             // 补丁是否全局启用
$registry->getPatchNames();         // 已注册的补丁名称
$registry->getAppliedPatchNames();  // 已应用的补丁名称
$registry->getDisabledPatchNames(); // 因被禁用而跳过的补丁
$registry->getPendingPatchNames();  // 尚未处理的补丁标识（例如全局停用时）
```

## 开发

```bash
composer install
composer test   # parallel-lint + phpcs + minus-x
composer phan
```

## 许可

GPL-2.0-or-later，详见 [COPYING](./COPYING)。
