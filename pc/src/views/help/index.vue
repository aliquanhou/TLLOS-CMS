<template>
  <div class="hp">
    <div class="pt-container">
      <div class="hp__head">
        <h1>Help center</h1>
        <p>{{ locale === 'en' ? 'Answers to the questions that come up before and after purchase.' : '买之前、买之后会遇到的常见问题，都在这儿。' }}</p>
      </div>

      <div class="hp__wrap">
        
        <aside class="side">
          <button
            v-for="c in categories"
            :key="c.id"
            class="side__item"
            :class="{ on: activeCategory === c.id }"
            @click="selectCategory(c.id)"
          >
            {{ c.name }}
            <span class="side__count">{{ countOf(c.id) }}</span>
          </button>
        </aside>

        
        <div class="main">
          <div class="search">
            <el-icon class="search__ic" :size="15"><Search /></el-icon>
            <input
              v-model="keyword"
              placeholder="{{ locale === 'en' ? 'Search, e.g. download, CAD import, refund' : '搜索问题，例如：下载、导入 CAD、退款' }}"
              @input="expanded = {}"
            />
            <button v-if="keyword" class="search__clear" @click="keyword = ''">Clear</button>
          </div>

          <div v-if="!visible.length" class="nores">
            <el-icon :size="28"><QuestionFilled /></el-icon>
            <p>{{ locale === 'en' ? 'No matching question — try another keyword or contact support.' : '没找到相关问题，换个词试试，或直接联系客服。' }}</p>
          </div>

          <div v-else class="list">
            <div
              v-for="q in visible"
              :key="q.id"
              class="qa"
              :class="{ open: expanded[q.id] }"
            >
              <button class="qa__q" @click="toggle(q.id)">
                <span class="qa__idx pt-mono">{{ String(q.id).padStart(2, '0') }}</span>
                <span class="qa__text">{{ q.title }}</span>
                <el-icon class="qa__arrow" :size="13"><ArrowDown /></el-icon>
              </button>
              <div class="qa__a" v-show="expanded[q.id]">{{ q.answer }}</div>
            </div>
          </div>

          <div class="cs">
            <div class="cs__body">
              <b>Still stuck?</b>
              <span>{{ locale === 'en' ? 'Hotline +86 532 8550 1573 · Mon-Sun 9:00-22:00 (CST)' : '客服热线 0532-85501573 · 周一至周日 9:00–22:00' }}</span>
            </div>
            <a class="cs__btn" href="tel:053285501573">Call us</a>
          </div>

          <p class="hp__note">
            {{ locale === 'en' ? 'Operated by Fuduoduo Information Technology Center, Daya Bay, Huizhou · ICP 2025191415-2' : '商城经营主体：惠州市大亚湾福多多信息科技中心 · 鲁ICP备2025191415号-2' }}
          </p>
        </div>
      </div>
    </div>
  </div>
</template>

<script setup>
import { ref, computed, onMounted } from 'vue'
import { Search, QuestionFilled, ArrowDown } from '@element-plus/icons-vue'
import request from '@/utils/request'
import { useI18n } from 'vue-i18n'
const { t, locale } = useI18n()

const categories = [
  { id: 'buy', name: locale.value === 'en' ? 'Buying & downloads' : '购买与下载' },
  { id: 'file', name: locale.value === 'en' ? 'Files & formats' : '文件与格式' },
  { id: 'pay', name: locale.value === 'en' ? 'Payment & invoices' : '付款与发票' },
  { id: 'license', name: locale.value === 'en' ? 'Licence & copyright' : '授权与版权' },
  { id: 'account', name: locale.value === 'en' ? 'Account & records' : '账户与记录' },
]

const defaultQuestions = [
  { id: 1, category: 'buy', title: locale.value === 'en' ? 'How do I buy a pattern?' : '怎么买一个花型？', answer: locale.value === 'en' ? 'Pick a design in the library, click Buy now, enter your email or phone plus a password you choose, pay, then download the BMP original on the success page. The same order opens your membership.' : '在花型库挑中图案 → 点「立即购买」 → 填手机号或邮箱 + 自己设的密码 → 支付 → 支付成功页就能直接下载 BMP 原文件。这一单同时为你开通会员。' },
  { id: 2, category: 'buy', title: locale.value === 'en' ? 'Do I need to register separately?' : '要不要单独注册？', answer: locale.value === 'en' ? 'No. Entering an email or phone and a password at checkout creates your account. It is used only to link orders and recover files — never for marketing.' : '不用单独注册。下单时填手机号或邮箱 + 自己设的密码，就等于把账号开好了。账号只用于关联订单、找回文件，不会用于营销推送。' },
  { id: 3, category: 'buy', title: locale.value === 'en' ? 'Where do I download after paying?' : '付款后在哪里下载文件？', answer: locale.value === 'en' ? 'The success page has a Download patterns button; after logging in you can also download from My patterns. The downloaded file is your delivery proof — save it yourself.' : '支付成功页就有一个「去下载图案」按钮，登录后也能在「我的图案」里下载。下载到的文件即为发货凭证，请自行保存。' },
  { id: 4, category: 'buy', title: locale.value === 'en' ? 'Can I still get the files on another computer or phone?' : '换电脑、换手机还能拿到文件吗？', answer: locale.value === 'en' ? 'Yes. Download from the success page or the Order download page after payment and keep the file on your computer or cloud drive. Purchase records stay in your account; if a file is lost or damaged, contact support.' : '能。付款后可在支付成功页或「订单下载」页下载 BMP 原件，文件请自行保存到电脑或网盘。账号里的购买记录长期保留，方便核对；文件丢失或损坏可联系客服处理。' },
  { id: 5, category: 'buy', title: locale.value === 'en' ? 'What if I forget the order number?' : '忘记订单号了怎么办？', answer: locale.value === 'en' ? 'Log in with the account used at checkout to see all records and order numbers under My patterns or My orders. You can also contact support with your phone number and approximate order time.' : '用下单时的账号登录后，在「我的图案」或「我的订单」里能看到全部记录和订单号。也可以联系客服，提供手机号和大致下单时间帮你查。' },

  { id: 6, category: 'file', title: locale.value === 'en' ? 'What format is the file? Can it go straight to the machine?' : '文件是什么格式？能直接进机器吗？', answer: locale.value === 'en' ? 'It is a raw BMP bitmap: 1 pixel = 1 needle, 1 row = 1 revolution. Import it into TLLOS software or any BMP-capable jacquard CAD for separation, process planning and machine files. Files are delivered uncompressed and unscaled.' : '是 BMP 原始位图，1 像素 = 1 针、1 行 = 1 转，可以直接导入 TLLOS 制版软件或其他支持 BMP 的提花 CAD，做分解、工艺、上机文件。我们交付的是未经压缩、未经缩放的原文件。' },
  { id: 7, category: 'file', title: locale.value === 'en' ? 'How do I choose 8 / 16 / 256 colours?' : '8 色 / 16 色 / 256 色怎么选？', answer: locale.value === 'en' ? '8 colours suit clean geometry and two-colour jacquard with fewer machine feeds; 16 colours suit mid-range shading; 256 colours suit gradients and photo-like detail. The detail page states the actual colour count and bit depth.' : '8 色适合简洁几何与两色提花，色块干净、上机路数少；16 色适合中等层次；256 色适合渐变、仿照片类的细腻花型。详情页会标明每个图案的实际色数与位深。' },
  { id: 8, category: 'file', title: locale.value === 'en' ? 'How do pattern width and height fit my machine?' : '花宽花高怎么对应我的机器？', answer: locale.value === 'en' ? 'The detail page lists width x height in needles. The width must divide your total needle count for a full repeat; otherwise an edge remains and you adjust it to your machine. Check your needle count before buying.' : '详情页标的是「花宽 × 花高」针数。花宽要能被你的总针数整除才能整圈循环；除不尽时会留布边，需要你自己按机器调整。买之前建议先核对总针数。' },
  { id: 9, category: 'file', title: locale.value === 'en' ? 'Is the pattern a four-way repeat?' : '图案是四方连续的吗？', answer: locale.value === 'en' ? 'Yes. Every pattern joins seamlessly in all directions and tiles horizontally and vertically without broken lines. The detail page includes a repeat preview.' : '是。所有图案都做了上下左右无缝衔接，可以直接横向纵向平铺拼版，接缝处不会出现断线。详情页有「循环平铺」预览，可以直接看拼接效果。' },
  { id: 10, category: 'file', title: locale.value === 'en' ? 'The downloaded file will not open or fails to import?' : '下载的文件打不开或导入报错？', answer: locale.value === 'en' ? 'First check the browser did not rename the extension (it should be .bmp). If the file is truly damaged, contact support with the order number and we resend it free.' : '先确认没有被浏览器改扩展名（应为 .bmp）。若文件确实损坏，联系客服提供订单号，会免费重新发送，不额外收费。' },

  { id: 11, category: 'pay', title: locale.value === 'en' ? 'Which payment methods are supported?' : '支持哪些付款方式？', answer: locale.value === 'en' ? 'Alipay today, plus balance payment for some accounts. Files unlock immediately after payment.' : '目前支持支付宝。部分账户可用余额支付。付款即时到账，到账后文件立刻可下载。' },
  { id: 12, category: 'pay', title: locale.value === 'en' ? 'Can I get an invoice?' : '能开发票吗？', answer: locale.value === 'en' ? 'Yes. Send the order number, invoice title and tax ID to support and we issue an e-invoice to your email or WeChat.' : '可以。把订单号、发票抬头和税号发给客服，我们会开具电子发票并发送到你的邮箱或微信。' },
  { id: 13, category: 'pay', title: locale.value === 'en' ? 'Can I get a refund if I picked the wrong one?' : '买错了 / 不想要了能退款吗？', answer: locale.value === 'en' ? 'Digital files can be copied once delivered, so paid and downloaded orders are non-refundable. Unpaid orders can be cancelled. If a file is damaged or materially differs from the preview, we verify and refund or exchange.' : '数字文件一旦交付即可被复制，因此付款并下载后不支持退款。未付款的订单可以直接取消。如果是因为文件损坏、内容与预览严重不符，联系我们核实后会退款或换款。' },

  { id: 14, category: 'license', title: locale.value === 'en' ? 'Can I use it in my own production?' : '买来能用在自家生产吗？', answer: locale.value === 'en' ? 'Yes. The licence covers production and sampling in your own mill and use in your own brand products, perpetually and without output limits.' : '可以。授权包含：用于自有工厂生产、打样、自有品牌产品。买一次即可长期使用该花型，不限产量。' },
  { id: 15, category: 'license', title: locale.value === 'en' ? 'Can I resell or share it with others?' : '可以转卖或分享给别人吗？', answer: locale.value === 'en' ? 'No. Reselling, redistributing, or adding patterns to a library and re-licensing them is prohibited. For multiple users, buy separately or ask about a bulk licence.' : '不可以。禁止转售、二次分发原文件，也禁止把图案收进素材库再授权给第三方。需要多人使用请各自购买，或联系客服谈批量授权。' },
  { id: 16, category: 'license', title: locale.value === 'en' ? 'Are the patterns original? Any copyright risk?' : '图案是你们原创的吗？会不会有版权问题？', answer: locale.value === 'en' ? 'All library patterns are generated and curated in our own patterning workflow and are safe for production. Exclusive buy-out (removed from sale) is available on request.' : '库内图案均由我们自己的制版流程生成与整理，可以放心用于生产。若你需要独家买断某个花型（下架不再售卖），可以联系客服单独谈。' },

  { id: 17, category: 'account', title: locale.value === 'en' ? 'How do I see what I have bought?' : '怎么查看我买过哪些图案？', answer: locale.value === 'en' ? 'Log in and open My patterns to see every purchased design listed by order, each downloadable. Without logging in, use the Order download page with your account and order number.' : '登录后进入「我的图案」，会按订单列出全部已购图案，每个都能直接下载。不登录时用「订单下载」页，凭账号 + 订单号查。' },
  { id: 18, category: 'account', title: locale.value === 'en' ? 'What if I forget my password?' : '忘记密码了怎么办？', answer: locale.value === 'en' ? 'Contact support at +86 532 8550 1573 to reset it. Using an email and linking a phone number at checkout makes recovery easier.' : '忘记密码请联系客服 0532-85501573 重置。建议下单时用邮箱并绑定手机号，找回更方便。' },
  { id: 19, category: 'account', title: locale.value === 'en' ? 'I changed my phone number — can I still get old orders?' : '手机号换了，以前的订单还能取吗？', answer: locale.value === 'en' ? 'Yes, but it needs manual verification. Contact support with the old number, order number and payment proof; after verification we resend the files.' : '能，但需要人工核实。联系客服提供原手机号、订单号和支付凭证，核实后会把文件重新发给你。' },
]

const activeCategory = ref('buy')
const keyword = ref('')
const expanded = ref({})
const allQuestions = ref(defaultQuestions.map((q) => ({ ...q })))

const countOf = (id) => allQuestions.value.filter((q) => q.category === id).length

const visible = computed(() => {
  const kw = keyword.value.trim()
  if (kw) {
    return allQuestions.value.filter(
      (q) => q.title.includes(kw) || q.answer.includes(kw)
    )
  }
  return allQuestions.value.filter((q) => q.category === activeCategory.value)
})

const selectCategory = (id) => {
  activeCategory.value = id
  keyword.value = ''
  expanded.value = {}
}

const toggle = (id) => {
  expanded.value = { ...expanded.value, [id]: !expanded.value[id] }
}

const fetchArticles = async () => {
  try {
    const res = await request({ url: '/articles', method: 'get', params: { category: 'help', limit: 50 } })
    const list = res.data?.list || res.data || []
    if (Array.isArray(list) && list.length) {
      allQuestions.value = list.map((item, i) => ({
        id: i + 1,
        category: item.category || 'buy',
        title: item.title || item.name || '',
        answer: item.content || item.description || item.summary || '',
      }))
    }
  } catch (e) {  }
}

onMounted(fetchArticles)
</script>

<style scoped>
.hp { padding-bottom: 60px; }
.hp__head { padding: 26px 0 20px; }
.hp__head h1 { margin: 0 0 7px; font-size: 26px; font-weight: 800; letter-spacing: -.02em; }
.hp__head p { margin: 0; font-size: 13px; color: var(--pt-sub, #5c6068); }

.hp__wrap { display: grid; grid-template-columns: 190px minmax(0, 1fr); gap: 28px; align-items: start; }


.side { position: sticky; top: 84px; display: flex; flex-direction: column; gap: 2px; }
.side__item {
  display: flex; align-items: center; justify-content: space-between; gap: 8px;
  padding: 10px 12px; border: 0; border-radius: 9px;
  background: transparent; cursor: pointer; text-align: left;
  font-size: 13px; color: var(--pt-sub, #5c6068); transition: .15s;
}
.side__item:hover { background: #fff; color: var(--pt-text, #1a1d24); }
.side__item.on {
  background: #fff; color: var(--pt-text, #1a1d24); font-weight: 600;
  box-shadow: inset 2px 0 0 var(--pt-accent, #0f9d75);
}
.side__count { font-size: 11px; color: var(--pt-muted, #9a978f); font-variant-numeric: tabular-nums; }


.search {
  display: flex; align-items: center; gap: 9px;
  height: 44px; padding: 0 14px; margin-bottom: 16px;
  background: #fff; border: 1px solid var(--pt-line, #e8e5dd);
  border-radius: 10px;
}
.search:focus-within { border-color: var(--pt-accent, #0f9d75); }
.search__ic { color: var(--pt-muted, #9a978f); flex-shrink: 0; }
.search input {
  flex: 1; border: 0; outline: 0; background: transparent;
  font-size: 13px; color: var(--pt-text, #1a1d24);
}
.search__clear {
  border: 0; background: none; cursor: pointer;
  font-size: 11.5px; color: var(--pt-muted, #9a978f);
}


.list {
  background: #fff; border: 1px solid var(--pt-line, #e8e5dd);
  border-radius: var(--pt-r-md, 12px); overflow: hidden;
}
.qa { border-bottom: 1px solid var(--pt-line, #e8e5dd); }
.qa:last-child { border-bottom: 0; }
.qa__q {
  width: 100%; display: flex; align-items: center; gap: 10px;
  padding: 14px 18px; border: 0; background: none;
  cursor: pointer; text-align: left;
}
.qa__q:hover { background: #fcfcfb; }
.qa__idx { font-size: 11px; color: var(--pt-muted, #9a978f); flex-shrink: 0; }
.qa__text {
  flex: 1; font-size: 13.5px; font-weight: 600; color: var(--pt-text, #1a1d24);
}
.qa__arrow { color: var(--pt-muted, #9a978f); transition: transform .2s; flex-shrink: 0; }
.qa.open .qa__arrow { transform: rotate(180deg); }
.qa__a {
  padding: 0 18px 16px 49px;
  font-size: 12.5px; line-height: 1.95; color: var(--pt-sub, #5c6068);
}

.nores {
  display: flex; flex-direction: column; align-items: center; gap: 8px;
  padding: 48px 20px; background: #fff;
  border: 1px solid var(--pt-line, #e8e5dd); border-radius: var(--pt-r-md, 12px);
  color: var(--pt-muted, #9a978f);
}
.nores p { margin: 0; font-size: 12.5px; }


.cs {
  display: flex; align-items: center; justify-content: space-between; gap: 16px;
  margin-top: 16px; padding: 16px 18px;
  background: var(--pt-ink, #101319); color: #fff;
  border-radius: var(--pt-r-md, 12px);
}
.cs__body { display: flex; flex-direction: column; gap: 4px; min-width: 0; }
.cs__body b { font-size: 13.5px; font-weight: 700; }
.cs__body span { font-size: 11.5px; color: rgba(255, 255, 255, .6); }
.cs__btn {
  flex-shrink: 0; padding: 8px 18px; border-radius: 999px;
  background: #fff; color: var(--pt-ink, #101319);
  font-size: 12.5px; font-weight: 700; text-decoration: none;
}

.hp__note {
  margin: 18px 0 0; font-size: 11px; color: var(--pt-muted, #9a978f); text-align: center;
}

@media (max-width: 820px) {
  .hp__head { padding: 16px 0 14px; }
  .hp__head h1 { font-size: 21px; }
  .hp__wrap { grid-template-columns: 1fr; gap: 14px; }
  .side {
    position: static; flex-direction: row; overflow-x: auto;
    gap: 8px; padding-bottom: 4px;
  }
  .side__item {
    flex-shrink: 0; border: 1px solid var(--pt-line, #e8e5dd);
    border-radius: 999px; padding: 7px 14px; background: #fff;
  }
  .side__item.on { box-shadow: none; background: var(--pt-ink, #101319); color: #fff; border-color: var(--pt-ink, #101319); }
  .side__item.on .side__count { color: rgba(255,255,255,.6); }
  .qa__q { padding: 13px 14px; }
  .qa__a { padding: 0 14px 14px 38px; font-size: 12px; }
  .cs { flex-direction: column; align-items: stretch; }
  .cs__btn { text-align: center; }
}
</style>
