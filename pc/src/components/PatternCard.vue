<template>
  <router-link :to="'/pattern/' + product.id" class="pt-card" :style="{ '--ar': ratio }">
    <div class="pt-card__thumb">
      <img :src="img" :alt="product.name" loading="eager" decoding="async" @error="onErr" />
      <span class="pt-card__no pt-mono" v-if="no">{{ no }}</span>
      <span class="pt-card__flag" v-if="product.is_new">NEW</span>
      <div class="pt-card__hover">
        <span class="pt-card__hover-btn">{{ $t('product.viewPattern') }}</span>
      </div>
    </div>
    <div class="pt-card__body">
      <div class="pt-card__name">{{ product.name }}</div>
      <div class="pt-card__meta">
        <span class="pt-card__spec pt-mono">{{ spec }}</span>
        <span class="pt-price"><i>{{ sym }}</i>{{ price }}</span>
      </div>
      <div class="pt-card__sold" v-if="sold > 0">{{ $t('product.downloadedTimes', { n: sold }) }}</div>
    </div>
  </router-link>
</template>

<script setup>
import { computed, ref } from 'vue'
import { thumbUrl, imageUrl, patternNo, shortSpec, priceText, currencySymbol } from '@/utils/pattern'

const props = defineProps({
  product: { type: Object, required: true },
})

// 图片三级降级：缩略图 → 原图 → 占位图。
// 缩略图是异步生成的派生文件，新上架花型可能还没生成，
// 直接置占位图会让整屏卡片看起来全部破图，所以先退回原图。
const stage = ref(0)
const img = computed(() => {
  if (stage.value >= 2) return '/placeholder.svg'
  return stage.value === 1 ? imageUrl(props.product) : thumbUrl(props.product)
})
const onErr = () => { stage.value += 1 }
const no = computed(() => patternNo(props.product.name))
const spec = computed(() => shortSpec(props.product.specs))
const price = computed(() => priceText(props.product.price))
const sym = computed(() => currencySymbol())
const sold = computed(() => Number(props.product?.sales) || 0)

// 花型图是四方连续图案，裁掉哪一块都能接上，所以卡片不必为原图画幅让步：
// 比例只保留“窗口友好”的错落区间（3:4 ~ 4:3），图片 cover 铺满即可，不会出现长条空卡。
const ratio = computed(() => {
  const w = Number(props.product?.specs?.width) || 0
  const h = Number(props.product?.specs?.height) || 0
  if (w > 0 && h > 0) {
    const r = w / h
    return (Math.min(Math.max(r, 0.75), 1.34)).toFixed(4)
  }
  return '1'
})
</script>

<style scoped>
.pt-card {
  display: flex;
  flex-direction: column;
  background: var(--pt-card);
  border: 1px solid var(--pt-line);
  border-radius: var(--pt-r-md);
  overflow: hidden;
  text-decoration: none;
  color: inherit;
  width: 100%;
  break-inside: avoid;
  transition: transform .18s ease, box-shadow .18s ease, border-color .18s ease;
}
.pt-card:hover {
  transform: translateY(-3px);
  border-color: var(--pt-line-strong);
  box-shadow: var(--pt-shadow);
}

/* 图片铺满，不留白边 */
.pt-card__thumb {
  position: relative;
  width: 100%;
  aspect-ratio: var(--ar, 1);
  overflow: hidden;
  background: #fff;
}
.pt-card__thumb img {
  display: block;
  width: 100%;
  height: 100%;
  object-fit: cover;
  transition: transform .35s cubic-bezier(.2, .7, .3, 1);
}
.pt-card:hover .pt-card__thumb img { transform: scale(1.05); }

.pt-card__no {
  position: absolute;
  top: 8px;
  left: 8px;
  font-size: 11px;
  font-weight: 700;
  color: var(--pt-text);
  background: rgba(255, 255, 255, .92);
  border-radius: 6px;
  padding: 2px 7px;
  backdrop-filter: blur(4px);
  box-shadow: 0 1px 3px rgba(16, 20, 26, .12);
}
.pt-card__flag {
  position: absolute;
  top: 8px;
  right: 8px;
  font-size: 10px;
  font-weight: 800;
  letter-spacing: .06em;
  color: #fff;
  background: var(--pt-accent);
  border-radius: 4px;
  padding: 2px 6px;
}
.pt-card__hover {
  position: absolute;
  inset: 0;
  display: flex;
  align-items: center;
  justify-content: center;
  background: rgba(14, 17, 22, .34);
  opacity: 0;
  transition: opacity .2s ease;
}
.pt-card__hover-btn {
  font-size: 12.5px;
  color: #fff;
  letter-spacing: .04em;
  border: 1px solid rgba(255, 255, 255, .75);
  background: rgba(14, 17, 22, .28);
  border-radius: 999px;
  padding: 6px 16px;
  backdrop-filter: blur(2px);
}
.pt-card:hover .pt-card__hover { opacity: 1; }

.pt-card__body { padding: 9px 11px 11px; display: flex; flex-direction: column; gap: 6px; }
.pt-card__name {
  font-size: 13px;
  font-weight: 600;
  line-height: 1.35;
  color: var(--pt-text);
  white-space: nowrap;
  overflow: hidden;
  text-overflow: ellipsis;
}
.pt-card__meta {
  display: flex;
  align-items: center;
  justify-content: space-between;
  gap: 8px;
}
.pt-card__spec { font-size: 10.5px; color: var(--pt-muted); white-space: nowrap; overflow: hidden; }
.pt-card__meta .pt-price { font-size: 15px; }
.pt-card__sold {
  font-size: 10.5px;
  color: var(--pt-muted);
  letter-spacing: .01em;
  display: flex;
  align-items: center;
  gap: 4px;
}
.pt-card__sold::before {
  content: '';
  width: 5px;
  height: 5px;
  border-radius: 50%;
  background: var(--pt-accent, #0d9e73);
  opacity: .75;
}
</style>
