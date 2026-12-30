<template>
  <Teleport to="body">
    <div v-if="modelValue" class="ss-wrap" @click.self="close">
      <div class="ss-panel" role="dialog" aria-modal="true">
        <div class="ss-head">
          <span class="ss-title">{{ copied ? t('share.copied') : t('share.title') }}</span>
          <button class="ss-x" type="button" :aria-label="t('share.close')" @click="close">
            <svg viewBox="0 0 24 24" width="15" height="15"><path d="M6 6l12 12M18 6L6 18" stroke="currentColor" stroke-width="2.1" stroke-linecap="round"/></svg>
          </button>
        </div>

        <!-- 对方看到的预览卡：链接一贴出去，聊天窗口里展开就是这张图 -->
        <div v-if="cardImageUrl" class="ss-card" @click="openCard">
          <img :src="cardImageUrl" alt="" loading="lazy" decoding="async" />
          <div class="ss-card-meta">
            <i class="ss-tag">{{ t('share.cardTag') }}</i>
            <span class="ss-card-tip">{{ t('share.cardTip') }}</span>
          </div>
        </div>

        <div class="ss-row">
          <button
            v-for="ch in channels"
            :key="ch.key"
            class="ss-ch"
            type="button"
            @click="pick(ch)"
          >
            <span class="ss-ico" :style="{ background: ch.bg }">
              <span class="ss-svg" v-html="ch.svg"></span>
            </span>
            <span class="ss-name">{{ ch.name }}</span>
          </button>
        </div>

        <div class="ss-box">
          <div class="ss-line">
            <div class="ss-line-body">
              <i class="ss-tag">{{ t('share.tagLink') }}</i>
              <span class="ss-url">{{ shareUrl }}</span>
            </div>
            <button class="ss-act ss-act--solid" type="button" @click="copyLink">{{ t('share.copyLink') }}</button>
          </div>

          <div class="ss-line">
            <div class="ss-line-body">
              <i class="ss-tag">{{ t('share.tagText') }}</i>
              <span class="ss-preview">{{ textPreview }}</span>
            </div>
            <button class="ss-act" type="button" @click="copyRich">{{ t('share.copyText') }}</button>
          </div>
        </div>

        <div class="ss-foot" :class="{ 'is-ok': !!toast }">{{ toast || t('share.hint') }}</div>
      </div>
    </div>
  </Teleport>
</template>

<script setup>
import { computed, ref, watch } from 'vue'
import { useI18n } from 'vue-i18n'
import { shortPattern, shortCategory, shortHome } from '@/utils/shortlink'
import { money, imageUrl } from '@/utils/pattern'

const props = defineProps({
  modelValue: { type: Boolean, default: false },
  product: { type: Object, default: null },
  categoryId: { type: [Number, String], default: '' },
})
const emit = defineEmits(['update:modelValue'])

const { t, locale } = useI18n()
const copied = ref(false)
const toast = ref('')

const shareUrl = computed(() => {
  if (props.product && props.product.id) return shortPattern(props.product.id)
  if (props.categoryId) return shortCategory(props.categoryId)
  return shortHome()
})

/** 短链后面挂 /card 就是对方看到的 1200×630 预览图（只有花型详情有） */
const cardImageUrl = computed(() => {
  if (!props.product || !props.product.id) return ''
  return shortPattern(props.product.id).replace(/\/$/, '') + '/card'
})

function openCard() {
  if (cardImageUrl.value) window.open(cardImageUrl.value, '_blank', 'noopener,noreferrer')
}

/** 规格串：252×252 · 5色 · 8bit BMP */
const specLine = computed(() => {
  const s = props.product?.specs || {}
  const parts = []
  if (s.width && s.height) parts.push(`${s.width}×${s.height}`)
  if (s.colors) parts.push(`${s.colors}${t('share.colorUnit')}`)
  if (s.bits) parts.push(`${s.bits}bit BMP`)
  return parts.join(' · ')
})

/** 灰行里预览的那一小段，让人知道「文案」里有什么 */
const textPreview = computed(() => {
  const p = props.product
  if (!p) return t('share.brand')
  return [p.name, specLine.value, money(p.price)].filter(Boolean).join(' · ')
})

/** 发给人的完整文案：名 + 规格 + 一句卖点 + 价格 + 单独一行链接 */
const shareText = computed(() => {
  const p = props.product
  if (!p) return `${t('share.brand')} ${shareUrl.value}`
  const l2 = [t('share.lineFile'), specLine.value].filter(Boolean).join(' · ')
  const l3 = t('share.linePrice', { price: money(p.price) })
  return [p.name, l2, l3, shareUrl.value].filter(Boolean).join('\n')
})

/** 中文界面：微信、朋友圈、QQ、QQ空间（都没有可用的网页分享链接，走系统分享或复制） */
const zhChannels = computed(() => [
  {
    key: 'wechat', name: t('share.wechat'), bg: '#07C160', link: '',
    svg: `<svg viewBox="0 0 32 32" width="30" height="30" fill="#fff">
      <ellipse cx="12.4" cy="12.6" rx="8.6" ry="7.2"/>
      <ellipse cx="21.2" cy="19.4" rx="6.8" ry="5.6"/>
      <circle cx="9.4" cy="11" r="1.25" fill="#07C160"/>
      <circle cx="15.4" cy="11" r="1.25" fill="#07C160"/>
      <circle cx="19" cy="18.4" r="1.05" fill="#07C160"/>
      <circle cx="23.6" cy="18.4" r="1.05" fill="#07C160"/>
    </svg>`,
  },
  {
    key: 'moments', name: t('share.moments'), bg: '#2BA843', link: '',
    svg: `<svg viewBox="0 0 32 32" width="30" height="30" fill="none">
      <circle cx="16" cy="16" r="9.2" stroke="#fff" stroke-width="3.4" stroke-dasharray="5.6 4.2" stroke-linecap="round"/>
    </svg>`,
  },
  {
    key: 'qq', name: 'QQ', bg: '#12B7F5', link: '',
    svg: `<svg viewBox="0 0 32 32" width="30" height="30">
      <ellipse cx="16" cy="17.6" rx="7.6" ry="9.2" fill="#fff"/>
      <ellipse cx="12.9" cy="13.4" rx="1.5" ry="1.9" fill="#12B7F5"/>
      <ellipse cx="19.1" cy="13.4" rx="1.5" ry="1.9" fill="#12B7F5"/>
      <path d="M13.4 22.4c1.4 1.5 3.8 1.5 5.2 0" stroke="#12B7F5" stroke-width="1.5" stroke-linecap="round" fill="none"/>
      <path d="M11.2 9.4l2.6-3.2 2.3 2.7z" fill="#fff"/>
      <path d="M20.8 9.4l-2.6-3.2-2.3 2.7z" fill="#fff"/>
    </svg>`,
  },
  {
    key: 'qzone', name: t('share.qzone'), bg: '#FFB400', link: '',
    svg: `<svg viewBox="0 0 32 32" width="30" height="30">
      <path d="M16 6.6l3.1 6.3 6.9 1-5 4.9 1.2 6.9-6.2-3.3-6.2 3.3 1.2-6.9-5-4.9 6.9-1z" fill="#fff"/>
    </svg>`,
  },
])

/**
 * 海外界面：WhatsApp / Telegram / X / Facebook / Pinterest。
 * 每个都有官方网页分享地址，点一下直接唤起对应 App（桌面端开对应网站）。
 * Pinterest 需要图，正好吃掉花型封面——图案类目在 Pinterest 是精准流量来源。
 */
const worldChannels = computed(() => {
  const u = shareUrl.value
  const txt = shareText.value
  const img = props.product ? imageUrl(props.product) : ''

  return [
    {
      key: 'whatsapp', name: 'WhatsApp', bg: '#25D366',
      link: `https://wa.me/?text=${encodeURIComponent(txt)}`,
      svg: `<svg viewBox="0 0 32 32" width="30" height="30" fill="#fff">
        <path d="M16 6.2a9.6 9.6 0 0 0-8.2 14.5L6.4 26l5.5-1.3A9.6 9.6 0 1 0 4.1-18.5z"/>
        <circle cx="12.6" cy="15.4" r="1.5" opacity=".55" fill="#25D366"/>
        <circle cx="19.4" cy="15.4" r="1.5" opacity=".55" fill="#25D366"/>
      </svg>`,
    },
    {
      key: 'telegram', name: 'Telegram', bg: '#229ED9',
      link: `https://t.me/share/url?url=${encodeURIComponent(u)}&text=${encodeURIComponent(`${props.product?.name || t('share.brand')} · ${specLine.value}`)}`,
      svg: `<svg viewBox="0 0 32 32" width="30" height="30" fill="#fff">
        <path d="M7.6 15.6l15.2-6.1c.7-.25 1.35.2 1.1.95l-2.6 12.1c-.2.85-.95 1.1-1.7.6l-4.5-3.3-2.3 2.2c-.35.35-.9.2-.95-.3l-.4-3.8 9.6-4.2z"/>
      </svg>`,
    },
    {
      key: 'x', name: 'X', bg: '#111111',
      link: `https://twitter.com/intent/tweet?url=${encodeURIComponent(u)}&text=${encodeURIComponent(`${props.product?.name || t('share.brand')} · ${specLine.value}`)}`,
      svg: `<svg viewBox="0 0 32 32" width="28" height="28" fill="none">
        <path d="M8.5 9l15 14M23.5 9l-15 14" stroke="#fff" stroke-width="2.6" stroke-linecap="round"/>
      </svg>`,
    },
    {
      key: 'facebook', name: 'Facebook', bg: '#1877F2',
      link: `https://www.facebook.com/sharer/sharer.php?u=${encodeURIComponent(u)}`,
      svg: `<svg viewBox="0 0 32 32" width="30" height="30">
        <path d="M18.6 27V17h3.2l.5-4h-3.7V10.6c0-1.1.3-1.9 2-1.9H23V5.3c-.4-.05-1.7-.2-3.2-.2-3.2 0-5.2 1.9-5.2 5.4V13H11v4h3.3v10z" fill="#fff" transform="translate(0 -1)"/>
      </svg>`,
    },
    {
      key: 'pinterest', name: 'Pinterest', bg: '#E60023',
      link: `https://pinterest.com/pin/create/button/?url=${encodeURIComponent(u)}&media=${encodeURIComponent(img)}&description=${encodeURIComponent(`${props.product?.name || t('share.brand')} · ${specLine.value}`)}`,
      svg: `<svg viewBox="0 0 32 32" width="30" height="30">
        <text x="16" y="24" text-anchor="middle" font-size="21" font-weight="700" fill="#fff" font-family="Georgia, 'Times New Roman', serif">P</text>
      </svg>`,
    },
  ]
})

const channels = computed(() => (String(locale.value || 'zh').startsWith('zh') ? zhChannels.value : worldChannels.value))

async function copyText(text) {
  try {
    if (navigator.clipboard && window.isSecureContext) {
      await navigator.clipboard.writeText(text)
      return true
    }
  } catch (e) { /* 退到 execCommand */ }
  try {
    const ta = document.createElement('textarea')
    ta.value = text
    ta.setAttribute('readonly', '')
    ta.style.cssText = 'position:fixed;top:0;left:0;opacity:0;pointer-events:none'
    document.body.appendChild(ta)
    ta.select()
    ta.setSelectionRange(0, text.length)
    const ok = document.execCommand('copy')
    document.body.removeChild(ta)
    return ok
  } catch (e) {
    return false
  }
}

let toastTimer = null
function showToast(msg) {
  toast.value = msg
  clearTimeout(toastTimer)
  toastTimer = setTimeout(() => { toast.value = '' }, 2000)
}

/** 只复制地址：要粘到浏览器地址栏，纯链接才不用手挑 */
async function copyLink() {
  const ok = await copyText(shareUrl.value)
  copied.value = ok
  showToast(ok ? t('share.toastLink') : t('share.toastFail'))
}

/** 复制整段文案：要发微信 / QQ，带名字规格才有说服力 */
async function copyRich() {
  const ok = await copyText(shareText.value)
  copied.value = ok
  showToast(ok ? t('share.toastText') : t('share.toastFail'))
}

/** 微信内置浏览器：没有 navigator.share，JS 也调不起转发面板，只能引导右上角 */
const inWeChat = /MicroMessenger/i.test(navigator.userAgent || '')
/** 只有移动端浏览器才值得走系统分享面板；桌面端的 share 弹的是系统「共享」，用途不对 */
const isMobile = /Android|iPhone|iPad|iPod|Mobile|HarmonyOS/i.test(navigator.userAgent || '')
const canNativeShare = !inWeChat && isMobile && typeof navigator !== 'undefined' && typeof navigator.share === 'function'

const shareTitle = computed(() => props.product?.name || t('share.brand'))

/**
 * 带图分享：能带文件的浏览器（Android Chrome / iOS Safari 15+）直接把 1200×630
 * 预览图塞进系统面板，对方在 WhatsApp / Telegram 里收到的就是这张图；
 * 不支持就返回 false，退回纯文字 + 链接。
 */
async function shareWithCardImage() {
  if (!cardImageUrl.value || typeof navigator.canShare !== 'function') return false
  try {
    const res = await fetch(cardImageUrl.value)
    if (!res.ok) return false
    const blob = await res.blob()
    const file = new File([blob], `tllos-pattern-${props.product?.id || 'share'}.jpg`, {
      type: blob.type || 'image/jpeg',
    })
    if (!navigator.canShare({ files: [file] })) return false
    await navigator.share({ files: [file], text: shareText.value, url: shareUrl.value })
    return true
  } catch (e) {
    if (e && e.name === 'AbortError') throw e
    return false
  }
}

/** 点渠道图标 = 真跳转：有官方网页分享地址的直接唤起对应 App，没有的走系统分享面板 */
async function pick(ch) {
  // 1) WhatsApp / Telegram / X / Facebook / Pinterest：直达该平台
  if (ch && ch.link) {
    const win = window.open(ch.link, '_blank', 'noopener,noreferrer')
    if (!win) {
      // 被拦截（部分浏览器把非用户手势跳转挡掉）→ 退回复制
      const ok = await copyRich()
      showToast(ok ? t('share.toastText') : t('share.toastFail'))
    }
    return
  }

  // 2) 微信内：JS 调不起转发面板，只能引导右上角
  if (inWeChat) {
    const ok = await copyRich()
    showToast(ok ? t('share.toastWechat') : t('share.toastFail'))
    return
  }

  // 3) 微信 / 朋友圈 / QQ 在普通浏览器里：交给系统分享面板挑 App（优先带图）
  if (canNativeShare) {
    try {
      if (await shareWithCardImage()) {
        showToast(t('share.toastShared'))
        return
      }
    } catch (e) {
      if (e && e.name === 'AbortError') return
    }
    try {
      await navigator.share({ title: shareTitle.value, text: shareText.value, url: shareUrl.value })
      showToast(t('share.toastShared'))
      return
    } catch (e) {
      if (e && e.name === 'AbortError') return
    }
  }

  // 4) 兜底：复制
  const ok = await copyRich()
  showToast(ok ? t('share.toastText') : t('share.toastFail'))
}

function close() {
  emit('update:modelValue', false)
}

watch(() => props.modelValue, (v) => {
  if (v) {
    copied.value = false
    copyRich()
  }
})
</script>

<style scoped>
/* 只用进场动画，不做离场：动画跑在 wrapper 的基础样式上，
   没有 <transition> 就不会因为后台标签动画暂停而卡住元素，
   关闭时 DOM 立刻移除，绝不会留一层透明遮罩挡住整页。 */
.ss-wrap {
  position: fixed; inset: 0; z-index: 3000;
  background: rgba(0, 0, 0, .42);
  display: flex; align-items: flex-end; justify-content: center;
  animation: ssMaskIn .18s ease;
}
.ss-panel {
  width: 100%; max-width: 460px;
  background: #fff;
  border-radius: 18px 18px 0 0;
  padding: 16px 16px calc(14px + env(safe-area-inset-bottom, 0px));
  box-shadow: 0 -8px 32px rgba(0, 0, 0, .14);
  animation: ssPanelUp .26s cubic-bezier(.32, .72, 0, 1);
}
.ss-head {
  display: flex; align-items: center; justify-content: space-between;
  margin-bottom: 18px;
}
.ss-title {
  font-size: 15px; font-weight: 600; color: #1a1a1a; letter-spacing: -.2px;
}
.ss-x {
  width: 30px; height: 30px; flex: 0 0 30px;
  display: grid; place-items: center;
  border: 0; border-radius: 50%;
  background: #f2f2f2; color: #6b6b6b;
  cursor: pointer; transition: background .15s;
}
.ss-x:hover { background: #e8e8e8; }

.ss-row {
  display: grid; grid-template-columns: repeat(auto-fit, minmax(56px, 1fr));
  gap: 4px;
}

/* 预览卡缩略图：这一行就是「链接贴出去以后对方看到什么」 */
.ss-card {
  display: flex; align-items: center; gap: 12px;
  margin-bottom: 14px; padding: 10px;
  border-radius: 12px;
  background: #f6f6f4;
  cursor: zoom-in;
}
.ss-card img {
  flex: 0 0 96px; width: 96px; height: 50px;
  object-fit: cover; border-radius: 8px; background: #12141a;
}
.ss-card-meta { flex: 1; min-width: 0; }
.ss-card-meta .ss-tag { margin-bottom: 3px; }
.ss-card-tip { display: block; font-size: 12px; line-height: 1.5; color: #3a3a36; }
.ss-ch {
  display: flex; flex-direction: column; align-items: center; gap: 9px;
  padding: 4px 0 2px; border: 0; background: transparent; cursor: pointer;
}
.ss-ico {
  width: 52px; height: 52px; border-radius: 50%;
  display: grid; place-items: center;
  transition: transform .16s ease, box-shadow .16s ease;
}
.ss-ch:hover .ss-ico { transform: translateY(-2px); box-shadow: 0 6px 16px rgba(0, 0, 0, .14); }
.ss-ch:active .ss-ico { transform: scale(.94); }
.ss-svg { display: block; line-height: 0; }
.ss-name { font-size: 12px; color: #4a4a4a; }

/* 两条可复制的：纯链接 / 整段文案，分开摆，用途一眼能看懂 */
.ss-box {
  margin-top: 14px;
  background: #f6f6f4;
  border-radius: 12px;
  overflow: hidden;
}
.ss-line {
  display: flex; align-items: center; gap: 10px;
  padding: 10px 10px 10px 12px;
}
.ss-line + .ss-line { border-top: 1px solid #ecece8; }
.ss-line-body { flex: 1; min-width: 0; }
.ss-tag {
  display: block; font-size: 10.5px; font-style: normal;
  color: #9a9a96; margin-bottom: 2px;
}
.ss-url, .ss-preview {
  display: block;
  font-size: 12.5px; color: #2b2b2b;
  white-space: nowrap; overflow: hidden; text-overflow: ellipsis;
}
.ss-url { font-family: ui-monospace, Menlo, Consolas, monospace; color: #1f7a5c; }
.ss-preview { font-size: 12px; color: #6a6a66; }
.ss-act {
  flex: 0 0 auto;
  border: 1px solid #dcdcd6; border-radius: 8px;
  background: #fff; color: #3a3a36;
  font-size: 12px; font-weight: 600;
  padding: 7px 11px; cursor: pointer;
  transition: background .15s, border-color .15s;
}
.ss-act:hover { background: #f2f2ee; }
.ss-act--solid {
  background: #1f7a5c; border-color: #1f7a5c; color: #fff;
}
.ss-act--solid:hover { background: #1a6b50; }

.ss-foot {
  margin-top: 12px; min-height: 34px;
  font-size: 11.5px; line-height: 1.55; color: #9a9a96;
  transition: color .15s ease;
}
.ss-foot.is-ok { color: #0a8f4d; font-weight: 600; }

@keyframes ssMaskIn { from { opacity: 0 } to { opacity: 1 } }
@keyframes ssPanelUp {
  from { transform: translateY(var(--ss-from, 100%)) }
  to { transform: translateY(0) }
}

@media (min-width: 780px) {
  .ss-wrap { align-items: flex-end; padding-bottom: 24px; }
  .ss-panel { border-radius: 18px; max-width: 420px; --ss-from: 18px; }
}
</style>
