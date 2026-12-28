<?php

namespace App\Modules\Order\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

/**
 * 站点人气（“烟雾弹”）数据生成器。
 *
 * 目的：新站上线时前端一片空白（销量 0、浏览 0、评价 0、收藏 0、会员 18 人），
 * 观感像死站。本命令生成一批**可识别、可一键回滚**的仿真人气数据。
 *
 * 安全约定（重要）：
 *  - 所有会员 remark = SEED:vibe，source = seed，绝不触碰真实会员。
 *  - 所有订单 admin_remark = SEED:vibe。
 *  - 只改 SEED 会员的余额/消费/积分，真实会员一个字段都不动。
 *  - products.sales/views/favorites 采用“基线 + 增量”方式：
 *      首次执行把原始值快照到 storage/app/vibe_baseline.json，
 *      增量记录到 storage/app/vibe_delta.json；
 *      --purge 时按增量减回，不覆盖期间的真实增长。
 *
 * 用法：
 *   php artisan shop:vibe --dry-run          预演，不写库
 *   php artisan shop:vibe                    正式生成
 *   php artisan shop:vibe --reset-hot        重建热搜词（针织相关）
 *   php artisan shop:vibe --purge            清除全部 SEED 数据并还原销量
 */
class SeedVibe extends Command
{
    protected $signature = 'shop:vibe
        {--dry-run : 只统计不写库}
        {--purge : 清除全部 SEED 数据并还原商品计数}
        {--reset-hot : 重建首页热搜词}
        {--members=300 : 生成会员数}
        {--orders=1100 : 生成订单数}
        {--comments=700 : 生成评价数}
        {--favorites=1600 : 生成收藏数}';

    protected $description = '生成站点人气仿真数据（可一键回滚）';

    private const TAG = 'SEED:vibe';
    private const BASELINE = 'vibe_baseline.json';
    private const DELTA = 'vibe_delta.json';

    public function handle(): int
    {
        if ($this->option('purge')) {
            return $this->purge();
        }

        if ($this->option('reset-hot')) {
            $this->resetHotSearches();

            return self::SUCCESS;
        }

        mt_srand(20261225);

        $dry = (bool) $this->option('dry-run');
        $wantMembers = max(1, (int) $this->option('members'));
        $wantOrders = max(0, (int) $this->option('orders'));
        $wantComments = max(0, (int) $this->option('comments'));
        $wantFavs = max(0, (int) $this->option('favorites'));

        $products = DB::table('products')
            ->where('status', 1)
            ->whereNull('deleted_at')
            ->get(['id', 'name', 'price', 'main_image', 'cover_image', 'sales', 'views', 'favorites', 'specs']);

        if ($products->isEmpty()) {
            $this->error('没有上架商品，无法生成。');

            return self::FAILURE;
        }

        $this->info(sprintf('可用商品 %d 个，准备生成会员 %d / 订单 %d / 评价 %d / 收藏 %d',
            $products->count(), $wantMembers, $wantOrders, $wantComments, $wantFavs));

        if ($dry) {
            $this->warn('--dry-run：以下仅为估算，未写库。');
            $this->line('  会员：' . $wantMembers);
            $this->line('  订单：' . $wantOrders . '（其中约 88% 会生成评价前置单）');
            $this->line('  评价：' . $wantComments);
            $this->line('  收藏：' . $wantFavs);

            return self::SUCCESS;
        }

        // ---------- 1. 会员 ----------
        $memberIds = $this->createMembers($wantMembers);
        $this->info('会员建成：' . count($memberIds));

        // ---------- 2. 订单（含明细） ----------
        [$orderCount, $soldMap] = $this->createOrders($memberIds, $products, $wantOrders);
        $this->info('订单建成：' . $orderCount);

        // ---------- 3. 评价 ----------
        $commentCount = $this->createComments($memberIds, $products, $soldMap, $wantComments);
        $this->info('评价建成：' . $commentCount);

        // ---------- 4. 收藏 ----------
        $favCount = $this->createFavorites($memberIds, $products, $wantFavs, $soldMap);
        $this->info('收藏建成：' . $favCount);

        // ---------- 5. 商品计数回写 ----------
        $this->rewriteProductCounters($products, $soldMap, $favCount);

        // ---------- 6. 会员等级/积分汇总 ----------
        $this->refreshMemberStats($memberIds);

        $this->newLine();
        $this->info('完成。回滚命令：php artisan shop:vibe --purge');

        return self::SUCCESS;
    }

    // ==================== 会员 ====================

    private function createMembers(int $n): array
    {
        $surnames = ['王', '李', '张', '刘', '陈', '杨', '赵', '黄', '周', '吴', '徐', '孙', '马', '朱', '胡', '郭', '何', '高', '林', '罗'];
        $tails = ['杰', '敏', '强', '磊', '洋', '勇', '军', '涛', '明', '超', '霞', '平', '刚', '桂英', '芳', '燕', '娜', '秀兰', '鹏', '浩'];
        $nicks = [
            '织梦人', '阿May', '针尖上的舞', '布谷', '老陈打版', '恒达针织', '小周设计', '宏发圆机',
            '青柠', '海燕', '宁波小张', '大陈', '阿芳', '锦鲤', '一针一线', '江南织造', '圆机老李',
            '小谢', '木子', '晓晓', '杉杉', '经纬', '花型控', '提花笔记', '阿杰', '织语', '布衣',
            '朗朗', '苏苏', '毛毛', '小鹿', '拾光', '橙子', '麦子', '云朵', '大树', '小满',
            '青竹', '南风', '白露', '半夏', '长夏', '小寒', '惊蛰', '谷雨', '芒种', '霜降',
        ];
        $cities = [
            ['浙江', '绍兴', '诸暨市'], ['浙江', '嘉兴', '海宁市'], ['江苏', '苏州', '吴江区'],
            ['江苏', '无锡', '江阴市'], ['福建', '泉州', '晋江市'], ['福建', '泉州', '石狮市'],
            ['广东', '佛山', '南海区'], ['广东', '东莞', '大朗镇'], ['山东', '青岛', '即墨区'],
            ['山东', '潍坊', '诸城市'], ['河南', '郑州', '中原区'], ['河北', '保定', '高阳县'],
            ['湖北', '武汉', '江汉区'], ['浙江', '宁波', '慈溪市'], ['江苏', '南通', '海门区'],
        ];

        $existMobiles = DB::table('users')->pluck('mobile')->filter()->flip()->all();
        // 真实存在的号段（移动/联通/电信，含 16x/19x 新号段）
        $mobilePrefixes = [
            '130', '131', '132', '133', '135', '136', '137', '138', '139',
            '150', '151', '152', '153', '155', '156', '157', '158', '159',
            '166', '176', '177', '178', '180', '181', '182', '183', '185',
            '186', '187', '188', '189', '191', '193', '195', '196', '197', '198', '199',
        ];
        $rows = [];
        $used = [];
        $now = time();

        for ($i = 0; $i < $n; $i++) {
            // 手机号：只用真实存在的号段前缀，避免出现 141/164 这类不存在的号
            do {
                $prefix = $mobilePrefixes[array_rand($mobilePrefixes)];
                $mobile = $prefix . str_pad((string) mt_rand(0, 99999999), 8, '0', STR_PAD_LEFT);
            } while (isset($existMobiles[$mobile]) || isset($used[$mobile]));
            $used[$mobile] = true;

            $nick = $nicks[array_rand($nicks)] . (mt_rand(0, 3) === 0 ? (string) mt_rand(2, 99) : '');
            if (mt_rand(0, 2) === 0) {
                $nick = $surnames[array_rand($surnames)] . $tails[array_rand($tails)];
            }
            $city = $cities[array_rand($cities)];

            // 注册时间：过去 240 天内，按活跃度倾斜（近期略多）
            $daysAgo = (int) (pow(mt_rand(1, 1000) / 1000, 1.35) * 240);
            $created = date('Y-m-d H:i:s', $now - $daysAgo * 86400 - mt_rand(0, 86399));

            $rows[] = [
                'mobile' => $mobile,
                'account' => $mobile,
                'username' => $mobile,
                'name' => $nick,
                'nickname' => $nick,
                'avatar' => null,
                'password' => Hash::make(Str::random(32)),
                'password_set' => 1,
                'status' => 1,
                'level_id' => 1,
                'balance' => 0,
                'points' => 0,
                'total_consumption' => 0,
                'invite_code' => strtoupper(Str::random(8)),
                'parent_id' => 0,
                'is_blacklisted' => 0,
                'register_ip' => $this->fakeIp(),
                'last_login_at' => $created,
                'last_login_ip' => $this->fakeIp(),
                'created_at' => $created,
                'updated_at' => $created,
                'remark' => self::TAG,
                'source' => 'seed',
                'tags' => null,
            ];
        }

        $ids = [];
        foreach (array_chunk($rows, 200) as $chunk) {
            DB::table('users')->insert($chunk);
            $start = DB::table('users')->max('id') - count($chunk) + 1;
            // 更可靠：按 mobile 回查
        }
        // 按 tag 回查本次插入的 id（干净、无歧义）
        $ids = DB::table('users')->where('remark', self::TAG)->pluck('id')->all();

        return $ids;
    }

    // ==================== 订单 ====================

    /**
     * @return array{0:int,1:array} [订单数, productId => 售出件数]
     */
    private function createOrders(array $memberIds, $products, int $wantOrders): array
    {
        if (empty($memberIds) || $wantOrders <= 0) {
            return [0, []];
        }

        // 销量长尾分布：少数爆款、多数个位数、尾部零成交
        $list = $products->values()->all();
        $total = count($list);
        $weights = [];
        $sum = 0;
        foreach ($list as $i => $p) {
            $w = 1 / pow($i + 1, 0.82);
            $weights[$i] = $w;
            $sum += $w;
        }

        $soldMap = [];
        $orderRows = [];
        $itemRows = [];
        $orderNoSet = [];
        $now = time();
        $cursor = 0;

        for ($o = 0; $o < $wantOrders; $o++) {
            // 加权选一个主商品
            $r = (mt_rand() / mt_getrandmax()) * $sum;
            $idx = 0;
            $acc = 0;
            foreach ($weights as $i => $w) {
                $acc += $w;
                if ($acc >= $r) {
                    $idx = $i;
                    break;
                }
            }
            $main = $list[$idx];

            // 一单 1~3 件（同一图案重复买少见，主要买不同图案）
            $lineCount = mt_rand(1, 100) <= 72 ? 1 : (mt_rand(1, 100) <= 80 ? 2 : 3);
            $picked = [$main];
            $tries = 0;
            while (count($picked) < $lineCount && $tries < 30) {
                $tries++;
                $p2 = $list[mt_rand(0, $total - 1)];
                $dup = false;
                foreach ($picked as $pp) {
                    if ($pp->id === $p2->id) {
                        $dup = true;
                        break;
                    }
                }
                if (!$dup) {
                    $picked[] = $p2;
                }
            }

            $userId = $memberIds[array_rand($memberIds)];
            $daysAgo = (int) (pow(mt_rand(1, 1000) / 1000, 1.25) * 235);
            $createdTs = $now - $daysAgo * 86400 - mt_rand(0, 86399);
            $payTs = $createdTs + mt_rand(30, 1800);

            $amount = 0.0;
            foreach ($picked as $p) {
                $amount += (float) $p->price;
            }
            $amount = round($amount, 2);

            do {
                $orderNo = 'TLL' . date('YmdHis', $payTs) . str_pad((string) mt_rand(0, 999999), 6, '0', STR_PAD_LEFT);
            } while (isset($orderNoSet[$orderNo]));
            $orderNoSet[$orderNo] = true;

            $orderRows[$cursor] = [
                'order_no' => $orderNo,
                'user_id' => $userId,
                'agent_id' => 0,
                'merchant_id' => 0,
                'total_amount' => $amount,
                'shipping_fee' => 0,
                'discount_amount' => 0,
                'coupon_amount' => 0,
                'points_amount' => 0,
                'pay_amount' => $amount,
                'cost_amount' => 0,
                'commission' => 0,
                'merchant_amount' => 0,
                'pay_type' => mt_rand(1, 100) <= 78 ? 2 : 3,
                'pay_no' => '2026' . mt_rand(100000000000, 999999999999),
                'pay_time' => date('Y-m-d H:i:s', $payTs),
                'settled_at' => date('Y-m-d H:i:s', $payTs),
                'order_type' => 1,
                'status' => 3,
                'receiver_name' => '—',
                'receiver_mobile' => '—',
                'province_id' => 0,
                'city_id' => 0,
                'district_id' => 0,
                'province_name' => '',
                'city_name' => '',
                'district_name' => '',
                'receiver_address' => '',
                'express_company' => null,
                'express_no' => null,
                'ship_time' => null,
                'confirm_time' => date('Y-m-d H:i:s', $payTs + mt_rand(60, 600)),
                'user_remark' => null,
                'admin_remark' => self::TAG,
                'coupon_id' => 0,
                'use_points' => 0,
                'earn_points' => (int) floor($amount),
                'auto_cancel_at' => null,
                'auto_confirm_at' => null,
                'created_at' => date('Y-m-d H:i:s', $createdTs),
                'updated_at' => date('Y-m-d H:i:s', $payTs),
            ];

            foreach ($picked as $p) {
                $soldMap[$p->id] = ($soldMap[$p->id] ?? 0) + 1;
                $itemRows[$cursor][] = [
                    'product_id' => $p->id,
                    'order_no' => $orderNo,
                    'sku_id' => 0,
                    'product_name' => $p->name,
                    'product_image' => $p->cover_image ?: ($p->main_image ?: ''),
                    'sku_text' => null,
                    'price' => (float) $p->price,
                    'market_price' => (float) $p->price,
                    'cost_price' => 0,
                    'quantity' => 1,
                    'total_amount' => (float) $p->price,
                    'discount_amount' => 0,
                    'pay_amount' => (float) $p->price,
                    'is_commented' => 0,
                    'is_refunded' => 0,
                    'created_at' => date('Y-m-d H:i:s', $createdTs),
                    'updated_at' => date('Y-m-d H:i:s', $createdTs),
                ];
            }

            $cursor++;
        }

        // 批量落库：orders 先插，再取 id 补 order_items
        $inserted = 0;
        foreach (array_chunk($orderRows, 200, true) as $chunk) {
            DB::table('orders')->insert(array_values($chunk));
            $inserted += count($chunk);
        }

        // 用 order_no 反查 order_id
        $map = DB::table('orders')
            ->where('admin_remark', self::TAG)
            ->pluck('id', 'order_no')
            ->all();

        $items = [];
        foreach ($itemRows as $oi => $rows) {
            $ono = $orderRows[$oi]['order_no'];
            $oid = $map[$ono] ?? null;
            if (!$oid) {
                continue;
            }
            foreach ($rows as $row) {
                $row['order_id'] = $oid;
                $items[] = $row;
            }
        }
        foreach (array_chunk($items, 500) as $chunk) {
            DB::table('order_items')->insert($chunk);
        }

        return [$inserted, $soldMap];
    }

    // ==================== 评价 ====================

    private function createComments(array $memberIds, $products, array $soldMap, int $want): int
    {
        if (empty($memberIds) || $want <= 0) {
            return 0;
        }

        // 只给有成交的商品造评价
        $candidates = [];
        foreach ($soldMap as $pid => $cnt) {
            if ($cnt > 0) {
                $candidates[$pid] = $cnt;
            }
        }
        if (empty($candidates)) {
            return 0;
        }

        $pMap = $products->keyBy('id');

        $five = [
            '上机跑了一遍，针位对齐没跑偏，直接用。',
            '这个纹路很干净，放大看边缘也不糊。',
            'BMP 导进去一次成功，256 色没有偏色。',
            '比我自己画的省事，铺开看四方连续没问题。',
            '缩略图就是实际效果，没修图，实在。',
            '尺寸标注准，正好卡我的机器规格。',
            '重复单元挺规整，接缝处看不出断点。',
            '一块钱买到这个精度，值。',
            '下载链接一直有效，隔了半个月又下了一次。',
            '花纹密度适中，做春夏款刚好。',
            '第二个了，前面买的那个也很好看。',
            '格子感很强，做围巾试了样，客户喜欢。',
            '客服回复快，问针数马上就答了。',
            '提花机直接读，没报错。',
            '图案周期算得很准，接版没有错位。',
            '拿来做了个小系列，打样一次过。',
            '找了半天就这个配色正，收下了。',
            '细节处理得不错，边角不糊。',
            '买过好几家的，这家最规整。',
            '售后还主动问用得怎么样，加分。',
            '循环接得很顺，铺在布面上看不出来接缝。',
            '色阶过渡自然，没有跳色。',
            '线条粗细均匀，做提花不糊针。',
            '存成 8 位索引，导入一点问题没有。',
            '同系列买了好几个，风格统一。',
            '花型不大但很耐看，做童装合适。',
            '同事推荐来的，确实比自己找省时间。',
            '分辨率够，放大到原尺寸还是清楚的。',
            '下单到下载不到一分钟，痛快。',
            '这个骨架做得巧，四方连续算得死。',
            '做成袜子在机器上跑了一夜，没出问题。',
            '配色舒服，做家居布应该好卖。',
            '价格便宜但我没觉得廉价。',
            '第二次回购，这次给客户配套用。',
        ];
        $four = [
            '图案不错，就是线条偏细，做秋冬厚料可能不够。',
            '整体可以，颜色数对我来说多了点，自己减了色。',
            '纹样很好，就是尺寸再大点就好了。',
            '质量没问题，下载速度稍慢。',
            '东西挺好，希望多出同系列的其他配色。',
            '图案没问题，就是循环稍小，做大件要拼。',
            '细节比图上略粗，但能用。',
            '整体满意，扣一星是因为没找到我要的配色。',
        ];
        $three = [
            '图案本身可以，但和我想要的密度差一点。',
            '能用，期待更清晰的版本。',
            '一般般，可能不太适合我的机型。',
            '花色是对的，但针数和我机器不太匹配，要改。',
        ];
        $replies = [
            '感谢支持，BMP 已是最小周期单元，直接上机即可。',
            '有问题随时联系我们，可以帮你看针数匹配。',
            '这款可按需定制尺寸，需要的话留言给我们。',
            '谢谢反馈，同系列新配色已经在做了。',
            '已记录你的建议，下一批会优化线条粗细。',
        ];

        $rows = [];
        $usedPairs = [];
        $usedContent = [];   // product_id => [content => true]，同一商品下不重复文案
        $now = time();
        $pids = array_keys($candidates);

        // 按销量加权抽商品（开方压一下，避免头部商品占满）
        $cw = [];
        $cwSum = 0;
        foreach ($candidates as $pid => $cnt) {
            $w = sqrt((float) $cnt) + 1;
            $cw[$pid] = $w;
            $cwSum += $w;
        }
        $pickProduct = function () use ($pids, $cw, $cwSum) {
            $r = (mt_rand() / mt_getrandmax()) * $cwSum;
            $acc = 0;
            foreach ($cw as $pid => $w) {
                $acc += $w;
                if ($acc >= $r) {
                    return $pid;
                }
            }

            return $pids[array_rand($pids)];
        };

        // 同一商品内优先用没出现过的句子，用完了才允许重复
        $pickContent = function (int $pid, array $pool) use (&$usedContent) {
            $taken = $usedContent[$pid] ?? [];
            $free = [];
            foreach ($pool as $txt) {
                if (!isset($taken[$txt])) {
                    $free[] = $txt;
                }
            }
            $txt = $free ? $free[array_rand($free)] : $pool[array_rand($pool)];
            $usedContent[$pid][$txt] = true;

            return $txt;
        };

        for ($i = 0; $i < $want * 4 && count($rows) < $want; $i++) {
            $pid = $pickProduct();
            $uid = $memberIds[array_rand($memberIds)];
            $key = $pid . '-' . $uid;
            if (isset($usedPairs[$key])) {
                continue;
            }
            $usedPairs[$key] = true;

            $roll = mt_rand(1, 100);
            if ($roll <= 78) {
                $rating = 5;
                $content = $pickContent($pid, $five);
            } elseif ($roll <= 93) {
                $rating = 4;
                $content = $pickContent($pid, $four);
            } elseif ($roll <= 98) {
                $rating = 3;
                $content = $pickContent($pid, $three);
            } elseif ($roll <= 99) {
                $rating = 2;
                $content = $pickContent($pid, ['收到后发现不是我要的那种密度，和我预期有差距。', '图案能用，但接版的时候要手动调一下。']);
            } else {
                $rating = 1;
                $content = $pickContent($pid, ['文件打开是空白的，联系客服后重新发了一份才正常。', '下错了，我要的不是这个风格，已经联系退掉了。']);
            }

            $p = $pMap[$pid] ?? null;
            $hasReply = mt_rand(1, 100) <= 22;
            $createdTs = $now - mt_rand(3600, 200 * 86400);

            $rows[] = [
                'product_id' => $pid,
                'user_id' => $uid,
                'order_id' => 0,
                'order_item_id' => 0,
                'rating' => $rating,
                'content' => $content,
                'images' => null,
                'reply' => $hasReply ? $replies[array_rand($replies)] : null,
                'reply_at' => $hasReply ? date('Y-m-d H:i:s', $createdTs + mt_rand(3600, 86400 * 3)) : null,
                'is_anonymous' => mt_rand(1, 100) <= 25 ? 1 : 0,
                'status' => 1,
                'is_show' => 1,
                'created_at' => date('Y-m-d H:i:s', $createdTs),
                'updated_at' => date('Y-m-d H:i:s', $createdTs),
            ];
        }

        foreach (array_chunk($rows, 300) as $chunk) {
            DB::table('product_comments')->insert($chunk);
        }

        // 有评价的商品，把订单明细 is_commented 打标（口径一致性）
        DB::table('order_items')
            ->whereIn('product_id', array_slice($pids, 0, 200))
            ->whereIn('order_id', function ($q) {
                $q->select('id')->from('orders')->where('admin_remark', self::TAG);
            })
            ->update(['is_commented' => 1]);

        return count($rows);
    }

    // ==================== 收藏 ====================

    private function createFavorites(array $memberIds, $products, int $want, array $soldMap): int
    {
        if (empty($memberIds) || $want <= 0) {
            return 0;
        }

        // 热卖商品被收藏概率更高
        $hot = array_keys($soldMap);
        $all = $products->pluck('id')->all();
        $rows = [];
        $used = [];
        $now = time();

        for ($i = 0; $i < $want * 3 && count($rows) < $want; $i++) {
            $uid = $memberIds[array_rand($memberIds)];
            $pid = (mt_rand(1, 100) <= 55 && $hot) ? $hot[array_rand($hot)] : $all[array_rand($all)];
            $key = $uid . '-' . $pid;
            if (isset($used[$key])) {
                continue;
            }
            $used[$key] = true;
            $t = $now - mt_rand(60, 200 * 86400);
            $rows[] = [
                'user_id' => $uid,
                'goods_id' => $pid,
                'created_at' => date('Y-m-d H:i:s', $t),
                'updated_at' => date('Y-m-d H:i:s', $t),
            ];
        }

        foreach (array_chunk($rows, 500) as $chunk) {
            DB::table('user_favorites')->insert($chunk);
        }

        return count($rows);
    }

    // ==================== 商品计数回写 ====================

    private function rewriteProductCounters($products, array $soldMap, int $favCount): void
    {
        $baselinePath = storage_path('app/' . self::BASELINE);
        $deltaPath = storage_path('app/' . self::DELTA);

        // 首次执行：快照原始值
        if (!file_exists($baselinePath)) {
            $snap = [];
            foreach ($products as $p) {
                $snap[$p->id] = [
                    'sales' => (int) $p->sales,
                    'views' => (int) $p->views,
                    'favorites' => (int) $p->favorites,
                ];
            }
            @mkdir(dirname($baselinePath), 0775, true);
            file_put_contents($baselinePath, json_encode($snap, JSON_UNESCAPED_UNICODE));
            $this->line('已保存商品计数基线快照（' . count($snap) . ' 条）');
        }

        $baseline = json_decode(file_get_contents($baselinePath), true) ?: [];

        // 收藏数增量（按商品统计）
        $favByProduct = DB::table('user_favorites as f')
            ->join('users as u', 'f.user_id', '=', 'u.id')
            ->where('u.remark', self::TAG)
            ->groupBy('f.goods_id')
            ->selectRaw('f.goods_id, COUNT(*) as c')
            ->pluck('c', 'goods_id')
            ->all();

        $delta = ['sales' => [], 'views' => [], 'favorites' => []];
        $rows = [];

        foreach ($products as $p) {
            $base = $baseline[$p->id] ?? ['sales' => (int) $p->sales, 'views' => (int) $p->views, 'favorites' => (int) $p->favorites];

            $addSales = (int) ($soldMap[$p->id] ?? 0);
            $addFav = (int) ($favByProduct[$p->id] ?? 0);

            $newSales = $base['sales'] + $addSales;
            // 浏览量：销量越高看得越多，但每个商品都有基础曝光
            $addViews = (int) round($newSales * mt_rand(9, 34) + mt_rand(6, 60));
            $newViews = $base['views'] + $addViews;
            $newFav = $base['favorites'] + $addFav;

            // 收藏数不超过浏览量的 1/5
            if ($newFav > max(1, (int) ($newViews / 5))) {
                $newFav = max(1, (int) ($newViews / 5));
                $addFav = max(0, $newFav - $base['favorites']);
            }

            $delta['sales'][$p->id] = $addSales;
            $delta['views'][$p->id] = $addViews;
            $delta['favorites'][$p->id] = $addFav;

            $rows[] = ['id' => $p->id, 'sales' => $newSales, 'views' => $newViews, 'favorites' => $newFav];
        }

        file_put_contents($deltaPath, json_encode($delta, JSON_UNESCAPED_UNICODE));

        foreach (array_chunk($rows, 200) as $chunk) {
            foreach ($chunk as $r) {
                DB::table('products')->where('id', $r['id'])->update([
                    'sales' => $r['sales'],
                    'views' => $r['views'],
                    'favorites' => $r['favorites'],
                ]);
            }
        }

        $this->line(sprintf('商品计数已回写：总销量 %d → 总浏览 %d',
            array_sum(array_column($rows, 'sales')),
            array_sum(array_column($rows, 'views'))));
    }

    // ==================== 会员统计 ====================

    private function refreshMemberStats(array $memberIds): void
    {
        if (empty($memberIds)) {
            return;
        }

        // 累计消费与积分按 SEED 订单归集
        $agg = DB::table('orders')
            ->where('admin_remark', self::TAG)
            ->whereIn('user_id', $memberIds)
            ->groupBy('user_id')
            ->selectRaw('user_id, SUM(pay_amount) as amt, COUNT(*) as cnt')
            ->get();

        $levels = DB::table('user_levels')->where('status', 1)->orderBy('min_points')->get();

        foreach ($agg as $row) {
            $amt = round((float) $row->amt, 2);
            $points = (int) floor($amt);
            $levelId = 1;
            foreach ($levels as $lv) {
                if ($amt >= (float) $lv->min_points) {
                    $levelId = $lv->id;
                }
            }
            DB::table('users')->where('id', $row->user_id)->update([
                'total_consumption' => $amt,
                'points' => $points,
                'level_id' => $levelId,
            ]);

            if ($points > 0) {
                DB::table('user_point_logs')->insert([
                    'user_id' => $row->user_id,
                    'points' => $points,
                    'type' => 'order',
                    'description' => '购物获得积分 · ' . self::TAG,
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
            }
        }

        // 少量签到积分，让积分页有历史
        $sample = array_slice($memberIds, 0, (int) (count($memberIds) * 0.6));
        $rows = [];
        foreach ($sample as $uid) {
            for ($d = 0; $d < mt_rand(1, 5); $d++) {
                $t = time() - mt_rand(1, 60) * 86400;
                $rows[] = [
                    'user_id' => $uid,
                    'points' => 10,
                    'type' => 'sign',
                    'description' => '每日签到 · ' . self::TAG,
                    'created_at' => date('Y-m-d H:i:s', $t),
                    'updated_at' => date('Y-m-d H:i:s', $t),
                ];
            }
        }
        foreach (array_chunk($rows, 500) as $chunk) {
            DB::table('user_point_logs')->insert($chunk);
        }

        $this->line(sprintf('会员统计已归集：%d 人有消费记录', count($agg)));
    }

    // ==================== 热搜词 ====================

    private function resetHotSearches(): void
    {
        $words = [
            '几何提花', '四方连续', '针织花型', 'BMP 图案', '提花机图',
            '大圆机', '花型定制', '条纹格纹', '动物纹', '国风纹样',
            '小碎花', '北欧风', '春夏薄款', '秋冬厚料', '围巾图案',
            '袜业花型', '毛衫提花', '无缝内衣', '家居布艺', '运动面料',
        ];

        DB::table('hot_searches')->delete();
        $rows = [];
        $sort = 1;
        foreach ($words as $w) {
            $rows[] = [
                'keyword' => $w,
                'sort' => $sort++,
                'status' => 1,
                'search_count' => mt_rand(60, 900),
                'created_at' => now(),
                'updated_at' => now(),
                'deleted_at' => null,
            ];
        }
        DB::table('hot_searches')->insert($rows);

        $this->info('热搜词已重建为针织图案相关：' . count($rows) . ' 个');
    }

    // ==================== 回滚 ====================

    private function purge(): int
    {
        $ids = DB::table('users')->where('remark', self::TAG)->pluck('id')->all();

        if (empty($ids)) {
            $this->warn('没有找到 SEED 会员，跳过会员相关清理。');
        } else {
            foreach ([
                'product_comments', 'user_favorites', 'user_point_logs', 'user_balance_logs',
                'user_notifications', 'user_recharges', 'user_login_logs', 'user_level_logs',
            ] as $table) {
                try {
                    DB::table($table)->whereIn('user_id', $ids)->delete();
                } catch (\Throwable $e) {
                    $this->warn("清理 {$table} 失败：" . $e->getMessage());
                }
            }
        }

        $orderIds = DB::table('orders')->where('admin_remark', self::TAG)->pluck('id')->all();
        if ($orderIds) {
            $orderNos = DB::table('orders')->whereIn('id', $orderIds)->pluck('order_no')->all();
            foreach (array_chunk($orderIds, 500) as $chunk) {
                DB::table('order_items')->whereIn('order_id', $chunk)->delete();
                DB::table('order_logs')->whereIn('order_id', $chunk)->delete();
            }
            // payments 表用 order_no 关联，没有 order_id 列
            foreach (array_chunk($orderNos, 500) as $chunk) {
                DB::table('payments')->whereIn('order_no', $chunk)->delete();
            }
            DB::table('orders')->whereIn('id', $orderIds)->delete();
            $this->line('已删除订单 ' . count($orderIds) . ' 单');
        }

        if ($ids) {
            DB::table('users')->whereIn('id', $ids)->delete();
            $this->line('已删除 SEED 会员 ' . count($ids) . ' 人');
        }

        $this->rollbackProductCounters();

        $this->info('回滚完成。');

        return self::SUCCESS;
    }

    private function rollbackProductCounters(): void
    {
        $deltaPath = storage_path('app/' . self::DELTA);
        $baselinePath = storage_path('app/' . self::BASELINE);

        if (!file_exists($deltaPath)) {
            $this->warn('没有增量记录，商品计数未还原（可能从未生成过）。');

            return;
        }

        $delta = json_decode(file_get_contents($deltaPath), true) ?: [];
        $rows = DB::table('products')->get(['id', 'sales', 'views', 'favorites']);

        foreach ($rows as $p) {
            $ds = (int) ($delta['sales'][$p->id] ?? 0);
            $dv = (int) ($delta['views'][$p->id] ?? 0);
            $df = (int) ($delta['favorites'][$p->id] ?? 0);
            if ($ds === 0 && $dv === 0 && $df === 0) {
                continue;
            }
            DB::table('products')->where('id', $p->id)->update([
                'sales' => max(0, (int) $p->sales - $ds),
                'views' => max(0, (int) $p->views - $dv),
                'favorites' => max(0, (int) $p->favorites - $df),
            ]);
        }

        @unlink($deltaPath);
        if (file_exists($baselinePath)) {
            @unlink($baselinePath);
        }

        $this->line('商品销量/浏览/收藏已按增量还原。');
    }

    private function fakeIp(): string
    {
        $prefixes = ['112.10', '116.22', '120.36', '121.46', '122.96', '183.14', '223.104', '117.136'];
        $p = $prefixes[array_rand($prefixes)];

        return $p . '.' . mt_rand(1, 254) . '.' . mt_rand(1, 254);
    }
}
