<template>
  <div class="ag">
    <div class="pt-container ag__wrap">
      <nav class="ag__crumb">
        <router-link to="/home">首页</router-link>
        <span>/</span>
        <span class="current">隐私政策</span>
      </nav>

      <article class="ag__doc">
        <h1>隐私政策</h1>
        <p class="ag__meta">更新日期：2026 年 12 月 25 日 · 生效日期：2026 年 12 月 25 日</p>

        <div v-if="articleContent" class="ag__body" v-html="articleContent"></div>

        <div v-else class="ag__body">
          <p class="ag__lead">
            我们只收集完成交易必需的信息：一个手机号、一个订单号。不收集收货地址（本站不发货）、不做用户画像、不投放广告。
          </p>

          <h2>一、我们收集哪些信息</h2>
          <p>1.1 <strong>下单手机号</strong>：用于关联订单、找回已购文件、必要的售后联系。</p>
          <p>1.2 <strong>订单信息</strong>：订单号、购买的花型、金额、支付状态、下单时间。</p>
          <p>1.3 <strong>支付信息</strong>：付款由第三方支付机构（支付宝）处理，我们不接触也不存储你的银行卡号与支付密码。</p>
          <p>1.4 <strong>基础日志</strong>：为保障服务与排查故障，服务器会记录访问时间、IP、浏览器类型。这些信息不用于识别个人身份。</p>
          <p>1.5 我们<strong>不收集</strong>：收货地址、身份证号、通讯录、相册、地理位置、设备通讯信息。</p>

          <h2>二、信息的使用</h2>
          <p>2.1 用于完成下单、支付确认与文件交付（发货）。</p>
          <p>2.2 用于处理你的售后请求（文件损坏、重复支付等）。</p>
          <p>2.3 用于防范刷单、恶意抓取等损害平台与他人利益的行为。</p>
          <p>2.4 <strong>我们不会向你发送营销短信或推销电话。</strong></p>

          <h2>三、信息的共享</h2>
          <p>3.1 除以下情形外，我们不会向第三方提供你的个人信息：</p>
          <p>（1）为完成支付，向支付机构传递必要的订单金额与订单号；</p>
          <p>（2）依据法律法规、司法或行政机关的合法要求；</p>
          <p>（3）为保护本平台、其他用户或公众的人身财产安全所必需。</p>
          <p>3.2 我们不出售、不出租你的个人信息。</p>

          <h2>四、信息的存储与保护</h2>
          <p>4.1 数据存储于中华人民共和国境内的服务器。</p>
          <p>4.2 全站使用 HTTPS 加密传输；数据库访问受限，仅授权运维人员可接触。</p>
          <p>4.3 密码采用不可逆加密存储，我们无法查看你的明文密码。</p>
          <p>4.4 按最小必要原则保留数据：订单与发货记录用于核对你买过的图案，保留至你要求删除或服务终止。</p>

          <h2>五、你的权利</h2>
          <p>5.1 你可以要求查询、更正与你手机号关联的订单信息。</p>
          <p>5.2 你可以要求删除个人信息。删除后你将无法再通过本站找回已购文件，请自行提前备份。</p>
          <p>5.3 行使上述权利请联系客服 0532-85501573 或 service@tllos.com，我们核实身份后处理。</p>

          <h2>六、Cookie 与本地存储</h2>
          <p>6.1 我们使用浏览器本地存储保存登录凭证与「记住的手机号」，用于免去重复输入。你可以随时清理浏览器数据将其删除。</p>
          <p>6.2 我们不使用第三方广告 Cookie，不进行跨站行为追踪。</p>

          <h2>七、未成年人保护</h2>
          <p>7.1 本平台面向企业用户与针织行业从业者。未成年人应在监护人陪同下使用，且不应进行支付操作。</p>

          <h2>八、政策更新</h2>
          <p>8.1 本政策修订后将在本页公布，重大变更会在站内显著位置提示。</p>

          <h2>九、联系方式</h2>
          <p>运营主体：惠州市大亚湾福多多信息科技中心</p>
          <p>客服热线：0532-85501573（周一至周日 9:00–22:00）</p>
          <p>电子邮箱：service@tllos.com</p>
          <p>备案号：鲁ICP备2025191415号-2</p>
        </div>

        <div class="ag__foot">
          <router-link to="/agreement/user">查看《用户服务协议》 →</router-link>
        </div>
      </article>
    </div>
  </div>
</template>

<script setup>
import { ref, onMounted } from 'vue'
import request from '@/utils/request'

const articleContent = ref('')

const fetchArticle = async () => {
  try {
    const res = await request({ url: '/articles', method: 'get', params: { category: 'privacy', limit: 1 } })
    const list = res.data?.list || res.data || []
    if (Array.isArray(list) && list.length) {
      articleContent.value = list[0].content || list[0].description || ''
    }
  } catch (e) { /* 使用内置正文 */ }
}

onMounted(fetchArticle)
</script>

<style scoped>
.ag { padding-bottom: 60px; }
.ag__wrap { max-width: 820px; }
.ag__crumb {
  display: flex; align-items: center; gap: 8px;
  padding: 18px 0 0; font-size: 12.5px; color: var(--pt-muted, #9a978f);
}
.ag__crumb a { color: var(--pt-sub, #5c6068); text-decoration: none; }
.ag__crumb .current { color: var(--pt-text, #1a1d24); }

.ag__doc {
  margin-top: 16px; background: #fff;
  border: 1px solid var(--pt-line, #e8e5dd);
  border-radius: var(--pt-r-md, 12px);
  padding: 36px 40px 28px;
}
.ag__doc h1 { margin: 0 0 8px; font-size: 24px; font-weight: 800; letter-spacing: -.02em; }
.ag__meta {
  margin: 0 0 24px; padding-bottom: 18px;
  border-bottom: 1px solid var(--pt-line, #e8e5dd);
  font-size: 11.5px; color: var(--pt-muted, #9a978f);
}

.ag__body { font-size: 13.5px; line-height: 2; color: var(--pt-sub, #5c6068); }
.ag__body :deep(h2), .ag__body h2 {
  margin: 26px 0 10px; font-size: 14.5px; font-weight: 700; color: var(--pt-text, #1a1d24);
}
.ag__body :deep(p), .ag__body p { margin: 0 0 9px; }
.ag__body :deep(strong), .ag__body strong { color: var(--pt-text, #1a1d24); font-weight: 600; }
.ag__lead {
  padding: 14px 16px; margin-bottom: 22px !important;
  background: var(--pt-paper, #f7f6f2);
  border-left: 2px solid var(--pt-accent, #0f9d75);
  border-radius: 0 8px 8px 0;
}

.ag__foot {
  margin-top: 28px; padding-top: 16px;
  border-top: 1px solid var(--pt-line, #e8e5dd);
  font-size: 12.5px;
}
.ag__foot a { color: var(--pt-accent-dark, #0b7a5b); text-decoration: none; }

@media (max-width: 768px) {
  .ag__doc { padding: 22px 18px; border-radius: 12px; }
  .ag__doc h1 { font-size: 19px; }
  .ag__body { font-size: 13px; line-height: 1.95; }
  .ag__body :deep(h2), .ag__body h2 { font-size: 14px; margin: 20px 0 8px; }
}
</style>
