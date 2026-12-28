// 真瀑布流指令 v-masonry
// 为什么不用 CSS column-count：多列布局是"先填满第一列再填第二列"，
// 商品会整列堆在左边，阅读顺序变成竖着走，与"最新/热销"的横扫期望相反。
// 这里用 grid + span：按行从左到右铺，每张卡片按自身高度占若干行，
// 高度不同的卡片自然错落，顺序仍是数据顺序。
const ROW = 8 // 与 CSS 的 grid-auto-rows 保持一致
const GAP = 16 // 卡片之间期望的最小留白

function spanFor(h) {
  return Math.max(1, Math.ceil((h + GAP) / ROW))
}

function relayout(el) {
  if (!el || !el.children) return
  for (const child of el.children) {
    const h = child.getBoundingClientRect().height
    if (!h) continue
    const span = spanFor(h)
    if (child.dataset.masonSpan !== String(span)) {
      child.style.gridRowEnd = 'span ' + span
      child.dataset.masonSpan = String(span)
    }
  }
}

function onImgLoad(e) {
  const host = e.target && e.target.closest ? e.target.closest('[data-masonry]') : null
  if (host) relayout(host)
}

export const masonry = {
  mounted(el) {
    el.setAttribute('data-masonry', '')
    const ro = new ResizeObserver(() => relayout(el))
    // 容器本身列数变化也要重排
    ro.observe(el)
    for (const child of Array.from(el.children)) ro.observe(child)
    el.__masonRO = ro
    el.addEventListener('load', onImgLoad, true)
    relayout(el)
    // 首屏图片解码完成后再校一次，避免占位高度导致错位
    requestAnimationFrame(() => relayout(el))
  },
  updated(el) {
    const ro = el.__masonRO
    if (ro) {
      const known = new Set(Array.from(el.children).map((c) => c))
      for (const child of known) ro.observe(child)
    }
    relayout(el)
    requestAnimationFrame(() => relayout(el))
  },
  unmounted(el) {
    if (el.__masonRO) el.__masonRO.disconnect()
    el.removeEventListener('load', onImgLoad, true)
  },
}

export default masonry
