<template>
  <div class="page">
    <el-card>
      <template #header>
        <div class="hd">
          <span>花型定价与折扣</span>
          <div class="hd-r">
            <span class="tip">花型是货，按工艺量定价；CAD 分解在独立站，免费给用户用。</span>
            <el-button @click="load">重新载入</el-button>
            <el-button type="primary" plain :loading="busy" @click="doPreview">算一遍（不落价）</el-button>
            <el-button type="primary" :loading="busy" @click="doApply">落价</el-button>
          </div>
        </div>
      </template>

      <el-row :gutter="16">
        <el-col :span="12">
          <div class="sec">针数档（按花宽，单位：针）</div>
          <el-table :data="rules.tiers" border size="small">
            <el-table-column label="花宽上限 ≤" width="150">
              <template #default="{ row }">
                <el-input-number v-model="row.max" :min="1" :max="20000" :step="1" controls-position="right" />
              </template>
            </el-table-column>
            <el-table-column label="基准价（元）">
              <template #default="{ row }">
                <el-input-number v-model="row.price" :min="1" :max="9999" :step="1" controls-position="right" />
              </template>
            </el-table-column>
          </el-table>
        </el-col>

        <el-col :span="12">
          <div class="sec">色数加减（元）</div>
          <el-form label-width="120px" size="small">
            <el-form-item label="≤3 色">
              <el-input-number v-model="rules.adjust.low" :min="-500" :max="500" :step="5" controls-position="right" />
              <span class="hint">色少、换色少，往下压</span>
            </el-form-item>
            <el-form-item label="4–5 色">
              <el-input-number v-model="rules.adjust.mid" :min="-500" :max="500" :step="5" controls-position="right" />
              <span class="hint">标准价，一般填 0</span>
            </el-form-item>
            <el-form-item label="≥6 色">
              <el-input-number v-model="rules.adjust.high" :min="-500" :max="500" :step="5" controls-position="right" />
              <span class="hint">色多、路数多，往上抬</span>
            </el-form-item>
          </el-form>
        </el-col>
      </el-row>

      <el-divider />

      <el-row :gutter="16">
        <el-col :span="12">
          <div class="sec">折扣</div>
          <el-form label-width="120px" size="small">
            <el-form-item label="开启折扣">
              <el-switch v-model="rules.discount.on" />
              <span class="hint">关掉=按原价卖；开了=按折扣率落价</span>
            </el-form-item>
            <el-form-item label="折扣率">
              <el-input-number v-model="rules.discount.rate" :min="0.1" :max="1" :step="0.05" controls-position="right" :disabled="!rules.discount.on" />
              <span class="hint">0.9 = 九折，0.8 = 八折</span>
            </el-form-item>
            <el-form-item label="生效时段">
              <el-date-picker
                v-model="discountRange"
                type="datetimerange"
                value-format="YYYY-MM-DD HH:mm"
                start-placeholder="开始"
                end-placeholder="结束"
                :disabled="!rules.discount.on"
              />
            </el-form-item>
            <el-form-item label="时段说明">
              <span class="hint">留空=常开。落在时段外时，落价会按原价算——要卡点促销就在时段首尾各点一次“落价”。</span>
            </el-form-item>
          </el-form>
        </el-col>

        <el-col :span="12">
          <div class="sec">划线价与兜底</div>
          <el-form label-width="120px" size="small">
            <el-form-item label="开启划线价">
              <el-switch v-model="rules.strike.on" />
            </el-form-item>
            <el-form-item label="划线倍数">
              <el-input-number v-model="rules.strike.times" :min="1" :max="5" :step="0.1" controls-position="right" :disabled="!rules.strike.on" />
              <span class="hint">原价 × 倍数，一般 1.5–2</span>
            </el-form-item>
            <el-form-item label="最低价">
              <el-input-number v-model="rules.floor" :min="1" :max="9999" controls-position="right" />
            </el-form-item>
            <el-form-item label="最高价">
              <el-input-number v-model="rules.ceil" :min="1" :max="99999" controls-position="right" />
            </el-form-item>
          </el-form>
        </el-col>
      </el-row>

      <el-alert
        type="info"
        :closable="false"
        show-icon
        title="价尾四舍五入到元，整十退一（40 显示 39）；同一套规则可反复执行，不会越算越偏。"
      />
    </el-card>

    <el-card v-if="result" style="margin-top: 16px">
      <template #header>
        <span>
          试算结果：{{ result.count }} 件，合计 {{ result.total }} 元
          <el-tag v-if="result.discount_active" type="success" size="small" style="margin-left: 8px">折扣生效中</el-tag>
          <el-tag v-else type="info" size="small" style="margin-left: 8px">未打折</el-tag>
          <span v-if="result.skipped" class="tip">（跳过 {{ result.skipped }} 件无花宽数据）</span>
        </span>
      </template>

      <el-row :gutter="16">
        <el-col :span="10">
          <div class="sec">价格分布</div>
          <el-table :data="distRows" border size="small">
            <el-table-column prop="price" label="价格（元）" />
            <el-table-column prop="count" label="件数" />
          </el-table>
        </el-col>
        <el-col :span="14">
          <div class="sec">抽样（前 12 件）</div>
          <el-table :data="result.sample" border size="small">
            <el-table-column prop="name" label="花型" min-width="140" show-overflow-tooltip />
            <el-table-column prop="width" label="花宽" width="80" />
            <el-table-column prop="colors" label="色数" width="70" />
            <el-table-column prop="old" label="现价" width="80" />
            <el-table-column label="新价" width="80">
              <template #default="{ row }"><b>{{ row.price }}</b></template>
            </el-table-column>
          </el-table>
        </el-col>
      </el-row>
    </el-card>
  </div>
</template>

<script setup>
import { ref, computed, onMounted } from 'vue'
import { ElMessage, ElMessageBox } from 'element-plus'
import request from '@/utils/request'

const rules = ref({
  tiers: [],
  adjust: { low: -10, mid: 0, high: 10 },
  strike: { on: false, times: 1.5 },
  discount: { on: false, rate: 0.9, from: null, to: null },
  floor: 19,
  ceil: 199,
})
const result = ref(null)
const busy = ref(false)

const discountRange = computed({
  get() {
    const d = rules.value.discount
    return d.from && d.to ? [d.from, d.to] : null
  },
  set(v) {
    rules.value.discount.from = v?.[0] || null
    rules.value.discount.to = v?.[1] || null
  },
})

const distRows = computed(() =>
  Object.entries(result.value?.dist || {}).map(([price, count]) => ({ price, count }))
)

const load = async () => {
  const res = await request({ url: '/admin/pricing' })
  const d = res.data || {}
  if (d.rules) rules.value = d.rules
  result.value = {
    dist: d.dist || {},
    count: d.count || 0,
    skipped: d.skipped || 0,
    total: d.total || 0,
    discount_active: d.discount_active,
    sample: d.sample || [],
  }
}

const doPreview = async () => {
  busy.value = true
  try {
    const res = await request({ url: '/admin/pricing/preview', method: 'post', data: { rules: rules.value } })
    result.value = res.data
    ElMessage.success('算好了，还没落价')
  } finally {
    busy.value = false
  }
}

const doApply = async () => {
  await ElMessageBox.confirm(
    '会按当前规则重算全库花型并直接改价，先自动备份旧价。确认落价？',
    '落价确认',
    { type: 'warning' }
  )
  busy.value = true
  try {
    const res = await request({ url: '/admin/pricing/apply', method: 'post', data: { rules: rules.value } })
    ElMessage.success(res.message || '已落价')
    await load()
  } finally {
    busy.value = false
  }
}

onMounted(load)
</script>

<style scoped>
.page { padding: 4px; }
.hd { display: flex; justify-content: space-between; align-items: center; gap: 12px; flex-wrap: wrap; }
.hd-r { display: flex; align-items: center; gap: 8px; flex-wrap: wrap; }
.sec { font-weight: 600; margin: 6px 0 10px; }
.tip { color: #909399; font-size: 12px; }
.hint { color: #909399; font-size: 12px; margin-left: 10px; }
</style>
