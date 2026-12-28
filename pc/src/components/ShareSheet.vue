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

          <div class="ss-link">
            <span class="ss-url">{{ shareUrl }}</span>
            <button class="ss-copy" type="button" @click="copyAgain">{{ t('share.copy') }}</button>
          </div>

          <div class="ss-foot">{{ t('share.hint') }}</div>
        </div>
    </div>

    <div v-if="toast" class="ss-toast">{{ toast }}</div>
  </Teleport>
</template>

<script setup>
import { computed, ref, watch } from 'vue'
import { useI18n } from 'vue-i18n'
import { shortPattern, shortCategory, shortHome } from '@/utils/shortlink'
import { priceText } from '@/utils/pattern'

const props = defineProps({
  modelValue: { type: Boolean, default: false },
  product: { type: Object, default: null },
  categoryId: { type: [Number, String], default: '' },
})
const emit = defineEmits(['update:modelValue'])

const { t } = useI18n()
const copied = ref(false)
const toast = ref('')

const shareUrl = computed(() => {
  if (props.product && props.product.id) return shortPattern(props.product.id)
  if (props.categoryId) return shortCategory(props.categoryId)
  return shortHome()
})

const shareText = computed(() => {
  const p = props.product
  if (!p) return `${t('share.brand')} ${shareUrl.value}`
  const s = p.specs || {}
  const bits = []
  if (s.width && s.height) bits.push(`${s.width}×${s.height}`)
  if (s.colors) bits.push(`${s.colors}${t('share.colorUnit')}`)
  if (s.bits) bits.push(`${s.bits}bit BMP`)
  const line2 = bits.length ? `${bits.join(' · ')} · ¥${priceText(p.price)}` : `¥${priceText(p.price)}`
  return `${p.name}\n${line2}\n${shareUrl.value}`
})

const channels = computed(() => [
  {
    key: 'wechat', name: t('share.wechat'), bg: '#07C160',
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
    key: 'moments', name: t('share.moments'), bg: '#2BA843',
    svg: `<svg viewBox="0 0 32 32" width="30" height="30" fill="none">
      <circle cx="16" cy="16" r="9.2" stroke="#fff" stroke-width="3.4" stroke-dasharray="5.6 4.2" stroke-linecap="round"/>
    </svg>`,
  },
  {
    key: 'qq', name: 'QQ', bg: '#12B7F5',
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
    key: 'qzone', name: t('share.qzone'), bg: '#FFB400',
    svg: `<svg viewBox="0 0 32 32" width="30" height="30">
      <path d="M16 6.6l3.1 6.3 6.9 1-5 4.9 1.2 6.9-6.2-3.3-6.2 3.3 1.2-6.9-5-4.9 6.9-1z" fill="#fff"/>
    </svg>`,
  },
])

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
  toastTimer = setTimeout(() => { toast.value = '' }, 1800)
}

async function doCopy() {
  const ok = await copyText(shareText.value)
  copied.value = ok
  return ok
}

async function pick(ch) {
  const ok = await doCopy()
  const label = ch.key === 'wechat' || ch.key === 'moments' ? '微信'
    : ch.key === 'qq' ? 'QQ' : 'QQ空间'
  showToast(ok ? t('share.toastPaste', { app: label }) : t('share.toastFail'))
}

async function copyAgain() {
  const ok = await doCopy()
  showToast(ok ? t('share.toastCopied') : t('share.toastFail'))
}

function close() {
  emit('update:modelValue', false)
}

watch(() => props.modelValue, (v) => {
  if (v) {
    copied.value = false
    doCopy()
  }
})
</script>

<style scoped>
/* 遮罩与面板包在一层里：只跑一个过渡，关掉就一定从 DOM 移除，
   不会像两层 v-if 那样留下 opacity:0 的全屏元素挡住整页点击。 */
.ss-wrap {
  position: fixed; inset: 0; z-index: 3000;
  background: rgba(0, 0, 0, .42);
  display: flex; align-items: flex-end; justify-content: center;
}
.ss-panel {
  width: 100%; max-width: 460px;
  background: #fff;
  border-radius: 18px 18px 0 0;
  padding: 16px 16px calc(14px + env(safe-area-inset-bottom, 0px));
  box-shadow: 0 -8px 32px rgba(0, 0, 0, .14);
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
  display: grid; grid-template-columns: repeat(4, 1fr);
  gap: 4px;
}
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

.ss-link {
  margin-top: 16px;
  display: flex; align-items: center; gap: 10px;
  background: #f6f6f4; border-radius: 10px;
  padding: 9px 10px 9px 12px;
}
.ss-url {
  flex: 1; min-width: 0;
  font-size: 12px; color: #6a6a66;
  font-family: ui-monospace, Menlo, Consolas, monospace;
  white-space: nowrap; overflow: hidden; text-overflow: ellipsis;
}
.ss-copy {
  flex: 0 0 auto;
  border: 0; border-radius: 7px;
  background: #1f7a5c; color: #fff;
  font-size: 12px; font-weight: 600;
  padding: 6px 12px; cursor: pointer;
}
.ss-copy:active { opacity: .82; }

.ss-foot {
  margin-top: 12px;
  font-size: 11.5px; line-height: 1.5; color: #9a9a96;
}

.ss-toast {
  position: fixed; z-index: 3010;
  left: 50%; bottom: 190px; transform: translateX(-50%);
  background: rgba(24, 24, 24, .9); color: #fff;
  font-size: 13px; padding: 9px 16px; border-radius: 8px;
  white-space: nowrap;
}

/* 只用进场动画，不做离场：动画跑在 wrapper 的基础样式上，
   没有 <transition> 就不会因为后台标签动画暂停而卡住元素，
   关闭时 DOM 立刻移除，绝不会留一层透明遮罩挡住整页。 */
.ss-wrap {
  animation: ssMaskIn .18s ease;
}
.ss-panel {
  animation: ssPanelUp .26s cubic-bezier(.32, .72, 0, 1);
}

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
