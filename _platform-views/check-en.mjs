const pages = ['/', '/login', '/register'];
for (const p of pages) {
  const r = await fetch('https://app.tllos.com' + p, { headers: { cookie: 'tllos_platform_lang=en' } });
  const html = await r.text();
  const body = html.replace(/<(script|style)\b[\s\S]*?<\/\1>/gi, ' ');
  const texts = [...body.matchAll(/>([^<>]+)</g)].map(m => m[1].trim()).filter(t => /[\u4e00-\u9fa5]/.test(t));
  const attrs = [...body.matchAll(/(placeholder|title|alt)="([^"]*)"/g)].map(m => m[2]).filter(t => /[\u4e00-\u9fa5]/.test(t));
  const uniq = [...new Set([...texts, ...attrs])];
  console.log(`${p} status=${r.status} 中文残留=${uniq.length}`);
  uniq.forEach(t => console.log('   ' + t.slice(0, 80)));
}
