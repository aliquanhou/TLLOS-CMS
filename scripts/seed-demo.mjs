#!/usr/bin/env node
/**
 * demo 租户演示数据生成器
 * 用法：
 *   node seed-demo.mjs --fetch      # 从服务器拉取 users/products 列表到 _tmp
 *   node seed-demo.mjs --build      # 生成 SQL 到 _tmp/demo-seed.sql
 *   node seed-demo.mjs --check      # 静态校验（不连库）
 *
 * 设计原则：
 *   1. 只针对 tenant_demo，任何语句不涉及 tenant_shop
 *   2. 商品与用户以库里真实存在的行取数，绝不硬编码 id
 *   3. 订单/明细/日志/支付/评价/下载/收藏 八张表全部自洽，product_id 必然有效
 */
import { execSync } from 'node:child_process';
import { writeFileSync, readFileSync, existsSync, mkdirSync } from 'node:fs';
import { join, dirname } from 'node:path';
import { fileURLToPath } from 'node:url';

const __dirname = dirname(fileURLToPath(import.meta.url));
const TMP = join(__dirname, '..', '_tmp');
const KEY = 'C:\\Users\\Administrator\\.ssh\\id_rsa';
const HOST = 'root@YOUR_SERVER_IP';
const DB = 'tenant_demo';

if (!existsSync(TMP)) mkdirSync(TMP, { recursive: true });

function ssh(cmd) {
  return execSync(
    `ssh -i "${KEY}" -o StrictHostKeyChecking=no ${HOST} "${cmd.replace(/"/g, '\\"')}"`,
    { encoding: 'utf8', maxBuffer: 64 * 1024 * 1024 }
  );
}

function fetchData() {
  const users = ssh(
    `mysql -N -B --default-character-set=utf8mb4 ${DB} -e "SELECT id, IFNULL(account,''), IFNULL(mobile,'') FROM users WHERE status=1 ORDER BY id"`
  ).trim().split('\n').filter(Boolean).map((l) => {
    const [id, account, mobile] = l.split('\t');
    return { id: Number(id), account, mobile };
  });

  const products = ssh(
    `mysql -N -B --default-character-set=utf8mb4 ${DB} -e "SELECT id, name, price, IFNULL(main_image,'') FROM products WHERE status=1 AND deleted_at IS NULL ORDER BY id"`
  ).trim().split('\n').filter(Boolean).map((l) => {
    const [id, name, price, main_image] = l.split('\t');
    return { id: Number(id), name, price: Number(price), main_image };
  });

  writeFileSync(join(TMP, 'demo-users.json'), JSON.stringify(users, null, 0));
  writeFileSync(join(TMP, 'demo-products.json'), JSON.stringify(products, null, 0));
  console.log(`fetched users=${users.length} products=${products.length}`);
}

// ---------- 随机工具（固定种子，保证可复现） ----------
let seed = 20261229;
function rnd() {
  seed = (seed * 1103515245 + 12345) & 0x7fffffff;
  return seed / 0x7fffffff;
}
const pick = (arr) => arr[Math.floor(rnd() * arr.length)];
const randInt = (a, b) => a + Math.floor(rnd() * (b - a + 1));

const q = (s) => (s === null || s === undefined ? 'NULL' : `'${String(s).replace(/\\/g, '\\\\').replace(/'/g, "''")}'`);
const n = (v) => (v === null || v === undefined ? 'NULL' : String(v));

const PROVINCES = [
  ['浙江省', '绍兴市', '柯桥区'],
  ['浙江省', '嘉兴市', '桐乡市'],
  ['广东省', '广州市', '海珠区'],
  ['广东省', '佛山市', '南海区'],
  ['江苏省', '苏州市', '吴江区'],
  ['福建省', '泉州市', '晋江市'],
  ['山东省', '青岛市', '即墨区'],
  ['河北省', '保定市', '高阳县'],
];

const SURNAMES = ['陈', '林', '王', '张', '李', '黄', '吴', '周', '徐', '郑'];
const GIVEN = ['志强', '建国', '小峰', '海涛', '文斌', '国华', '永康', '少辉', '锦程', '立新'];

function personName() {
  return pick(SURNAMES) + pick(GIVEN);
}

function ts(daysAgo, hour = 10) {
  const d = new Date(Date.UTC(2026, 11, 29, hour, randInt(0, 59), randInt(0, 59)));
  d.setUTCDate(d.getUTCDate() - daysAgo);
  return d.toISOString().slice(0, 19).replace('T', ' ');
}

function build() {
  const users = JSON.parse(readFileSync(join(TMP, 'demo-users.json'), 'utf8'));
  const products = JSON.parse(readFileSync(join(TMP, 'demo-products.json'), 'utf8'));

  if (!users.length) throw new Error('users 为空，无法生成');
  if (!products.length) throw new Error('products 为空，无法生成');

  const L = [];
  L.push('SET NAMES utf8mb4;');
  L.push('SET FOREIGN_KEY_CHECKS=0;');
  L.push('START TRANSACTION;');

  // 清空业务表（只动 demo）
  for (const t of ['product_comments', 'user_collections', 'download_logs', 'payments', 'order_logs', 'order_items', 'orders', 'order_paid_events']) {
    L.push(`DELETE FROM ${t};`);
    L.push(`ALTER TABLE ${t} AUTO_INCREMENT=1;`);
  }
  L.push('UPDATE order_items SET is_commented=0;');

  // 订单状态分布：0待支付 1待发货 2待收货 3已完成 4已关闭 5已退款
  const PLAN = [
    { status: 0, count: 12 },
    { status: 1, count: 26 },
    { status: 2, count: 32 },
    { status: 3, count: 200 },
    { status: 4, count: 15 },
    { status: 5, count: 10 },
  ];

  const orderRows = [];
  const itemRows = [];
  const logRows = [];
  const payRows = [];
  const paidEvents = [];
  let orderSeq = 0;
  let orderId = 0;

  const completedOrderItems = [];

  for (const seg of PLAN) {
    for (let k = 0; k < seg.count; k++) {
      orderSeq++;
      orderId++;
      const user = pick(users);
      const daysAgo = randInt(1, 120);
      const created = ts(daysAgo, randInt(9, 21));
      const orderNo = `TLLOS2026${String(100000 + orderSeq)}`;
      const [prov, city, dist] = pick(PROVINCES);
      const receiver = personName();
      const mobile = `13${randInt(100000000, 999999999)}`;

      // 1~2 件商品
      const cnt = rnd() < 0.75 ? 1 : 2;
      const chosen = [];
      for (let c = 0; c < cnt; c++) {
        let p = pick(products);
        let guard = 0;
        while (chosen.some((x) => x.id === p.id) && guard++ < 20) p = pick(products);
        chosen.push(p);
      }

      let total = 0;
      const itemBuf = [];
      for (const p of chosen) {
        const qty = 1;
        const amount = Number((p.price * qty).toFixed(2));
        total += amount;
        itemBuf.push({ p, qty, amount });
      }
      total = Number(total.toFixed(2));

      const payType = randInt(1, 2);
      const paid = seg.status >= 1;
      const payTime = paid ? ts(Math.max(0, daysAgo - randInt(0, 1)), randInt(9, 22)) : null;
      const shipTime = seg.status >= 2 ? ts(Math.max(0, daysAgo - 2), randInt(9, 18)) : null;
      const confirmTime = seg.status === 3 ? ts(Math.max(0, daysAgo - 4), randInt(9, 20)) : null;

      orderRows.push(
        `(${orderId},${q(prefixNo(orderNo))},${user.id},0,0,${total},0.00,0.00,0.00,0.00,${paid ? total : 0},0.00,0.00,0.00,${paid ? payType : 0},${paid ? q('PAY' + orderNo) : 'NULL'},${paid ? q(payTime) : 'NULL'},NULL,1,${seg.status},${q(receiver)},${q(mobile)},0,0,0,${q(prov)},${q(city)},${q(dist)},${q(prov + city + dist + '某某纺织园区' + randInt(1, 30) + '栋')},${shipTime ? q('圆通速递') : 'NULL'},${shipTime ? q('YT' + randInt(100000000, 999999999)) : 'NULL'},${shipTime ? q(shipTime) : 'NULL'},${confirmTime ? q(confirmTime) : 'NULL'},NULL,NULL,0,0,0,NULL,NULL,${q(created)},${q(created)},NULL)`
      );

      let itemId = itemRows.length + 1;
      for (const it of itemBuf) {
        itemRows.push(
          `(${itemId},${orderId},${q(prefixNo(orderNo))},${it.p.id},0,${q(it.p.name)},${q(it.p.main_image)},NULL,${it.p.price},NULL,NULL,${it.qty},${it.amount},0.00,${it.amount},0,0,${q(created)},${q(created)})`
        );
        if (seg.status === 3) {
          completedOrderItems.push({
            itemId, orderId, orderNo: prefixNo(orderNo), userId: user.id,
            productId: it.p.id, productName: it.p.name, createdAt: created, daysAgo,
          });
        }
        itemId++;
      }

      // 订单日志
      logRows.push(`(${orderId},${q(prefixNo(orderNo))},1,'创建订单','user',${user.id},NULL,${q(created)})`);
      if (paid) logRows.push(`(${orderId},${q(prefixNo(orderNo))},2,'支付成功','user',${user.id},NULL,${q(payTime)})`);
      if (shipTime) logRows.push(`(${orderId},${q(prefixNo(orderNo))},3,'商家发货','admin',1,NULL,${q(shipTime)})`);
      if (confirmTime) logRows.push(`(${orderId},${q(prefixNo(orderNo))},4,'确认收货','user',${user.id},NULL,${q(confirmTime)})`);

      // 支付流水
      if (paid) {
        payRows.push(
          `(${q('P' + orderNo)},${q(prefixNo(orderNo))},${user.id},1,${payType},${q(payType === 1 ? 'wechat' : 'alipay')},${total},${q('4200' + randInt(1000000, 9999999))},3,${q(payTime)},NULL,${q(created)},${q(created)})`
        );
        paidEvents.push(`(${orderId},${q(prefixNo(orderNo))},${user.id},${total},${payType},${q(payTime)})`);
      }
    }
  }

  L.push(
    `INSERT INTO orders (id,order_no,user_id,agent_id,merchant_id,total_amount,shipping_fee,discount_amount,coupon_amount,points_amount,pay_amount,cost_amount,commission,merchant_amount,pay_type,pay_no,pay_time,settled_at,order_type,status,receiver_name,receiver_mobile,province_id,city_id,district_id,province_name,city_name,district_name,receiver_address,express_company,express_no,ship_time,confirm_time,user_remark,admin_remark,coupon_id,use_points,earn_points,auto_cancel_at,auto_confirm_at,created_at,updated_at,deleted_at) VALUES\n` +
      orderRows.join(',\n') + ';'
  );

  L.push(
    `INSERT INTO order_items (id,order_id,order_no,product_id,sku_id,product_name,product_image,sku_text,price,market_price,cost_price,quantity,total_amount,discount_amount,pay_amount,is_commented,is_refunded,created_at,updated_at) VALUES\n` +
      itemRows.join(',\n') + ';'
  );

  L.push(
    `INSERT INTO order_logs (order_id,order_no,action,action_name,operator_type,operator_id,remark,created_at) VALUES\n` +
      logRows.join(',\n') + ';'
  );

  if (payRows.length) {
    L.push(
      `INSERT INTO payments (payment_no,order_no,user_id,type,pay_type,provider,amount,third_payment_no,status,pay_time,remark,created_at,updated_at) VALUES\n` +
        payRows.join(',\n') + ';'
    );
  }
  if (paidEvents.length) {
    L.push(
      `INSERT INTO order_paid_events (order_id,order_no,user_id,pay_amount,pay_type,created_at) VALUES\n` +
        paidEvents.join(',\n') + ';'
    );
  }

  // ---------- 评价：从已完成订单里取 200 条 ----------
  const COMMENTS = [
    '花型很清晰，导入 CAD 直接能用，针数参数标注得明白。',
    '下载后一次上机成功，配色很正，客户很满意。',
    '图案对称度好，织出来的实物比预览还漂亮。',
    '花宽能整除，不用返工，省了不少时间。',
    '客服响应很快，还帮我确认了机台适配。',
    '这个系列的几何格纹做得很精细，适合做家居布。',
    '已经批量采购了，质量和描述一致。',
    '价格实在，文件规范，会长期合作。',
    '意境组的几款特别适合做围巾面料。',
    '下载文件带色板，改色很方便。',
    '第一次买，试织了一块，效果不错。',
    '花型周期标注准确，直接上机没有错位。',
    '推荐给同行了，确实好用。',
    '明细里给了建议针数，对新手友好。',
    '反复下载也没问题，链接很稳定。',
    '织出来的布面肌理很有层次。',
    'Clean pattern file, imported into our CAM software without any issue.',
    'Good quality BMP, colors are well separated. Recommended.',
    'Knitted a sample successfully on our circular machine. Will order more.',
    'Fast download, clear parameter notes. Good supplier.',
  ];

  const shuffled = [...completedOrderItems].sort(() => rnd() - 0.5);
  const commentTargets = shuffled.slice(0, Math.min(200, shuffled.length));
  const commentRows = commentTargets.map((it) => {
    const r = rnd();
    const rating = r < 0.72 ? 5 : r < 0.9 ? 4 : 3;
    const content = pick(COMMENTS);
    const d = Math.max(0, it.daysAgo - randInt(1, 3));
    return `(${it.productId},${it.userId},${it.orderId},${it.itemId},${rating},${q(content)},1,1,0,'product',${q(ts(d, randInt(9, 21)))},${q(ts(d, randInt(9, 21)))})`;
  });

  if (commentRows.length) {
    L.push(
      `INSERT INTO product_comments (product_id,user_id,order_id,order_item_id,rating,content,status,is_show,is_anonymous,comment_type,created_at,updated_at) VALUES\n` +
        commentRows.join(',\n') + ';'
    );
    L.push(`UPDATE order_items SET is_commented=1 WHERE id IN (${commentTargets.map((t) => t.itemId).join(',')});`);
  }

  // ---------- 收藏 60 条 ----------
  const favPairs = new Set();
  const favRows = [];
  while (favRows.length < 60) {
    const u = pick(users);
    const p = pick(products);
    const key = u.id + '-' + p.id;
    if (favPairs.has(key)) continue;
    favPairs.add(key);
    favRows.push(`(${u.id},${p.id},${q(ts(randInt(1, 90), randInt(9, 22)))},${q(ts(randInt(0, 1), randInt(9, 22)))})`);
  }
  L.push(`INSERT INTO user_collections (user_id,product_id,created_at,updated_at) VALUES\n${favRows.join(',\n')};`);

  // ---------- 下载记录 320 条 ----------
  const dlRows = [];
  for (let i = 0; i < 320; i++) {
    const it = pick(completedOrderItems);
    const d = Math.max(0, it.daysAgo - randInt(0, 2));
    dlRows.push(
      `(${it.userId},${q('demo' + it.userId)},${it.orderId},${q(it.orderNo)},${it.productId},${q(it.productName)},${q('pattern_' + it.productId + '.bmp')},262144,'203.0.113.10','Mozilla/5.0 (Windows NT 10.0; Win64; x64)','demo',${q(ts(d, randInt(9, 23)))})`
    );
  }
  L.push(
    `INSERT INTO download_logs (user_id,account,order_id,order_no,product_id,product_name,file_name,file_size,ip,ua,source,created_at) VALUES\n` +
      dlRows.join(',\n') + ';'
  );

  // ---------- 回写商品计数（注意 MySQL 不允许 SET 带表别名） ----------
  L.push(`UPDATE products SET sales = (SELECT IFNULL(SUM(oi.quantity),0) FROM order_items oi JOIN orders o ON o.id=oi.order_id WHERE oi.product_id=products.id AND o.status=3);`);
  L.push(`UPDATE products SET favorites = (SELECT COUNT(*) FROM user_collections c WHERE c.product_id=products.id);`);
  L.push(`UPDATE products SET views = sales * ${randInt(6, 12)} + ${randInt(20, 60)};`);

  // ---------- 自检 ----------
  L.push(`SELECT 'orders' t, COUNT(*) n FROM orders
UNION ALL SELECT 'order_items', COUNT(*) FROM order_items
UNION ALL SELECT 'comments', COUNT(*) FROM product_comments
UNION ALL SELECT 'collections', COUNT(*) FROM user_collections
UNION ALL SELECT 'downloads', COUNT(*) FROM download_logs
UNION ALL SELECT 'payments', COUNT(*) FROM payments
UNION ALL SELECT 'products_with_sales', COUNT(*) FROM products WHERE sales>0
UNION ALL SELECT 'orphan_items', COUNT(*) FROM order_items oi LEFT JOIN products p ON p.id=oi.product_id WHERE p.id IS NULL;`);

  L.push('COMMIT;');
  L.push('SET FOREIGN_KEY_CHECKS=1;');

  const sql = L.join('\n');
  const out = join(TMP, 'demo-seed.sql');
  writeFileSync(out, sql, 'utf8');

  console.log('--- build summary ---');
  console.log('orders      :', orderRows.length);
  console.log('order_items :', itemRows.length);
  console.log('order_logs  :', logRows.length);
  console.log('payments    :', payRows.length);
  console.log('comments    :', commentRows.length);
  console.log('favorites   :', favRows.length);
  console.log('downloads   :', dlRows.length);
  console.log('sql bytes   :', sql.length);
  console.log('output      :', out);
}

function prefixNo(no) {
  return no;
}

function check() {
  const p = join(TMP, 'demo-seed.sql');
  if (!existsSync(p)) throw new Error('尚未生成 SQL，先执行 --build');
  const sql = readFileSync(p, 'utf8');
  const problems = [];
  if (/\btenant_shop\b/.test(sql)) problems.push('SQL 中出现了 tenant_shop，越界');
  if (!/^SET NAMES utf8mb4;/m.test(sql)) problems.push('缺少 utf8mb4 声明');
  if (!/COMMIT;/.test(sql)) problems.push('缺少 COMMIT');
  if (/INSERT INTO products\b/i.test(sql)) problems.push('不应写入 products 表');
  const stmtCount = (sql.match(/;/g) || []).length;
  console.log('statements ≈', stmtCount, '| bytes', sql.length);
  if (problems.length) {
    console.log('FAIL:');
    problems.forEach((x) => console.log('  -', x));
    process.exit(1);
  }
  console.log('CHECK OK: 无越界写、编码与事务齐备');
}

const arg = process.argv[2];
if (arg === '--fetch') fetchData();
else if (arg === '--build') build();
else if (arg === '--check') check();
else console.log('用法: node seed-demo.mjs --fetch | --build | --check');
