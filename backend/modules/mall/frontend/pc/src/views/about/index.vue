<template>
  <div class="ab">
    <div class="pt-container">
      <!-- hero -->
      <section class="ab__hero">
        <div class="ab__herotxt">
          <span class="ab__eyebrow">ABOUT TLLOS</span>
          <h1>卖花型的，<br />也是做制版软件的。</h1>
          <p>
            TLLOS 花型库是针织提花图案的数字商店：库里每一款都是可直接上机的 BMP 原文件，
            1 像素 = 1 针，不裁切、不缩放、不压缩。
          </p>
        </div>
        <div class="ab__stats">
          <div class="ab__stat"><b>{{ stats.total || '—' }}</b><span>款在库图案</span></div>
          <div class="ab__stat"><b>¥{{ stats.min_price ?? '—' }}</b><span>统一单价</span></div>
          <div class="ab__stat"><b>0</b><span>注册步骤</span></div>
        </div>
      </section>

      <!-- 我们做什么 -->
      <section class="ab__sec">
        <h2>我们做什么</h2>
        <div class="ab__cols">
          <div class="col">
            <b>制版软件</b>
            <p>
              TLLOS 提花制版软件服务于针织大圆机，做花型设计、分解、工艺计算与上机文件生成。
              花型库里的图案与软件同源，导入即可继续编辑，不需要二次转换。
            </p>
          </div>
          <div class="col">
            <b>花型库</b>
            <p>
              把经过验证、可整圈循环的提花图案整理成库，按款售卖，成交价以下单页显示为准。
              每款都标注花宽 × 花高针数、色数、位深，买之前就能判断能不能上你的机器。
            </p>
          </div>
          <div class="col">
            <b>售后支持</b>
            <p>
              导入 CAD 有问题、机器循环对不上、文件损坏，都可以直接找我们。
              文件问题免费重发，不需要重复付费。
            </p>
          </div>
        </div>
      </section>

      <!-- 库里有什么 -->
      <section class="ab__sec">
        <h2>库里有什么</h2>
        <ul class="ab__list">
          <li><b>几何与对称</b><em>条纹、菱格、波点、编织骨架，适合日常素色提花</em></li>
          <li><b>民族与民俗</b><em>回纹、八角纹、缠枝，适合家居与服饰布</em></li>
          <li><b>花卉与植物</b><em>抽象花型与枝叶，适合女装面料</em></li>
          <li><b>渐变与肌理</b><em>多色过渡与噪点肌理，256 色表现更细腻</em></li>
        </ul>
        <p class="ab__note">
          所有图案均为四方连续，可直接横向纵向平铺拼版；详情页提供「循环平铺」预览，拼接效果看得到再买。
        </p>
      </section>

      <!-- 授权 -->
      <section class="ab__sec">
        <h2>授权与边界</h2>
        <div class="ab__lic">
          <div class="lic lic--ok">
            <b>可以</b>
            <span>自有工厂生产、打样</span>
            <span>用于自有品牌产品</span>
            <span>长期使用，不限产量</span>
          </div>
          <div class="lic lic--no">
            <b>不可以</b>
            <span>转售原文件</span>
            <span>二次分发给第三方</span>
            <span>收进素材库再授权</span>
          </div>
        </div>
      </section>

      <!-- 联系 -->
      <section class="ab__sec">
        <h2>联系我们</h2>
        <div class="ab__contact">
          <div class="ct"><span>客服热线</span><b>0532-85501573</b></div>
          <div class="ct"><span>电子邮箱</span><b>service@tllos.com</b></div>
          <div class="ct"><span>工作时间</span><b>周一至周日 9:00–22:00</b></div>
          <div class="ct"><span>运营主体</span><b>惠州市大亚湾福多多信息科技中心</b></div>
        </div>
        <p class="ab__addr">广东省惠州市大亚湾 · 鲁ICP备2025191415号-2</p>
      </section>

      <div v-if="articleContent" class="ab__article" v-html="articleContent"></div>
    </div>
  </div>
</template>

<script setup>
import { ref, onMounted } from 'vue'
import request from '@/utils/request'

const articleContent = ref('')
const stats = ref({ total: 0, min_price: null })

const fetchStats = async () => {
  try {
    const res = await request({ url: '/patterns/stats', method: 'get' })
    const d = res.data || {}
    stats.value = { total: Number(d.total || 0), min_price: d.min_price ?? null }
  } catch (e) { /* 取不到就不显示假数字 */ }
}

const fetchArticle = async () => {
  try {
    const res = await request({ url: '/articles', method: 'get', params: { category: 'about', limit: 1 } })
    const list = res.data?.list || res.data || []
    if (Array.isArray(list) && list.length) {
      articleContent.value = list[0].content || list[0].description || ''
    }
  } catch (e) { /* 无文章则用内置内容 */ }
}

onMounted(() => {
  fetchArticle()
  fetchStats()
})
</script>

<style scoped>
.ab { padding-bottom: 60px; }

/* hero */
.ab__hero {
  display: grid; grid-template-columns: 1.4fr 1fr; gap: 32px;
  align-items: end;
  margin-top: 18px; padding: 34px 32px;
  background: var(--pt-ink, #101319); color: #fff;
  border-radius: var(--pt-r-lg, 18px);
}
.ab__eyebrow {
  display: inline-block; margin-bottom: 14px;
  font-size: 10.5px; letter-spacing: .18em; color: rgba(255, 255, 255, .45);
}
.ab__herotxt h1 {
  margin: 0 0 14px; font-size: 34px; line-height: 1.3;
  font-weight: 800; letter-spacing: -.03em;
}
.ab__herotxt p {
  margin: 0; font-size: 13px; line-height: 1.85;
  color: rgba(255, 255, 255, .62); max-width: 480px;
}
.ab__stats { display: flex; gap: 26px; justify-content: flex-end; }
.ab__stat { display: flex; flex-direction: column; gap: 4px; }
.ab__stat b { font-size: 30px; font-weight: 800; letter-spacing: -.02em; }
.ab__stat span { font-size: 11px; color: rgba(255, 255, 255, .45); }

/* 段落 */
.ab__sec { margin-top: 28px; }
.ab__sec h2 {
  margin: 0 0 16px; font-size: 17px; font-weight: 800; letter-spacing: -.01em;
  padding-bottom: 12px; border-bottom: 1px solid var(--pt-line, #e8e5dd);
}
.ab__cols { display: grid; grid-template-columns: repeat(3, 1fr); gap: 16px; }
.col {
  background: #fff; border: 1px solid var(--pt-line, #e8e5dd);
  border-radius: var(--pt-r-md, 12px); padding: 18px;
}
.col b { display: block; font-size: 13.5px; font-weight: 700; margin-bottom: 8px; }
.col p { margin: 0; font-size: 12.5px; line-height: 1.9; color: var(--pt-sub, #5c6068); }

.ab__list { list-style: none; margin: 0; padding: 0; display: grid; grid-template-columns: repeat(2, 1fr); gap: 12px; }
.ab__list li {
  background: #fff; border: 1px solid var(--pt-line, #e8e5dd);
  border-radius: var(--pt-r-md, 12px); padding: 15px 17px;
  display: flex; flex-direction: column; gap: 5px;
}
.ab__list b { font-size: 13px; font-weight: 700; color: var(--pt-text, #1a1d24); }
.ab__list em { font-style: normal; font-size: 12px; line-height: 1.7; color: var(--pt-muted, #9a978f); }
.ab__note { margin: 12px 0 0; font-size: 12px; line-height: 1.8; color: var(--pt-muted, #9a978f); }

/* 授权 */
.ab__lic { display: grid; grid-template-columns: repeat(2, 1fr); gap: 14px; }
.lic {
  display: flex; flex-direction: column; gap: 8px;
  border-radius: var(--pt-r-md, 12px); padding: 18px;
  border: 1px solid var(--pt-line, #e8e5dd); background: #fff;
}
.lic b { font-size: 12px; letter-spacing: .06em; }
.lic span { font-size: 12.5px; color: var(--pt-sub, #5c6068); }
.lic--ok { background: var(--pt-accent-soft, #e6f6f0); border-color: #cbeade; }
.lic--ok b { color: var(--pt-accent-dark, #0b7a5b); }
.lic--no { background: #fdf3f2; border-color: #f3d9d6; }
.lic--no b { color: var(--pt-price, #e0463a); }

/* 联系 */
.ab__contact { display: grid; grid-template-columns: repeat(2, 1fr); gap: 12px; }
.ct {
  display: flex; flex-direction: column; gap: 4px;
  background: #fff; border: 1px solid var(--pt-line, #e8e5dd);
  border-radius: var(--pt-r-md, 12px); padding: 14px 16px;
}
.ct span { font-size: 11px; color: var(--pt-muted, #9a978f); }
.ct b { font-size: 13.5px; font-weight: 700; color: var(--pt-text, #1a1d24); }
.ab__addr { margin: 14px 0 0; font-size: 11px; color: var(--pt-muted, #9a978f); }

.ab__article {
  margin-top: 28px; padding: 22px;
  background: #fff; border: 1px solid var(--pt-line, #e8e5dd);
  border-radius: var(--pt-r-md, 12px);
  font-size: 13px; line-height: 1.9; color: var(--pt-sub, #5c6068);
}
.ab__article :deep(img) { max-width: 100%; border-radius: 8px; }
.ab__article :deep(h1),
.ab__article :deep(h2),
.ab__article :deep(h3) { font-size: 15px; color: var(--pt-text, #1a1d24); margin: 18px 0 10px; }

@media (max-width: 820px) {
  .ab__hero { grid-template-columns: 1fr; gap: 22px; padding: 24px 20px; }
  .ab__herotxt h1 { font-size: 25px; }
  .ab__stats { justify-content: flex-start; gap: 22px; }
  .ab__stat b { font-size: 24px; }
  .ab__cols { grid-template-columns: 1fr; }
  .ab__list { grid-template-columns: 1fr; }
  .ab__lic { grid-template-columns: 1fr; }
  .ab__contact { grid-template-columns: 1fr; }
  .ab__sec { margin-top: 22px; }
}
</style>
