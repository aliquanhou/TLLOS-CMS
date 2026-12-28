# 花型 CAD 预览接口（对外接入说明）

**站点**：https://shop.tllos.com
**适用范围**：599 件在售提花花型，全部为 8bit 未压缩 BMP，1 像素 = 1 针
**鉴权**：公开只读，无需令牌，限流 120 次/分钟/IP

---

## 一、两个接口

### 1. 取花型元数据

```
GET https://shop.tllos.com/api/v1/patterns/{id}/meta
```

返回示例（1412 晶澜星图）：

```json
{
  "code": 200,
  "data": {
    "product_id": 1412,
    "name": "晶澜星图·方形·300×300",
    "width": 300,
    "height": 300,
    "bpp": 8,
    "compression": 0,
    "colors_used": 7,
    "palette": {"0":"#E8F2F3","1":"#B6DADD","2":"#8DC9D0","3":"#65BBC9","4":"#3CADC5","5":"#2B92AB","6":"#205A6F"},
    "bytes": 91078,
    "sha256": "b1e4865a…54a0",
    "cad_ready": true,
    "unit": "1 像素 = 1 针",
    "preview_bmp": "https://shop.tllos.com/api/v1/patterns/1412/preview.bmp",
    "preview_width": 314,
    "web_preview": "https://shop.tllos.com/images/patterns/gallery/p1412.jpg",
    "note": "预览件右侧含 14 像素品牌条…"
  }
}
```

字段含义：

| 字段 | 说明 |
|---|---|
| `width` × `height` | 花宽 × 花高，单位「针」。例：300×300 = 300 针宽、300 转高 |
| `colors_used` | 实际使用的色号数（全库平均 4.8，最多 8） |
| `palette` | 色号 → 十六进制颜色。键就是 BMP 调色板索引，即针法色号 |
| `cad_ready` | 是否可直接进 CAD（8bit 未压缩为 true） |
| `preview_bmp` | 预览件下载地址（带品牌条） |
| `preview_width` | 预览件宽度 = 原宽 + 14 |

### 2. 下载预览 BMP

```
GET https://shop.tllos.com/api/v1/patterns/{id}/preview.bmp
```

- `Content-Type: image/bmp`
- `Access-Control-Allow-Origin: *`（网页可直接 fetch/嵌入）
- 响应头带 `X-Pattern-Width` / `X-Pattern-Height` / `X-Original-Width`，不解析文件也能拿到尺寸
- 响应头带 `X-Original-Width`，便于前端标注

---

## 二、预览件与正式件的区别

| | 预览件 | 购买后原件 |
|---|---|---|
| 宽度 | 原宽 + 14（多一条品牌条） | 原宽 |
| 原图像素 | **完全一致，零改动** | — |
| 调色板 | 与原图完全一致（色号未变） | — |
| 能否直接上机 | **不能**（针数多 14） | 能 |
| 获取方式 | 公开，无需登录 | 需登录 + 已支付订单 |

品牌条是右侧 14 像素的棋盘格（取调色板最亮/最暗两色），左侧 2 像素为分隔。它不覆盖任何原图像素，只是把画布加宽。所以**在 CAD 里看到的图案与成品完全一致**，但针数对不上，无法直接拿去织。

---

## 三、在 CAD 里怎么用

1. 浏览器打开 `https://shop.tllos.com/api/v1/patterns/{id}/preview.bmp`，会直接下载 `preview_p{id}.bmp`
2. 打开针织 CAD（恒强、睿能、富怡等），`文件 → 导入 → BMP/意匠图`
3. 选刚下载的 BMP，CAD 会自动按调色板还原色号
4. 看到的是预览件（宽 = 原宽 + 14），确认花型后用「裁剪」去掉最右侧 14 列即可对比花样

> 说明：花型配色即针法语义。0–7 为成圈色号，8 = 集圈、9 = 浮线（按 WAC 规范）。本库在售花型以 0–7 为主，色号直接对应 CAD 调色板索引。

---

## 四、批量接入建议

- 列表用现成接口：`GET /api/v1/products?page=1&per_page=20`（含封面图、价格、分类）
- 逐件取元数据：`GET /api/v1/patterns/{id}/meta`
- 预览图直接 `<img src="https://shop.tllos.com/images/patterns/gallery/p{id}.jpg">`（JPG 缩略图，最省流量）
- 需要能进 CAD 的：用 `preview.bmp`
- 限流 120 次/分钟/IP，批量拉取建议加 200ms 间隔或本地缓存

---

## 五、已知边界

1. **预览件不能用于生产**，针数多 14；正式件需购买后从订单页下载。
2. **本库花型是意匠图，不是 2976 针上机文件**。宽度中位 288 针，最大 1152 针。若要上 2976 针机器，需在 CAD 里按周期展开或按机器针数重排。
3. 目录里另有 76 个 24 位真彩 BMP 和 2 个 RLE 压缩 BMP（历史遗留，不挂商品），不在接口范围内。
4. 预览接口只服务 `pattern_files` 表内的 599 件在售商品；草稿商品同样可取（状态不影响预览），下架商品需另行处理。

---

*文档对应实现：`core/modules/mall/Product/Controllers/PatternPreviewController.php`，2026-12-28*
