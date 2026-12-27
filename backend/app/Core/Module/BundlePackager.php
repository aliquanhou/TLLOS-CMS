<?php

namespace App\Core\Module;

use Illuminate\Support\Facades\File;
use RuntimeException;
use ZipArchive;

/**
 * 业务包打包器（Bundle Packager）
 *
 * 两个用途：
 *   1) pack()：把 modules/{bundle} 目录打成分发用 zip（附 checksums.json）；
 *   2) extract()：把内置模块「抽」成外部包（第一次把商城从主仓拆出去时用）。
 *
 * 打包规则：
 *   - zip 里保留一层包目录名（mall/bundle.json、mall/Order/...），解压后可直接安装；
 *   - 跳过 .git / node_modules / *.bak-* / 空目录；
 *   - checksums.json 记录每个文件的 sha256，安装方可据此校验完整性。
 */
class BundlePackager
{
    protected const SKIP_DIRS = ['.git', 'node_modules', '.idea', '.vscode', '__pycache__'];

    protected const SKIP_FILE_PATTERNS = ['/\.bak/i', '/\.tmp$/i', '/~$/', '/^\.DS_Store$/'];

    public function __construct(protected ModuleManager $manager) {}

    /**
     * 打包一个业务包目录。
     *
     * @return array{path:string,size:int,files:int,sha256:string,bundle:string,version:string}
     */
    public function pack(string $sourceDir, ?string $outPath = null): array
    {
        $sourceDir = rtrim($sourceDir, '/\\');
        $manifestFile = $sourceDir . '/bundle.json';

        if (!is_file($manifestFile)) {
            throw new RuntimeException('源目录缺少 bundle.json：' . $sourceDir);
        }

        $manifest = json_decode((string) file_get_contents($manifestFile), true);
        if (!is_array($manifest)) {
            throw new RuntimeException('bundle.json 不是合法 JSON');
        }

        $key = strtolower((string) ($manifest['key'] ?? basename($sourceDir)));
        $version = (string) ($manifest['version'] ?? '1.0.0');

        $outPath = $outPath ?: storage_path("app/exports/tllos-module-{$key}-{$version}.zip");
        File::ensureDirectoryExists(dirname($outPath));

        $files = $this->collect($sourceDir);
        if ($files === []) {
            throw new RuntimeException('源目录里没有可打包的文件');
        }

        $checksums = [];
        foreach ($files as $abs => $rel) {
            $checksums[$rel] = hash_file('sha256', $abs);
        }

        $zip = new ZipArchive();
        if ($zip->open($outPath, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
            throw new RuntimeException('无法创建 zip：' . $outPath);
        }

        foreach ($files as $abs => $rel) {
            $zip->addFile($abs, $key . '/' . $rel);
        }

        $zip->addFromString(
            $key . '/checksums.json',
            json_encode(['bundle' => $key, 'version' => $version, 'files' => $checksums], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) . "\n"
        );

        $zip->close();

        return [
            'path'    => $outPath,
            'size'    => (int) filesize($outPath),
            'files'   => count($files) + 1,
            'sha256'  => (string) hash_file('sha256', $outPath),
            'bundle'  => $key,
            'version' => $version,
        ];
    }

    /**
     * 把内置模块抽成外部包。
     *
     * @param string   $bundleKey 包 key（如 mall）
     * @param string   $destDir   包落地目录（如 backend/modules/mall）
     * @param string[] $moduleDirs 要抽走的模块目录名（如 Order/Product/...）
     * @param bool     $move       true=从 app/Modules 移走；false=只复制（先试装）
     * @return array{bundle:string,modules:array,files:int}
     */
    public function extract(string $bundleKey, string $destDir, array $moduleDirs, bool $move = false, array $extra = []): array
    {
        $bundleKey = strtolower($bundleKey);
        $destDir = rtrim($destDir, '/\\');
        File::ensureDirectoryExists($destDir);

        $copied = 0;
        foreach ($moduleDirs as $dir) {
            $from = app_path('Modules/' . $dir);
            if (!is_dir($from)) {
                throw new RuntimeException("模块目录不存在：{$from}");
            }
            $to = $destDir . '/' . $dir;
            if (is_dir($to)) {
                throw new RuntimeException("目标已存在：{$to}");
            }
            File::copyDirectory($from, $to);
            $copied += count(File::allFiles($to));
            if ($move) {
                File::deleteDirectory($from);
            }
        }

        // 额外素材：['public/shop' => public_path('shop'), 'migrations' => [...文件路径]]
        foreach ($extra as $kind => $value) {
            if ($kind === 'public') {
                foreach ((array) $value as $rel => $abs) {
                    if (is_dir($abs)) {
                        File::copyDirectory($abs, $destDir . '/public/' . $rel);
                    }
                }
            }
        }

        return ['bundle' => $bundleKey, 'modules' => $moduleDirs, 'files' => $copied];
    }

    /** @return array<string,string> 绝对路径 => 相对包根的路径 */
    protected function collect(string $root): array
    {
        $out = [];
        $iterator = new \RecursiveIteratorIterator(
            new \RecursiveDirectoryIterator($root, \FilesystemIterator::SKIP_DOTS),
            \RecursiveIteratorIterator::SELF_FIRST
        );

        foreach ($iterator as $file) {
            /** @var \SplFileInfo $file */
            if (!$file->isFile()) {
                continue;
            }

            $abs = $file->getPathname();
            $rel = ltrim(str_replace($root, '', $abs), '/\\');
            $rel = str_replace('\\', '/', $rel);

            foreach (self::SKIP_DIRS as $skip) {
                if (str_contains('/' . $rel, '/' . $skip . '/')) {
                    continue 2;
                }
            }
            foreach (self::SKIP_FILE_PATTERNS as $pattern) {
                if (preg_match($pattern, $rel)) {
                    continue 2;
                }
            }

            $out[$abs] = $rel;
        }

        ksort($out);

        return $out;
    }
}
