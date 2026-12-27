<template>
  <div class="pd">
    <div v-if="loading" class="pt-container pd__sk">
      <div class="sk sk--left"></div>
      <div class="sk sk--right">
        <div class="sk-line w70"></div>
        <div class="sk-line w40"></div>
        <div class="sk-line w55"></div>
      </div>
    </div>

    <div v-else-if="error" class="pt-container pd__err">
      <h2>{{ $t('pd.notFound') }}</h2>
      <p>{{ $t('pd.notFoundDesc') }}</p>
      <div class="pd__acts">
        <router-link class="pt-btn pt-btn--primary" to="/patterns">{{ $t('pd.backLib') }}</router-link>
        <router-link class="pt-btn pt-btn--ghost" to="/home">{{ $t('pd.backHome') }}</router-link>
      </div>
    </div>

    <PatternDetail v-else-if="product" :product="product" />
  </div>
</template>

<script setup>
import { ref, watch } from 'vue'
import { useRoute } from 'vue-router'
import PatternDetail from '@/components/PatternDetail.vue'
import { getProductDetail } from '@/api/product'

const route = useRoute()
const product = ref(null)
const loading = ref(true)
const error = ref(false)

const load = async (id) => {
  loading.value = true
  error.value = false
  product.value = null
  try {
    const res = await getProductDetail(id)
    const data = res.data || res
    if (data && (data.id || data.name)) {
      product.value = data
    } else {
      error.value = true
    }
  } catch (e) {
    error.value = true
  } finally {
    loading.value = false
  }
}

watch(
  () => route.params.id,
  (id) => { if (id) load(id) },
  { immediate: true }
)
</script>

<style scoped>
.pd { padding-bottom: 60px; }
.pd__sk {
  display: grid; grid-template-columns: 1.15fr 1fr;
  gap: 32px; padding-top: 24px;
}
.sk {
  border-radius: var(--pt-r-md, 12px);
  background: linear-gradient(100deg, #eeece6 30%, #f7f6f2 50%, #eeece6 70%);
  background-size: 200% 100%;
  animation: shimmer 1.3s infinite;
}
.sk--left { aspect-ratio: 1 / 1; }
.sk--right { padding: 24px; display: flex; flex-direction: column; gap: 14px; }
.sk-line {
  height: 16px; border-radius: 6px;
  background: linear-gradient(100deg, #eeece6 30%, #f7f6f2 50%, #eeece6 70%);
  background-size: 200% 100%;
  animation: shimmer 1.3s infinite;
}
.w70 { width: 70%; height: 26px; }
.w40 { width: 40%; }
.w55 { width: 55%; }
@keyframes shimmer { from { background-position: 200% 0 } to { background-position: -200% 0 } }

.pd__err {
  padding: 70px 20px; text-align: center;
}
.pd__err h2 { margin: 0 0 8px; font-size: 20px; font-weight: 800; }
.pd__err p { margin: 0 0 22px; font-size: 13px; color: var(--pt-sub, #5c6068); }
.pd__acts { display: flex; gap: 10px; justify-content: center; flex-wrap: wrap; }

@media (max-width: 860px) {
  .pd__sk { grid-template-columns: 1fr; gap: 18px; }
  .sk--left { aspect-ratio: 1 / 1; }
}
</style>
