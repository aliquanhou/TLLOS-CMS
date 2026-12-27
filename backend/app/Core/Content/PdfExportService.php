<?php

namespace App\Core\Content;

use RuntimeException;

/**
 * 内容 → PDF（打样单 / 报价单）
 *
 * 为什么用 Chromium 而不是 dompdf：
 *  - dompdf 对中文、grid/flex、表格边框支持差，针织参数表和图集排版会散；
 *  - 服务器已有 Google Chrome 158，headless 打印与浏览器所见一致，
 *    而且它跟"内容块渲染器"共用同一份 HTML，网页与 PDF 天然一致。
 *
 * 实现要点：
 *  - 渲染时绝对化相对路径（file:// 下 /images/x.png 会失效）；
 *  - --no-sandbox 必需（以 www-data 运行在容器/受限环境）；
 *  - 输出文件落在 storage/app/pdf，文件名带 post id 与时间戳，按 24 小时清理。
 */
class PdfExportService
{
    protected string $chrome;

    public function __construct()
    {
        $candidates = [
            '/usr/bin/google-chrome',
            '/usr/bin/chromium-browser',
            '/snap/bin/chromium',
        ];
        $this->chrome = '';
        foreach ($candidates as $c) {
            if (@is_executable($c)) {
                $this->chrome = $c;
                break;
            }
        }
    }

    public function available(): bool
    {
        return $this->chrome !== '';
    }

    /**
     * @return string 生成的 PDF 绝对路径
     */
    public function fromPost(array $post, array $blocks, array $options = []): string
    {
        if (!$this->available()) {
            throw new RuntimeException('服务器未安装可用的 Chrome/Chromium，无法生成 PDF');
        }

        $baseUrl = rtrim((string) ($options['base_url'] ?? config('app.url', 'https://shop.tllos.com')), '/');
        $body = BlockRenderer::render($blocks, ['base_url' => $baseUrl, 'absolute' => true]);
        if (trim($body) === '') {
            // 没有块时退回原始正文（历史内容）
            $body = (string) ($post['content'] ?? '');
        }

        $html = $this->documentHtml($post, $body, $options);

        $dir = storage_path('app/pdf');
        if (!is_dir($dir) && !mkdir($dir, 0775, true) && !is_dir($dir)) {
            throw new RuntimeException('无法创建 PDF 目录');
        }

        $token = bin2hex(random_bytes(8));
        $htmlPath = $dir . '/doc-' . $token . '.html';
        $pdfPath  = $dir . '/doc-' . $token . '.pdf';
        file_put_contents($htmlPath, $html);

        $cmd = sprintf(
            '%s --headless=new --disable-gpu --no-sandbox --disable-dev-shm-usage --no-pdf-header-footer --print-to-pdf=%s %s 2>&1',
            escapeshellcmd($this->chrome),
            escapeshellarg($pdfPath),
            escapeshellarg('file://' . $htmlPath)
        );

        $output = [];
        $code = 0;
        @exec('timeout 60 ' . $cmd, $output, $code);
        @unlink($htmlPath);

        if (!is_file($pdfPath) || filesize($pdfPath) < 1000) {
            @unlink($pdfPath);
            throw new RuntimeException('PDF 生成失败：' . implode(' ', array_slice($output, -3)));
        }

        $this->gc($dir, 86400);

        return $pdfPath;
    }

    protected function documentHtml(array $post, string $body, array $options): string
    {
        $title = htmlspecialchars((string) ($post['title'] ?? '未命名'), ENT_QUOTES, 'UTF-8');
        $docName = htmlspecialchars((string) ($options['doc_name'] ?? '图案资料'), ENT_QUOTES, 'UTF-8');
        $summary = trim((string) ($post['summary'] ?? ''));
        $summaryHtml = $summary !== ''
            ? '<div class="summary">' . htmlspecialchars($summary, ENT_QUOTES, 'UTF-8') . '</div>'
            : '';
        $date = date('Y-m-d H:i');

        return <<<HTML
<!DOCTYPE html>
<html lang="zh-CN">
<head>
<meta charset="utf-8">
<title>{$title}</title>
<style>
  @page { size: A4; margin: 16mm 14mm 14mm 14mm; }
  * { box-sizing: border-box; }
  body { font-family: "WenQuanYi Zen Hei", "Microsoft YaHei", sans-serif; color: #303133; font-size: 13px; line-height: 1.7; margin: 0; }
  .head { border-bottom: 2px solid #2b6cb0; padding-bottom: 10px; margin-bottom: 16px; }
  .doc-name { font-size: 11px; color: #2b6cb0; letter-spacing: 1px; }
  h1 { font-size: 21px; margin: 6px 0 4px; color: #1f2329; }
  .meta { font-size: 11px; color: #8a919f; }
  .summary { background: #f5f7fa; border-left: 3px solid #c6d4e1; padding: 8px 12px; margin: 0 0 16px; font-size: 12px; color: #5a6472; }
  .foot { margin-top: 20px; padding-top: 8px; border-top: 1px solid #e4e7ed; font-size: 10px; color: #a8b0bb; display: flex; justify-content: space-between; }
  img { max-width: 100%; }
  table { page-break-inside: avoid; }
  .blk { page-break-inside: avoid; }
</style>
</head>
<body>
  <div class="head">
    <div class="doc-name">{$docName}</div>
    <h1>{$title}</h1>
    <div class="meta">生成时间：{$date} · TLLOS 站点平台</div>
  </div>
  {$summaryHtml}
  {$body}
  <div class="foot"><span>TLLOS · shop.tllos.com</span><span>{$date}</span></div>
</body>
</html>
HTML;
    }

    protected function gc(string $dir, int $ttl): void
    {
        foreach ((array) glob($dir . '/*') as $file) {
            if (is_file($file) && filemtime($file) < time() - $ttl) {
                @unlink($file);
            }
        }
    }
}
