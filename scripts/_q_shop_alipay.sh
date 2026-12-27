#!/bin/bash
B=/var/www/mall/backend
echo "=== AlipayService 全文（关键部分）==="
find $B/app -iname "*Alipay*" -o -iname "*Alipay*" | head
echo "---"
F=$(find $B/app -iname "AlipayService.php" | head -1)
echo "文件: $F"
grep -n "trade.page.pay\|trade.wap.pay\|trade.precreate\|function \|alipay_public_key\|verify\|sign\|return_url\|notify" "$F" | head -60
echo
echo "=== 支付控制器 ==="
G=$(find $B/app -iname "PaymentController.php" | head -1)
echo "文件: $G"
grep -n "function \|pay_type\|alipay\|wechat" "$G" | head -40
