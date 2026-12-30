# 商品英文名（直译）生成

商城商品的英文名不是 AI 现场编的，而是**中文名逐段查词表直译**，可复现、可增量。

## 文件

- `dict-zh-en.json` — 中英词表（键=中文名的一个「·」片段，值=英文），当前 630 条
- `build-en-names.js` — 读 `names.tsv`（`id<TAB>中文名`），按「·」分段查表拼接，输出 `en.tsv`
- `gen-apply-sql.js` — 读 `en.tsv`，生成写库 SQL（同时写 `content_translations(en,name)` 与 `products.name_en`，含备份表与校验查询）

## 上新商品后怎么补英文名

```powershell
# 1. 导出在售商品名（服务器）
ssh root@YOUR_SERVER_IP 'mysql -utllos -p"***" tenant_shop --batch --raw -e "select id,name from products where status=1 and deleted_at is null order by id" > /tmp/names.tsv'
scp root@YOUR_SERVER_IP:/tmp/names.tsv .

# 2. 生成（缺词条会明确列出，不会静默留空）
node build-en-names.js

# 3. 生成写库 SQL 并在服务器执行
node gen-apply-sql.js
```

`build-en-names.js` 的两条硬规则：

1. 任何片段查不到词表 → 该件**不输出**并打印缺哪个词，绝不生成空名或半中半英；
2. 生成后做重名检查（同名会撞 SEO 标题），有重名会列出来。

## 约定

- 分隔符统一 ` · `，与中文名结构一一对应：`主名 · 形态 · 尺寸`
  （形态：正方形/方形=Square、竖长方=Portrait、横长方=Landscape、矩形=Rectangle、最小单元=Unit Cell）
- 尺寸原样保留（`220×300`），只补单位（英文页显示 `px`，中文页显示 `像素`）
- 专名走音译（方胜 Fang Sheng、宝相 Baoxiang、博古 Bogu、皴法 Cunfa），数学/算法名走标准英文术语（Truchet、Voronoi、Lissajous、Takagi、Chladni）
- 改词表后必须重跑，词表冲突（同键不同值）会直接抛错
