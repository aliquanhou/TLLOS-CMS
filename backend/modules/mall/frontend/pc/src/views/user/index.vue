<template>
  <div class="me">
    <div class="pt-container">
      <!-- 头部 -->
      <section class="me__head">
        <template v-if="userInfo">
          <div class="me__avatar">{{ initial }}</div>
          <div class="me__id">
            <b>{{ userInfo.nickname || ('会员' + (userInfo.id || '')) }}</b>
            <span class="pt-mono">{{ maskMobile(userInfo.mobile) || userInfo.email || '未绑定手机' }} · 会员编号 {{ userInfo.id || '—' }}</span>
          </div>
          <button class="me__edit" @click="$router.push('/user/profile')">资料</button>
        </template>
        <template v-else>
          <div class="me__avatar is-guest">?</div>
          <div class="me__id">
            <b>未登录</b>
            <span>不登录也能买 —— 挑好图案填手机号即下单</span>
          </div>
          <button class="me__edit" @click="$router.push('/login')">登录</button>
        </template>
      </section>

      <!-- 资产 -->
      <section class="me__stats">
        <router-link class="stat" to="/my-patterns">
          <b>{{ summary.pattern_count }}</b><span>已购图案</span>
        </router-link>
        <router-link class="stat" to="/orders">
          <b>{{ summary.order_count }}</b><span>订单</span>
        </router-link>
        <div class="stat stat--link" @click="openWallet">
          <b>¥{{ money(summary.balance) }}</b><span>余额</span>
        </div>
        <div class="stat">
          <b>¥{{ money(summary.total_consumption) }}</b><span>累计消费</span>
        </div>
      </section>

      <!-- 等级 -->
      <section v-if="userInfo && level.current_level" class="me__level">
        <div class="lv-head">
          <b>{{ level.current_level.name }}</b>
          <span v-if="level.next_level">距 {{ level.next_level.name }} 还差 {{ level.points_needed }} 积分</span>
          <span v-else>已是最高等级</span>
        </div>
        <div class="lv-track"><i :style="{ width: (level.progress_percent || 0) + '%' }"></i></div>
        <div class="lv-foot">
          <span>当前积分 {{ level.current_points || 0 }}</span>
          <span>{{ level.progress_percent || 0 }}%</span>
        </div>
      </section>

      <!-- 入口 -->
      <section class="me__group">
        <div class="group__title">我的</div>
        <div class="row row--btn" @click="openNotices">
          <span class="row__ic"><el-icon :size="17"><Bell /></el-icon></span>
          <span class="row__label">消息通知</span>
          <span v-if="unread > 0" class="row__badge">{{ unread > 99 ? '99+' : unread }}</span>
          <span v-else class="row__note">等级、积分、订单动态</span>
          <el-icon class="row__arrow" :size="14"><ArrowRight /></el-icon>
        </div>
        <router-link class="row" to="/my-patterns">
          <span class="row__ic"><el-icon :size="17"><Picture /></el-icon></span>
          <span class="row__label">我的图案</span>
          <span class="row__note">已购 BMP 原文件 · 发货记录</span>
          <el-icon class="row__arrow" :size="14"><ArrowRight /></el-icon>
        </router-link>
        <router-link class="row" to="/orders">
          <span class="row__ic"><el-icon :size="17"><Tickets /></el-icon></span>
          <span class="row__label">我的订单</span>
          <span class="row__note">订单记录与付款状态</span>
          <el-icon class="row__arrow" :size="14"><ArrowRight /></el-icon>
        </router-link>
        <router-link class="row" to="/downloads">
          <span class="row__ic"><el-icon :size="17"><Download /></el-icon></span>
          <span class="row__label">订单下载</span>
          <span class="row__note">凭手机号 + 订单号取文件</span>
          <el-icon class="row__arrow" :size="14"><ArrowRight /></el-icon>
        </router-link>
      </section>

      <section class="me__group">
        <div class="group__title">支持</div>
        <router-link class="row" to="/help">
          <span class="row__ic"><el-icon :size="17"><QuestionFilled /></el-icon></span>
          <span class="row__label">使用帮助</span>
          <span class="row__note">下载、导入 CAD、授权范围</span>
          <el-icon class="row__arrow" :size="14"><ArrowRight /></el-icon>
        </router-link>
        <router-link class="row" to="/about">
          <span class="row__ic"><el-icon :size="17"><InfoFilled /></el-icon></span>
          <span class="row__label">关于 TLLOS</span>
          <span class="row__note">花型库与制版软件</span>
          <el-icon class="row__arrow" :size="14"><ArrowRight /></el-icon>
        </router-link>
        <router-link class="row" to="/agreement/user">
          <span class="row__ic"><el-icon :size="17"><Document /></el-icon></span>
          <span class="row__label">用户协议</span>
          <el-icon class="row__arrow" :size="14"><ArrowRight /></el-icon>
        </router-link>
        <router-link class="row" to="/agreement/privacy">
          <span class="row__ic"><el-icon :size="17"><Lock /></el-icon></span>
          <span class="row__label">隐私政策</span>
          <el-icon class="row__arrow" :size="14"><ArrowRight /></el-icon>
        </router-link>
      </section>

      <button v-if="userInfo" class="me__logout" @click="handleLogout">退出登录</button>
      <p class="me__foot">TLLOS 花型库 · 数字内容商品，文件交付后不支持退换</p>
    </div>

    <!-- 站内通知 -->
    <el-drawer v-model="noticeVisible" title="消息通知" direction="btt" size="72%">
      <div class="notice-list">
        <div
          v-for="n in notices"
          :key="n.id"
          class="notice"
          :class="{ 'is-unread': !n.is_read }"
          @click="markRead(n)"
        >
          <div class="notice__head">
            <b>{{ n.title }}</b>
            <span>{{ n.created_at }}</span>
          </div>
          <div class="notice__body">{{ n.content }}</div>
        </div>
        <div v-if="!notices.length" class="notice__empty">暂无消息</div>
      </div>
      <div class="notice-actions">
        <button class="notice-btn" :disabled="!unread" @click="markAll">全部标记已读</button>
      </div>
    </el-drawer>

    <!-- 钱包 -->
    <el-drawer v-model="walletVisible" title="我的钱包" direction="btt" size="78%">
      <div class="wallet">
        <div class="wallet__top">
          <span>可用余额</span>
          <b>¥{{ balance.toFixed(2) }}</b>
          <em>累计充值 ¥{{ (wallet.recharged_total || 0).toFixed(2) }} · 累计消费 ¥{{ (wallet.consumed_total || 0).toFixed(2) }}</em>
        </div>

        <div class="wallet__quick">
          <button
            v-for="a in quickAmounts"
            :key="a"
            :class="{ on: amount === a }"
            @click="amount = a"
          >¥{{ a }}</button>
        </div>

        <div class="wallet__row">
          <input v-model.number="amount" type="number" min="1" step="1" inputmode="numeric" placeholder="自定义金额" />
          <button class="wallet__pay" :disabled="paying" @click="doRecharge">
            {{ paying ? '处理中…' : '立即充值' }}
          </button>
        </div>
        <p class="wallet__tip">当前为测试通道，充值即时到账；单笔上限 1000 元。</p>

        <div class="wallet__logs">
          <div class="wallet__logs-head">余额明细</div>
          <div v-for="l in logs" :key="l.id" class="wlog">
            <div class="wlog__l">
              <b>{{ typeText(l.type) }}</b>
              <span>{{ l.remark || '—' }}</span>
            </div>
            <div class="wlog__r">
              <b :class="l.type === 1 ? 'in' : 'out'">{{ l.type === 1 ? '+' : '-' }}{{ Number(l.amount).toFixed(2) }}</b>
              <span>{{ l.created_at }}</span>
            </div>
          </div>
          <div v-if="!logs.length" class="wallet__empty">暂无余额变动</div>
        </div>
      </div>
    </el-drawer>
  </div>
</template>

<script setup>
import { ref, computed, onMounted } from 'vue'
import { useRouter } from 'vue-router'
import { ElMessage } from 'element-plus'
import {
  Picture, Tickets, Download, QuestionFilled, InfoFilled, Document, Lock, ArrowRight, Bell,
} from '@element-plus/icons-vue'
import { useUserStore } from '@/stores/user'
import { getLevelProgress } from '@/api/auth'
import {
  getNotifications, readNotification, readAllNotifications,
  getBalance, getBalanceLogs, createRecharge, mockPayRecharge, getSummary,
} from '@/api/user'

const router = useRouter()
const userStore = useUserStore()

// 顶部概览：一次请求拿全，默认 0 而不是"—"，慢网络下也不会一排横线干挂着
const summary = ref({
  pattern_count: 0, order_count: 0, paid_count: 0, wait_count: 0,
  unread_count: 0, balance: 0, points: 0, total_consumption: 0,
})
const money = (v) => Number(v || 0).toFixed(2)

// 会员等级
const level = ref({})

// 站内通知
const notices = ref([])
const unread = ref(0)
const noticeVisible = ref(false)

// 钱包
const walletVisible = ref(false)
const balance = ref(0)
const balanceLoaded = ref(false)
const wallet = ref({})
const logs = ref([])
const amount = ref(100)
const paying = ref(false)
const quickAmounts = [50, 100, 200, 500]

const userInfo = computed(() => userStore.userInfo)

const initial = computed(() => {
  const u = userStore.userInfo
  if (!u) return '·'
  const src = String(u.nickname || u.mobile || u.email || '')
  return src ? src.slice(-2) : '·'
})

const maskMobile = (m) => {
  const s = String(m || '')
  return s.length === 11 ? s.slice(0, 3) + '****' + s.slice(-4) : s
}

const handleLogout = async () => {
  await userStore.logout()
  ElMessage.success('已退出')
  router.push('/home')
}

/* ---------- 等级与通知 ---------- */
const loadLevel = async () => {
  try {
    const r = await getLevelProgress()
    level.value = r.data || {}
  } catch (e) { /* 未登录或接口异常时不展示等级条 */ }
}

const openNotices = async () => {
  noticeVisible.value = true
  try {
    const r = await getNotifications({ page: 1, limit: 30 })
    notices.value = r.data?.list || []
    unread.value = r.data?.unread_count || 0
  } catch (e) {
    ElMessage.error('消息加载失败')
  }
}

const markRead = async (n) => {
  if (n.is_read) return
  try {
    await readNotification(n.id)
    n.is_read = 1
    unread.value = Math.max(0, unread.value - 1)
  } catch (e) { /* 忽略单条已读失败 */ }
}

const markAll = async () => {
  if (!unread.value) return
  try {
    await readAllNotifications()
    notices.value = notices.value.map(x => ({ ...x, is_read: 1 }))
    unread.value = 0
    ElMessage.success('已全部标记已读')
  } catch (e) {
    ElMessage.error('操作失败')
  }
}

/* ---------- 钱包 ---------- */
const typeText = (t) => ({ 1: '充值', 2: '消费', 3: '退款', 4: '调整' }[t] || '变动')

const loadBalance = async () => {
  try {
    const r = await getBalance()
    const d = r.data || {}
    wallet.value = d
    balance.value = Number(d.balance || 0)
    balanceLoaded.value = true
  } catch (e) { balanceLoaded.value = false }
}

const openWallet = async () => {
  walletVisible.value = true
  await loadBalance()
  try {
    const r = await getBalanceLogs({ page: 1, limit: 20 })
    logs.value = r.data?.list || []
  } catch (e) { logs.value = [] }
}

const doRecharge = async () => {
  const v = Number(amount.value)
  if (!v || v < 1) return ElMessage.warning('充值金额至少 1 元')
  if (v > 1000) return ElMessage.warning('单笔上限 1000 元')

  paying.value = true
  try {
    const created = await createRecharge({ amount: v })
    const id = created.data?.id
    if (!id) throw new Error('充值单创建失败')
    const paid = await mockPayRecharge(id)
    ElMessage.success(paid.message || '充值成功')
    await openWallet()
  } catch (e) {
    ElMessage.error(e?.message || '充值失败')
  } finally {
    paying.value = false
  }
}

/* ---------- 顶部概览 ---------- */
const loadSummary = async () => {
  try {
    const r = await getSummary()
    const d = r.data || {}
    summary.value = { ...summary.value, ...d }
    unread.value = Number(d.unread_count || 0)
    balance.value = Number(d.balance || 0)
    balanceLoaded.value = true
  } catch (e) {
    // 拿不到就保持 0，不显示"—"让人以为坏了
  }
}

onMounted(async () => {
  if (!userStore.isLogin) return
  try { await userStore.fetchProfile() } catch (e) { /* ignore */ }
  if (!userStore.isLogin) return

  loadSummary()
  loadLevel()
})
</script>

<style scoped>
.me { padding: 18px 0 60px; background: var(--pt-paper, #f7f6f2); min-height: 70vh; }

/* 头部 */
.me__head {
  display: flex; align-items: center; gap: 14px;
  background: var(--pt-ink, #101319); color: #fff;
  border-radius: var(--pt-r-lg, 18px); padding: 22px;
}
.me__avatar {
  width: 54px; height: 54px; border-radius: 16px; flex-shrink: 0;
  display: grid; place-items: center;
  background: rgba(255, 255, 255, .12);
  font-size: 17px; font-weight: 700; letter-spacing: .02em;
}
.me__avatar.is-guest { color: rgba(255,255,255,.55); }
.me__id { display: flex; flex-direction: column; gap: 5px; min-width: 0; flex: 1; }
.me__id b { font-size: 17px; font-weight: 700; letter-spacing: .01em; }
.me__id span { font-size: 11.5px; color: rgba(255, 255, 255, .5); }
.me__edit {
  flex-shrink: 0; padding: 7px 16px; border-radius: 999px;
  border: 1px solid rgba(255, 255, 255, .3); background: transparent;
  color: #fff; font-size: 12.5px; cursor: pointer; transition: .15s;
}
.me__edit:hover { background: rgba(255, 255, 255, .12); }

/* 资产 */
.me__stats {
  display: grid; grid-template-columns: repeat(4, 1fr);
  gap: 1px; margin: 14px 0;
  background: var(--pt-line, #e8e5dd);
  border: 1px solid var(--pt-line, #e8e5dd);
  border-radius: var(--pt-r-md, 12px); overflow: hidden;
}
.stat {
  display: flex; flex-direction: column; align-items: center; gap: 4px;
  padding: 16px 8px; background: #fff; text-decoration: none;
  transition: background .15s;
}
.stat:hover { background: #fcfcfb; }
.stat b {
  font-size: 19px; font-weight: 800; color: var(--pt-text, #1a1d24);
  font-variant-numeric: tabular-nums;
}
.stat span { font-size: 11.5px; color: var(--pt-muted, #9a978f); }

/* 入口组 */
.me__group {
  background: #fff; border: 1px solid var(--pt-line, #e8e5dd);
  border-radius: var(--pt-r-md, 12px); overflow: hidden; margin-bottom: 14px;
}
.group__title {
  padding: 11px 16px; font-size: 11.5px; font-weight: 600;
  color: var(--pt-muted, #9a978f); background: var(--pt-paper, #f7f6f2);
  border-bottom: 1px solid var(--pt-line, #e8e5dd);
  letter-spacing: .04em;
}
.row {
  display: flex; align-items: center; gap: 11px;
  padding: 13px 16px; text-decoration: none;
  border-bottom: 1px solid var(--pt-line, #e8e5dd);
  transition: background .15s;
}
.row:last-child { border-bottom: 0; }
.row:hover { background: #fcfcfb; }
.row__ic {
  width: 30px; height: 30px; border-radius: 9px; flex-shrink: 0;
  display: grid; place-items: center;
  background: var(--pt-accent-soft, #e6f6f0); color: var(--pt-accent-dark, #0b7a5b);
}
.row__label { font-size: 13.5px; font-weight: 600; color: var(--pt-text, #1a1d24); }
.row__note {
  margin-left: auto; font-size: 11.5px; color: var(--pt-muted, #9a978f);
  overflow: hidden; text-overflow: ellipsis; white-space: nowrap; max-width: 52%;
}
.row__arrow { color: var(--pt-muted, #9a978f); flex-shrink: 0; }

.me__logout {
  width: 100%; height: 46px; border-radius: var(--pt-r-md, 12px);
  border: 1px solid var(--pt-line, #e8e5dd); background: #fff;
  font-size: 13.5px; color: var(--pt-sub, #5c6068); cursor: pointer;
  transition: .15s;
}
.me__logout:hover { border-color: var(--pt-line-strong, #d5d1c7); color: var(--pt-price, #e0463a); }

.me__foot {
  margin: 16px 0 0; text-align: center;
  font-size: 11px; color: var(--pt-muted, #9a978f);
}

/* 等级条 */
.me__level {
  background: #fff; border: 1px solid var(--pt-line, #e8e5dd);
  border-radius: var(--pt-r-md, 12px); padding: 13px 16px; margin-bottom: 14px;
}
.lv-head { display: flex; align-items: baseline; justify-content: space-between; gap: 10px; }
.lv-head b { font-size: 13.5px; color: var(--pt-text, #1a1d24); }
.lv-head span { font-size: 11.5px; color: var(--pt-muted, #9a978f); }
.lv-track {
  height: 6px; border-radius: 3px; margin: 9px 0 6px;
  background: var(--pt-line, #e8e5dd); overflow: hidden;
}
.lv-track i {
  display: block; height: 100%; border-radius: 3px;
  background: linear-gradient(90deg, #34d399, #0b7a5b);
  transition: width .3s;
}
.lv-foot { display: flex; justify-content: space-between; font-size: 11px; color: var(--pt-muted, #9a978f); }

/* 通知入口角标 */
.row--btn { cursor: pointer; }
.row__badge {
  margin-left: auto; min-width: 18px; height: 18px; padding: 0 5px;
  border-radius: 9px; background: var(--pt-price, #e0463a); color: #fff;
  font-size: 11px; line-height: 18px; text-align: center; font-weight: 600;
}

/* 通知抽屉 */
.notice-list { display: flex; flex-direction: column; gap: 10px; }
.notice {
  padding: 13px 14px; border-radius: 12px;
  background: var(--pt-paper, #f7f6f2); border: 1px solid transparent;
  cursor: pointer;
}
.notice.is-unread { background: #fff; border-color: var(--pt-line, #e8e5dd); }
.notice__head { display: flex; justify-content: space-between; gap: 10px; align-items: baseline; }
.notice__head b { font-size: 13px; color: var(--pt-text, #1a1d24); }
.notice__head span { font-size: 11px; color: var(--pt-muted, #9a978f); flex-shrink: 0; }
.notice__body { margin-top: 5px; font-size: 12.5px; line-height: 1.6; color: var(--pt-sub, #5c6068); }
.notice__empty { padding: 40px 0; text-align: center; color: var(--pt-muted, #9a978f); font-size: 12.5px; }
.notice-actions { margin-top: 14px; }
.notice-btn {
  width: 100%; height: 42px; border-radius: 10px;
  border: 1px solid var(--pt-line, #e8e5dd); background: #fff;
  font-size: 13px; color: var(--pt-sub, #5c6068); cursor: pointer;
}
.notice-btn:disabled { opacity: .45; cursor: not-allowed; }

/* 钱包 */
.stat--link { cursor: pointer; }
.wallet__top {
  background: linear-gradient(135deg, #0b7a5b, #13795b 60%, #0f5132);
  color: #fff; border-radius: 14px; padding: 16px 18px;
  display: flex; flex-direction: column; gap: 3px;
}
.wallet__top span { font-size: 12px; opacity: .8; }
.wallet__top b { font-size: 30px; letter-spacing: -.5px; line-height: 1.2; }
.wallet__top em { font-size: 11px; opacity: .75; font-style: normal; }

.wallet__quick { display: grid; grid-template-columns: repeat(4, 1fr); gap: 8px; margin: 14px 0 10px; }
.wallet__quick button {
  height: 40px; border-radius: 10px; border: 1px solid var(--pt-line, #e8e5dd);
  background: #fff; font-size: 14px; color: var(--pt-text, #1a1d24); cursor: pointer;
}
.wallet__quick button.on {
  border-color: var(--pt-accent, #0b7a5b); color: var(--pt-accent, #0b7a5b);
  background: rgba(11,122,91,.06); font-weight: 600;
}

.wallet__row { display: flex; gap: 8px; }
.wallet__row input {
  flex: 1; height: 44px; border-radius: 10px; border: 1px solid var(--pt-line, #e8e5dd);
  padding: 0 12px; font-size: 15px; background: #fff; color: var(--pt-text, #1a1d24);
  outline: none;
}
.wallet__row input:focus { border-color: var(--pt-accent, #0b7a5b); }
.wallet__pay {
  width: 120px; height: 44px; border-radius: 10px; border: 0;
  background: var(--pt-accent, #0b7a5b); color: #fff; font-size: 14.5px; font-weight: 600;
  cursor: pointer;
}
.wallet__pay:disabled { opacity: .6; cursor: not-allowed; }

.wallet__tip { margin: 9px 0 0; font-size: 11.5px; color: var(--pt-muted, #9a978f); }

.wallet__logs { margin-top: 18px; }
.wallet__logs-head {
  font-size: 12px; color: var(--pt-muted, #9a978f); margin-bottom: 8px;
  padding-bottom: 7px; border-bottom: 1px solid var(--pt-line, #e8e5dd);
}
.wlog {
  display: flex; justify-content: space-between; gap: 12px;
  padding: 10px 0; border-bottom: 1px dashed var(--pt-line, #e8e5dd);
}
.wlog__l { min-width: 0; display: flex; flex-direction: column; gap: 3px; }
.wlog__l b { font-size: 13px; color: var(--pt-text, #1a1d24); font-weight: 600; }
.wlog__l span {
  font-size: 11px; color: var(--pt-muted, #9a978f);
  overflow: hidden; text-overflow: ellipsis; white-space: nowrap; max-width: 200px;
}
.wlog__r { text-align: right; flex-shrink: 0; display: flex; flex-direction: column; gap: 3px; }
.wlog__r b { font-size: 14px; }
.wlog__r b.in { color: #0b7a5b; }
.wlog__r b.out { color: var(--pt-price, #e0463a); }
.wlog__r span { font-size: 11px; color: var(--pt-muted, #9a978f); }
.wallet__empty { padding: 28px 0; text-align: center; font-size: 12.5px; color: var(--pt-muted, #9a978f); }

@media (max-width: 768px) {
  .me { padding: 12px 0 40px; }
  .me__head { padding: 18px; border-radius: 14px; }
  .me__avatar { width: 48px; height: 48px; border-radius: 14px; font-size: 15px; }
  .me__id b { font-size: 15.5px; }
  .row__note { display: none; }
  .stat b { font-size: 17px; }
}
</style>
