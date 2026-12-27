<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\File;

/**
 * 主题脚手架（2026-12-27）
 *
 *   php artisan tllos:theme:scaffold my-theme --title="我的主题"
 *
 * 为什么不是「把核心视图整套复制一份」：那样主题和内核立刻分成两份，内核修了个 bug
 * 主题里还是老的，越用越离谱。这里只生成**最常改的两块**（页头、页脚）+ 一份说明，
 * 其余部分主题不写就自动回落到内核视图。
 *
 * 骨架只给必须改的两块视图，其余全部回落内核：改多少写多少。
 */
class ScaffoldThemeCommand extends Command
{
    protected $signature = 'tllos:theme:scaffold
        {name : 主题目录名（小写字母、数字、连字符）}
        {--title= : 主题显示名}
        {--parent= : 父主题 key（做个只改几块的自主题，其余继承父主题）}
        {--force : 目录已存在时覆盖同名文件}';

    protected $description = '新建一个前台主题骨架：只包含页头页脚两块可改视图，其余回落内核';

    public function handle(): int
    {
        $name = strtolower(trim((string) $this->argument('name')));

        if (!preg_match('/^[a-z][a-z0-9-]{1,30}$/', $name)) {
            $this->error('主题名只能用 2–31 位小写字母、数字、连字符，且以字母开头。');

            return self::FAILURE;
        }

        $dir = base_path('themes/' . $name);
        $title = (string) ($this->option('title') ?: $name);

        if (File::isDirectory($dir) && !$this->option('force')) {
            $this->error("主题目录已存在：themes/{$name}（要覆盖请加 --force）");

            return self::FAILURE;
        }

        File::ensureDirectoryExists($dir . '/views/partials');

        // 父主题（T-03）：给了就校验存在且不是自己，写进 theme.json 的 parent
        $parent = strtolower(trim((string) $this->option('parent')));
        if ($parent !== '') {
            if (!preg_match('/^[a-z][a-z0-9-]{1,30}$/', $parent)) {
                $this->error('父主题名不合法。');

                return self::FAILURE;
            }
            if ($parent === $name) {
                $this->error('父主题不能是自己。');

                return self::FAILURE;
            }
            if (!File::isDirectory(base_path('themes/' . $parent))) {
                $this->error("父主题不存在：themes/{$parent}");

                return self::FAILURE;
            }
        }

        // theme.json：颜色是主题私有的，其余留空由内核兜底
        $meta = [
            'key'         => $name,
            'title'       => $title,
            'version'     => '1.0.0',
            'author'      => '',
            'description' => '由 tllos:theme:scaffold 生成。只改想改的那几块，其余自动回落内核。',
            'colors'      => [
                'primary'    => '#0f3d5c',
                'accent'     => '#e2b04a',
                'background' => '#ffffff',
                'text'       => '#16202b',
            ],
            'logo'    => '/logo.png',
            'favicon' => '/favicon.ico',
        ];
        if ($parent !== '') {
            $meta['parent'] = $parent;
            $meta['description'] = "由 tllos:theme:scaffold 生成，父主题 {$parent}：只写要改的部分，其余继承父主题。";
        }

        File::put(
            $dir . '/theme.json',
            json_encode($meta, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) . "\n"
        );

        // 两块起手视图：从内核复制一份，主题作者就地改
        $copied = [];
        foreach (['header', 'footer'] as $partial) {
            $src = resource_path('views/partials/' . $partial . '.blade.php');
            if (!File::exists($src)) {
                continue;
            }
            File::copy($src, $dir . '/views/partials/' . $partial . '.blade.php');
            $copied[] = $partial;
        }

        File::put($dir . '/README.md', $this->readme($name, $title, $copied, $parent));

        // 钩子文件骨架（T-04）：站点启动时执行一次，只有你写东西时才起作用
        if (!File::exists($dir . '/theme.php') || $this->option('force')) {
            File::put($dir . '/theme.php', $this->hookFile($name, $parent));
        }

        $this->newLine();
        $this->info("  主题已生成：themes/{$name}" . ($parent !== '' ? "（父主题 {$parent}）" : ''));
        $this->line('    可改的视图：views/partials/' . implode('.blade.php、views/partials/', $copied) . '.blade.php');
        $this->line('    其余版式（head / styles / sidebar / 正文）不写就自动用' . ($parent !== '' ? '父主题或内核的' : '内核的'));
        $this->line('    钩子文件：theme.php（add_action / add_filter 都可用）');
        $this->line('    启用：后台「外观 → 主题」里切换，或 ThemeManager::setActive(\'' . $name . '\')');
        $this->newLine();

        return self::SUCCESS;
    }

    /** theme.php 骨架：写清可用钩子，避免主题作者去翻内核代码 */
    protected function hookFile(string $name, string $parent): string
    {
        $parentNote = $parent !== ''
            ? " * 父主题：{$parent}（父主题的 theme.php 会先执行，这里可以覆盖它的钩子）\n"
            : '';

        return <<<PHP
<?php

/**
 * {$name} 的钩子文件
 *
{$parentNote} *
 * 这个文件在站点启动时执行一次。能用的东西：
 *
 *   add_action('钩子名', function (\$payload) { ... }, 优先级);
 *   add_filter('钩子名', function (\$value) { return \$value; }, 优先级);
 *
 * 约定：主题只管版式和展示，不要把业务逻辑写在这里（业务逻辑属于模块）。
 */

// 例：在 </head> 前插一段统计脚本
// add_action('site.head', function () {
//     echo '<meta name="theme" content="{$name}">';
// });
PHP;
    }

    protected function readme(string $name, string $title, array $copied, string $parent = ''): string
    {
        $list = '';
        foreach ($copied as $p) {
            $list .= "  - views/partials/{$p}.blade.php\n";
        }

        return <<<MD
# {$title}

由 `php artisan tllos:theme:scaffold {$name}` 生成。

## 这个主题能改什么

主题只决定「哪几块版式和内核不一样」。没写的部分自动回落到内核视图，所以内核升级时
你的主题不会变成一份过期的副本。

当前已经放进来、可以直接改的：

{$list}
想改更多，就从内核 `backend/resources/views/partials/` 复制同名文件过来：

| 复制这个文件 | 就能改 |
| --- | --- |
| `partials/head.blade.php` | 整段 `<head>`（meta、标题、结构化数据） |
| `partials/styles.blade.php` | 全站样式（这是最大的一块，约 240 行 CSS） |
| `partials/header.blade.php` | 站头与主导航 |
| `partials/sidebar.blade.php` | 侧栏容器 |
| `partials/footer.blade.php` | 页脚三栏、版权、页面脚本 |

页面级模板（`content/home`、`content/single`、`content/archive`）同理：想改哪个页面就在
`views/content/` 下放同名文件。

## 颜色在哪改

`theme.json` 的 `colors`：`primary` / `accent` / `background` / `text`。
这四项会被内核注入成 CSS 变量（`--brand`、`--accent`、`--page`、`--ink`），
所有页面的品牌色都跟着变，不用碰 CSS。

## 做子主题（只改一点点）

`theme.json` 里写 `"parent": "default"`，这个主题就只负责"和父主题不一样的部分"：
没写的视图自动从父主题取，父主题没有再回落到内核。生成时直接：

```bash
php artisan tllos:theme:scaffold my-child --title="我的子主题" --parent=default
```

继承链最多 5 层，有环或断链会自动截断并回落内核视图，不会白屏。

## 钩子（theme.php）

主题目录下的 `theme.php` 在站点启动时执行一次：

```php
add_action('site.head', function () {
    echo '<meta name="theme" content="my-child">';
});

add_filter('some_value', function (\$value) {
    return \$value;
});
```

父主题的 `theme.php` 先执行、子主题后执行，所以子主题能覆盖父主题的钩子行为。
钩子文件里抛异常只会记日志，不会让整站 500。

## 回滚

换主题前会自动记住原主题：

```bash
php artisan tllos:theme:rollback   # 切回上一个
php artisan tllos:theme:list       # 看当前主题与继承链
```

## 怎么验证自己改对了

打开任意页面，带 `?tpl-debug=<tpl_debug_key>`（后台设置里配），页面顶部会显示
当前页命中的模板、来自主题还是内核、以及完整候选链。
MD;
    }
}
