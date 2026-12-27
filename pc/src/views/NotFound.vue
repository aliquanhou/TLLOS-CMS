<template>
  <div class="nf">
    <div class="nf__inner">
      <div class="nf__code">404</div>
      <h1>{{ locale !== 'zh' ? 'No pattern on this page' : '这个页面没有花型' }}</h1>
      <p>{{ locale !== 'zh' ? 'The address may be wrong, or this pattern was removed.' : '地址可能写错了，或者这一款已经被下架。' }}</p>

      <div class="nf__acts">
        <router-link class="pt-btn pt-btn--primary" to="/patterns">{{ locale !== 'zh' ? 'Browse the pattern library' : '去花型库挑一款' }}</router-link>
        <router-link class="pt-btn pt-btn--ghost" to="/home">{{ locale !== 'zh' ? 'Back home' : '回首页' }}</router-link>
      </div>

      <div class="nf__links">
        <span>{{ locale !== 'zh' ? 'Or go to:' : '或者去：' }}</span>
        <router-link to="/downloads">{{ locale !== 'zh' ? 'Order download' : '订单下载' }}</router-link>
        <router-link to="/my-patterns">{{ locale !== 'zh' ? 'My patterns' : '我的图案' }}</router-link>
        <router-link to="/help">{{ locale !== 'zh' ? 'Help' : '使用帮助' }}</router-link>
      </div>
    </div>
  </div>
</template>

<script setup>
import { useI18n } from 'vue-i18n'
const { t, locale } = useI18n()
</script>

<style scoped>
.nf {
  min-height: 62vh; display: flex; align-items: center; justify-content: center;
  padding: 48px 20px;
}
.nf__inner { text-align: center; max-width: 460px; }
.nf__code {
  font-size: 88px; line-height: 1; font-weight: 800;
  letter-spacing: -.06em; color: var(--pt-line-strong, #d5d1c7);
  margin-bottom: 12px;
  font-variant-numeric: tabular-nums;
}
.nf h1 { margin: 0 0 10px; font-size: 21px; font-weight: 800; letter-spacing: -.02em; }
.nf p { margin: 0 0 26px; font-size: 13px; color: var(--pt-sub, #5c6068); }
.nf__acts { display: flex; gap: 10px; justify-content: center; flex-wrap: wrap; }
.nf__acts .pt-btn { min-width: 148px; }
.nf__links {
  margin-top: 26px; font-size: 12.5px; color: var(--pt-muted, #9a978f);
  display: flex; gap: 12px; justify-content: center; flex-wrap: wrap;
}
.nf__links a { color: var(--pt-accent-dark, #0b7a5b); text-decoration: none; }
.nf__links a:hover { text-decoration: underline; }
</style>
