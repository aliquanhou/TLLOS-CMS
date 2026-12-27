<template>
  <div class="cp-page">
    <div class="cp-hero">
      <div>
        <h1>{{ locale === 'en' ? 'Coupon center' : '领券中心' }}</h1>
        <p>{{ locale === 'en' ? 'Claim coupons first, deduct them at checkout' : '先领券再下单，结算时直接抵扣' }}</p>
      </div>
      <div class="cp-hero__stat">
        <b>{{ mine.length }}</b>
        <span>{{ locale === 'en' ? 'coupons in my wallet' : '张我的券' }}</span>
      </div>
    </div>

    <el-tabs v-model="tab" class="cp-tabs">
      <el-tab-pane :label="locale === 'en' ? 'Available' : '可领取'" name="available">
        <div v-if="loadingAvail" class="cp-empty">{{ locale === 'en' ? 'Loading…' : '加载中…' }}</div>
        <div v-else-if="!avail.length" class="cp-empty">
          {{ locale === 'en' ? 'No coupons available right now' : '暂时没有可领取的券' }}
        </div>
        <div v-else class="cp-grid">
          <div v-for="c in avail" :key="c.id" class="cp-card">
            <div class="cp-amt">
              <template v-if="Number(c.type) === 2">
                <b>{{ (Number(c.discount_rate || 100) / 10).toFixed(1) }}</b><em>{{ locale === 'en' ? 'off' : '折' }}</em>
              </template>
              <template v-else>
                <i>¥</i><b>{{ trimZero(c.discount_amount) }}</b>
              </template>
            </div>

            <div class="cp-body">
              <div class="cp-name">{{ c.name }}</div>
              <div class="cp-rule">{{ locale === 'en' ? 'Over ¥' : '满 ' }}{{ trimZero(c.min_amount) }}{{ locale === 'en' ? '' : ' 元可用' }}</div>
              <div class="cp-valid">{{ validText(c) }}</div>
            </div>

            <div class="cp-act">
              <el-button
                type="primary"
                :loading="receiving === c.id"
                @click="receive(c)"
              >{{ locale === 'en' ? 'Claim now' : '立即领取' }}</el-button>
              <span class="cp-stock">
                {{ Number(c.stock) > 0 ? (locale === 'en' ? `Only ${c.stock} left` : `仅剩 ${c.stock} 张`) : (locale === 'en' ? 'Unlimited' : '不限量') }}
              </span>
            </div>
          </div>
        </div>
      </el-tab-pane>

      <el-tab-pane :label="locale === 'en' ? 'My coupons' : '我的券'" name="mine">
        <div class="cp-filter">
          <el-radio-group v-model="statusFilter" size="small" @change="loadMine">
            <el-radio-button label="">{{ $t('common.all') }}</el-radio-button>
            <el-radio-button label="0">{{ locale === 'en' ? 'Unused' : '未使用' }}</el-radio-button>
            <el-radio-button label="1">{{ locale === 'en' ? 'Used' : '已使用' }}</el-radio-button>
            <el-radio-button label="2">{{ locale === 'en' ? 'Expired' : '已过期' }}</el-radio-button>
          </el-radio-group>
        </div>

        <div v-if="loadingMine" class="cp-empty">{{ locale === 'en' ? 'Loading…' : '加载中…' }}</div>
        <div v-else-if="!mine.length" class="cp-empty">{{ locale === 'en' ? 'No coupons yet — check "Available"' : '还没有券，先去「可领取」看看' }}</div>
        <div v-else class="cp-grid">
          <div
            v-for="c in mine"
            :key="c.id"
            class="cp-card"
            :class="{ 'is-dead': isDead(c) }"
          >
            <div class="cp-amt">
              <template v-if="Number(c.discount_type) === 2">
                <b>{{ (Number(c.discount_rate || 100) / 10).toFixed(1) }}</b><em>{{ locale === 'en' ? 'off' : '折' }}</em>
              </template>
              <template v-else>
                <i>¥</i><b>{{ trimZero(c.discount_amount) }}</b>
              </template>
            </div>

            <div class="cp-body">
              <div class="cp-name">{{ c.coupon_name }}</div>
              <div class="cp-rule">{{ locale === 'en' ? 'Over ¥' : '满 ' }}{{ trimZero(c.min_amount) }}{{ locale === 'en' ? '' : ' 元可用' }}</div>
              <div class="cp-valid">{{ fmt(c.start_time) }}{{ locale === 'en' ? ' - ' : ' 至 ' }}{{ fmt(c.end_time) }}</div>
            </div>

            <div class="cp-act">
              <el-tag :type="isDead(c) ? 'info' : 'success'" size="small">
                {{ stateText(c) }}
              </el-tag>
              <el-button
                v-if="!isDead(c) && Number(c.status) === 0"
                link
                type="primary"
                @click="$router.push('/patterns')"
              >{{ locale === 'en' ? 'Use it' : '去使用' }}</el-button>
            </div>
          </div>
        </div>
      </el-tab-pane>
    </el-tabs>
  </div>
</template>

<script setup>
import { ref, onMounted } from 'vue'
import { ElMessage } from 'element-plus'
import { getAvailableCoupons, getCouponList, receiveCoupon } from '@/api/user'
import { useI18n } from 'vue-i18n'
const { t, locale } = useI18n()

const tab = ref('available')
const avail = ref([])
const mine = ref([])
const loadingAvail = ref(false)
const loadingMine = ref(false)
const receiving = ref(0)
const statusFilter = ref('')

const trimZero = v => {
  const n = Number(v || 0)
  return Number.isInteger(n) ? String(n) : n.toFixed(2).replace(/0$/, '')
}

const fmt = t => (t ? String(t).slice(0, 10) : '—')

const validText = c => {
  if (Number(c.validity_type) === 2) {
    return locale.value === 'en' ? `Valid ${c.valid_days} days after claim` : `领取后 ${c.valid_days} 天内有效`
  }
  return `${fmt(c.start_time)}${locale.value === 'en' ? ' - ' : ' 至 '}${fmt(c.end_time)}`
}

const isDead = c => Number(c.status) === 1 || !!c.expired

const stateText = c => {
  if (Number(c.status) === 1) return locale.value === 'en' ? 'Used' : '已使用'
  if (c.expired) return locale.value === 'en' ? 'Expired' : '已过期'
  return locale.value === 'en' ? 'Unused' : '未使用'
}

const loadAvail = async () => {
  loadingAvail.value = true
  try {
    const res = await getAvailableCoupons()
    avail.value = res.data || []
  } catch (e) {
    avail.value = []
  } finally {
    loadingAvail.value = false
  }
}

const loadMine = async () => {
  loadingMine.value = true
  try {
    const params = {}
    if (statusFilter.value !== '') params.status = statusFilter.value
    const res = await getCouponList(params)
    mine.value = res.data || []
  } catch (e) {
    mine.value = []
  } finally {
    loadingMine.value = false
  }
}

const receive = async c => {
  receiving.value = c.id
  try {
    await receiveCoupon({ coupon_id: c.id })
    ElMessage.success(locale.value === 'en' ? 'Claimed — see it under "My coupons"' : '领取成功，可在「我的券」查看')
    await Promise.all([loadAvail(), loadMine()])
  } catch (e) {
    ElMessage.warning(e.message || (locale.value === 'en' ? 'Claim failed' : '领取失败'))
  } finally {
    receiving.value = 0
  }
}

onMounted(() => {
  loadAvail()
  loadMine()
})
</script>

<style scoped>
.cp-page { max-width: 1100px; margin: 0 auto; padding: 24px 16px 60px; }

.cp-hero {
  display: flex;
  align-items: center;
  justify-content: space-between;
  gap: 16px;
  padding: 26px 28px;
  border-radius: 14px;
  background: linear-gradient(135deg, var(--tllos-primary, #1e3a5f) 0%, var(--tllos-primary-light, #2d5a8e) 100%);
  color: #fff;
}
.cp-hero h1 { margin: 0; font-size: 22px; letter-spacing: 1px; }
.cp-hero p { margin: 6px 0 0; font-size: 13px; opacity: .8; }
.cp-hero__stat { text-align: right; }
.cp-hero__stat b { font-size: 30px; display: block; line-height: 1; }
.cp-hero__stat span { font-size: 12px; opacity: .8; }

.cp-tabs { margin-top: 20px; }
.cp-filter { margin-bottom: 14px; }

.cp-grid {
  display: grid;
  grid-template-columns: repeat(auto-fill, minmax(320px, 1fr));
  gap: 14px;
}

.cp-card {
  display: flex;
  align-items: center;
  gap: 14px;
  padding: 16px;
  border-radius: 12px;
  background: #fff;
  border: 1px solid #e2e8f0;
  box-shadow: 0 1px 3px rgba(15, 23, 42, .05);
  transition: box-shadow .2s, transform .2s;
}
.cp-card:hover { box-shadow: 0 6px 18px rgba(15, 23, 42, .09); transform: translateY(-1px); }
.cp-card.is-dead { opacity: .55; filter: grayscale(.5); }

.cp-amt {
  flex: 0 0 92px;
  text-align: center;
  color: var(--tllos-orange, #f97316);
  border-right: 1px dashed #e2e8f0;
  padding-right: 14px;
}
.cp-amt i { font-style: normal; font-size: 14px; vertical-align: top; }
.cp-amt b { font-size: 30px; font-weight: 700; line-height: 1; }
.cp-amt em { font-style: normal; font-size: 14px; margin-left: 2px; }

.cp-body { flex: 1; min-width: 0; }
.cp-name { font-size: 15px; font-weight: 600; color: var(--tllos-text-1, #0f172a); }
.cp-rule { font-size: 12px; color: var(--tllos-text-3, #64748b); margin-top: 4px; }
.cp-valid { font-size: 12px; color: var(--tllos-text-4, #94a3b8); margin-top: 2px; }

.cp-act { flex: 0 0 auto; display: flex; flex-direction: column; align-items: center; gap: 6px; }
.cp-stock { font-size: 11px; color: var(--tllos-text-4, #94a3b8); }

.cp-empty {
  padding: 60px 0;
  text-align: center;
  color: var(--tllos-text-4, #94a3b8);
  font-size: 14px;
}

@media (max-width: 640px) {
  .cp-hero { flex-direction: column; align-items: flex-start; }
  .cp-hero__stat { text-align: left; }
  .cp-grid { grid-template-columns: 1fr; }
}
</style>
