<?php

namespace App\Modules\SystemConfig\Services;

/**
 * 域名邮箱 DNS 体检
 *
 * 企业邮箱（腾讯/阿里/网易）真正能不能收信发信，取决于域名上的四条记录：
 * MX（收信）、SPF（发信授权）、DKIM（签名）、DMARC（策略）。
 * 后台填完 SMTP 只能说明"能发"，能不能"被收"和"不被判垃圾"要看这四条。
 *
 * 这里只做只读查询，不改任何东西；查不到就如实说查不到，不猜。
 */
class MailDnsService
{
    /** 常见 DKIM 选择器，逐个试，命中即报 */
    private const DKIM_SELECTORS = ['default', 'dkim', 'mail', 's1', 's2', 'tencent', 'aliyun', 'netease'];

    public function check(string $domain): array
    {
        $domain = strtolower(trim($domain));
        $items = [];

        $items[] = $this->mx($domain);
        $items[] = $this->spf($domain);
        $items[] = $this->dkim($domain);
        $items[] = $this->dmarc($domain);

        $total = count($items);
        $ok = count(array_filter($items, fn ($i) => $i['status'] === 'ok'));

        return [
            'domain' => $domain,
            'items' => $items,
            'ok_count' => $ok,
            'total' => $total,
            'verdict' => $this->verdict($items),
        ];
    }

    private function mx(string $domain): array
    {
        $records = $this->query($domain, DNS_MX);
        if ($records === null) {
            return $this->item('mx', 'MX（收信）', 'unknown', '', '本机不支持 DNS 查询，无法判断');
        }
        if (!$records) {
            return $this->item('mx', 'MX（收信）', 'missing', '', '还没有 MX 记录，域名现在收不到任何邮件。企业邮箱开通后第一件事就是加 MX。');
        }

        usort($records, fn ($a, $b) => ($a['pri'] ?? 0) <=> ($b['pri'] ?? 0));
        $list = [];
        foreach ($records as $r) {
            $target = rtrim((string) ($r['target'] ?? ''), '.');
            if ($target === '') {
                continue;
            }
            $list[] = $target . ' (' . (int) ($r['pri'] ?? 0) . ')';
        }

        return $this->item('mx', 'MX（收信）', 'ok', implode('；', $list), '收信服务器已指向邮件服务商');
    }

    private function spf(string $domain): array
    {
        $records = $this->query($domain, DNS_TXT);
        if ($records === null) {
            return $this->item('spf', 'SPF（发信授权）', 'unknown', '', '本机不支持 DNS 查询，无法判断');
        }

        $spf = '';
        foreach ($records as $r) {
            $txt = $this->txtOf($r);
            if (stripos($txt, 'v=spf1') === 0) {
                $spf = $txt;
                break;
            }
        }

        if ($spf === '') {
            return $this->item('spf', 'SPF（发信授权）', 'missing', '', '没有 SPF 记录。不加的话，用企业邮箱发出的信很容易被判垃圾，甚至被 Gmail 直接拒收。');
        }
        if (substr_count(strtolower($spf), 'v=spf1') > 1 || substr_count($spf, 'include:') > 8) {
            return $this->item('spf', 'SPF（发信授权）', 'warn', $spf, '存在多条 SPF 或多个 include，部分服务商会整条忽略。建议合并成一条。');
        }

        return $this->item('spf', 'SPF（发信授权）', 'ok', $spf, '发信来源已声明');
    }

    private function dkim(string $domain): array
    {
        if (!function_exists('dns_get_record')) {
            return $this->item('dkim', 'DKIM（签名）', 'unknown', '', '本机不支持 DNS 查询，无法判断');
        }

        foreach (self::DKIM_SELECTORS as $sel) {
            $records = $this->query($sel . '._domainkey.' . $domain, DNS_TXT);
            if (!$records) {
                continue;
            }
            foreach ($records as $r) {
                $txt = $this->txtOf($r);
                if (stripos($txt, 'v=DKIM1') !== false || stripos($txt, 'p=') !== false) {
                    return $this->item('dkim', 'DKIM（签名）', 'ok', $sel . '._domainkey（' . mb_substr($txt, 0, 40) . '…）', '签名已生效，Gmail/Outlook 对带 DKIM 的邮件更宽容');
                }
            }
        }

        return $this->item('dkim', 'DKIM（签名）', 'missing', '', '没找到 DKIM 公钥。DKIM 必须在本服务商后台生成后再加记录，选择器以后台显示为准。');
    }

    private function dmarc(string $domain): array
    {
        $records = $this->query('_dmarc.' . $domain, DNS_TXT);
        if ($records === null) {
            return $this->item('dmarc', 'DMARC（策略）', 'unknown', '', '本机不支持 DNS 查询，无法判断');
        }

        foreach ($records as $r) {
            $txt = $this->txtOf($r);
            if (stripos($txt, 'v=DMARC1') === 0) {
                $status = stripos($txt, 'p=none') !== false ? 'warn' : 'ok';
                return $this->item('dmarc', 'DMARC（策略）', $status, $txt,
                    $status === 'warn' ? 'p=none 只观察不拦截，可以先这样跑一周看报告再收紧' : '策略已生效');
            }
        }

        return $this->item('dmarc', 'DMARC（策略）', 'missing', '', '没有 DMARC。加上 p=none 即可先收集报告，不影响正常发信。');
    }

    // ---------------------------------------------------------------- 工具

    /** @return array|null null = 本机不支持查询 */
    private function query(string $name, int $type): ?array
    {
        if (!function_exists('dns_get_record')) {
            return null;
        }
        $res = @dns_get_record($name, $type);
        if ($res === false) {
            // 空数组表示"查询成功但没有记录"，false 表示查询本身失败
            return [];
        }
        return is_array($res) ? $res : [];
    }

    private function txtOf(array $record): string
    {
        if (isset($record['txt'])) {
            return (string) $record['txt'];
        }
        if (isset($record['entries']) && is_array($record['entries'])) {
            return implode('', $record['entries']);
        }
        return '';
    }

    private function item(string $key, string $name, string $status, string $found, string $advice): array
    {
        return compact('key', 'name', 'status', 'found', 'advice');
    }

    private function verdict(array $items): string
    {
        $status = array_column($items, 'status');
        if (in_array('unknown', $status, true) && count(array_unique($status)) === 1) {
            return '本机无法查询 DNS，请用 dig/nslookup 手工核对';
        }
        if (!in_array('missing', $status, true) && !in_array('warn', $status, true)) {
            return '四条记录齐全，企业邮箱可以正常收发';
        }
        if (in_array('missing', [($items[0]['status'] ?? '')], true)) {
            return 'MX 还没生效，现在这个域名收不到信';
        }
        return '能发不一定能被收，建议把标红的记录补齐';
    }
}
