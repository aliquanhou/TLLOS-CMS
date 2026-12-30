<?php

namespace App\Core\Content;

/**
 * 修订版本可视化对比（C-04）
 *
 * 常见的修订对比常把正文整段涂红，
 * 这里按字段拆开比，正文再按行给出增删，改一个字就只亮一行。
 *
 * 关于算法：正文可能有几千行，标准 LCS 的动态规划表会吃掉几百 MB 内存，
 * 所以这里用「裁掉公共前后缀 + 中段分块」的办法——这是编辑器里最常见的改动形态
 * （改一段话，前后不动），内存是常量级，结果对人也够读。
 */
class RevisionDiff
{
    /** 参与对比的字段与中文名 */
    public const LABELS = [
        'title'           => '标题',
        'summary'         => '摘要',
        'content'         => '正文',
        'seo_title'       => 'SEO 标题',
        'seo_keywords'    => 'SEO 关键词',
        'seo_description' => 'SEO 描述',
        'status'          => '状态',
    ];

    /** 单字段最多输出的行数（超出只给统计，避免接口返回过大） */
    protected const MAX_LINES = 400;

    /**
     * @param object $from 旧版（修订快照）
     * @param object $to   新版（当前内容或另一版）
     * @return array{fields:array,changed:int,same:int}
     */
    public static function between(object $from, object $to): array
    {
        $fields = [];
        $changed = 0;

        foreach (self::LABELS as $field => $label) {
            $left = (string) ($from->{$field} ?? '');
            $right = (string) ($to->{$field} ?? '');

            if ($left === $right) {
                $fields[] = [
                    'field' => $field,
                    'label' => $label,
                    'changed' => false,
                ];
                continue;
            }

            $changed++;
            $lines = self::lines($left, $right);
            $added = count(array_filter($lines, fn ($l) => $l['op'] === '+'));
            $removed = count(array_filter($lines, fn ($l) => $l['op'] === '-'));

            $fields[] = [
                'field' => $field,
                'label' => $label,
                'changed' => true,
                'left_chars' => mb_strlen($left),
                'right_chars' => mb_strlen($right),
                'added' => $added,
                'removed' => $removed,
                'truncated' => count($lines) >= self::MAX_LINES,
                'lines' => $lines,
            ];
        }

        return [
            'fields' => $fields,
            'changed' => $changed,
            'same' => count(self::LABELS) - $changed,
        ];
    }

    /** 行级对比：裁公共前后缀，中段标删/标增 */
    public static function lines(string $left, string $right): array
    {
        $a = self::split($left);
        $b = self::split($right);

        $na = count($a);
        $nb = count($b);

        // 1) 公共前缀
        $start = 0;
        while ($start < $na && $start < $nb && $a[$start] === $b[$start]) {
            $start++;
        }

        // 2) 公共后缀（不能越过前缀）
        $endA = $na - 1;
        $endB = $nb - 1;
        while ($endA >= $start && $endB >= $start && $a[$endA] === $b[$endB]) {
            $endA--;
            $endB--;
        }

        $out = [];

        // 前缀上下文：只带最后 2 行，够定位
        $ctxStart = max(0, $start - 2);
        for ($i = $ctxStart; $i < $start; $i++) {
            $out[] = ['op' => ' ', 'left' => $i + 1, 'right' => $i + 1, 'text' => $a[$i]];
        }

        for ($i = $start; $i <= $endA; $i++) {
            $out[] = ['op' => '-', 'left' => $i + 1, 'right' => null, 'text' => $a[$i]];
        }
        for ($i = $start; $i <= $endB; $i++) {
            $out[] = ['op' => '+', 'left' => null, 'right' => $i + 1, 'text' => $b[$i]];
        }

        // 后缀上下文：带前 2 行
        $tail = min($na - 1, $endA + 2);
        for ($i = $endA + 1; $i <= $tail; $i++) {
            $out[] = ['op' => ' ', 'left' => $i + 1, 'right' => $i - ($endA - $endB) + 1, 'text' => $a[$i]];
        }

        if (count($out) > self::MAX_LINES) {
            $out = array_slice($out, 0, self::MAX_LINES);
        }

        return $out;
    }

    /** 按行拆，统一换行符，保留空行（空行也是内容） */
    protected static function split(string $text): array
    {
        if ($text === '') {
            return [];
        }
        $text = str_replace(["\r\n", "\r"], "\n", $text);

        return explode("\n", $text);
    }
}
