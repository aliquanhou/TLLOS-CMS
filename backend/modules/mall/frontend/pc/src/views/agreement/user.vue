<template>
  <div class="ag">
    <div class="pt-container ag__wrap">
      <nav class="ag__crumb">
        <router-link to="/home">首页</router-link>
        <span>/</span>
        <span class="current">用户协议</span>
      </nav>

      <article class="ag__doc">
        <h1>用户服务协议</h1>
        <p class="ag__meta">更新日期：2026 年 12 月 25 日 · 生效日期：2026 年 12 月 25 日</p>

        <div v-if="articleContent" class="ag__body" v-html="articleContent"></div>

        <div v-else class="ag__body">
          <p class="ag__lead">
            本协议由你与 TLLOS 花型库（以下简称"本平台"，运营主体：惠州市大亚湾福多多信息科技中心）就购买与使用针织提花图案数字文件达成。
            下单或使用本平台服务即视为已阅读并同意本协议。
          </p>

          <h2>一、服务内容</h2>
          <p>1.1 本平台销售的商品为<strong>数字文件</strong>：针织提花图案的 BMP 原始位图，按款计价。</p>
          <p>1.2 本平台不销售实物商品，不涉及物流发货、收货与签收。</p>
          <p>1.3 商品页面标注的花宽、花高、色数、位深、格式等参数，为该文件的实际属性，供你在购买前判断是否适配你的机器。</p>

          <h2>二、下单与账户</h2>
          <p>2.1 本平台已关闭自助注册。你无需创建账号，填写一个可正常接收信息的手机号即可完成下单。</p>
          <p>2.2 手机号用于关联订单、发货通知与必要的售后联系。请填写你本人常用且有效的号码。</p>
          <p>2.3 因手机号填写错误导致无法找回文件的，本平台可协助核查，但不承担由此产生的损失。</p>
          <p>2.4 如你已拥有账号，应妥善保管账号与密码，并对该账号下的行为负责。</p>

          <h2>三、价格与支付</h2>
          <p>3.1 商品价格以提交订单时页面显示为准。</p>
          <p>3.2 本平台支持支付宝等方式付款；部分账户可使用余额支付。</p>
          <p>3.3 支付成功后订单状态更新为已付款，系统随即按本协议第四条交付文件。</p>

          <h2>四、交付与下载</h2>
          <p>4.1 数字文件的<strong>唯一交付方式为在线下载</strong>：付款成功后，可在支付成功页、「订单下载」页或「我的图案」页下载所购 BMP 原文件。</p>
          <p>4.2 每次下载系统都会生成下载凭证并在后台留存（含订单号、图案与下载时间），用于交易核对与售后处理。</p>
          <p>4.3 本站在账号内长期保留你的购买账单与下载凭证记录，<strong>但不承诺今后重复下载</strong>。请将下载得到的文件自行保存至本地设备或云端。</p>
          <p>4.4 因更换设备、清理浏览器数据、误删等原因导致文件丢失的，可联系客服凭购买记录协助核查；除本协议第 5.3 条情形外，不视为平台负有补发义务。</p>

          <h2>五、退款规则</h2>
          <p>5.1 数字文件一经交付即可被复制与使用，因此<strong>已付款并完成下载的订单不支持退款</strong>。</p>
          <p>5.2 未付款订单可由你自行取消，或由系统在超时后自动关闭。</p>
          <p>5.3 属于以下情形的，本平台予以退款或换款：文件损坏且无法修复、实际内容与页面描述严重不符、重复支付。</p>
          <p>5.4 退款将原路退回至你的支付账户，到账时间以支付机构处理时间为准。</p>

          <h2>六、知识产权与授权范围</h2>
          <p>6.1 图案文件的著作权及相关权利归本平台或权利人所有。你购买的是<strong>使用许可</strong>，而非著作权本身。</p>
          <p>6.2 许可范围：可将该图案用于自有工厂生产、打样、自有品牌产品，长期使用，不限产量。</p>
          <p>6.3 明确禁止：转售、赠予、出租、公开传播原文件；将图案收入素材库、图案库并向第三方提供；以任何形式二次分发或再授权。</p>
          <p>6.4 如需多人或多厂使用、独家买断，应另行联系本平台取得书面授权。</p>

          <h2>七、用户行为规范</h2>
          <p>7.1 你不得利用本平台从事违法活动，不得批量抓取、爬取、镜像本平台的图案与页面内容。</p>
          <p>7.2 你不得规避、破坏本平台的预览保护、下载校验等技术措施。</p>
          <p>7.3 违反上述规定的，本平台有权停止提供服务、封禁相关手机号与账号，并保留追究法律责任的权利。</p>

          <h2>八、免责与责任限制</h2>
          <p>8.1 因不可抗力、网络故障、支付渠道故障导致服务中断的，本平台不承担责任，但会尽力恢复。</p>
          <p>8.2 图案能否在你的机型上正常上机，取决于你的总针数、路数、选针器配置与工艺参数。本平台提供参数标注与预览，但不保证在任意机型上的最终织造效果。</p>
          <p>8.3 本平台不对因使用图案所产生的间接损失、预期利润损失承担责任。</p>

          <h2>九、协议变更与终止</h2>
          <p>9.1 本平台可根据业务需要修订本协议，修订后在平台公布。你继续使用即视为接受修订内容。</p>
          <p>9.2 你违反本协议的，本平台可终止向你提供服务。</p>

          <h2>十、法律适用与争议解决</h2>
          <p>10.1 本协议适用中华人民共和国法律。</p>
          <p>10.2 因本协议产生的争议，双方应友好协商；协商不成的，可向本平台所在地有管辖权的人民法院提起诉讼。</p>

          <h2>十一、联系方式</h2>
          <p>运营主体：惠州市大亚湾福多多信息科技中心</p>
          <p>客服热线：0532-85501573（周一至周日 9:00–22:00）</p>
          <p>电子邮箱：service@tllos.com</p>
          <p>备案号：鲁ICP备2025191415号-2</p>
        </div>

        <div class="ag__foot">
          <router-link to="/agreement/privacy">查看《隐私政策》 →</router-link>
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
    const res = await request({ url: '/articles', method: 'get', params: { category: 'agreement', limit: 1 } })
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
.ag__doc h1 {
  margin: 0 0 8px; font-size: 24px; font-weight: 800; letter-spacing: -.02em;
}
.ag__meta {
  margin: 0 0 24px; padding-bottom: 18px;
  border-bottom: 1px solid var(--pt-line, #e8e5dd);
  font-size: 11.5px; color: var(--pt-muted, #9a978f);
}

.ag__body { font-size: 13.5px; line-height: 2; color: var(--pt-sub, #5c6068); }
.ag__body :deep(h2),
.ag__body h2 {
  margin: 26px 0 10px; font-size: 14.5px; font-weight: 700;
  color: var(--pt-text, #1a1d24);
}
.ag__body :deep(p),
.ag__body p { margin: 0 0 9px; }
.ag__body :deep(strong), .ag__body strong { color: var(--pt-text, #1a1d24); font-weight: 600; }
.ag__lead {
  padding: 14px 16px; margin-bottom: 22px !important;
  background: var(--pt-paper, #f7f6f2);
  border-left: 2px solid var(--pt-accent, #0f9d75);
  border-radius: 0 8px 8px 0;
  color: var(--pt-sub, #5c6068);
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
