#!/bin/bash
echo "=== mass.ls_mall_pay 概况 ==="
mysql -uroot -N -B -e "select id,name,pay_type,length(config) from mass.ls_mall_pay;" 2>/dev/null

for id in $(mysql -uroot -N -B -e "select id from mass.ls_mall_pay;" 2>/dev/null); do
  echo
  echo "########## id=$id ##########"
  mysql -uroot -N -B -e "select config from mass.ls_mall_pay where id=$id;" 2>/dev/null > /tmp/mallpay_$id.json
  head -c 120 /tmp/mallpay_$id.json
  echo
  php -r '
$f=$argv[1];
$j=json_decode(file_get_contents($f),true);
if(!is_array($j)){echo "  非JSON\n";exit;}
foreach($j as $k=>$v){
  if(is_array($v)){echo "  $k = <array>".json_encode(array_keys($v))."\n";continue;}
  $s=(string)$v;
  $low=strtolower($k);
  if(strpos($low,"key")!==false||strpos($low,"private")!==false||strpos($low,"public")!==false||strpos($low,"cert")!==false){
    echo "  $k = len=".strlen($s)." fp=".substr(hash("sha256",preg_replace("/\s+/","",$s)),0,12)."\n";
  }else{
    echo "  $k = ".(strlen($s)>70?substr($s,0,70)."…":$s)."\n";
  }
}' /tmp/mallpay_$id.json
done
