<template>
  <div class="hp">
    <div class="pt-container">
      <div class="hp__head">
        <h1>使用帮助</h1>
        <p>买之前、买之后会遇到的常见问题，都在这儿。</p>
      </div>

      <div class="hp__wrap">
        <!-- 左分类 -->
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

        <!-- 右内容 -->
        <div class="main">
          <div class="search">
            <el-icon class="search__ic" :size="15"><Search /></el-icon>
            <input
              v-model="keyword"
              placeholder="搜索问题，例如：下载、导入 CAD、退款"
              @input="expanded = {}"
            />
            <button v-if="keyword" class="search__clear" @click="keyword = ''">清除</button>
          </div>

          <div v-if="!visible.length" class="nores">
            <el-icon :size="28"><QuestionFilled /></el-icon>
            <p>没找到相关问题，换个词试试，或直接联系客服。</p>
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
              <b>还是没解决？</b>
              <span>客服热线 0532-85501573 · 周一至周日 9:00–22:00</span>
            </div>
            <a class="cs__btn" href="tel:053285501573">打电话</a>
          </div>

          <p class="hp__note">
            商城经营主体：惠州市大亚湾福多多信息科技中心 · 鲁ICP备2025191415号-2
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

const categories = [
  { id: 'buy', name: '购买与下载' },
  { id: 'file', name: '文件与格式' },
  { id: 'pay', name: '付款与发票' },
  { id: 'license', name: '授权与版权' },
  { id: 'account', name: '账户与记录' },
]

const defaultQuestions = [
  { id: 1, category: 'buy', title: '怎么买一个花型？', answer: '在花型库挑中图案 → 点「立即购买」 → 填手机号或邮箱 + 自己设的密码 → 支付 → 支付成功页就能直接下载 BMP 原文件。这一单同时为你开通会员。' },
  { id: 2, category: 'buy', title: '要不要单独注册？', answer: '不用单独注册。下单时填手机号或邮箱 + 自己设的密码，就等于把账号开好了。账号只用于关联订单、找回文件，不会用于营销推送。' },
  { id: 3, category: 'buy', title: '付款后在哪里下载文件？', answer: '支付成功页就有一个「去下载图案」按钮，登录后也能在「我的图案」里下载。下载到的文件即为发货凭证，请自行保存。' },
  { id: 4, category: 'buy', title: '换电脑、换手机还能拿到文件吗？', answer: '能。付款后可在支付成功页或「订单下载」页下载 BMP 原件，文件请自行保存到电脑或网盘。账号里的购买记录长期保留，方便核对；文件丢失或损坏可联系客服处理。' },
  { id: 5, category: 'buy', title: '忘记订单号了怎么办？', answer: '用下单时的账号登录后，在「我的图案」或「我的订单」里能看到全部记录和订单号。也可以联系客服，提供手机号和大致下单时间帮你查。' },

  { id: 6, category: 'file', title: '文件是什么格式？能直接进机器吗？', answer: '是 BMP 原始位图，1 像素 = 1 针、1 行 = 1 转，可以直接导入 TLLOS 制版软件或其他支持 BMP 的提花 CAD，做分解、工艺、上机文件。我们交付的是未经压缩、未经缩放的原文件。' },
  { id: 7, category: 'file', title: '8 色 / 16 色 / 256 色怎么选？', answer: '8 色适合简洁几何与两色提花，色块干净、上机路数少；16 色适合中等层次；256 色适合渐变、仿照片类的细腻花型。详情页会标明每个图案的实际色数与位深。' },
  { id: 8, category: 'file', title: '花宽花高怎么对应我的机器？', answer: '详情页标的是「花宽 × 花高」针数。花宽要能被你的总针数整除才能整圈循环；除不尽时会留布边，需要你自己按机器调整。买之前建议先核对总针数。' },
  { id: 9, category: 'file', title: '图案是四方连续的吗？', answer: '是。所有图案都做了上下左右无缝衔接，可以直接横向纵向平铺拼版，接缝处不会出现断线。详情页有「循环平铺」预览，可以直接看拼接效果。' },
  { id: 10, category: 'file', title: '下载的文件打不开或导入报错？', answer: '先确认没有被浏览器改扩展名（应为 .bmp）。若文件确实损坏，联系客服提供订单号，会免费重新发送，不额外收费。' },

  { id: 11, category: 'pay', title: '支持哪些付款方式？', answer: '目前支持支付宝。部分账户可用余额支付。付款即时到账，到账后文件立刻可下载。' },
  { id: 12, category: 'pay', title: '能开发票吗？', answer: '可以。把订单号、发票抬头和税号发给客服，我们会开具电子发票并发送到你的邮箱或微信。' },
  { id: 13, category: 'pay', title: '买错了 / 不想要了能退款吗？', answer: '数字文件一旦交付即可被复制，因此付款并下载后不支持退款。未付款的订单可以直接取消。如果是因为文件损坏、内容与预览严重不符，联系我们核实后会退款或换款。' },

  { id: 14, category: 'license', title: '买来能用在自家生产吗？', answer: '可以。授权包含：用于自有工厂生产、打样、自有品牌产品。买一次即可长期使用该花型，不限产量。' },
  { id: 15, category: 'license', title: '可以转卖或分享给别人吗？', answer: '不可以。禁止转售、二次分发原文件，也禁止把图案收进素材库再授权给第三方。需要多人使用请各自购买，或联系客服谈批量授权。' },
  { id: 16, category: 'license', title: '图案是你们原创的吗？会不会有版权问题？', answer: '库内图案均由我们自己的制版流程生成与整理，可以放心用于生产。若你需要独家买断某个花型（下架不再售卖），可以联系客服单独谈。' },

  { id: 17, category: 'account', title: '怎么查看我买过哪些图案？', answer: '登录后进入「我的图案」，会按订单列出全部已购图案，每个都能直接下载。不登录时用「订单下载」页，凭账号 + 订单号查。' },
  { id: 18, category: 'account', title: '忘记密码了怎么办？', answer: '忘记密码请联系客服 0532-85501573 重置。建议下单时用邮箱并绑定手机号，找回更方便。' },
  { id: 19, category: 'account', title: '手机号换了，以前的订单还能取吗？', answer: '能，但需要人工核实。联系客服提供原手机号、订单号和支付凭证，核实后会把文件重新发给你。' },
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
  } catch (e) { /* 用内置 FAQ */ }
}

onMounted(fetchArticles)
</script>

<style scoped>
.hp { padding-bottom: 60px; }
.hp__head { padding: 26px 0 20px; }
.hp__head h1 { margin: 0 0 7px; font-size: 26px; font-weight: 800; letter-spacing: -.02em; }
.hp__head p { margin: 0; font-size: 13px; color: var(--pt-sub, #5c6068); }

.hp__wrap { display: grid; grid-template-columns: 190px minmax(0, 1fr); gap: 28px; align-items: start; }

/* 左栏 */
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

/* 搜索 */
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

/* 问答 */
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

/* 客服 */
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
