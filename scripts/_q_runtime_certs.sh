#!/bin/bash
D=/var/www/mass/server/runtime/alipay
echo "=== 运行时证书文件 ==="
ls -l $D 2>/dev/null

for f in $D/*.crt; do
  echo
  echo "########## $(basename $f) ##########"
  php -r '
$f=$argv[1];
$s=file_get_contents($f);
$s=str_replace(["\\r\\n","\\n","\\r"],"\n",$s);
$pos=0;$i=0;
while(($st=strpos($s,"-----BEGIN CERTIFICATE-----",$pos))!==false){
  $en=strpos($s,"-----END CERTIFICATE-----",$st);
  if($en===false)break;
  $pem=substr($s,$st,$en-$st+strlen("-----END CERTIFICATE-----"))."\n";
  $pos=$en+strlen("-----END CERTIFICATE-----");
  $i++;
  $x=@openssl_x509_read($pem);
  if(!$x){echo "  第$i 张解析失败\n";continue;}
  $c=openssl_x509_parse($x);
  $str="";
  foreach($c["issuer"] as $k=>$v){$str.=$k."=".(is_array($v)?implode(",",$v):$v).",";}
  $sn=md5(rtrim($str,",").$c["serialNumber"]);
  echo "  第$i 张 CN=".($c["subject"]["CN"]??"?")." 算法=".($c["signatureTypeLN"]??"?")." serial=".($c["serialNumber"]??"?")." sn=$sn\n";
}' "$f"
done
