<template>
  <div class="ab">
    <div class="pt-container">
      <!-- hero -->
      <section class="ab__hero">
        <div class="ab__herotxt">
          <span class="ab__eyebrow">ABOUT TLLOS</span>
          <h1>{{ locale === 'en' ? 'We sell patterns — and we build the software behind them.' : '卖花型的，也是做制版软件的。' }}</h1>
          <p>
            {{ locale === 'en' ? 'TLLOS Pattern Library is a digital store for jacquard knit patterns: every item is a machine-ready BMP original,' : 'TLLOS 花型库是针织提花图案的数字商店：库里每一款都是可直接上机的 BMP 原文件，' }}
            {{ locale === 'en' ? '1 pixel = 1 needle, never cropped, rescaled or compressed.' : '1 像素 = 1 针，不裁切、不缩放、不压缩。' }}
          </p>
        </div>
        <div class="ab__stats">
          <div class="ab__stat"><b>{{ stats.total || '—' }}</b><span>patterns in stock</span></div>
          <div class="ab__stat"><b>{{ stats.min_price ? money(stats.min_price) : '—' }}</b><span>flat price</span></div>
          <div class="ab__stat"><b>0</b><span>sign-up steps</span></div>
        </div>
      </section>

      
      <section class="ab__sec">
        <h2>What we do</h2>
        <div class="ab__cols">
          <div class="col">
            <b>Patterning software</b>
            <p>
              {{ locale === 'en' ? 'TLLOS jacquard software serves circular knitting machines: pattern design, separation, process calculation and machine-file generation.' : 'TLLOS 提花制版软件服务于针织大圆机，做花型设计、分解、工艺计算与上机文件生成。' }}
              {{ locale === 'en' ? 'Library patterns come from the same pipeline — import and keep editing, no re-conversion.' : '花型库里的图案与软件同源，导入即可继续编辑，不需要二次转换。' }}
            </p>
          </div>
          <div class="col">
            <b>Pattern library</b>
            <p>
              {{ locale === 'en' ? 'Verified, full-repeat jacquard patterns curated into a library and sold per design; the price shown at checkout is final.' : '把经过验证、可整圈循环的提花图案整理成库，按款售卖，成交价以下单页显示为准。' }}
              {{ locale === 'en' ? 'Every design lists width x height in needles, colours and bit depth, so you can judge machine fit before buying.' : '每款都标注花宽 × 花高针数、色数、位深，买之前就能判断能不能上你的机器。' }}
            </p>
          </div>
          <div class="col">
            <b>After-sales</b>
            <p>
              {{ locale === 'en' ? 'CAD import issues, repeat mismatches or damaged files — just contact us.' : '导入 CAD 有问题、机器循环对不上、文件损坏，都可以直接找我们。' }}
              {{ locale === 'en' ? 'File problems are re-sent free of charge.' : '文件问题免费重发，不需要重复付费。' }}
            </p>
          </div>
        </div>
      </section>

      
      <section class="ab__sec">
        <h2>What is inside</h2>
        <ul class="ab__list">
          <li><b>Geometry & symmetry</b><em>{{ locale === 'en' ? 'Stripes, diamonds, dots and knit structures for everyday solid jacquard' : '条纹、菱格、波点、编织骨架，适合日常素色提花' }}</em></li>
          <li><b>Ethnic & folk</b><em>{{ locale === 'en' ? 'Meanders, octagrams and scrolling vines for home textiles and apparel' : '回纹、八角纹、缠枝，适合家居与服饰布' }}</em></li>
          <li><b>Floral & botanical</b><em>{{ locale === 'en' ? 'Abstract blooms and foliage for womenswear fabrics' : '抽象花型与枝叶，适合女装面料' }}</em></li>
          <li><b>Gradient & texture</b><em>{{ locale === 'en' ? 'Multi-colour transitions and noise textures — 256 colours render finer detail' : '多色过渡与噪点肌理，256 色表现更细腻' }}</em></li>
        </ul>
        <p class="ab__note">
          {{ locale === 'en' ? 'All patterns are four-way repeat and tile seamlessly in both directions; the detail page offers a repeat preview so you can see the join before buying.' : '所有图案均为四方连续，可直接横向纵向平铺拼版；详情页提供「循环平铺」预览，拼接效果看得到再买。' }}
        </p>
      </section>

      
      <section class="ab__sec">
        <h2>Licence & limits</h2>
        <div class="ab__lic">
          <div class="lic lic--ok">
            <b>Allowed</b>
            <span>{{ locale === 'en' ? 'Production and sampling in your own mill' : '自有工厂生产、打样' }}</span>
            <span>{{ locale === 'en' ? 'Use in your own brand products' : '用于自有品牌产品' }}</span>
            <span>{{ locale === 'en' ? 'Perpetual use, unlimited output' : '长期使用，不限产量' }}</span>
          </div>
          <div class="lic lic--no">
            <b>Not allowed</b>
            <span>{{ locale === 'en' ? 'Reselling the original file' : '转售原文件' }}</span>
            <span>{{ locale === 'en' ? 'Redistributing to third parties' : '二次分发给第三方' }}</span>
            <span>{{ locale === 'en' ? 'Adding to a clip-art library and re-licensing' : '收进素材库再授权' }}</span>
          </div>
        </div>
      </section>

      
      <section class="ab__sec">
        <h2>{{ $t('home.contactUs') }}</h2>
        <div class="ab__contact">
          <div class="ct"><span>Hotline</span><b>0532-85501573</b></div>
          <div class="ct"><span>Email</span><b>service@tllos.com</b></div>
          <div class="ct"><span>Hours</span><b>Mon-Sun 9:00-22:00 (CST)</b></div>
          <div class="ct"><span>Operated by</span><b>Fuduoduo Information Technology Center, Daya Bay, Huizhou</b></div>
        </div>
        <p class="ab__addr">{{ locale === 'en' ? 'Daya Bay, Huizhou, Guangdong, China · ICP 2025191415-2' : '广东省惠州市大亚湾 · 鲁ICP备2025191415号-2' }}</p>
      </section>

      <div v-if="articleContent" class="ab__article" v-html="articleContent"></div>
    </div>
  </div>
</template>

<script setup>
import { ref, onMounted } from 'vue'
import request from '@/utils/request'
import { money } from '@/utils/pattern'
import { useI18n } from 'vue-i18n'
const { t, locale } = useI18n()

const articleContent = ref('')
const stats = ref({ total: 0, min_price: null })

const fetchStats = async () => {
  try {
    const res = await request({ url: '/patterns/stats', method: 'get' })
    const d = res.data || {}
    stats.value = { total: Number(d.total || 0), min_price: d.min_price ?? null }
  } catch (e) {  }
}

const fetchArticle = async () => {
  try {
    const res = await request({ url: '/articles', method: 'get', params: { category: 'about', limit: 1 } })
    const list = res.data?.list || res.data || []
    if (Array.isArray(list) && list.length) {
      articleContent.value = list[0].content || list[0].description || ''
    }
  } catch (e) {  }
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
